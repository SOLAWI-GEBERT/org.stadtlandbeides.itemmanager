<?php

use CRM_Itemmanager_Util_ConsistencyCheck as Check;

/**
 * Consistency checks: every check must report exactly the defect it describes
 * and must stay silent for the sound neighbour case.
 *
 * Each test builds one defect with plain SQL (the checks are plain SQL too),
 * and compares the number before and after.
 *
 * @group headless
 */
class ConsistencyCheckTest extends CRM_Itemmanager_Test_SeededTestCase {

  /** @var int */
  protected $contactId;

  public function setUp(): void {
    parent::setUp();
    $this->contactId = (int) \Civi\Api4\Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Pruef')
      ->addValue('last_name', 'Fall')
      ->execute()->first()['id'];
  }

  // ------------------------------------------------------------------ helpers

  protected function number(string $key): int {
    $result = Check::run();
    $this->assertArrayHasKey($key, $result, "check $key exists");
    $this->assertNull($result[$key]['error'], "check $key runs without SQL error");
    return (int) $result[$key]['number'];
  }

  protected function insert(string $table, array $values): int {
    $columns = implode(', ', array_map(function ($c) {
      return "`$c`";
    }, array_keys($values)));
    $params = [];
    $marks = [];
    $i = 1;
    foreach ($values as $value) {
      if ($value === NULL) {
        $marks[] = 'NULL';
        continue;
      }
      $marks[] = "%$i";
      $params[$i] = [(string) $value, 'String'];
      $i++;
    }
    CRM_Core_DAO::executeQuery("INSERT INTO $table ($columns) VALUES (" . implode(', ', $marks) . ')', $params);
    return (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
  }

  protected function withoutForeignKeys(callable $fn) {
    CRM_Core_DAO::executeQuery('SET FOREIGN_KEY_CHECKS=0');
    try {
      return $fn();
    }
    finally {
      CRM_Core_DAO::executeQuery('SET FOREIGN_KEY_CHECKS=1');
    }
  }

  protected function date(string $modify): string {
    return date('Y-m-d', strtotime($modify));
  }

  protected function membershipStatus(string $name): int {
    return (int) CRM_Core_DAO::singleValueQuery(
      'SELECT id FROM civicrm_membership_status WHERE name = %1', [1 => [$name, 'String']]);
  }

  protected function contributionStatus(string $name): int {
    return (int) CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $name);
  }

  protected function membership(string $status, string $start, ?string $end, array $extra = []): int {
    return $this->insert('civicrm_membership', $extra + [
      'contact_id' => $this->contactId,
      'membership_type_id' => $this->seedIds['membership_type'][0],
      'status_id' => $this->membershipStatus($status),
      'join_date' => $this->date($start),
      'start_date' => $this->date($start),
      'end_date' => $end === NULL ? NULL : $this->date($end),
      'is_test' => 0,
      'is_override' => 0,
    ]);
  }

  protected function contribution(string $status, string $due, float $amount = 100.0, ?int $recurId = NULL, array $extra = []): int {
    return $this->insert('civicrm_contribution', $extra + [
      'contact_id' => $this->contactId,
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'total_amount' => $amount,
      'receive_date' => $this->date($due),
      'contribution_status_id' => $this->contributionStatus($status),
      'contribution_recur_id' => $recurId,
      'is_test' => 0,
      'currency' => 'EUR',
    ]);
  }

  protected function lineItem(int $contributionId, float $total, float $tax = 0.0): int {
    return $this->insert('civicrm_line_item', [
      'entity_table' => 'civicrm_contribution',
      'entity_id' => $contributionId,
      'contribution_id' => $contributionId,
      'label' => 'Posten',
      'qty' => 1,
      'unit_price' => $total,
      'line_total' => $total,
      'tax_amount' => $tax,
      'financial_type_id' => $this->seedIds['financial_type'][0],
    ]);
  }

