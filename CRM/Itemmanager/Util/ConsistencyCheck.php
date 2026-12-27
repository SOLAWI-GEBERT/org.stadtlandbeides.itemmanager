<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Read-only consistency checks over memberships, contributions, SEPA (CiviSEPA)
 * and the link to Membership Extras.
 *
 * Every check is one counting query plus one listing query. Nothing is changed here;
 * repairs stay with the existing tools (maintenance, SEPA assignment, tab of the contact).
 */
class CRM_Itemmanager_Util_ConsistencyCheck {

  /** Days after the due date before an open contribution is reported. */
  const DAYS_OVERDUE = 60;

  /** Days after the collection date before a SEPA group is reported. */
  const DAYS_GROUP = 30;

  /** Maximum number of rows shown for one check. */
  const DETAIL_LIMIT = 200;

  const LEVEL_CHECK = 'check';
  const LEVEL_NOTE = 'note';

  /**
   * @return array<string,string> group key => label
   */
  public static function groups(): array {
    return [
      'membership' => E::ts('Memberships'),
      'contribution' => E::ts('Contributions'),
      'sepa' => E::ts('SEPA'),
      'extras' => E::ts('Link to Membership Extras'),
    ];
  }

  protected static function tableExists(string $table): bool {
    return CRM_Core_DAO::checkTableExists($table);
  }

