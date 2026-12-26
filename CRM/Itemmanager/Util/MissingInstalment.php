<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Creates instalments which are missing in a payment plan (gaps found by
 * CRM_Itemmanager_Util::findMissingInstalments), for maintenance and future scan.
 *
 * The new instalment belongs to the same plan and copies another instalment of it: line items with
 * their price and quantity (also if they differ from the price set), memberships, payment method and
 * custom fields. It is always pending; payments and SEPA links are not copied.
 */
class CRM_Itemmanager_Util_MissingInstalment {

    /**
     * The missing instalments of a contact with the line items they would get.
     *
     * @param int $preferredId contribution to copy for all gaps after it (starting point of the future scan), 0 = none
     * @return array gaps, each with 'contact_id' and 'lines' (empty if the plan has nothing to copy)
     */
    public static function find(int $contactId, string $dateFrom, int $preferredId = 0): array {
        $gaps = CRM_Itemmanager_Util::findMissingInstalments($contactId, $dateFrom);
        foreach ($gaps as &$gap) {
            $templateId = self::findTemplate($gap['recur_id'], $gap['expected_date'], $preferredId);
            $gap['contact_id'] = $contactId;
            $gap['lines'] = array_map(fn($line) => [
                'label' => $line['label'],
                'qty' => (float) $line['qty'],
                'unit_price' => (float) $line['unit_price'],
                'line_total' => (float) $line['line_total'],
                'tax_amount' => (float) $line['tax_amount'],
            ], $templateId ? self::activeLines($templateId) : []);
        }
        return $gaps;
    }