  protected function booking(int $lineItemId, float $amount, string $table = 'civicrm_line_item'): int {
    return $this->insert('civicrm_financial_item', [
      'entity_table' => $table,
      'entity_id' => $lineItemId,
      'contact_id' => $this->contactId,
      'transaction_date' => date('YmdHis'),
      'amount' => $amount,
      'currency' => 'EUR',
    ]);
  }

  /** A sound contribution: line items add up to the amount and are booked. */
  protected function soundContribution(string $status, string $due, float $amount = 100.0, ?int $recurId = NULL): int {
    $id = $this->contribution($status, $due, $amount, $recurId);
    $this->booking($this->lineItem($id, $amount), $amount);
    return $id;
  }

  protected function recur(string $status, float $amount = 100.0, array $extra = []): int {
    return $this->insert('civicrm_contribution_recur', $extra + [
      'contact_id' => $this->contactId,
      'amount' => $amount,
      'currency' => 'EUR',
      'frequency_unit' => 'month',
      'frequency_interval' => 1,
      'start_date' => $this->date('-3 months'),
      'contribution_status_id' => $this->contributionStatus($status),
      'is_test' => 0,
    ]);
  }

  protected function payment(int $membershipId, int $contributionId): int {
    return $this->insert('civicrm_membership_payment', [
      'membership_id' => $membershipId,
      'contribution_id' => $contributionId,
    ]);
  }

  protected function mandate(string $type, string $status, string $entityTable, int $entityId): int {
    static $n = 0;
    $n++;
    return $this->insert('civicrm_sdd_mandate', [
      'reference' => 'UT-' . $n . '-' . $entityId,
      'type' => $type,
      'status' => $status,
      'entity_table' => $entityTable,
      'entity_id' => $entityId,
      'contact_id' => $this->contactId,
      'date' => $this->date('-1 year'),
      'iban' => 'DE02120300000000202051',
      'bic' => 'BYLADEM1001',
    ]);
  }