  protected static function contributionStatus(string $name): int {
    return (int) CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $name);
  }

  /**
   * Comma separated ids of the contribution statuses that count as "open".
   */
  protected static function openStatuses(): string {
    $ids = array_filter([
      self::contributionStatus('Pending'),
      self::contributionStatus('In Progress'),
      self::contributionStatus('Partially paid'),
    ]);
    return implode(',', $ids ?: [0]);
  }

  /**
   * Comma separated ids of the statuses whose bookings are reversed or never counted.
   * CiviCRM keeps the amount of the line items there, so bookings and items differ on purpose.
   */
  protected static function reversedStatuses(): string {
    $ids = array_filter(array_map([self::class, 'contributionStatus'],
      ['Cancelled', 'Failed', 'Refunded', 'Chargeback', 'Template']));
    return implode(',', $ids ?: [0]);
  }

  /**
   * All checks that apply to this installation.
   *
   * Keys of one check: key, group, level, title, description, tool (label, url) or NULL,
   * from (SQL after "FROM", shared by count and list), count (expression), select (list columns),
   * group_by / order_by (optional, list only), columns (alias => label).
   *
   * @return array<string,array>
   */
  public static function checks(): array {
    $pending = self::contributionStatus('Pending');
    $inProgress = self::contributionStatus('In Progress');
    $cancelled = self::contributionStatus('Cancelled');
    $reversed = self::reversedStatuses();
    $open = self::openStatuses();
    $pendingRefund = self::contributionStatus('Pending refund');
    $overdue = (int) self::DAYS_OVERDUE;
    $groupDays = (int) self::DAYS_GROUP;
    $hasSepa = self::tableExists('civicrm_sdd_mandate') && self::tableExists('civicrm_sdd_txgroup');
    $hasExtras = self::tableExists('membershipextras_subscription_line');

    $maintenance = [
      'label' => E::ts('Item Maintenance'),
      'url' => CRM_Utils_System::url('civicrm/items/maintenance', 'reset=1'),
    ];
    $sepaAssignment = [
      'label' => E::ts('SEPA Payment Assignment (all members)'),
      'url' => CRM_Utils_System::url('civicrm/items/sepalinkall', 'reset=1'),
    ];
    $sepaDashboard = $hasSepa ? [
      'label' => E::ts('CiviSEPA Dashboard'),
      'url' => CRM_Utils_System::url('civicrm/sepa', 'reset=1'),
    ] : NULL;

    $col = [
      'contact_id' => E::ts('Contact'),
      'membership_id' => E::ts('Membership'),
      'contribution_id' => E::ts('Contribution'),
      'recur_id' => E::ts('Recurring contribution'),
      'payment_id' => E::ts('Assignment'),
      'status' => E::ts('Status'),
      'start_date' => E::ts('Start'),
      'end_date' => E::ts('End'),
      'due' => E::ts('Due'),
      'amount' => E::ts('Amount'),
      'items' => E::ts('Sum of items'),
      'booked' => E::ts('Sum of bookings'),
      'type' => E::ts('Type'),
      'number' => E::ts('Number'),
      'total' => E::ts('Total'),
      'group_id' => E::ts('SEPA group'),
      'collection' => E::ts('Collection date'),
      'mandate' => E::ts('Mandate'),
      'recur_amount' => E::ts('Amount of the recurring contribution'),
      'name' => E::ts('Name'),
      'value' => E::ts('Value'),
      'line_id' => E::ts('Subscription line'),
      'line_item_id' => E::ts('Line item'),
    ];

    $checks = [];

    // ---------------------------------------------------------------- memberships
    $checks[] = [
      'key' => 'payment_without_contribution',
      'group' => 'membership',
      'level' => self::LEVEL_CHECK,
      'title' => E::ts('Payment assignment without contribution'),
      'description' => E::ts('A membership is linked to a contribution that no longer exists.'),
      'tool' => $maintenance,
      'from' => 'civicrm_membership_payment mp
        LEFT JOIN civicrm_contribution c ON c.id = mp.contribution_id
        LEFT JOIN civicrm_membership m ON m.id = mp.membership_id
        WHERE c.id IS NULL',
      'select' => 'm.contact_id AS contact_id, mp.membership_id AS membership_id, mp.id AS payment_id, mp.contribution_id AS contribution_id',
      'order_by' => 'mp.membership_id, mp.id',
    ];
    $checks[] = [
      'key' => 'payment_without_membership',
      'group' => 'membership',
      'level' => self::LEVEL_CHECK,
      'title' => E::ts('Payment assignment without membership'),
      'description' => E::ts('A contribution is linked to a membership that no longer exists.'),
      'tool' => NULL,
      'from' => 'civicrm_membership_payment mp
        LEFT JOIN civicrm_membership m ON m.id = mp.membership_id
        LEFT JOIN civicrm_contribution c ON c.id = mp.contribution_id
        WHERE m.id IS NULL',
      'select' => 'c.contact_id AS contact_id, mp.membership_id AS membership_id, mp.id AS payment_id, mp.contribution_id AS contribution_id',
      'order_by' => 'mp.membership_id, mp.id',
    ];
    $checks[] = [
      'key' => 'member_after_end',
      'group' => 'membership',
      'level' => self::LEVEL_CHECK,
      'title' => E::ts('Status New or Current after the end date'),
      'description' => E::ts('The membership has ended but still carries a status for running memberships. Usually the status was fixed by hand (override) or no status rule matches any more.'),
      'tool' => NULL,
      'from' => "civicrm_membership m
        JOIN civicrm_membership_status s ON s.id = m.status_id
        WHERE s.name IN ('New', 'Current') AND m.end_date < CURDATE() AND m.is_test = 0",
      'select' => 'm.contact_id AS contact_id, m.id AS membership_id, s.label AS status, m.start_date AS start_date, m.end_date AS end_date',
      'order_by' => 'm.end_date, m.id',
    ];
    $checks[] = [
      'key' => 'pending_after_start',
      'group' => 'membership',
      'level' => self::LEVEL_NOTE,
      'title' => E::ts('Status Pending after the start date'),
      'description' => E::ts('The membership has started more than %1 days ago and is still Pending. The daily status job never changes Pending memberships; only a completed payment or a manual change does.', [1 => $groupDays]),
      'tool' => $sepaAssignment,
      'from' => "civicrm_membership m
        JOIN civicrm_membership_status s ON s.id = m.status_id
        WHERE s.name = 'Pending' AND m.start_date < DATE_SUB(CURDATE(), INTERVAL $groupDays DAY) AND m.is_test = 0",
      'select' => 'm.contact_id AS contact_id, m.id AS membership_id, s.label AS status, m.start_date AS start_date, m.end_date AS end_date',
      'order_by' => 'm.start_date, m.id',
    ];
    $checks[] = [
      'key' => 'member_without_contribution',
      'group' => 'membership',
      'level' => self::LEVEL_NOTE,
      'title' => E::ts('Running membership without any linked contribution'),
      'description' => E::ts('The membership counts as current and has not ended, but no contribution is linked to it.'),
      'tool' => $sepaAssignment,
      'from' => 'civicrm_membership m
        JOIN civicrm_membership_status s ON s.id = m.status_id
        LEFT JOIN civicrm_membership_payment mp ON mp.membership_id = m.id
        WHERE s.is_current_member = 1 AND (m.end_date IS NULL OR m.end_date >= CURDATE())
          AND m.is_test = 0 AND mp.id IS NULL',
      'select' => 'm.contact_id AS contact_id, m.id AS membership_id, s.label AS status, m.start_date AS start_date, m.end_date AS end_date',
      'order_by' => 'm.start_date, m.id',
    ];
    $checks[] = [
      'key' => 'member_status_override',
      'group' => 'membership',
      'level' => self::LEVEL_NOTE,
      'title' => E::ts('Running membership with a fixed status'),
      'description' => E::ts('The status counts as current and is fixed (override). CiviCRM will not change it when the membership ends.'),
      'tool' => NULL,
      'from' => 'civicrm_membership m
        JOIN civicrm_membership_status s ON s.id = m.status_id
        WHERE s.is_current_member = 1 AND m.is_override = 1 AND m.is_test = 0',
      'select' => 'm.contact_id AS contact_id, m.id AS membership_id, s.label AS status, m.start_date AS start_date, m.end_date AS end_date',
      'order_by' => 'm.end_date, m.id',
    ];
    $checks[] = [
      'key' => 'member_duplicate',
      'group' => 'membership',
      'level' => self::LEVEL_CHECK,
      'title' => E::ts('Two running memberships of the same type with overlapping periods'),
      'description' => E::ts('One contact holds the same membership type twice for the same time, for example after a renewal was run twice.'),
      'tool' => NULL,
      'from' => 'civicrm_membership m
        JOIN civicrm_membership_status s ON s.id = m.status_id AND s.is_current_member = 1
        JOIN civicrm_membership m2 ON m2.contact_id = m.contact_id AND m2.membership_type_id = m.membership_type_id
          AND m2.id > m.id AND m2.is_test = 0
          AND m2.start_date <= IFNULL(m.end_date, m2.start_date) AND m.start_date <= IFNULL(m2.end_date, m.start_date)
        JOIN civicrm_membership_status s2 ON s2.id = m2.status_id AND s2.is_current_member = 1
        WHERE m.is_test = 0',
      'select' => 'm.contact_id AS contact_id, m.id AS membership_id, m2.id AS number, m.start_date AS start_date, m.end_date AS end_date',
      'columns' => ['number' => E::ts('Second membership')],
      'order_by' => 'm.contact_id, m.id',
    ];

    // ---------------------------------------------------------------- contributions
    $checks[] = [
      'key' => 'contribution_in_progress_old',
      'group' => 'contribution',
      'level' => self::LEVEL_CHECK,
      'title' => E::ts('Contribution In Progress long after the due date'),
      'description' => E::ts('The contribution was due more than %1 days ago and is still In Progress, so it was never marked as received.', [1 => $overdue]),
      'tool' => $sepaDashboard,
      'from' => "civicrm_contribution c
        WHERE c.contribution_status_id = $inProgress AND c.is_test = 0
          AND c.receive_date < DATE_SUB(CURDATE(), INTERVAL $overdue DAY)",
      'select' => 'c.contact_id AS contact_id, c.id AS contribution_id, DATE(c.receive_date) AS due, c.total_amount AS amount, c.contribution_recur_id AS recur_id',
      'order_by' => 'c.receive_date, c.id',
    ];
    $checks[] = [
      'key' => 'contribution_pending_old',
      'group' => 'contribution',
      'level' => self::LEVEL_NOTE,
      'title' => E::ts('Contribution Pending long after the due date'),
      'description' => E::ts('The contribution was due more than %1 days ago and is still Pending: not paid, not assigned or not cancelled.', [1 => $overdue]),
      'tool' => $sepaAssignment,
      'from' => "civicrm_contribution c
        WHERE c.contribution_status_id = $pending AND c.is_test = 0
          AND c.receive_date < DATE_SUB(CURDATE(), INTERVAL $overdue DAY)",
      'select' => 'c.contact_id AS contact_id, c.id AS contribution_id, DATE(c.receive_date) AS due, c.total_amount AS amount, c.contribution_recur_id AS recur_id',
      'order_by' => 'c.receive_date, c.id',
    ];
    $checks[] = [
      'key' => 'contribution_without_items',
      'group' => 'contribution',
      'level' => self::LEVEL_CHECK,
      'title' => E::ts('Contribution without line items'),
      'description' => E::ts('The contribution has no line items. The item overview, updating items and renewals work on line items and skip it.'),
      'tool' => NULL,
      'from' => 'civicrm_contribution c
        LEFT JOIN civicrm_line_item li ON li.contribution_id = c.id
        WHERE li.id IS NULL AND c.is_test = 0',
      'select' => 'c.contact_id AS contact_id, c.id AS contribution_id, DATE(c.receive_date) AS due, c.total_amount AS amount, c.contribution_recur_id AS recur_id',
      'order_by' => 'c.receive_date, c.id',
    ];
    $checks[] = [
      'key' => 'contribution_amount_mismatch',
      'group' => 'contribution',
      'level' => self::LEVEL_CHECK,
      'title' => E::ts('Amount of the contribution differs from the sum of its line items'),
      'description' => E::ts('Total amount and the sum of the line items (including tax) differ by more than one cent.'),
      'tool' => $maintenance,
      'from' => "(SELECT c.id, c.contact_id, c.receive_date, c.total_amount,
            SUM(li.line_total + IFNULL(li.tax_amount, 0)) AS items
          FROM civicrm_contribution c
          JOIN civicrm_line_item li ON li.contribution_id = c.id
          WHERE c.is_test = 0 AND c.contribution_status_id <> $cancelled
          GROUP BY c.id
          HAVING ABS(c.total_amount - items) > 0.01) x",
      'select' => 'x.contact_id AS contact_id, x.id AS contribution_id, DATE(x.receive_date) AS due, x.total_amount AS amount, x.items AS items',
      'order_by' => 'x.receive_date, x.id',
    ];
    $checks[] = [
      'key' => 'line_item_booking_mismatch',
      'group' => 'contribution',
      'level' => self::LEVEL_NOTE,
      'title' => E::ts('Bookings of a line item do not add up to its amount'),
      'description' => E::ts('The financial items of a line item and its amount (including tax) differ by more than one cent. This only concerns the accounting of CiviCRM; the amount of the contribution is not affected.'),
      'tool' => NULL,
      'from' => "(SELECT li.id, c.contact_id, c.id AS contribution_id, c.receive_date, li.label,
            li.line_total + IFNULL(li.tax_amount, 0) AS amount,
            IFNULL(SUM(fi.amount), 0) AS booked, COUNT(fi.id) AS bookings
          FROM civicrm_line_item li
          JOIN civicrm_contribution c ON c.id = li.contribution_id
          LEFT JOIN civicrm_financial_item fi ON fi.entity_id = li.id AND fi.entity_table = 'civicrm_line_item'
          WHERE c.is_test = 0 AND c.contribution_status_id NOT IN ($reversed)
          GROUP BY li.id
          HAVING ABS(amount - booked) > 0.01) x",
      'select' => 'x.contact_id AS contact_id, x.contribution_id AS contribution_id, x.id AS line_item_id, x.label AS name,
        DATE(x.receive_date) AS due, x.amount AS amount, x.booked AS booked, x.bookings AS number',
      'columns' => ['number' => E::ts('Bookings')],
      'order_by' => 'x.receive_date, x.id',
    ];

    $mandateJoin = $hasSepa
      ? "LEFT JOIN civicrm_sdd_mandate sm ON sm.entity_table = 'civicrm_contribution_recur' AND sm.entity_id = r.id"
      : '';
    $noMandate = $hasSepa ? 'AND sm.id IS NULL' : '';

    $checks[] = [
      'key' => 'recur_open_without_open_contribution',
      'group' => 'contribution',
      'level' => self::LEVEL_NOTE,
      'title' => E::ts('Open recurring contribution without an open contribution'),
      'description' => E::ts('The recurring contribution (payment plan) is Pending or In Progress, but none of its contributions is open any more or it has none at all. SEPA mandates are not listed here.'),
      'tool' => NULL,
      'from' => "civicrm_contribution_recur r
        $mandateJoin
        WHERE r.contribution_status_id IN ($pending, $inProgress) AND r.is_test = 0 $noMandate
          AND NOT EXISTS (SELECT 1 FROM civicrm_contribution c
            WHERE c.contribution_recur_id = r.id AND c.contribution_status_id IN ($open, $pendingRefund))",
      'select' => 'r.contact_id AS contact_id, r.id AS recur_id, DATE(r.start_date) AS start_date, r.amount AS amount,
        (SELECT COUNT(*) FROM civicrm_contribution c WHERE c.contribution_recur_id = r.id) AS number',
      'columns' => ['number' => E::ts('Contributions')],
      'order_by' => 'r.start_date, r.id',
    ];

    // ---------------------------------------------------------------- SEPA
    if ($hasSepa) {
      $batchStatus = "(SELECT v.value FROM civicrm_option_value v
        JOIN civicrm_option_group og ON og.id = v.option_group_id AND og.name = 'batch_status'
        WHERE v.name = '%s' ORDER BY v.value + 0 LIMIT 1)";
      $bsOpen = sprintf($batchStatus, 'Open');
      $bsClosed = sprintf($batchStatus, 'Closed');
      $bsKnown = "(SELECT v.value FROM civicrm_option_value v
        JOIN civicrm_option_group og ON og.id = v.option_group_id AND og.name = 'batch_status'
        WHERE v.name IN ('Open', 'Closed', 'Received'))";

      $checks[] = [
        'key' => 'sepa_closed_not_received',
        'group' => 'sepa',
        'level' => self::LEVEL_CHECK,
        'title' => E::ts('SEPA group closed, contributions never marked as received'),
        'description' => E::ts('The group was closed and collected more than %1 days ago, but its contributions are still In Progress. "Mark as received" is missing for this group.', [1 => $groupDays]),
        'tool' => $sepaDashboard,
        'count' => 'COUNT(DISTINCT g.id)',
        'from' => "civicrm_sdd_txgroup g
          JOIN civicrm_sdd_contribution_txgroup ct ON ct.txgroup_id = g.id
          JOIN civicrm_contribution c ON c.id = ct.contribution_id AND c.contribution_status_id = $inProgress
          WHERE g.status_id = $bsClosed AND g.collection_date < DATE_SUB(CURDATE(), INTERVAL $groupDays DAY)",
        'select' => 'g.id AS group_id, g.type AS type, DATE(g.collection_date) AS collection, COUNT(*) AS number, SUM(c.total_amount) AS total',
        'columns' => ['number' => E::ts('Contributions In Progress')],
        'group_by' => 'g.id',
        'order_by' => 'g.collection_date, g.id',
      ];
      $checks[] = [
        'key' => 'sepa_group_open_old',
        'group' => 'sepa',
        'level' => self::LEVEL_CHECK,
        'title' => E::ts('SEPA group still open after its collection date'),
        'description' => E::ts('The collection date passed more than %1 days ago and the group was never closed, so its contributions were not sent to the bank.', [1 => $groupDays]),
        'tool' => $sepaDashboard,
        'from' => "civicrm_sdd_txgroup g
          WHERE g.status_id = $bsOpen AND g.collection_date < DATE_SUB(CURDATE(), INTERVAL $groupDays DAY)",
        'select' => 'g.id AS group_id, g.type AS type, DATE(g.collection_date) AS collection,
          (SELECT COUNT(*) FROM civicrm_sdd_contribution_txgroup ct WHERE ct.txgroup_id = g.id) AS number,
          (SELECT SUM(c.total_amount) FROM civicrm_sdd_contribution_txgroup ct
            JOIN civicrm_contribution c ON c.id = ct.contribution_id WHERE ct.txgroup_id = g.id) AS total',
        'columns' => ['number' => E::ts('Contributions')],
        'order_by' => 'g.collection_date, g.id',
      ];
      $checks[] = [
        'key' => 'sepa_group_foreign_status',
        'group' => 'sepa',
        'level' => self::LEVEL_CHECK,
        'title' => E::ts('SEPA group with a status CiviSEPA does not use'),
        'description' => E::ts('CiviSEPA knows Open, Closed and Received. A group with another status shows up neither as open nor as closed on the dashboard.'),
        'tool' => $sepaDashboard,
        'from' => "civicrm_sdd_txgroup g
          WHERE g.status_id IS NULL OR g.status_id NOT IN $bsKnown",
        'select' => 'g.id AS group_id, g.type AS type, DATE(g.collection_date) AS collection, g.status_id AS status,
          (SELECT COUNT(*) FROM civicrm_sdd_contribution_txgroup ct WHERE ct.txgroup_id = g.id) AS number',
        'columns' => ['number' => E::ts('Contributions')],
        'order_by' => 'g.collection_date, g.id',
      ];
      $checks[] = [
        'key' => 'sepa_status_duplicate',
        'group' => 'sepa',
        'level' => self::LEVEL_CHECK,
        'title' => E::ts('Group status exists twice'),
        'description' => E::ts('The option list of group statuses contains the same name more than once. CiviSEPA looks the status up by name and finds only one of them.'),
        'tool' => NULL,
        'count' => 'COUNT(DISTINCT v.name)',
        'from' => "civicrm_option_value v
          JOIN civicrm_option_group og ON og.id = v.option_group_id AND og.name = 'batch_status'
          JOIN civicrm_option_value v2 ON v2.option_group_id = v.option_group_id AND v2.name = v.name AND v2.id <> v.id",
        'select' => 'v.name AS name, v.value AS value',
        'group_by' => 'v.id',
        'order_by' => 'v.name, v.value + 0',
      ];
      $checks[] = [
        'key' => 'sepa_recur_open_mandate_ended',
        'group' => 'sepa',
        'level' => self::LEVEL_NOTE,
        'title' => E::ts('Recurring contribution still open although the mandate has ended'),
        'description' => E::ts('The mandate is complete or invalid, but its recurring contribution is still Pending or In Progress.'),
        'tool' => NULL,
        'from' => "civicrm_sdd_mandate sm
          JOIN civicrm_contribution_recur r ON sm.entity_table = 'civicrm_contribution_recur' AND r.id = sm.entity_id
          WHERE sm.status IN ('COMPLETE', 'INVALID') AND r.contribution_status_id IN ($pending, $inProgress)",
        'select' => 'sm.contact_id AS contact_id, sm.reference AS mandate, sm.status AS status, r.id AS recur_id, DATE(r.end_date) AS end_date',
        'order_by' => 'r.end_date, r.id',
      ];
      $checks[] = [
        'key' => 'sepa_amount_mismatch',
        'group' => 'sepa',
        'level' => self::LEVEL_CHECK,
        'title' => E::ts('Open SEPA contribution with another amount than its mandate'),
        'description' => E::ts('A pending contribution of a recurring mandate differs from the amount of the recurring contribution. It would be collected with the old amount.'),
        'tool' => $sepaDashboard,
        'from' => "civicrm_sdd_mandate sm
          JOIN civicrm_contribution_recur r ON sm.entity_table = 'civicrm_contribution_recur' AND r.id = sm.entity_id
          JOIN civicrm_contribution c ON c.contribution_recur_id = r.id AND c.contribution_status_id = $pending
          WHERE sm.type = 'RCUR' AND ABS(c.total_amount - r.amount) > 0.005",
        'select' => 'sm.contact_id AS contact_id, sm.reference AS mandate, sm.status AS status, c.id AS contribution_id,
          DATE(c.receive_date) AS due, c.total_amount AS amount, r.amount AS recur_amount',
        'order_by' => 'c.receive_date, c.id',
      ];
      $checks[] = [
        'key' => 'sepa_ooff_never_collected',
        'group' => 'sepa',
        'level' => self::LEVEL_NOTE,
        'title' => E::ts('One-off mandate never collected'),
        'description' => E::ts('The one-off mandate is still waiting (status OOFF) although its contribution was due more than %1 days ago.', [1 => $groupDays]),
        'tool' => $sepaDashboard,
        'from' => "civicrm_sdd_mandate sm
          JOIN civicrm_contribution c ON sm.entity_table = 'civicrm_contribution' AND c.id = sm.entity_id
          WHERE sm.type = 'OOFF' AND sm.status = 'OOFF'
            AND c.receive_date < DATE_SUB(CURDATE(), INTERVAL $groupDays DAY)",
        'select' => 'sm.contact_id AS contact_id, sm.reference AS mandate, sm.status AS status, c.id AS contribution_id,
          DATE(c.receive_date) AS due, c.total_amount AS amount',
        'order_by' => 'c.receive_date, c.id',
      ];
    }

    // ---------------------------------------------------------------- Membership Extras
    if ($hasExtras) {
      $checks[] = [
        'key' => 'extras_plan_without_lines',
        'group' => 'extras',
        'level' => self::LEVEL_NOTE,
        'title' => E::ts('Open payment plan without subscription lines'),
        'description' => E::ts('The payment plan is open and has contributions for memberships, but Membership Extras holds no subscription lines for it. Its own pages (future instalments, edit, cancel) have nothing to work with. SEPA mandates are not listed here.'),
        'tool' => NULL,
        'from' => "civicrm_contribution_recur r
          $mandateJoin
          WHERE r.contribution_status_id IN ($pending, $inProgress) AND r.is_test = 0 $noMandate
            AND NOT EXISTS (SELECT 1 FROM membershipextras_subscription_line sl WHERE sl.contribution_recur_id = r.id)
            AND EXISTS (SELECT 1 FROM civicrm_contribution c
              JOIN civicrm_membership_payment mp ON mp.contribution_id = c.id
              WHERE c.contribution_recur_id = r.id)",
        'select' => 'r.contact_id AS contact_id, r.id AS recur_id, DATE(r.start_date) AS start_date, r.amount AS amount,
          IFNULL(r.payment_processor_id, 0) AS number',
        'columns' => ['number' => E::ts('Payment processor')],
        'order_by' => 'r.start_date, r.id',
      ];
      $checks[] = [
        'key' => 'extras_plan_without_processor',
        'group' => 'extras',
        'level' => self::LEVEL_NOTE,
        'title' => E::ts('Open payment plan without payment processor'),
        'description' => E::ts('The payment plan has open membership instalments but neither a payment processor nor a SEPA mandate. Membership Extras recognises its plans by the offline payment processor.'),
        'tool' => NULL,
        'from' => "civicrm_contribution_recur r
          $mandateJoin
          WHERE r.contribution_status_id IN ($pending, $inProgress) AND r.is_test = 0 $noMandate
            AND r.payment_processor_id IS NULL
            AND EXISTS (SELECT 1 FROM civicrm_contribution c
              JOIN civicrm_membership_payment mp ON mp.contribution_id = c.id
              WHERE c.contribution_recur_id = r.id AND c.contribution_status_id IN ($open))",
        'select' => 'r.contact_id AS contact_id, r.id AS recur_id, DATE(r.start_date) AS start_date, r.amount AS amount,
          (SELECT COUNT(*) FROM civicrm_contribution c WHERE c.contribution_recur_id = r.id
            AND c.contribution_status_id IN (' . $open . ')) AS number',
        'columns' => ['number' => E::ts('Open contributions')],
        'order_by' => 'r.start_date, r.id',
      ];
      $checks[] = [
        'key' => 'extras_line_orphan',
        'group' => 'extras',
        'level' => self::LEVEL_CHECK,
        'title' => E::ts('Subscription line without payment plan or line item'),
        'description' => E::ts('A subscription line of Membership Extras points to a recurring contribution or a line item that no longer exists.'),
        'tool' => NULL,
        'from' => 'membershipextras_subscription_line sl
          LEFT JOIN civicrm_contribution_recur r ON r.id = sl.contribution_recur_id
          LEFT JOIN civicrm_line_item li ON li.id = sl.line_item_id
          WHERE r.id IS NULL OR li.id IS NULL',
        'select' => 'r.contact_id AS contact_id, sl.id AS line_id, sl.contribution_recur_id AS recur_id, sl.line_item_id AS line_item_id',
        'order_by' => 'sl.id',
      ];
      $checks[] = [
        'key' => 'extras_column_default',
        'group' => 'extras',
        'level' => self::LEVEL_CHECK,
        'title' => E::ts('Subscription lines: wrong default for "removed"'),
        'description' => E::ts('New subscription lines would be created as removed, because the column default is not 0. Run the pending upgrades of Membership Extras.'),
        'tool' => NULL,
        'from' => "information_schema.COLUMNS k
          WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'membershipextras_subscription_line'
            AND k.COLUMN_NAME = 'is_removed' AND IFNULL(k.COLUMN_DEFAULT, '') NOT IN ('0', \"'0'\")",
        'select' => 'k.COLUMN_NAME AS name, k.COLUMN_DEFAULT AS value',
        'order_by' => 'k.COLUMN_NAME',
      ];
    }

    $result = [];
    foreach ($checks as $check) {
      $check['columns'] = ($check['columns'] ?? []) + $col;
      $result[$check['key']] = $check;
    }
    return $result;
  }

  /**
   * Run all counting queries.
   *
   * @return array<string,array> the checks, each with 'number' (int|null), 'seconds' and 'error'
   */
  public static function run(): array {
    $checks = self::checks();
    foreach ($checks as $key => $check) {
      $started = microtime(TRUE);
      $checks[$key]['error'] = NULL;
      try {
        $count = $check['count'] ?? 'COUNT(*)';
        $checks[$key]['number'] = (int) CRM_Core_DAO::singleValueQuery("SELECT $count FROM {$check['from']}");
      }
      catch (Exception $e) {
        $checks[$key]['number'] = NULL;
        $checks[$key]['error'] = $e->getMessage();
      }
      $checks[$key]['seconds'] = round(microtime(TRUE) - $started, 2);
      unset($checks[$key]['from'], $checks[$key]['select'], $checks[$key]['count'],
        $checks[$key]['group_by'], $checks[$key]['order_by']);
    }
    return $checks;
  }

  /**
   * First rows of one check.
   *
   * @return array{check: array, columns: array<string,string>, rows: array<int,array>, limit: int}|null
   */
  public static function details(string $key): ?array {
    $checks = self::checks();
    if (!isset($checks[$key])) {
      return NULL;
    }
    $check = $checks[$key];
    $limit = (int) self::DETAIL_LIMIT;
    $sql = "SELECT {$check['select']} FROM {$check['from']}";
    if (!empty($check['group_by'])) {
      $sql .= " GROUP BY {$check['group_by']}";
    }
    if (!empty($check['order_by'])) {
      $sql .= " ORDER BY {$check['order_by']}";
    }
    $sql .= " LIMIT $limit";

    $rows = [];
    $dao = CRM_Core_DAO::executeQuery($sql);
    while ($dao->fetch()) {
      $rows[] = $dao->toArray();
    }
    $columns = [];
    foreach (array_keys($rows[0] ?? []) as $alias) {
      $columns[$alias] = $check['columns'][$alias] ?? $alias;
    }

    // names of the contacts in one extra query, so the checks themselves stay simple
    $contactIds = array_filter(array_unique(array_map('intval', array_column($rows, 'contact_id'))));
    $names = [];
    if ($contactIds) {
      $dao = CRM_Core_DAO::executeQuery(
        'SELECT id, display_name FROM civicrm_contact WHERE id IN (' . implode(',', $contactIds) . ')'
      );
      while ($dao->fetch()) {
        $names[(int) $dao->id] = $dao->display_name;
      }
    }
    foreach ($rows as &$row) {
      if (array_key_exists('contact_id', $row)) {
        $id = (int) $row['contact_id'];
        $row['contact_name'] = $names[$id] ?? '';
        $row['contact_url'] = $id ? CRM_Utils_System::url('civicrm/contact/view', "reset=1&cid=$id") : '';
      }
    }
    unset($row);

    unset($check['from'], $check['select'], $check['count'], $check['group_by'], $check['order_by']);
    return ['check' => $check, 'columns' => $columns, 'rows' => $rows, 'limit' => $limit];
  }

}
