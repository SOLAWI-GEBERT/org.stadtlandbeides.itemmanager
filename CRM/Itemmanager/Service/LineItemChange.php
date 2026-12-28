<?php

/**
 * The only way to change or add a line item of an existing instalment. Line item, contribution, status, bookings
 * and the amount of the payment plan change together or not at all.
 *
 * Bookings are never overwritten: the difference between the new amount and everything booked so far is
 * added, which also corrects differences left by earlier versions.
 */
class CRM_Itemmanager_Service_LineItemChange {

    /** Statuses that say something about the payment and therefore follow a change of the amount. */
    const PAYMENT_STATUSES = ['Completed', 'Partially paid', 'Pending refund'];

    /**
     * Lock contributions until the transaction ends. Must be the first query of a transaction that changes
     * several instalments: a second request waits here and then reads the committed values.
     */
    public static function lock(array $contributionIds): void {
        if ($contributionIds) {
            sort($contributionIds);
            CRM_Core_DAO::executeQuery('SELECT id FROM civicrm_contribution WHERE id IN (%1) ORDER BY id FOR UPDATE',
                [1 => [implode(',', array_map('intval', $contributionIds)), 'CommaSeparatedIntegers']]);
        }
    }

    /**
     * @param int $lineId
     * @param array $values any of label, qty, unit_price, financial_type_id. Total and tax are calculated here
     *   as soon as one of the last three is given.
     *
     * @return bool TRUE if the line item was changed
     * @throws CRM_Core_Exception
     */
    public static function apply(int $lineId, array $values): bool {
        $changed = FALSE;
        CRM_Core_Transaction::create(TRUE)->run(function () use ($lineId, $values, &$changed) {
            $contributionId = (int) CRM_Core_DAO::singleValueQuery(
                'SELECT c.id FROM civicrm_contribution c INNER JOIN civicrm_line_item li ON li.contribution_id = c.id WHERE li.id = %1 FOR UPDATE',
                [1 => [$lineId, 'Integer']]
            );
            if (!$contributionId) {
                throw new CRM_Core_Exception("Line item $lineId does not belong to a contribution");
            }
            $changed = self::change($contributionId, $lineId, $values);
        });
        return $changed;
    }

    /**
     * Add a line item to an existing instalment.
     *
     * @param array $line contribution_id, entity_table, entity_id, price_field_id, price_field_value_id, label, qty,
     *   unit_price and financial_type_id. Total and tax are calculated here.
     *
     * @return int id of the new line item
     * @throws CRM_Core_Exception
     */
    public static function add(array $line): int {
        $lineId = 0;
        CRM_Core_Transaction::create(TRUE)->run(function () use ($line, &$lineId) {
            self::lock([$line['contribution_id']]);
            $amounts = CRM_Itemmanager_Service_TargetValues::getAmounts($line['qty'], $line['unit_price'], $line['financial_type_id']);
            $lineId = (int) civicrm_api3('LineItem', 'create',
                array_map([CRM_Itemmanager_Util::class, 'toMachineMoney'], $amounts) + $line)['id'];
            self::change((int) $line['contribution_id'], $lineId, ['qty' => $line['qty']]);
        });
        return $lineId;
    }

    private static function change(int $contributionId, int $lineId, array $values): bool {
        $line = self::getLine($lineId);
        $values = array_intersect_key($values, array_flip(['label', 'qty', 'unit_price', 'financial_type_id']));
        $isAmount = (bool) array_diff_key($values, ['label' => 1]);
        if ($isAmount) {
            $values = array_merge($values, CRM_Itemmanager_Service_TargetValues::getAmounts(
                $values['qty'] ?? $line['qty'], $values['unit_price'] ?? $line['unit_price'], $values['financial_type_id'] ?? $line['financial_type_id']
            ));
        }
        $values = array_filter($values, fn($value, $field) => $field === 'label'
            ? (string) $line[$field] !== (string) $value
            : !CRM_Itemmanager_Util::moneyEquals($line[$field], $value), ARRAY_FILTER_USE_BOTH);
        if ($values) {
            CRM_Price_BAO_LineItem::writeRecord(['id' => $lineId] + array_map(
                fn($value) => is_float($value) ? CRM_Itemmanager_Util::toMachineMoney($value) : $value, $values));
        }
        if ($isAmount) {
            // The contribution first: Membership Extras calculates the status of the plan from the statuses of its
            // instalments when something is booked or the plan is saved.
            $contribution = self::updateContribution($contributionId, isset($values['financial_type_id']) ? (int) $values['financial_type_id'] : NULL);
            if (!in_array($contribution['status'], ['Cancelled', 'Failed', 'Refunded', 'Chargeback'], TRUE)) {
                $line = self::getLine($lineId);
                self::book($contributionId, $line, $contribution);
                self::updatePlan($contribution, $line);
            }
        }
        return (bool) $values;
    }

