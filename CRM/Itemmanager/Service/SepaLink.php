<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Links SEPA direct debit contributions to the instalments of a payment plan.
 *
 * The instalments (contributions of the contact's memberships) are the billing basis;
 * the SEPA contributions are collected independently by CiviSEPA. Linking books a
 * payment on the instalment that refers to the SEPA contribution by its trxn_id:
 *
 *   SDD@<mandate reference>#finance#<financial type>#contribution#<SEPA contribution>#rate#<instalment>
 *
 * (payments written by earlier versions have no "#rate#" part and are read as well).
 *
 * Everything is computed here, per contact and financial type: what is shown, which
 * amounts are open, and what a link or unlink does. Callers only pass ids.
 */
class CRM_Itemmanager_Service_SepaLink {

    const TRXN_PATTERN = '/^SDD@(.*)#finance#(\d+)#contribution#(\d+)(?:#rate#(\d+))?$/';

    /** SEPA contributions in these states are no payment and are not offered for linking. */
    const SDD_NOT_LINKABLE = ['Pending', 'Failed', 'Cancelled', 'Refunded', 'Chargeback'];

    /** Instalments in these states take no payment. */
    const RATE_CLOSED = ['Completed', 'Cancelled', 'Failed', 'Refunded', 'Chargeback'];

    /** @var int */
    protected $contactId;

    /** @var int */
    protected $financialTypeId;

    /** @var array|null instalments by id */
    protected $rates = NULL;

    /** @var array|null SEPA contributions by id */
    protected $sdds = NULL;

    public function __construct(int $contactId, int $financialTypeId) {
        $this->contactId = $contactId;
        $this->financialTypeId = $financialTypeId;
    }

    /**
     * Financial types that have a section in the dialog: those of the price field
     * values managed by the Itemmanager (ignored ones only if marked as novitiate).
     *
     * @return array [financial type id => name]
     */
    public static function getFinancialTypes(): array {
        $types = [];
        $dao = CRM_Core_DAO::executeQuery("
            SELECT DISTINCT ft.id, ft.name
            FROM civicrm_itemmanager_settings s
            INNER JOIN civicrm_price_field_value pfv ON pfv.id = s.price_field_value_id
            INNER JOIN civicrm_financial_type ft ON ft.id = pfv.financial_type_id
            WHERE NOT (COALESCE(s.`ignore`, 0) = 1 AND COALESCE(s.novitiate, 0) = 0)
            ORDER BY ft.name
        ");
        while ($dao->fetch()) {
            $types[(int) $dao->id] = $dao->name;
        }
        return $types;
    }

    // ------------------------------------------------------------------ overview

    /**
     * The rows of the dialog: instalments of a period on the left, the SEPA
     * contributions linked to them or collected in the same period on the right.
     *
     * @param bool $onlyOpen hide instalments that take no further payment (and what is linked to them)
     * @param bool $onlyPast hide instalments and SEPA contributions of future months
     * @param string|null $monthFrom first month shown (Y-m), by the date of the row
     * @param string|null $monthTo last month shown (Y-m)
     * @return array list of rows: key, month, rates[], sdds[], open, available, total, linked, linkable
     */
    public function getOverview(bool $onlyOpen = FALSE, bool $onlyPast = FALSE, ?string $monthFrom = NULL, ?string $monthTo = NULL): array {
        $this->load();
        $currentMonth = date('Y-m');
        $rows = [];

        foreach ($this->rates as $rate) {
            if ($onlyPast && $rate['month'] > $currentMonth) {
                continue;
            }
            $key = $rate['key'];
            if (!isset($rows[$key])) {
                $rows[$key] = ['key' => $key, 'period_type' => $rate['period_type'], 'rates' => [], 'sdds' => []];
            }
            $rows[$key]['rates'][$rate['id']] = $rate;
            // SEPA contributions this instalment is paid from
            foreach ($rate['links'] as $link) {
                $sdd = $this->sdds[$link['sdd_id']];
                $rows[$key]['sdds'][$sdd['id']] = $sdd + ['is_linked' => TRUE];
            }
        }

        // SEPA contributions that still have money to give: next to the instalments of their period
        foreach ($this->sdds as $sdd) {
            if (!$sdd['linkable'] || $sdd['remaining'] <= 0 || ($onlyPast && $sdd['month'] > $currentMonth)) {
                continue;
            }
            $placed = FALSE;
            $target = NULL;
            foreach ($rows as $key => $row) {
                if (!$row['rates']) {
                    continue;
                }
                if (isset($row['sdds'][$sdd['id']])) {
                    $placed = TRUE;
                    break;
                }
                if (self::coversDate($row, $sdd['date'])) {
                    $target = $key;
                    // periods of several months may overlap: the one that began last (the rows are in order of date)
                    if (CRM_Itemmanager_PeriodType::getMonths($row['period_type']) <= 1) {
                        break;
                    }
                }
            }
            if (!$placed && $target !== NULL) {
                $rows[$target]['sdds'][$sdd['id']] = $sdd + ['is_linked' => FALSE];
                $placed = TRUE;
            }
            if (!$placed) {
                // no instalment in this period: a row of its own, to be linked across periods
                $key = 'sdd-' . $sdd['month'];
                if (!isset($rows[$key])) {
                    $rows[$key] = ['key' => $key, 'period_type' => CRM_Itemmanager_PeriodType::MONTH, 'rates' => [], 'sdds' => []];
                }
                $rows[$key]['sdds'][$sdd['id']] = $sdd + ['is_linked' => FALSE];
            }
        }

        $result = [];
        foreach ($rows as $row) {
            $open = 0.0;
            $linked = FALSE;
            foreach ($row['rates'] as $rate) {
                $open += $rate['open'];
                $linked = $linked || !empty($rate['links']);
            }
            $available = 0.0;
            foreach ($row['sdds'] as $sdd) {
                $available += ($sdd['linkable'] ? $sdd['remaining'] : 0.0);
            }
            if ($onlyOpen && $row['rates'] && $open <= 0) {
                continue;
            }
            $row['month'] = substr(self::rowDate($row), 0, 7);
            if (($monthFrom && $row['month'] < $monthFrom) || ($monthTo && $row['month'] > $monthTo)) {
                continue;
            }
            $row['open'] = round($open, 2);
            $row['available'] = round($available, 2);
            $row['total'] = round(array_sum(array_column($row['rates'], 'amount')), 2);
            $row['linked'] = $linked;
            $row['linkable'] = $open > 0 && $available > 0;
            $result[] = $row;
        }

        usort($result, function ($a, $b) {
            return strcmp(self::rowDate($a), self::rowDate($b));
        });
        return $result;
    }

    // ------------------------------------------------------------------ actions

    /**
     * Link the instalments of one row with the SEPA contributions shown next to them.
     */
    public function linkRow(string $key): array {
        $row = $this->findRow($key);
        if (!$row) {
            return $this->result(0, 0, [E::ts('The selected row does not exist any more. Please reload.')]);
        }
        return $this->allocate(array_keys($row['rates']), array_keys($row['sdds']));
    }

    /**
     * Remove the links of the instalments of one row.
     */
    public function unlinkRow(string $key): array {
        $row = $this->findRow($key);
        if (!$row) {
            return $this->result(0, 0, [E::ts('The selected row does not exist any more. Please reload.')]);
        }
        return $this->unlink(array_keys($row['rates']));
    }

    /**
     * Link every row that has open instalments and SEPA contributions of the same period.
     *
     * @param bool $exactOnly only rows whose SEPA contributions give exactly the open amount
     * @param string|null $monthFrom first month (Y-m)
     * @param string|null $monthTo last month (Y-m)
     */
    public function linkAll(bool $exactOnly = FALSE, ?string $monthFrom = NULL, ?string $monthTo = NULL): array {
        $total = $this->result();
        foreach ($this->getOverview(FALSE, FALSE, $monthFrom, $monthTo) as $row) {
            if (!$row['linkable'] || ($exactOnly && abs($row['open'] - $row['available']) >= 0.005)) {
                continue;
            }
            $this->reset();
            $one = $this->linkRow((string) $row['key']);
            $total['linked'] += $one['linked'];
            $total['errors'] = array_merge($total['errors'], $one['errors']);
        }
        return $total;
    }

    /**
     * Remove all links of this financial type (of the instalments in the given months).
     */
    public function unlinkAll(?string $monthFrom = NULL, ?string $monthTo = NULL): array {
        $this->load();
        $rateIds = [];
        foreach ($this->rates as $rate) {
            if (($monthFrom && $rate['month'] < $monthFrom) || ($monthTo && $rate['month'] > $monthTo)) {
                continue;
            }
            $rateIds[] = $rate['id'];
        }
        return $this->unlink($rateIds);
    }

    /**
     * What there is to do for this contact, in figures (for the overview of all members).
     *
     * state: review   - SEPA money and open amount do not match, or SEPA money without an instalment
     *        linkable - only rows that match exactly
     *        open     - open instalments, but no SEPA money for them
     *        done     - everything linked or paid
     *        none     - neither instalments nor SEPA contributions in these months
     */
    public function getSummary(?string $monthFrom = NULL, ?string $monthTo = NULL): array {
        $sum = [
            'rates' => 0, 'sdds' => 0,
            'exact_rows' => 0, 'exact_amount' => 0.0,
            'differ_rows' => 0, 'differ_amount' => 0.0,
            'open_rows' => 0, 'open_amount' => 0.0,
            'free_sdds' => 0, 'free_amount' => 0.0,
            'linked_rows' => 0, 'linked_amount' => 0.0,
        ];
        foreach ($this->getOverview(FALSE, FALSE, $monthFrom, $monthTo) as $row) {
            $sum['rates'] += count($row['rates']);
            $sum['sdds'] += count($row['sdds']);
            if ($row['linked']) {
                $sum['linked_rows']++;
                foreach ($row['rates'] as $rate) {
                    $sum['linked_amount'] += $rate['paid_linked'];
                }
            }
            if ($row['linkable']) {
                $amount = min($row['open'], $row['available']);
                if (abs($row['open'] - $row['available']) < 0.005) {
                    $sum['exact_rows']++;
                    $sum['exact_amount'] += $amount;
                }
                else {
                    $sum['differ_rows']++;
                    $sum['differ_amount'] += $amount;
                }
            }
            elseif ($row['open'] > 0) {
                $sum['open_rows']++;
                $sum['open_amount'] += $row['open'];
            }
            elseif ($row['available'] > 0) {
                // SEPA money in a period without an (open) instalment
                foreach ($row['sdds'] as $sdd) {
                    if ($sdd['linkable'] && empty($sdd['is_linked']) && $sdd['remaining'] > 0) {
                        $sum['free_sdds']++;
                        $sum['free_amount'] += $sdd['remaining'];
                    }
                }
            }
        }
        foreach (['exact_amount', 'differ_amount', 'open_amount', 'free_amount', 'linked_amount'] as $key) {
            $sum[$key] = round($sum[$key], 2);
        }
        if ($sum['differ_rows'] || $sum['free_sdds']) {
            $sum['state'] = 'review';
        }
        elseif ($sum['exact_rows']) {
            $sum['state'] = 'linkable';
        }
        elseif ($sum['open_rows']) {
            $sum['state'] = 'open';
        }
        elseif ($sum['rates'] || $sum['sdds']) {
            $sum['state'] = 'done';
        }
        else {
            $sum['state'] = 'none';
        }
        return $sum;
    }

    /**
     * Link the given instalments with the given SEPA contributions, across periods:
     * one SEPA contribution to several instalments, or several to one.
     */
    public function crossLink(array $rateIds, array $sddIds): array {
        $rateIds = array_unique(array_map('intval', $rateIds));
        $sddIds = array_unique(array_map('intval', $sddIds));
        if (!$rateIds || !$sddIds) {
            return $this->result(0, 0, [E::ts('Please select on both sides a cross link relation.')]);
        }
        if (count($rateIds) > 1 && count($sddIds) > 1) {
            return $this->result(0, 0, [E::ts('Please select a 1:n or n:1 relation.')]);
        }
        return $this->allocate($rateIds, $sddIds);
    }

    /**
     * What a cross link of the given instalments and SEPA contributions would book,
     * without booking anything (for proposals that a user confirms afterwards).
     *
     * @return array ['steps' => [['rate_id', 'sdd_id', 'amount'], ...], 'errors' => string[]]
     */
    public function preview(array $rateIds, array $sddIds): array {
        $rateIds = array_values(array_unique(array_map('intval', $rateIds)));
        $sddIds = array_values(array_unique(array_map('intval', $sddIds)));
        if (!$rateIds || !$sddIds) {
            return ['steps' => [], 'errors' => [E::ts('Please select on both sides a cross link relation.')]];
        }
        if (count($rateIds) > 1 && count($sddIds) > 1) {
            return ['steps' => [], 'errors' => [E::ts('Please select a 1:n or n:1 relation.')]];
        }
        $this->load();
        $plan = $this->plan($rateIds, $sddIds);
        if (!$plan['steps'] && !$plan['errors']) {
            $plan['errors'][] = E::ts('Nothing to link: the instalments are paid or the SEPA contributions are used up.');
        }
        return $plan;
    }

    /**
     * The instalments and SEPA contributions of the contact as plain figures
     * (ids, dates, amounts, states - no names, no mandate data).
     *
     * @return array ['rates' => [...], 'sdds' => [...]]
     */
    public function getFigures(?string $monthFrom = NULL, ?string $monthTo = NULL): array {
        $this->load();
        $inRange = function (string $month) use ($monthFrom, $monthTo) {
            return !(($monthFrom && $month < $monthFrom) || ($monthTo && $month > $monthTo));
        };
        $rates = [];
        foreach ($this->rates as $rate) {
            if (!$inRange($rate['month'])) {
                continue;
            }
            $rates[] = [
                'rate_id' => $rate['id'],
                'date' => substr($rate['date'], 0, 10),
                'period' => (string) $rate['key'],
                'amount' => $rate['amount'],
                'open' => $rate['open'],
                'status' => $rate['status'],
                'linked_to' => array_map(function ($link) {
                    return ['sdd_id' => $link['sdd_id'], 'amount' => round($link['amount'], 2)];
                }, $rate['links']),
            ];
        }
        $sdds = [];
        foreach ($this->sdds as $sdd) {
            if (!$inRange($sdd['month'])) {
                continue;
            }
            $sdds[] = [
                'sdd_id' => $sdd['id'],
                'date' => substr($sdd['date'], 0, 10),
                'amount' => $sdd['total'],
                'remaining' => $sdd['linkable'] ? $sdd['remaining'] : 0.0,
                'status' => $sdd['status'],
                'linkable' => $sdd['linkable'],
            ];
        }
        return ['rates' => $rates, 'sdds' => $sdds];
    }

    // ------------------------------------------------------------------ internals

    /**
     * Distribute the remaining money of the SEPA contributions to the open amounts
     * of the instalments, oldest first. Never more than an instalment has open,
     * never more than a SEPA contribution has left. Books nothing.
     *
     * @return array ['steps' => [['rate_id', 'sdd_id', 'amount'], ...], 'errors' => string[]]
     */
    protected function plan(array $rateIds, array $sddIds): array {
        $rates = array_intersect_key($this->rates, array_flip($rateIds));
        $sdds = array_intersect_key($this->sdds, array_flip($sddIds));
        if (count($rates) !== count($rateIds) || count($sdds) !== count($sddIds)) {
            return ['steps' => [], 'errors' => [E::ts('The selection does not belong to this contact. Please reload.')]];
        }
        uasort($rates, function ($a, $b) { return strcmp($a['date'], $b['date']) ?: $a['id'] <=> $b['id']; });
        uasort($sdds, function ($a, $b) { return strcmp($a['date'], $b['date']) ?: $a['id'] <=> $b['id']; });

        $steps = [];
        foreach ($rates as $rate) {
            $open = $rate['open'];
            foreach ($sdds as $sddId => $sdd) {
                if ($open <= 0) {
                    break;
                }
                if (!$sdd['linkable'] || $sdd['remaining'] <= 0) {
                    continue;
                }
                $amount = round(min($open, $sdd['remaining']), 2);
                $steps[] = ['rate_id' => $rate['id'], 'sdd_id' => $sddId, 'amount' => $amount];
                $open = round($open - $amount, 2);
                $sdds[$sddId]['remaining'] = round($sdd['remaining'] - $amount, 2);
            }
        }
        return ['steps' => $steps, 'errors' => []];
    }

    /**
     * Book what plan() computes. If a payment fails, the rest of that instalment is skipped.
     */
    protected function allocate(array $rateIds, array $sddIds): array {
        $this->load();
        $result = $this->result();

        $plan = $this->plan($rateIds, $sddIds);
        $result['errors'] = $plan['errors'];
        $failed = [];
        foreach ($plan['steps'] as $step) {
            if (isset($failed[$step['rate_id']])) {
                continue;
            }
            try {
                $this->createPayment($this->rates[$step['rate_id']], $this->sdds[$step['sdd_id']], $step['amount']);
                $result['linked']++;
            }
            catch (Exception $e) {
                $failed[$step['rate_id']] = TRUE;
                $result['errors'][] = E::ts('Instalment %1: %2', [1 => $step['rate_id'], 2 => $e->getMessage()]);
            }
        }

        if (!$result['linked'] && !$result['errors']) {
            $result['errors'][] = E::ts('Nothing to link: the instalments are paid or the SEPA contributions are used up.');
        }
        $this->reset();
        return $result;
    }

    protected function createPayment(array $rate, array $sdd, float $amount) {
        $fee = $sdd['total'] > 0 ? round($sdd['fee'] * $amount / $sdd['total'], 2) : 0.0;
        civicrm_api3('Payment', 'create', [
            'contribution_id' => $rate['id'],
            'total_amount' => $amount,
            'fee_amount' => $fee,
            'net_amount' => round($amount - $fee, 2),
            'trxn_id' => $this->trxnId($sdd, $rate['id']),
            'trxn_date' => $sdd['date'],
            'trxn_result_code' => 2,
            'payment_instrument_id' => $sdd['payment_instrument_id'],
            'is_send_contribution_notification' => FALSE,
        ]);
        $this->keepReceiveDate($rate);
    }

    /**
     * Delete the payments of this financial type that refer to SEPA contributions
     * of this contact. Other payments of the instalment stay.
     */
    protected function unlink(array $rateIds): array {
        $this->load();
        $result = $this->result();

        foreach ($rateIds as $rateId) {
            $rate = $this->rates[(int) $rateId] ?? NULL;
            if (!$rate || !$rate['links']) {
                continue;
            }
            foreach ($rate['links'] as $link) {
                try {
                    civicrm_api3('Payment', 'delete', ['id' => $link['trxn']]);
                    $result['unlinked']++;
                }
                catch (Exception $e) {
                    $result['errors'][] = E::ts('Instalment %1: %2', [1 => $rate['id'], 2 => $e->getMessage()]);
                }
            }
            $this->reopen($rate);
        }

        $this->reset();
        return $result;
    }

    /**
     * Core only deletes the payment record. Put the instalment back to what its
     * remaining payments say, so that it is open again and can be linked anew.
     */
    protected function reopen(array $rate) {
        $paid = (float) CRM_Core_DAO::singleValueQuery("
            SELECT COALESCE(SUM(ft.total_amount), 0)
            FROM civicrm_entity_financial_trxn eft
            INNER JOIN civicrm_financial_trxn ft ON ft.id = eft.financial_trxn_id
            WHERE eft.entity_table = 'civicrm_contribution' AND eft.entity_id = %1 AND ft.is_payment = 1
        ", [1 => [$rate['id'], 'Integer']]);
        $trxnIds = CRM_Core_DAO::singleValueQuery("
            SELECT GROUP_CONCAT(ft.trxn_id ORDER BY ft.id SEPARATOR ',')
            FROM civicrm_entity_financial_trxn eft
            INNER JOIN civicrm_financial_trxn ft ON ft.id = eft.financial_trxn_id
            WHERE eft.entity_table = 'civicrm_contribution' AND eft.entity_id = %1 AND ft.is_payment = 1
              AND ft.trxn_id IS NOT NULL AND ft.trxn_id <> ''
        ", [1 => [$rate['id'], 'Integer']]);

        $params = [1 => [$rate['id'], 'Integer']];
        CRM_Core_DAO::executeQuery("UPDATE civicrm_contribution SET receive_date = %2 WHERE id = %1",
            $params + [2 => [$rate['date'], 'String']]);
        // civicrm_contribution.trxn_id is unique: leave it empty rather than fail when another contribution has it
        if ($trxnIds && CRM_Core_DAO::singleValueQuery(
            "SELECT COUNT(*) FROM civicrm_contribution WHERE trxn_id = %2 AND id <> %1",
            $params + [2 => [$trxnIds, 'String']])) {
            $trxnIds = NULL;
        }
        if ($trxnIds) {
            CRM_Core_DAO::executeQuery("UPDATE civicrm_contribution SET trxn_id = %2 WHERE id = %1",
                $params + [2 => [$trxnIds, 'String']]);
        }
        else {
            CRM_Core_DAO::executeQuery("UPDATE civicrm_contribution SET trxn_id = NULL WHERE id = %1", $params);
        }

        $status = $rate['status'];
        if (in_array($status, ['Completed', 'Partially paid', 'Pending refund'], TRUE) && round($paid, 2) < round($rate['total'], 2)) {
            $status = $paid > 0 ? 'Partially paid' : 'Pending';
        }
        elseif ($status === 'Pending refund' && round($paid, 2) == round($rate['total'], 2)) {
            $status = 'Completed';
        }
        if ($status !== $rate['status']) {
            $statusId = CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $status);
            CRM_Core_DAO::executeQuery("UPDATE civicrm_contribution SET contribution_status_id = %2 WHERE id = %1",
                $params + [2 => [$statusId, 'Integer']]);
        }
    }

    /**
     * Completing a contribution moves its receive date to the payment date.
     * The instalment date is the billing date and stays.
     */
    protected function keepReceiveDate(array $rate) {
        CRM_Core_DAO::executeQuery(
            "UPDATE civicrm_contribution SET receive_date = %2 WHERE id = %1 AND receive_date <> %2",
            [1 => [$rate['id'], 'Integer'], 2 => [$rate['date'], 'String']]
        );
    }

    protected function trxnId(array $sdd, int $rateId): string {
        return 'SDD@' . $sdd['mandate'] . '#finance#' . $this->financialTypeId
            . '#contribution#' . $sdd['id'] . '#rate#' . $rateId;
    }

    protected function findRow(string $key): ?array {
        foreach ($this->getOverview() as $row) {
            if ((string) $row['key'] === $key) {
                return $row;
            }
        }
        return NULL;
    }

    protected function result(int $linked = 0, int $unlinked = 0, array $errors = []): array {
        return ['linked' => $linked, 'unlinked' => $unlinked, 'errors' => $errors];
    }

    protected function reset() {
        $this->rates = NULL;
        $this->sdds = NULL;
    }

    protected static function rowDate(array $row): string {
        $dates = array_merge(array_column($row['rates'], 'date'), array_column($row['sdds'], 'date'));
        return $dates ? min($dates) : '';
    }

    /**
     * Period an instalment falls into, see CRM_Itemmanager_PeriodType. A quarter or year begins with the month of
     * the instalment, not with the calendar: the season runs from April to March.
     */
    protected static function periodKey(string $date, int $periodType): string {
        $months = CRM_Itemmanager_PeriodType::getMonths($periodType);
        if ($months > 1) {
            return substr($date, 0, 7) . '-P' . $months;
        }
        return (string) CRM_Itemmanager_Util::getReferenceDate(new DateTime($date), $periodType);
    }

    /** Whether a date is in the period of the instalments of a row. */
    protected static function coversDate(array $row, string $date): bool {
        $months = CRM_Itemmanager_PeriodType::getMonths($row['period_type']);
        if ($months <= 1) {
            return self::periodKey($date, $row['period_type']) === (string) $row['key'];
        }
        $index = fn(string $day) => 12 * (int) substr($day, 0, 4) + (int) substr($day, 5, 2);
        $passed = $index($date) - $index($row['key']);
        return $passed >= 0 && $passed < $months;
    }

    protected function load() {
        if ($this->rates !== NULL) {
            return;
        }
        $statusNames = CRM_Contribute_BAO_Contribution::buildOptions('contribution_status_id', 'validate');

        // --- SEPA contributions of the contact's mandates
        $this->sdds = [];
        $dao = CRM_Core_DAO::executeQuery("
            SELECT c.id, c.receive_date, c.total_amount, c.fee_amount, c.contribution_status_id,
                   c.payment_instrument_id, m.reference, m.source
            FROM civicrm_sdd_mandate m
            INNER JOIN civicrm_contribution c
              ON (m.entity_table = 'civicrm_contribution_recur' AND c.contribution_recur_id = m.entity_id)
              OR (m.entity_table = 'civicrm_contribution' AND c.id = m.entity_id)
            WHERE m.contact_id = %1 AND c.financial_type_id = %2 AND c.is_test = 0
            ORDER BY c.receive_date, c.id
        ", [1 => [$this->contactId, 'Integer'], 2 => [$this->financialTypeId, 'Integer']]);
        while ($dao->fetch()) {
            $status = $statusNames[$dao->contribution_status_id] ?? '';
            $this->sdds[(int) $dao->id] = [
                'id' => (int) $dao->id,
                'date' => $dao->receive_date,
                'month' => substr($dao->receive_date, 0, 7),
                'total' => (float) $dao->total_amount,
                'fee' => (float) $dao->fee_amount,
                'payment_instrument_id' => (int) $dao->payment_instrument_id,
                'mandate' => $dao->reference,
                'source' => $dao->source,
                'status' => $status,
                'linkable' => !in_array($status, self::SDD_NOT_LINKABLE, TRUE),
                'allocated' => 0.0,
                'remaining' => (float) $dao->total_amount,
            ];
        }

        // --- instalments: contributions of the contact's memberships with line items of this financial type
        $this->rates = [];
        $dao = CRM_Core_DAO::executeQuery("
            SELECT c.id, c.receive_date, c.total_amount, c.contribution_status_id,
                   SUM(li.line_total + COALESCE(li.tax_amount, 0)) AS amount,
                   COUNT(li.id) AS line_count,
                   MIN(ps.title) AS label,
                   MIN(per.period_type) AS period_type
            FROM civicrm_contribution c
            INNER JOIN civicrm_line_item li ON li.contribution_id = c.id AND li.financial_type_id = %2
            LEFT JOIN civicrm_price_field pf ON pf.id = li.price_field_id
            LEFT JOIN civicrm_price_set ps ON ps.id = pf.price_set_id
            LEFT JOIN civicrm_itemmanager_settings s ON s.price_field_value_id = li.price_field_value_id
            LEFT JOIN civicrm_itemmanager_periods per ON per.id = s.itemmanager_periods_id
            WHERE c.contact_id = %1 AND c.is_test = 0
              AND c.id IN (
                SELECT mp.contribution_id
                FROM civicrm_membership_payment mp
                INNER JOIN civicrm_membership ms ON ms.id = mp.membership_id
                WHERE ms.contact_id = %1
              )
            GROUP BY c.id
            ORDER BY c.receive_date, c.id
        ", [1 => [$this->contactId, 'Integer'], 2 => [$this->financialTypeId, 'Integer']]);
        while ($dao->fetch()) {
            // month is the default period, as for a price field value without Itemmanager settings
            $periodType = $dao->period_type === NULL ? CRM_Itemmanager_PeriodType::MONTH : (int) $dao->period_type;
            $this->rates[(int) $dao->id] = [
                'id' => (int) $dao->id,
                'date' => $dao->receive_date,
                'month' => substr($dao->receive_date, 0, 7),
                'key' => self::periodKey($dao->receive_date, $periodType),
                'period_type' => $periodType,
                'total' => (float) $dao->total_amount,
                'amount' => round((float) $dao->amount, 2),
                'line_count' => (int) $dao->line_count,
                'label' => $dao->label,
                'status' => $statusNames[$dao->contribution_status_id] ?? '',
                'paid' => 0.0,
                'paid_linked' => 0.0,
                'links' => [],
                'open' => 0.0,
            ];
        }

        // --- payments on the instalments
        if ($this->rates) {
            $dao = CRM_Core_DAO::executeQuery("
                SELECT eft.entity_id AS rate_id, ft.id, ft.trxn_id, ft.total_amount
                FROM civicrm_entity_financial_trxn eft
                INNER JOIN civicrm_financial_trxn ft ON ft.id = eft.financial_trxn_id
                WHERE eft.entity_table = 'civicrm_contribution' AND ft.is_payment = 1
                  AND eft.entity_id IN (" . implode(',', array_keys($this->rates)) . ")
                ORDER BY ft.id
            ");
            while ($dao->fetch()) {
                $rate = &$this->rates[(int) $dao->rate_id];
                $rate['paid'] += (float) $dao->total_amount;
                $m = [];
                if (preg_match(self::TRXN_PATTERN, (string) $dao->trxn_id, $m)
                    && (int) $m[2] === $this->financialTypeId && isset($this->sdds[(int) $m[3]])) {
                    $sddId = (int) $m[3];
                    $rate['paid_linked'] += (float) $dao->total_amount;
                    $rate['links'][] = ['trxn' => (int) $dao->id, 'sdd_id' => $sddId, 'amount' => (float) $dao->total_amount];
                    $this->sdds[$sddId]['allocated'] += (float) $dao->total_amount;
                }
                unset($rate);
            }
        }

        foreach ($this->sdds as &$sdd) {
            $sdd['allocated'] = round($sdd['allocated'], 2);
            $sdd['remaining'] = round(max(0.0, $sdd['total'] - $sdd['allocated']), 2);
        }
        unset($sdd);

        foreach ($this->rates as &$rate) {
            if (in_array($rate['status'], self::RATE_CLOSED, TRUE)) {
                $rate['open'] = 0.0;
            }
            else {
                // open for this financial type, but never more than the instalment as a whole has open
                $rate['open'] = round(max(0.0, min($rate['amount'] - $rate['paid_linked'], $rate['total'] - $rate['paid'])), 2);
            }
        }
        unset($rate);
    }
}
