<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * AJAX endpoint for batch analysis and update of line items across all contacts.
 * Returns JSON responses for progress tracking.
 */
class CRM_Itemmanager_Page_ItemMaintenanceStub extends CRM_Core_Page {

    public function run() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!CRM_Itemmanager_Access::isOwnPost() || !CRM_Itemmanager_Access::canChange()) {
                CRM_Itemmanager_Access::refuse(E::ts('You are not allowed to change payments.'));
            }
            $this->handleUpdate();
        } else {
            $this->handleAnalyze();
        }
    }

    protected function handleAnalyze() {
        $offset = (int) CRM_Utils_Request::retrieve('offset', 'Integer');
        $limit = (int) CRM_Utils_Request::retrieve('limit', 'Integer') ?: 10;
        $filter_sync = (int) CRM_Utils_Request::retrieve('filter_sync', 'Integer');
        $filter_harmonize = (int) CRM_Utils_Request::retrieve('filter_harmonize', 'Integer');
        $filter_orphan = (int) CRM_Utils_Request::retrieve('filter_orphan', 'Integer');
        $date_from = CRM_Utils_Request::retrieve('date_from', 'String');
        $exclude_tag_ids_raw = CRM_Utils_Request::retrieve('exclude_tag_ids', 'String');

        if (!$date_from) {
            $date_from = date('Y-m-d', strtotime('-1 year'));
        }

        $exclude_tag_ids = [];
        if (!empty($exclude_tag_ids_raw)) {
            $exclude_tag_ids = array_filter(array_map('intval', explode(',', $exclude_tag_ids_raw)));
        }

        $total = $this->getTotalContactCount($date_from, $exclude_tag_ids);
        $contact_ids = $this->getContactBatch($date_from, $offset, $limit, $exclude_tag_ids);

        $items = [];
        foreach ($contact_ids as $contact_id) {
            $contactItems = $this->analyzeContact(
                $contact_id, $filter_sync, $filter_harmonize, $filter_orphan, $date_from
            );
            $items = array_merge($items, $contactItems);
        }

        $processed = min($offset + $limit, $total);

        CRM_Utils_JSON::output([
            'items' => $items,
            'processed' => $processed,
            'total' => $total,
            'done' => $processed >= $total,
        ]);
    }

    protected function getTotalContactCount($date_from, $exclude_tag_ids = []) {
        [$clause, $params] = $this->getContactsClause($date_from, $exclude_tag_ids);
        return (int) CRM_Core_DAO::singleValueQuery("SELECT COUNT(DISTINCT membership.contact_id) $clause", $params);
    }

    protected function getContactBatch($date_from, $offset, $limit, $exclude_tag_ids = []) {
        [$clause, $params] = $this->getContactsClause($date_from, $exclude_tag_ids);
        $dao = CRM_Core_DAO::executeQuery("
            SELECT DISTINCT membership.contact_id
            $clause
            ORDER BY membership.contact_id
            LIMIT %2 OFFSET %3
        ", $params + [2 => [$limit, 'Integer'], 3 => [$offset, 'Integer']]);

        $ids = [];
        while ($dao->fetch()) {
            $ids[] = (int) $dao->contact_id;
        }
        return $ids;
    }

    /**
     * Contacts with an instalment from the given date on or with an orphaned payment, without those with an excluded tag.
     *
     * @return array [FROM and WHERE clause, parameter 1]
     */
    private function getContactsClause($date_from, array $exclude_tag_ids): array {
        $clause = "
            FROM civicrm_membership membership
            INNER JOIN civicrm_membership_payment mp ON mp.membership_id = membership.id
            LEFT JOIN civicrm_contribution c ON mp.contribution_id = c.id
            WHERE (c.receive_date >= %1 OR c.id IS NULL)
        ";
        if ($exclude_tag_ids) {
            $clause .= "
              AND membership.contact_id NOT IN (
                SELECT et.entity_id FROM civicrm_entity_tag et
                WHERE et.entity_table = 'civicrm_contact'
                AND et.tag_id IN (" . implode(',', array_map('intval', $exclude_tag_ids)) . ")
              )
            ";
        }
        return [$clause, [1 => [$date_from, 'String']]];
    }

    /**
     * Analyze a single contact's line items for potential updates.
     * Also used for a single contact by UpdateItemsStub.
     */
    protected function analyzeContact($contact_id, $filter_sync, $filter_harmonize, $filter_orphan, $date_from) {
        $contact = \Civi\Api4\Contact::get(FALSE)
            ->addSelect('display_name')
            ->addWhere('id', '=', $contact_id)
            ->execute()->first();

        if (!$contact) {
            return [];
        }

        $display_name = $contact['display_name'];

        $contactTags = $this->getContactTags($contact_id);

        $base_query = "
            SELECT member_type.name AS member_name, contribution.id AS contrib_id
            FROM civicrm_membership membership
             INNER JOIN civicrm_membership_payment member_pay ON member_pay.membership_id = membership.id
             INNER JOIN civicrm_contribution contribution ON contribution.id = member_pay.contribution_id
             LEFT JOIN civicrm_membership_type member_type ON member_type.id = membership.membership_type_id
            WHERE membership.contact_id = %1
            ORDER BY membership.id, member_pay.id
        ";

        $item_query = "
            SELECT
                line_item.label As item_label,
                line_item.id As line_id,
                line_item.qty As item_quantity,
                line_item.unit_price As item_price,
                line_item.line_total As item_total,
                line_item.tax_amount As item_tax,
                line_item.financial_type_id As item_ftype,
                line_item.price_field_value_id as field_value_id,
                price_field.id As field_id,
                price_field.is_active As item_active,
                price_field.active_on As item_startdate,
                price_field.expire_on As item_enddate,
                price_field.help_pre As item_help,
                contribution.receive_date As contrib_date,
                price_set.id As set_id,
                price_set.name As set_name,
                price_set.is_active As set_active,
                price_set.help_pre As set_help
            FROM civicrm_line_item line_item
                 LEFT JOIN civicrm_price_field price_field ON line_item.price_field_id = price_field.id
                 LEFT JOIN civicrm_contribution contribution ON line_item.contribution_id = contribution.id
                 LEFT JOIN civicrm_price_set price_set ON price_field.price_set_id = price_set.id
            WHERE line_item.contribution_id = %1
              AND contribution.contribution_status_id NOT IN (%2)
            ORDER BY contribution.receipt_date DESC
        ";

        $base_items = CRM_Core_DAO::executeQuery($base_query, [
            1 => [$contact_id, 'Integer'],
        ]);

        $items = [];
        $seenContributions = [];

        while ($base_items->fetch()) {
            // A contribution paying two memberships (e.g. share + donation) is listed once per
            // membership; analyse its line items only once (H24).
            if (isset($seenContributions[(int) $base_items->contrib_id])) {
                continue;
            }
            $seenContributions[(int) $base_items->contrib_id] = TRUE;

            $line_items = CRM_Core_DAO::executeQuery($item_query, [
                1 => [$base_items->contrib_id, 'Integer'],
                2 => [implode(',', CRM_Itemmanager_Util::getCancelledContributionStatusIds()), 'CommaSeparatedIntegers'],
            ]);

            while ($line_items->fetch()) {
                // Apply date filter
                if ($line_items->contrib_date < $date_from) {
                    continue;
                }

                $line_date = date_create($line_items->contrib_date)->format('Y-m-d H:i:s');
                $target = CRM_Itemmanager_Service_TargetValues::forLine([
                    'price_field_value_id' => $line_items->field_value_id,
                    'label' => $line_items->item_label,
                    'qty' => $line_items->item_quantity,
                    'unit_price' => $line_items->item_price,
                    'line_total' => $line_items->item_total,
                    'tax_amount' => $line_items->item_tax,
                    'financial_type_id' => $line_items->item_ftype,
                ], $line_items->contrib_date);

                $base = [
                    'contact_id' => $contact_id,
                    'display_name' => $display_name,
                    'tags' => $contactTags,
                    'line_id' => $line_items->line_id,
                    'set_id' => $line_items->set_id,
                    'field_id' => $line_items->field_id,
                    'member_name' => $base_items->member_name,
                    'item_label' => $line_items->item_label,
                    'item_quantity' => $line_items->item_quantity,
                    'item_price' => (float) $line_items->item_price,
                    'item_total' => (float) $line_items->item_total,
                    'item_tax' => (float) $line_items->item_tax,
                    'periods' => $target['periods'],
                    'contrib_date' => $line_date,
                    'update_date' => $line_date != $target['date'] && $filter_harmonize == 1,
                    'change_date' => $target['date'],
                    'update_label' => $line_items->item_label != $target['label'],
                    'change_label' => $target['label'],
                    'update_price' => $target['price_differs'] && $filter_sync == 1,
                    'change_price' => $target['unit_price'],
                    'change_total' => $target['line_total'],
                    'change_tax' => $target['tax_amount'],
                    'empty_relation_id' => null,
                    'change_error' => null,
                ];

                if ($base['update_date'] || $base['update_label'] || $base['update_price']) {
                    $items[] = $base;
                }
            }
        }

        // Orphaned payments and missing instalments (gaps in a payment plan, test plan 4.7)
        if ($filter_orphan == 1) {
            foreach (CRM_Itemmanager_Util_OrphanedPayment::getRows((int) $contact_id) as $orphan) {
                $items[] = $orphan + ['tags' => $contactTags];
            }
            foreach (CRM_Itemmanager_Util_MissingInstalment::find((int) $contact_id, $date_from) as $gap) {
                $items[] = [
                    'contact_id' => $contact_id,
                    'display_name' => $display_name,
                    'tags' => $contactTags,
                    'line_id' => null,
                    'member_name' => $gap['member_name'],
                    'empty_relation_id' => null,
                    'missing_contribution' => $gap,
                    'change_date' => $gap['expected_date'],
                    'change_error' => E::ts('Instalment missing: %1', [1 => $gap['expected_date']]),
                ];
            }
        }
        return $items;
    }

    /**
     * Narrow the submitted selection to what this endpoint may change.
     * The maintenance page works across all contacts; subclasses restrict it.
     *
     * @return array [line item ids, membership payment ids]
     */
    protected function restrictSelection(array $lineItemIds, array $paymentIds, array $input) {
        return [$lineItemIds, $paymentIds];
    }

    /**
     * Contact whose missing instalments may be created, NULL = every contact (maintenance page).
     */
    protected function getPageContactId(): ?int {
        return NULL;
    }

    /**
     * Handle update of selected line items. The page sends large selections in blocks, one request each.
     *
     * @param array|null $input selection and filters, NULL = body of the request
     */
    protected function handleUpdate(?array $input = NULL) {
        $input ??= json_decode(file_get_contents('php://input'), TRUE);
        $filter_sync = (int) ($input['filter_sync'] ?? 0);
        $filter_harmonize = (int) ($input['filter_harmonize'] ?? 0);
        [$selected_items, $delete_list] = $this->restrictSelection(
            (array) ($input['viewlist'] ?? []), (array) ($input['deletelist'] ?? []), (array) $input
        );

        $results = ['updated' => 0, 'deleted' => 0, 'created' => 0, 'errors' => [], 'failed' => []];

        // Handle missing instalments
        [$results['created'], $results['errors']] = CRM_Itemmanager_Util_MissingInstalment::createSelected(
            (array) ($input['createlist'] ?? []), $this->getPageContactId()
        );

        // Handle orphan deletions
        $results['deleted'] = CRM_Itemmanager_Util_OrphanedPayment::delete((array) $delete_list);

        // Handle line item updates
        foreach ($selected_items as $line_item) {
            if ($line_item == null) continue;

            // Each item in its own transaction: an error or an aborted request leaves no half changed instalment
            $transaction = new CRM_Core_Transaction(TRUE);
            try {
                if ($this->updateLineItem((int) $line_item, $filter_sync, $filter_harmonize)) {
                    $results['updated']++;
                }
            } catch (\Throwable $e) {
                $transaction->rollback();
                $results['failed'][] = (int) $line_item;
                $results['errors'][] = $e->getMessage();
            } finally {
                $transaction->commit();
            }
        }

        CRM_Utils_JSON::output($results);
    }

    /**
     * Update date, label and price of one line item, with the financial records and the contribution.
     *
     * @return bool TRUE if something was changed
     * @throws CRM_Core_Exception with the message for the user; the caller rolls back
     */
    protected function updateLineItem(int $line_item, int $filter_sync, int $filter_harmonize): bool {
        // Must stay the first query: a second request for the same instalment waits here and then reads
        // the committed values, otherwise it would write an outdated total
        CRM_Core_DAO::executeQuery(
            'SELECT c.id FROM civicrm_contribution c INNER JOIN civicrm_line_item li ON li.contribution_id = c.id WHERE li.id = %1 FOR UPDATE',
            [1 => [$line_item, 'Integer']]
        );

        $contribution_table = CRM_Contribute_DAO_Contribution::getTableName();
        $line_item_table = CRM_Price_DAO_LineItem::getTableName();
        $financial_item_table = CRM_Financial_DAO_FinancialItem::getTableName();
        $financial_transaktion_table = CRM_Financial_DAO_EntityFinancialTrxn::getTableName();

        $update_date_query = "UPDATE " . $contribution_table . " SET receive_date = %1 WHERE id = %2";
        $update_label_query = "UPDATE " . $line_item_table . " SET label = %1 WHERE id = %2";
        $update_financial_item = "UPDATE " . $financial_item_table . " SET amount = %1 WHERE id = %2";
        $update_contribution_query = "UPDATE " . $contribution_table . " SET total_amount = %1, net_amount = %1, tax_amount = %3 WHERE id = %2";
        $update_lineitem_query = "UPDATE " . $line_item_table . " SET unit_price = %1, line_total = %2, tax_amount = %3 WHERE id = %4";
        $update_financial_transaktion_query = "UPDATE " . $financial_transaktion_table . " SET amount = %1 WHERE id = %2";

        $update_contribution = FALSE;
        $update_label = FALSE;
        $update_price = FALSE;

        try {
            $lineitemInfo = \Civi\Api4\LineItem::get(FALSE)
                ->addWhere('id', '=', (int) $line_item)
                ->execute()->single();
            $contributionInfo = \Civi\Api4\Contribution::get(FALSE)
                ->addWhere('id', '=', (int) $lineitemInfo['contribution_id'])
                ->execute()->single();
        } catch (\CRM_Core_Exception $e) {
            throw new CRM_Core_Exception(E::ts('Could not load data for line item %1', [1 => $line_item]));
        }

        // cancelled since the analysis
        if (in_array((int) $contributionInfo['contribution_status_id'], CRM_Itemmanager_Util::getCancelledContributionStatusIds(), TRUE)) {
            return FALSE;
        }

        $line_date = date_create($contributionInfo['receive_date'])->format('Y-m-d H:i:s');
        $target = CRM_Itemmanager_Service_TargetValues::forLine($lineitemInfo, $contributionInfo['receive_date']);

        // Update date
        if ($line_date != $target['date'] && $filter_harmonize == 1) {
            $update_contribution = TRUE;
            try {
                CRM_Core_DAO::executeUnbufferedQuery(
                    CRM_Core_DAO::composeQuery($update_date_query, [
                        1 => [$target['date'], 'String'],
                        2 => [(int) $lineitemInfo['contribution_id'], 'Integer'],
                    ])
                );
            } catch (\Exception $e) {
                throw new CRM_Core_Exception(E::ts('Error updating contribution date for %1', [1 => $line_item]));
            }
        }

        // Update label
        if ($lineitemInfo['label'] != $target['label']) {
            $update_label = TRUE;
            try {
                CRM_Core_DAO::executeUnbufferedQuery(
                    CRM_Core_DAO::composeQuery($update_label_query, [
                        1 => [$target['label'], 'String'],
                        2 => [(int) $line_item, 'Integer'],
                    ])
                );
            } catch (\Exception $e) {
                throw new CRM_Core_Exception(E::ts('Error updating label for %1', [1 => $line_item]));
            }
        }

        // Update price
        if ($target['price_differs'] && $filter_sync == 1) {
            $update_price = TRUE;

            try {
                CRM_Core_DAO::executeUnbufferedQuery(
                    CRM_Core_DAO::composeQuery($update_lineitem_query, [
                        1 => [$target['unit_price'], 'Float'],
                        2 => [$target['line_total'], 'Float'],
                        3 => [$target['tax_amount'], 'Float'],
                        4 => [(int) $line_item, 'Integer'],
                    ])
                );
            } catch (\Exception $e) {
                throw new CRM_Core_Exception(E::ts('Error updating line item %1', [1 => $line_item]));
            }

            // Update financial records
            $financeitems = CRM_Itemmanager_Util::getFinancialFullRecordsByLineItemId((int) $line_item);
            if ($financeitems['is_error']) {
                throw new CRM_Core_Exception(E::ts('Error retrieving financial info for %1', [1 => $line_item]));
            }

            foreach ($financeitems['values'] as $financeitem) {
                try {
                    $amount = $financeitem['accountinfo']['is_tax'] ? $target['tax_amount'] : $target['line_total'];

                    CRM_Core_DAO::executeUnbufferedQuery(
                        CRM_Core_DAO::composeQuery($update_financial_item, [
                            1 => [$amount, 'Float'],
                            2 => [(int) $financeitem['financeitem']['id'], 'Integer'],
                        ])
                    );

                    $transaction = CRM_Itemmanager_Util::getFinancialEntityTrxnByFinancialItemId(
                        (int) $financeitem['financeitem']['id']
                    );
                    CRM_Core_DAO::executeUnbufferedQuery(
                        CRM_Core_DAO::composeQuery($update_financial_transaktion_query, [
                            1 => [$amount, 'Float'],
                            2 => [(int) ($transaction['id'] ?? 0), 'Integer'],
                        ])
                    );
                } catch (\Exception $e) {
                    throw new CRM_Core_Exception(E::ts('Error updating financial item %1', [
                        1 => $financeitem['financeitem']['id'],
                    ]));
                }
            }

            // Update contribution totals
            $tax_total = CRM_Itemmanager_Util::getTaxAmountTotalFromContributionID(
                (int) $lineitemInfo['contribution_id']
            );
            $total = CRM_Itemmanager_Util::getAmountTotalFromContributionID(
                (int) $lineitemInfo['contribution_id']
            );

            if (isset($contributionInfo['contribution_recur_id'])) {
                \Civi\Api4\ContributionRecur::update(FALSE)
                    ->addWhere('id', '=', (int) $contributionInfo['contribution_recur_id'])
                    ->addValue('amount', round($tax_total + $total, 2)) // recur amount has 2 decimals; 4-decimal totals make core fail (H40)
                    ->execute();
            }

            try {
                CRM_Core_DAO::executeUnbufferedQuery(
                    CRM_Core_DAO::composeQuery($update_contribution_query, [
                        1 => [$tax_total + $total, 'Float'],
                        2 => [(int) $lineitemInfo['contribution_id'], 'Integer'],
                        3 => [$tax_total, 'Float'],
                    ])
                );

                $transaction = CRM_Itemmanager_Util::getFinancialEntityIdTrxnByContributionId(
                    (int) $lineitemInfo['contribution_id']
                );
                CRM_Core_DAO::executeUnbufferedQuery(
                    CRM_Core_DAO::composeQuery($update_financial_transaktion_query, [
                        1 => [$tax_total + $total, 'Float'],
                        2 => [(int) ($transaction['id'] ?? 0), 'Integer'],
                    ])
                );
            } catch (\Exception $e) {
                throw new CRM_Core_Exception(E::ts('Error updating contribution %1', [
                    1 => $lineitemInfo['contribution_id'],
                ]));
            }
        }

        return $update_label || $update_contribution || $update_price;
    }

    protected function getContactTags($contact_id) {
        $tags = [];
        $entityTags = \Civi\Api4\EntityTag::get(FALSE)
            ->addSelect('tag_id', 'tag_id:label')
            ->addWhere('entity_table', '=', 'civicrm_contact')
            ->addWhere('entity_id', '=', $contact_id)
            ->execute();

        foreach ($entityTags as $et) {
            $tags[] = [
                'id' => (int) $et['tag_id'],
                'label' => $et['tag_id:label'],
            ];
        }
        return $tags;
    }
}