    private static function getLine(int $lineId): array {
        return CRM_Core_DAO::executeQuery('SELECT * FROM civicrm_line_item WHERE id = %1', [1 => [$lineId, 'Integer']])->fetchAll()[0];
    }

    /**
     * Total, tax and status of the contribution from its line items and payments. Saved without the contribution
     * API: it would book the change a second time and refuses some changes of the status.
     *
     * @param int|null $newType new financial type of the changed line; the contribution takes it when all its items have it
     * @return array id, contact_id, currency, contribution_recur_id, total_amount and status after the change
     */
    private static function updateContribution(int $id, ?int $newType): array {
        $old = CRM_Core_DAO::executeQuery('SELECT * FROM civicrm_contribution WHERE id = %1', [1 => [$id, 'Integer']])->fetchAll()[0];
        $status = CRM_Core_PseudoConstant::getName('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $old['contribution_status_id']);
        $tax = CRM_Itemmanager_Util::getTaxAmountTotalFromContributionID($id);
        $total = round($tax + CRM_Itemmanager_Util::getAmountTotalFromContributionID($id), 2);
        $oldTotal = round((float) $old['total_amount'], 2);

        $record = [];
        if ($total != $oldTotal || round($tax, 2) != round((float) $old['tax_amount'], 2)) {
            $record = ['total_amount' => $total, 'net_amount' => round($total - (float) $old['fee_amount'], 2), 'tax_amount' => round($tax, 2)];
        }
        if ($total != $oldTotal && in_array($status, self::PAYMENT_STATUSES, TRUE)) {
            $status = self::getStatus($old, $status, $oldTotal, $total);
            $record['contribution_status_id'] = CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $status);
        }
        if ($newType && $newType !== (int) $old['financial_type_id'] && !CRM_Core_DAO::singleValueQuery(
            'SELECT COUNT(*) FROM civicrm_line_item WHERE contribution_id = %1 AND financial_type_id <> %2',
            [1 => [$id, 'Integer'], 2 => [$newType, 'Integer']])) {
            $record['financial_type_id'] = $newType;
        }
        if ($record) {
            if ($old['contribution_recur_id']) {
                // Membership Extras looks at them in its hooks
                $record += ['currency' => $old['currency'], 'contribution_recur_id' => $old['contribution_recur_id']];
            }
            CRM_Contribute_BAO_Contribution::writeRecord(['id' => $id] + $record);
        }
        return ['total_amount' => $total, 'status' => $status] + $old;
    }

    /**
     * Status of a paid instalment with a new amount: more than paid = partially paid, less = pending refund.
     * An instalment without any payment keeps its status, except a completed one of 0 that now costs something.
     */
    private static function getStatus(array $contribution, string $status, float $oldTotal, float $total): string {
        $id = (int) $contribution['id'];
        // Not getPaymentInfo(): core rounds the items up there, so that 83.3333 paid with 83.33 counts as open
        $paid = round((float) CRM_Core_BAO_FinancialTrxn::getTotalPayments($id, TRUE), 2);
        if ($status === 'Completed' && $paid == 0 && $oldTotal > 0 && !self::hasPayment($id)) {
            // Completed without recording the payment. Record it now, otherwise the next change would find nothing paid.
            self::recordMissingPayment($contribution, $oldTotal);
            $paid = $oldTotal;
        }
        if ($paid <= 0) {
            return $status === 'Completed' && $total > 0 ? 'Pending' : $status;
        }
        if ($total == $paid) {
            return 'Completed';
        }
        return $total > $paid ? 'Partially paid' : 'Pending refund';
    }