    /**
     * Create the instalments selected on the page. Only contact, plan and date are taken from the request.
     *
     * @param array $rows list of ['contact_id', 'recur_id', 'expected_date']
     * @param int|null $contactId contact of the page, NULL = the contact named in the row
     * @return array [number of created instalments, error messages]
     */
    public static function createSelected(array $rows, ?int $contactId = NULL, int $preferredId = 0): array {
        $created = 0;
        $errors = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $date = is_string($row['expected_date'] ?? NULL) ? $row['expected_date'] : '';
            try {
                if (self::create($contactId ?? (int) ($row['contact_id'] ?? 0), (int) ($row['recur_id'] ?? 0), $date, $preferredId)) {
                    $created++;
                }
            } catch (\Exception $e) {
                $errors[] = E::ts('Error creating the instalment of %1: %2', [1 => htmlspecialchars($date), 2 => $e->getMessage()]);
            }
        }
        return [$created, $errors];
    }

    /**
     * Create one missing instalment.
     *
     * @return int|null id of the contribution, NULL if the plan of the contact has no such gap (any more)
     */
    public static function create(int $contactId, int $recurId, string $date, int $preferredId = 0): ?int {
        if ($contactId <= 0 || $recurId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return NULL;
        }
        $transaction = new CRM_Core_Transaction(TRUE);
        try {
            // a second request for the same plan waits here and then finds the gap closed
            CRM_Core_DAO::executeQuery('SELECT id FROM civicrm_contribution_recur WHERE id = %1 FOR UPDATE', [1 => [$recurId, 'Integer']]);
            $isGap = FALSE;
            foreach (CRM_Itemmanager_Util::findMissingInstalments($contactId, $date) as $gap) {
                $isGap = $isGap || ($gap['recur_id'] === $recurId && $gap['expected_date'] === $date);
            }
            $id = NULL;
            if ($isGap) {
                $templateId = self::findTemplate($recurId, $date, $preferredId);
                if (!$templateId) {
                    throw new CRM_Core_Exception(E::ts('The plan has no other instalment which could be copied.'));
                }
                $id = self::copy($templateId, $date);
            }
        } catch (\Throwable $e) {
            // every error: an open transaction would otherwise be committed with half of the instalment
            $transaction->rollback();
            $transaction->commit();
            throw $e instanceof \Exception ? $e : new CRM_Core_Exception($e->getMessage());
        }
        $transaction->commit();
        return $id;
    }

    /**
     * The instalment to copy: the preferred one if it belongs to the plan and is not later than the gap,
     * otherwise the nearest one (the earlier one of two). Cancelled instalments are never copied.
     */
    private static function findTemplate(int $recurId, string $date, int $preferredId): int {
        return (int) CRM_Core_DAO::singleValueQuery("
            SELECT c.id
            FROM civicrm_contribution c
            INNER JOIN civicrm_option_value status ON status.value = c.contribution_status_id
            INNER JOIN civicrm_option_group og ON og.id = status.option_group_id AND og.name = 'contribution_status'
            WHERE c.contribution_recur_id = %1 AND c.is_template = 0
              AND status.name NOT IN ('Cancelled', 'Failed', 'Refunded', 'Chargeback')
              AND EXISTS (SELECT 1 FROM civicrm_line_item li WHERE li.contribution_id = c.id AND li.qty > 0)
              AND EXISTS (SELECT 1 FROM civicrm_membership_payment mp WHERE mp.contribution_id = c.id)
            ORDER BY (c.id = %3 AND c.receive_date <= %2) DESC, ABS(DATEDIFF(c.receive_date, %2)), c.receive_date, c.id
            LIMIT 1
        ", [1 => [$recurId, 'Integer'], 2 => [$date, 'String'], 3 => [$preferredId, 'Integer']]);
    }

    private static function activeLines(int $contributionId): array {
        return array_values((array) \Civi\Api4\LineItem::get(FALSE)
            ->addWhere('contribution_id', '=', $contributionId)
            ->addWhere('qty', '>', 0)
            ->addOrderBy('id')
            ->execute());
    }

    private static function copy(int $templateId, string $date): int {
        $template = \Civi\Api4\Contribution::get(FALSE)->addWhere('id', '=', $templateId)->execute()->single();
        $lines = self::activeLines($templateId);
        $tax = CRM_Itemmanager_Util::roundMoney(array_sum(array_column($lines, 'tax_amount')));
        $total = CRM_Itemmanager_Util::roundMoney(array_sum(array_column($lines, 'line_total')) + $tax);

        $params = [
            'contact_id' => $template['contact_id'],
            'contribution_recur_id' => $template['contribution_recur_id'],
            'financial_type_id' => $template['financial_type_id'],
            'payment_instrument_id' => $template['payment_instrument_id'],
            'campaign_id' => $template['campaign_id'] ?? NULL, // only with CiviCampaign enabled
            'currency' => $template['currency'],
            'source' => $template['source'],
            'is_test' => $template['is_test'],
            'contribution_status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending'),
            'is_pay_later' => TRUE,
            'receive_date' => $date,
            'fee_amount' => 0,
            'net_amount' => $total,
            'total_amount' => $total,
            'skipLineItem' => 1,
            'skipCleanMoney' => TRUE,
        ];
        if ($tax > 0) {
            $params['tax_amount'] = $tax;
        }
        // memberships of the instalment with their status
        $statuses = [];
        $memberships = CRM_Core_DAO::executeQuery(
            'SELECT DISTINCT m.id, m.status_id FROM civicrm_membership_payment mp
             INNER JOIN civicrm_membership m ON m.id = mp.membership_id WHERE mp.contribution_id = %1',
            [1 => [$templateId, 'Integer']]
        );
        while ($memberships->fetch()) {
            $statuses[(int) $memberships->id] = (int) $memberships->status_id;
        }

        $contribution = CRM_Contribute_BAO_Contribution::create($params);

        foreach ($lines as $line) {
            $ownEntity = $line['entity_table'] === 'civicrm_contribution';
            unset($line['id']);
            $line['contribution_id'] = $contribution->id;
            if ($ownEntity) {
                $line['entity_id'] = $contribution->id;
            }
            $newLine = CRM_Price_BAO_LineItem::create($line);
            CRM_Financial_BAO_FinancialItem::add($newLine, $contribution);
            if ($tax > 0 && (float) $newLine->tax_amount > 0) {
                CRM_Financial_BAO_FinancialItem::add($newLine, $contribution, TRUE);
            }
        }

        foreach (array_keys($statuses) as $membershipId) {
            // creating the line item may have linked the membership already
            if (!CRM_Core_DAO::singleValueQuery(
                'SELECT id FROM civicrm_membership_payment WHERE membership_id = %1 AND contribution_id = %2',
                [1 => [$membershipId, 'Integer'], 2 => [$contribution->id, 'Integer']]
            )) {
                CRM_Member_BAO_MembershipPayment::create([
                    'membership_id' => $membershipId,
                    'contribution_id' => $contribution->id,
                ]);
            }
        }

        foreach (\Civi\Api4\ContributionSoft::get(FALSE)->addWhere('contribution_id', '=', $templateId)->execute() as $soft) {
            \Civi\Api4\ContributionSoft::create(FALSE)->setValues([
                'contribution_id' => $contribution->id,
                'contact_id' => $soft['contact_id'],
                'soft_credit_type_id' => $soft['soft_credit_type_id'],
                'amount' => $soft['amount'],
                'currency' => $soft['currency'],
            ])->execute();
        }

        // same rule as for renewed plans: custom fields excluded in the settings are not copied
        CRM_MembershipExtras_Service_CustomFieldsCopier::copy($templateId, $contribution->id, 'Contribution');

        // Membership Extras calculates the status from the dates whenever an instalment is linked; that
        // would e.g. reactivate a cancelled membership. A repair must not change it.
        foreach ($statuses as $membershipId => $statusId) {
            CRM_Core_DAO::executeQuery('UPDATE civicrm_membership SET status_id = %1 WHERE id = %2 AND status_id <> %1',
                [1 => [$statusId, 'Integer'], 2 => [$membershipId, 'Integer']]);
        }
        return (int) $contribution->id;
    }
}