  protected function batchStatus(string $name): int {
    return (int) CRM_Core_DAO::singleValueQuery(
      "SELECT v.value FROM civicrm_option_value v
        JOIN civicrm_option_group og ON og.id = v.option_group_id AND og.name = 'batch_status'
        WHERE v.name = %1 ORDER BY v.value + 0 LIMIT 1", [1 => [$name, 'String']]);
  }

  protected function txGroup(int $statusId, string $collection, string $type = 'RCUR'): int {
    static $n = 0;
    $n++;
    return $this->insert('civicrm_sdd_txgroup', [
      'reference' => 'UT-TXG-' . $n . '-' . $statusId,
      'type' => $type,
      'collection_date' => $this->date($collection),
      'created_date' => $this->date($collection),
      'status_id' => $statusId,
    ]);
  }

  protected function inGroup(int $groupId, int $contributionId): int {
    return $this->insert('civicrm_sdd_contribution_txgroup', [
      'txgroup_id' => $groupId,
      'contribution_id' => $contributionId,
    ]);
  }

  protected function assertDetailHas(string $key, string $column, $value): array {
    $details = Check::details($key);
    $this->assertIsArray($details);
    $found = NULL;
    foreach ($details['rows'] as $row) {
      if ((string) ($row[$column] ?? '') === (string) $value) {
        $found = $row;
      }
    }
    $this->assertNotNull($found, "details of $key list $column = $value");
    return $found;
  }

  // ------------------------------------------------------------------ frame

  public function testEveryCheckIsCompleteAndRunsWithoutError(): void {
    $checks = Check::checks();
    $groups = Check::groups();
    $this->assertGreaterThanOrEqual(23, count($checks), 'SEPA and Membership Extras are installed, so all checks apply');
    foreach ($checks as $key => $check) {
      $this->assertSame($key, $check['key']);
      $this->assertArrayHasKey($check['group'], $groups, "$key belongs to a known group");
      $this->assertContains($check['level'], [Check::LEVEL_CHECK, Check::LEVEL_NOTE]);
      $this->assertNotEmpty($check['title']);
      $this->assertNotEmpty($check['description']);
      $this->assertNotEmpty($check['from']);
      $this->assertNotEmpty($check['select']);
    }
    foreach (Check::run() as $key => $result) {
      $this->assertNull($result['error'], "counting query of $key");
      $this->assertIsInt($result['number']);
      $this->assertArrayNotHasKey('from', $result, 'SQL is not handed to the page');
      $details = Check::details($key);
      $this->assertIsArray($details['rows'], "listing query of $key");
      $this->assertSame(Check::DETAIL_LIMIT, $details['limit']);
    }
  }

  public function testSoundDataIsNotReported(): void {
    $before = array_column(Check::run(), 'number', 'key');

    // running membership with a paid and an open contribution of a payment plan
    $recur = $this->recur('In Progress', 100.0, ['payment_processor_id' => $this->offlineProcessor()]);
    $membership = $this->membership('Current', '-2 months', '+10 months');
    $paid = $this->soundContribution('Completed', '-2 months', 100.0, $recur);
    $open = $this->soundContribution('Pending', '+1 month', 100.0, $recur);
    $this->payment($membership, $paid);
    $this->payment($membership, $open);
    $line = (int) CRM_Core_DAO::singleValueQuery(
      'SELECT id FROM civicrm_line_item WHERE contribution_id = %1', [1 => [$paid, 'Integer']]);
    $this->insert('membershipextras_subscription_line', [
      'contribution_recur_id' => $recur,
      'line_item_id' => $line,
      'auto_renew' => 1,
      'is_removed' => 0,
    ]);

    $after = array_column(Check::run(), 'number', 'key');
    $this->assertSame($before, $after, 'a sound payment plan raises no check');
  }

  public function testUnknownKeyHasNoDetails(): void {
    $this->assertNull(Check::details('gibt_es_nicht'));
  }

  public function testDetailsCarryContactNameAndLink(): void {
    $id = $this->membership('Current', '-2 years', '-1 year');
    $row = $this->assertDetailHas('member_after_end', 'membership_id', $id);
    $this->assertSame((string) $this->contactId, (string) $row['contact_id']);
    $this->assertStringContainsString('Fall', $row['contact_name']);
    $this->assertStringContainsString('cid=' . $this->contactId, $row['contact_url']);
    $details = Check::details('member_after_end');
    $this->assertSame('Membership', (string) $details['columns']['membership_id']);
    $this->assertArrayNotHasKey('from', $details['check']);
  }

  public function testTestRecordsAreIgnored(): void {
    $before = Check::run();
    $this->membership('Current', '-2 years', '-1 year', ['is_test' => 1]);
    $this->membership('Pending', '-1 year', '+1 month', ['is_test' => 1]);
    $this->contribution('In Progress', '-1 year', 100.0, NULL, ['is_test' => 1]);
    $this->recur('In Progress', 100.0, ['is_test' => 1]);
    $after = Check::run();
    foreach (['member_after_end', 'pending_after_start', 'member_without_contribution',
      'contribution_in_progress_old', 'contribution_without_items', 'recur_open_without_open_contribution'] as $key) {
      $this->assertSame($before[$key]['number'], $after[$key]['number'], "$key ignores test records");
    }
  }

  // ------------------------------------------------------------------ memberships

  public function testPaymentWithoutContribution(): void {
    $before = $this->number('payment_without_contribution');
    $membership = $this->membership('Current', '-1 month', '+11 months');
    $payment = $this->withoutForeignKeys(function () use ($membership) {
      return $this->payment($membership, 99999901);
    });
    $this->assertSame($before + 1, $this->number('payment_without_contribution'));
    $row = $this->assertDetailHas('payment_without_contribution', 'payment_id', $payment);
    $this->assertSame((string) $membership, (string) $row['membership_id']);
  }

  public function testPaymentWithoutMembership(): void {
    $before = $this->number('payment_without_membership');
    $contribution = $this->soundContribution('Completed', '-1 month');
    $payment = $this->withoutForeignKeys(function () use ($contribution) {
      return $this->payment(99999902, $contribution);
    });
    $this->assertSame($before + 1, $this->number('payment_without_membership'));
    $this->assertDetailHas('payment_without_membership', 'payment_id', $payment);
  }

  public function testMemberAfterEnd(): void {
    $before = $this->number('member_after_end');
    $ended = $this->membership('Current', '-2 years', '-1 day');
    $this->membership('New', '-1 month', '+1 day');
    $this->membership('Expired', '-2 years', '-1 year');
    $this->assertSame($before + 1, $this->number('member_after_end'));
    $this->assertDetailHas('member_after_end', 'membership_id', $ended);
  }

  public function testPendingAfterStart(): void {
    $before = $this->number('pending_after_start');
    $late = $this->membership('Pending', '-' . (Check::DAYS_GROUP + 1) . ' days', '+10 months');
    $this->membership('Pending', '-' . (Check::DAYS_GROUP - 1) . ' days', '+10 months');
    $this->assertSame($before + 1, $this->number('pending_after_start'));
    $this->assertDetailHas('pending_after_start', 'membership_id', $late);
  }

  public function testMemberWithoutContribution(): void {
    $before = $this->number('member_without_contribution');
    $without = $this->membership('Current', '-1 month', '+11 months');
    $with = $this->membership('Current', '-1 month', NULL, ['membership_type_id' => $this->secondMembershipType()]);
    $this->payment($with, $this->soundContribution('Completed', '-1 month'));
    // ended or not counting as member: not reported
    $this->membership('Current', '-2 years', '-1 year');
    $this->membership('Pending', '-1 day', '+1 year');
    $this->assertSame($before + 1, $this->number('member_without_contribution'));
    $this->assertDetailHas('member_without_contribution', 'membership_id', $without);
  }

  public function testMemberStatusOverride(): void {
    $before = $this->number('member_status_override');
    $fixed = $this->membership('Current', '-1 month', '+11 months', ['is_override' => 1]);
    $this->membership('Expired', '-2 years', '-1 year', ['is_override' => 1]);
    $this->assertSame($before + 1, $this->number('member_status_override'));
    $this->assertDetailHas('member_status_override', 'membership_id', $fixed);
  }

  public function testMemberDuplicate(): void {
    $before = $this->number('member_duplicate');
    $first = $this->membership('Current', '-2 months', '+10 months');
    $second = $this->membership('New', '-1 month', '+11 months');
    // following period and another type: no duplicate
    $this->membership('Current', '+11 months', '+23 months', ['membership_type_id' => $this->secondMembershipType()]);
    $this->membership('Expired', '-2 months', '+10 months');
    $this->assertSame($before + 1, $this->number('member_duplicate'));
    $row = $this->assertDetailHas('member_duplicate', 'membership_id', $first);
    $this->assertSame((string) $second, (string) $row['number']);
  }

  public function testFollowingPeriodIsNoDuplicate(): void {
    $before = $this->number('member_duplicate');
    $this->membership('Current', '-11 months', '+1 month');
    $this->membership('Current', '+1 month +1 day', '+13 months');
    $this->assertSame($before, $this->number('member_duplicate'));
  }

  // ------------------------------------------------------------------ contributions

  public function testContributionInProgressOld(): void {
    $before = $this->number('contribution_in_progress_old');
    $old = $this->soundContribution('In Progress', '-' . (Check::DAYS_OVERDUE + 1) . ' days');
    $this->soundContribution('In Progress', '-' . (Check::DAYS_OVERDUE - 1) . ' days');
    $this->soundContribution('Completed', '-1 year');
    $this->assertSame($before + 1, $this->number('contribution_in_progress_old'));
    $this->assertDetailHas('contribution_in_progress_old', 'contribution_id', $old);
  }

  public function testContributionPendingOld(): void {
    $before = $this->number('contribution_pending_old');
    $old = $this->soundContribution('Pending', '-' . (Check::DAYS_OVERDUE + 1) . ' days');
    $this->soundContribution('Pending', '+1 day');
    $this->assertSame($before + 1, $this->number('contribution_pending_old'));
    $this->assertDetailHas('contribution_pending_old', 'contribution_id', $old);
  }

  public function testContributionWithoutItems(): void {
    $before = $this->number('contribution_without_items');
    $bare = $this->contribution('Completed', '-1 month');
    $this->soundContribution('Completed', '-1 month');
    $this->assertSame($before + 1, $this->number('contribution_without_items'));
    $this->assertDetailHas('contribution_without_items', 'contribution_id', $bare);
  }

  public function testContributionAmountMismatch(): void {
    $before = $this->number('contribution_amount_mismatch');
    $wrong = $this->contribution('Completed', '-1 month', 100.0);
    $this->lineItem($wrong, 60.0);
    $this->lineItem($wrong, 30.0);
    // tax counts, one cent is tolerated, cancelled contributions are skipped
    $taxed = $this->contribution('Completed', '-1 month', 119.0);
    $this->lineItem($taxed, 100.0, 19.0);
    $cent = $this->contribution('Completed', '-1 month', 100.01);
    $this->lineItem($cent, 100.0);
    $cancelled = $this->contribution('Cancelled', '-1 month', 100.0);
    $this->lineItem($cancelled, 0.0);
    $this->assertSame($before + 1, $this->number('contribution_amount_mismatch'));
    $row = $this->assertDetailHas('contribution_amount_mismatch', 'contribution_id', $wrong);
    $this->assertEquals(90.0, (float) $row['items']);
  }

  /** Umbauplan 4.0: the bookings of a line item add up to its amount. */
  public function testLineItemBookingMismatch(): void {
    $before = $this->number('line_item_booking_mismatch');

    // corrected line item whose rows were all set to the full amount (190 instead of 95)
    $doubled = $this->lineItem($this->contribution('Pending', '-1 month', 95.0), 95.0);
    $this->booking($doubled, 95.0);
    $this->booking($doubled, 95.0);
    // tax was not booked
    $noTax = $this->lineItem($this->contribution('Completed', '-1 month', 119.0), 100.0, 19.0);
    $this->booking($noTax, 100.0);
    // no booking at all
    $bare = $this->lineItem($this->contribution('Pending', '-1 month', 20.0), 20.0);

    // sound: correction, tax, rounding to cents, reversal of a cancelled line item
    $corrected = $this->lineItem($this->contribution('Pending', '-1 month', 95.0), 95.0);
    $this->booking($corrected, 79.17);
    $this->booking($corrected, 15.83);
    $taxed = $this->lineItem($this->contribution('Completed', '-1 month', 119.0), 100.0, 19.0);
    $this->booking($taxed, 100.0);
    $this->booking($taxed, 19.0);
    $rounded = $this->lineItem($this->contribution('Pending', '-1 month', 83.33), 83.3333);
    $this->booking($rounded, 83.33);
    $removed = $this->lineItem($this->contribution('Pending', '-1 month', 0.0), 0.0);
    $this->booking($removed, 50.0);
    $this->booking($removed, -50.0);
    // bookings of reversed contributions add up to zero on purpose
    foreach (['Cancelled', 'Failed', 'Refunded', 'Chargeback'] as $status) {
      $line = $this->lineItem($this->contribution($status, '-1 month', 40.0), 40.0);
      $this->booking($line, 40.0);
      $this->booking($line, -40.0);
    }
    // same id in another table must not count
    $this->booking($corrected, 7.0, 'civicrm_financial_trxn');

    $this->assertSame($before + 3, $this->number('line_item_booking_mismatch'));
    $row = $this->assertDetailHas('line_item_booking_mismatch', 'line_item_id', $doubled);
    $this->assertEquals(95.0, (float) $row['amount']);
    $this->assertEquals(190.0, (float) $row['booked']);
    $this->assertEquals(2, (int) $row['number']);
    $this->assertDetailHas('line_item_booking_mismatch', 'line_item_id', $noTax);
    $row = $this->assertDetailHas('line_item_booking_mismatch', 'line_item_id', $bare);
    $this->assertEquals(0, (int) $row['number']);
  }

  public function testRecurOpenWithoutOpenContribution(): void {
    $before = $this->number('recur_open_without_open_contribution');
    $done = $this->recur('In Progress');
    $this->soundContribution('Completed', '-1 month', 100.0, $done);
    $empty = $this->recur('Pending');
    $running = $this->recur('In Progress');
    $this->soundContribution('Pending', '+1 month', 100.0, $running);
    $closed = $this->recur('Completed');
    $this->soundContribution('Completed', '-1 month', 100.0, $closed);
    // SEPA mandates manage their own contributions
    $sepa = $this->recur('In Progress');
    $this->mandate('RCUR', 'RCUR', 'civicrm_contribution_recur', $sepa);

    $this->assertSame($before + 2, $this->number('recur_open_without_open_contribution'));
    $row = $this->assertDetailHas('recur_open_without_open_contribution', 'recur_id', $done);
    $this->assertSame('1', (string) $row['number']);
    $row = $this->assertDetailHas('recur_open_without_open_contribution', 'recur_id', $empty);
    $this->assertSame('0', (string) $row['number']);
  }

  // ------------------------------------------------------------------ SEPA

  public function testSepaClosedNotReceived(): void {
    $before = $this->number('sepa_closed_not_received');
    $group = $this->txGroup($this->batchStatus('Closed'), '-' . (Check::DAYS_GROUP + 5) . ' days');
    $this->inGroup($group, $this->soundContribution('In Progress', '-40 days', 30.0));
    $this->inGroup($group, $this->soundContribution('In Progress', '-40 days', 20.0));
    // closed recently, or everything received: not reported
    $fresh = $this->txGroup($this->batchStatus('Closed'), '-5 days');
    $this->inGroup($fresh, $this->soundContribution('In Progress', '-5 days'));
    $received = $this->txGroup($this->batchStatus('Closed'), '-90 days');
    $this->inGroup($received, $this->soundContribution('Completed', '-90 days'));

    $this->assertSame($before + 1, $this->number('sepa_closed_not_received'), 'one group, not one per contribution');
    $row = $this->assertDetailHas('sepa_closed_not_received', 'group_id', $group);
    $this->assertSame('2', (string) $row['number']);
    $this->assertEquals(50.0, (float) $row['total']);
  }

  public function testSepaGroupOpenOld(): void {
    $before = $this->number('sepa_group_open_old');
    $group = $this->txGroup($this->batchStatus('Open'), '-' . (Check::DAYS_GROUP + 1) . ' days');
    $this->inGroup($group, $this->soundContribution('Pending', '-31 days', 25.0));
    $this->txGroup($this->batchStatus('Open'), '+5 days');
    $this->assertSame($before + 1, $this->number('sepa_group_open_old'));
    $row = $this->assertDetailHas('sepa_group_open_old', 'group_id', $group);
    $this->assertSame('1', (string) $row['number']);
    $this->assertEquals(25.0, (float) $row['total']);
  }

  public function testSepaGroupForeignStatus(): void {
    $before = $this->number('sepa_group_foreign_status');
    $group = $this->txGroup($this->batchStatus('Exported'), '-5 days');
    $this->txGroup($this->batchStatus('Received'), '-5 days');
    $this->assertSame($before + 1, $this->number('sepa_group_foreign_status'));
    $this->assertDetailHas('sepa_group_foreign_status', 'group_id', $group);
  }

  public function testSepaStatusDuplicate(): void {
    $before = $this->number('sepa_status_duplicate');
    $groupId = (int) CRM_Core_DAO::singleValueQuery("SELECT id FROM civicrm_option_group WHERE name = 'batch_status'");
    $this->insert('civicrm_option_value', [
      'option_group_id' => $groupId,
      'label' => 'Received',
      'value' => 97,
      'name' => 'Received',
      'weight' => 97,
      'is_active' => 1,
    ]);
    $this->assertSame($before + 1, $this->number('sepa_status_duplicate'), 'one name, although two rows carry it');
    $this->assertDetailHas('sepa_status_duplicate', 'value', 97);
  }

  public function testSepaRecurOpenMandateEnded(): void {
    $before = $this->number('sepa_recur_open_mandate_ended');
    $open = $this->recur('In Progress');
    $this->mandate('RCUR', 'COMPLETE', 'civicrm_contribution_recur', $open);
    $pending = $this->recur('Pending');
    $this->mandate('RCUR', 'INVALID', 'civicrm_contribution_recur', $pending);
    $closed = $this->recur('Completed');
    $this->mandate('RCUR', 'COMPLETE', 'civicrm_contribution_recur', $closed);
    $active = $this->recur('In Progress');
    $this->mandate('RCUR', 'RCUR', 'civicrm_contribution_recur', $active);
    $this->assertSame($before + 2, $this->number('sepa_recur_open_mandate_ended'));
    $row = $this->assertDetailHas('sepa_recur_open_mandate_ended', 'recur_id', $open);
    $this->assertSame('COMPLETE', $row['status']);
  }

  public function testSepaAmountMismatch(): void {
    $before = $this->number('sepa_amount_mismatch');
    $recur = $this->recur('In Progress', 50.0);
    $this->mandate('RCUR', 'RCUR', 'civicrm_contribution_recur', $recur);
    $wrong = $this->soundContribution('Pending', '+1 month', 45.0, $recur);
    $this->soundContribution('Pending', '+2 months', 50.0, $recur);
    // what is already collected keeps its amount
    $this->soundContribution('Completed', '-1 month', 45.0, $recur);
    $this->assertSame($before + 1, $this->number('sepa_amount_mismatch'));
    $row = $this->assertDetailHas('sepa_amount_mismatch', 'contribution_id', $wrong);
    $this->assertEquals(50.0, (float) $row['recur_amount']);
  }

  public function testSepaOoffNeverCollected(): void {
    $before = $this->number('sepa_ooff_never_collected');
    $old = $this->soundContribution('Pending', '-' . (Check::DAYS_GROUP + 1) . ' days');
    $this->mandate('OOFF', 'OOFF', 'civicrm_contribution', $old);
    $new = $this->soundContribution('Pending', '+3 days');
    $this->mandate('OOFF', 'OOFF', 'civicrm_contribution', $new);
    $sent = $this->soundContribution('Completed', '-1 year');
    $this->mandate('OOFF', 'SENT', 'civicrm_contribution', $sent);
    $this->assertSame($before + 1, $this->number('sepa_ooff_never_collected'));
    $this->assertDetailHas('sepa_ooff_never_collected', 'contribution_id', $old);
  }

  // ------------------------------------------------------------------ Membership Extras

  public function testExtrasPlanWithoutLines(): void {
    $before = $this->number('extras_plan_without_lines');
    $processor = $this->offlineProcessor();
    $membership = $this->membership('Current', '-1 month', '+11 months');

    $bare = $this->recur('In Progress', 100.0, ['payment_processor_id' => $processor]);
    $this->payment($membership, $this->soundContribution('Pending', '+1 month', 100.0, $bare));

    // with a subscription line: fine
    $withLine = $this->recur('In Progress', 100.0, ['payment_processor_id' => $processor]);
    $contribution = $this->soundContribution('Pending', '+1 month', 100.0, $withLine);
    $this->payment($membership, $contribution);
    $this->insert('membershipextras_subscription_line', [
      'contribution_recur_id' => $withLine,
      'line_item_id' => (int) CRM_Core_DAO::singleValueQuery(
        'SELECT id FROM civicrm_line_item WHERE contribution_id = %1', [1 => [$contribution, 'Integer']]),
    ]);
    // a donation plan without membership is none of Membership Extras' business
    $donation = $this->recur('In Progress', 100.0, ['payment_processor_id' => $processor]);
    $this->soundContribution('Pending', '+1 month', 100.0, $donation);

    $this->assertSame($before + 1, $this->number('extras_plan_without_lines'));
    $row = $this->assertDetailHas('extras_plan_without_lines', 'recur_id', $bare);
    $this->assertSame((string) $processor, (string) $row['number']);
  }

  public function testExtrasPlanWithoutProcessor(): void {
    $before = $this->number('extras_plan_without_processor');
    $membership = $this->membership('Current', '-1 month', '+11 months');

    $bare = $this->recur('In Progress');
    $this->payment($membership, $this->soundContribution('Pending', '+1 month', 100.0, $bare));
    $this->payment($membership, $this->soundContribution('Pending', '+2 months', 100.0, $bare));

    $withProcessor = $this->recur('In Progress', 100.0, ['payment_processor_id' => $this->offlineProcessor()]);
    $this->payment($membership, $this->soundContribution('Pending', '+1 month', 100.0, $withProcessor));
    $sepa = $this->recur('In Progress');
    $this->mandate('RCUR', 'RCUR', 'civicrm_contribution_recur', $sepa);
    $this->payment($membership, $this->soundContribution('Pending', '+1 month', 100.0, $sepa));

    $this->assertSame($before + 1, $this->number('extras_plan_without_processor'));
    $row = $this->assertDetailHas('extras_plan_without_processor', 'recur_id', $bare);
    $this->assertSame('2', (string) $row['number']);
  }

  public function testExtrasLineOrphan(): void {
    $before = $this->number('extras_line_orphan');
    $recur = $this->recur('In Progress');
    $line = $this->withoutForeignKeys(function () use ($recur) {
      return $this->insert('membershipextras_subscription_line', [
        'contribution_recur_id' => $recur,
        'line_item_id' => 99999903,
      ]);
    });
    $this->assertSame($before + 1, $this->number('extras_line_orphan'));
    $this->assertDetailHas('extras_line_orphan', 'line_id', $line);
  }

  public function testExtrasColumnDefaultIsSoundAfterInstall(): void {
    $this->assertSame(0, $this->number('extras_column_default'),
      'a fresh Membership Extras creates subscription lines as not removed');
  }

  // ------------------------------------------------------------------ fixtures

  protected function offlineProcessor(): int {
    $id = (int) CRM_Core_DAO::singleValueQuery(
      "SELECT id FROM civicrm_payment_processor WHERE name = 'Offline Recurring Contribution' AND is_test = 0");
    $this->assertGreaterThan(0, $id, 'Membership Extras installed its offline payment processor');
    return $id;
  }

  protected function secondMembershipType(): int {
    $type = \Civi\Api4\MembershipType::create(FALSE)
      ->addValue('name', 'Unit Test Membership B ' . uniqid())
      ->addValue('member_of_contact_id', $this->seedIds['organization'][0])
      ->addValue('financial_type_id', $this->seedIds['financial_type'][0])
      ->addValue('duration_unit', 'year')
      ->addValue('duration_interval', 1)
      ->addValue('period_type', 'rolling')
      ->addValue('minimum_fee', 50)
      ->addValue('is_active', TRUE)
      ->execute()->first();
    return (int) $type['id'];
  }

}