    private static function hasPayment(int $contributionId): bool {
        return (bool) CRM_Core_DAO::singleValueQuery("
            SELECT COUNT(*) FROM civicrm_financial_trxn ft
            INNER JOIN civicrm_entity_financial_trxn eft ON eft.financial_trxn_id = ft.id AND eft.entity_table = 'civicrm_contribution'
            WHERE eft.entity_id = %1 AND ft.is_payment = 1", [1 => [$contributionId, 'Integer']]);
    }

    private static function recordMissingPayment(array $contribution, float $amount): void {
        $instrument = $contribution['payment_instrument_id'] ?: CRM_Core_OptionGroup::getDefaultValue('payment_instrument');
        $account = $instrument ? CRM_Financial_BAO_EntityFinancialAccount::getInstrumentFinancialAccount($instrument) : NULL;
        $account = $account ?: CRM_Contribute_PseudoConstant::getRelationalFinancialAccount($contribution['financial_type_id'], 'Accounts Receivable Account is');
        CRM_Core_BAO_FinancialTrxn::create([
            'to_financial_account_id' => $account,
            'total_amount' => $amount,
            'fee_amount' => (float) $contribution['fee_amount'],
            'net_amount' => round($amount - (float) $contribution['fee_amount'], 2),
            'status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Completed'),
            'payment_instrument_id' => $instrument,
            'contribution_id' => $contribution['id'],
            'trxn_date' => date('YmdHis', strtotime($contribution['receive_date'] ?: 'now')),
            'currency' => $contribution['currency'],
            'is_payment' => TRUE,
        ]);
    }

    /**
     * Book the difference between the amounts of the line item and the sum of its bookings, per financial account.
     */
    private static function book(int $contributionId, array $line, array $contribution): void {
        $line['tax_amount'] = (float) $line['tax_amount'];
        $type = (int) $line['financial_type_id'];
        $differences = $lastAccount = [];
        $dao = CRM_Core_DAO::executeQuery("
            SELECT fi.financial_account_id, fi.amount, fi.description, COALESCE(fa.is_tax, 0) AS is_tax
            FROM civicrm_financial_item fi
            LEFT JOIN civicrm_financial_account fa ON fa.id = fi.financial_account_id
            WHERE fi.entity_table = 'civicrm_line_item' AND fi.entity_id = %1
            ORDER BY fi.id", [1 => [$line['id'], 'Integer']]);
        while ($dao->fetch()) {
            $account = (int) $dao->financial_account_id;
            $lastAccount[(int) $dao->is_tax] = $account;
            $differences[$account] ??= ['financial_account_id' => $account ?: NULL, 'amount' => 0.0, 'is_tax' => (bool) $dao->is_tax];
            $differences[$account]['amount'] -= (float) $dao->amount;
            $differences[$account]['description'] = $dao->description;
        }

        $account = fn($relationship) => (int) CRM_Contribute_PseudoConstant::getRelationalFinancialAccount($type, $relationship);
        $targets = [
            0 => [
                'amount' => $line['line_total'],
                'description' => ($line['qty'] > 1 ? (float) $line['qty'] . ' of ' : '') . $line['label'],
                'accounts' => [$account('Income Account is'), $account('Deferred Revenue Account is')],
            ],
            1 => [
                'amount' => $line['tax_amount'],
                'description' => Civi::settings()->get('tax_term'),
                'accounts' => [$account('Sales Tax Account is')],
            ],
        ];
        foreach ($targets as $isTax => $target) {
            $amount = round((float) $target['amount'], 2);
            if ($amount == 0) {
                continue;
            }
            // A financial type without account must not prevent the correction, core books without account then.
            // Keep the account used so far as long as it belongs to the financial type of the item
            $accountId = $lastAccount[$isTax] ?? 0;
            if (!$accountId || !in_array($accountId, $target['accounts'], TRUE)) {
                $accountId = ($isTax ? 0 : $account(CRM_Itemmanager_Util_LineItemEditor::getFinancialAccountRelationship($contributionId, $line['id'])))
                    ?: $target['accounts'][0] ?: $accountId;
            }
            $differences[$accountId] ??= ['financial_account_id' => $accountId ?: NULL, 'amount' => 0.0, 'is_tax' => (bool) $isTax];
            $differences[$accountId]['amount'] += $amount;
            $differences[$accountId]['description'] = $target['description'];
        }

        $differences = array_map(fn($difference) => ['amount' => round($difference['amount'], 2)] + $difference, $differences);
        $line['deferred_line_total'] = array_sum(array_column(array_filter($differences, fn($difference) => !$difference['is_tax']), 'amount'));
        CRM_Itemmanager_Util_LineItemEditor::bookFinancialItems($contributionId, [
            'transaction_date' => date('YmdHis'),
            'contact_id' => $contribution['contact_id'],
            'currency' => $contribution['currency'],
            'status_id' => CRM_Core_PseudoConstant::getKey('CRM_Financial_DAO_FinancialItem', 'status_id', 'Unpaid'),
            'entity_table' => 'civicrm_line_item',
            'entity_id' => $line['id'],
        ], $differences, $line);
    }

    /**
     * The amount of the payment plan is the amount of its last instalment: changing a single earlier instalment
     * does not change it. A recurring contribution with a SEPA mandate stays as it is, its amount is collected.
     */
    private static function updatePlan(array $contribution, array $line): void {
        $recurId = (int) $contribution['contribution_recur_id'];
        if (!$recurId || $contribution['total_amount'] <= 0) {
            return;
        }
        $last = (int) CRM_Core_DAO::singleValueQuery('
            SELECT id FROM civicrm_contribution
            WHERE contribution_recur_id = %1 AND COALESCE(is_template, 0) = 0 AND contribution_status_id NOT IN (%2)
            ORDER BY receive_date DESC, id DESC LIMIT 1', [
                1 => [$recurId, 'Integer'],
                2 => [implode(',', CRM_Itemmanager_Util::getCancelledContributionStatusIds()), 'CommaSeparatedIntegers'],
            ]);
        $amount = CRM_Core_DAO::singleValueQuery('SELECT amount FROM civicrm_contribution_recur WHERE id = %1', [1 => [$recurId, 'Integer']]);
        if ($last !== (int) $contribution['id'] || self::hasMandate($recurId)) {
            return;
        }
        self::updatePlanItem($recurId, $line);
        if (round((float) $amount, 2) == $contribution['total_amount']) {
            return;
        }
        // two decimals: core fails with more (H40)
        \Civi\Api4\ContributionRecur::update(FALSE)
            ->addWhere('id', '=', $recurId)
            ->addValue('amount', $contribution['total_amount'])
            ->execute();
    }

    /**
     * Membership Extras keeps its own items of a plan, which belong to no contribution. It shows them, adds them up
     * to the amount of the plan and finds the items of the instalments by their price: they have to be the same (H8).
     */
    private static function updatePlanItem(int $recurId, array $line): void {
        if (!CRM_Core_DAO::checkTableExists('membershipextras_subscription_line')) {
            return;
        }
        // Cancelled and added again: the instalment has the item twice, the active one counts
        if ((float) $line['qty'] == 0 && CRM_Core_DAO::singleValueQuery('
            SELECT COUNT(*) FROM civicrm_line_item
            WHERE contribution_id = %1 AND price_field_value_id = %2 AND entity_table = %3 AND entity_id = %4 AND qty <> 0', [
                1 => [(int) $line['contribution_id'], 'Integer'],
                2 => [(int) $line['price_field_value_id'], 'Integer'],
                3 => [$line['entity_table'], 'String'],
                4 => [(int) $line['entity_id'], 'Integer'],
            ])) {
            return;
        }
        $items = CRM_Core_DAO::executeQuery("
            SELECT li.id FROM membershipextras_subscription_line sl
            INNER JOIN civicrm_line_item li ON li.id = sl.line_item_id
            WHERE sl.contribution_recur_id = %1 AND sl.is_removed = 0 AND li.contribution_id IS NULL
              AND li.price_field_value_id = %2 AND li.entity_table = %3
              AND (li.entity_table <> 'civicrm_membership' OR li.entity_id = %4)", [
                1 => [$recurId, 'Integer'],
                2 => [(int) $line['price_field_value_id'], 'Integer'],
                3 => [$line['entity_table'], 'String'],
                4 => [(int) $line['entity_id'], 'Integer'],
            ])->fetchAll();
        foreach ($items as $item) {
            CRM_Price_BAO_LineItem::writeRecord($item + array_intersect_key($line,
                array_flip(['qty', 'unit_price', 'line_total', 'tax_amount', 'financial_type_id'])));
        }
    }

    private static function hasMandate(int $recurId): bool {
        return CRM_Core_DAO::checkTableExists('civicrm_sdd_mandate') && CRM_Core_DAO::singleValueQuery(
            "SELECT COUNT(*) FROM civicrm_sdd_mandate WHERE entity_table = 'civicrm_contribution_recur' AND entity_id = %1",
            [1 => [$recurId, 'Integer']]);
    }

}
