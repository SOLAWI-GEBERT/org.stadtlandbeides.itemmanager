<?php

use CRM_Itemmanager_Service_LineItemChange as Change;

/**
 * Changing a line item: contribution, status, bookings and payment plan follow.
 *
 * @group headless
 */
class CRM_Itemmanager_Test_LineItemChangeTest extends CRM_Itemmanager_Test_MembershipSeededTestCase {

  private int $contributionId;
  private int $contactId;
  private int $lineId;

  public function setUp(): void {
    parent::setUp();
    $this->contributionId = (int) $this->seedIds['order'][0];
    $this->contactId = (int) $this->seedIds['member_contact'][0];
    $this->lineId = $this->lineOf($this->contributionId);
  }

  private function lineOf(int $contributionId): int {
    return (int) CRM_Core_DAO::singleValueQuery('SELECT MIN(id) FROM civicrm_line_item WHERE contribution_id = %1', [1 => [$contributionId, 'Integer']]);
  }

  private function set(string $table, int $id, string $values): void {
    CRM_Core_DAO::executeQuery("UPDATE $table SET $values WHERE id = %1", [1 => [$id, 'Integer']]);
  }

  private function row(string $columns, string $table, int $id): array {
    return CRM_Core_DAO::executeQuery("SELECT $columns FROM $table WHERE id = %1", [1 => [$id, 'Integer']])->fetchAll()[0];
  }

  private function statusId(string $name): int {
    return (int) CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $name);
  }

  private function setStatus(string $name): void {
    $this->set('civicrm_contribution', $this->contributionId, 'contribution_status_id = ' . $this->statusId($name));
  }

  private function state(): array {
    $row = $this->row('total_amount, contribution_status_id', 'civicrm_contribution', $this->contributionId);
    return [(float) $row['total_amount'], CRM_Core_PseudoConstant::getName('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $row['contribution_status_id'])];
  }

  private function pay(float $amount): void {
    civicrm_api3('Payment', 'create', ['contribution_id' => $this->contributionId, 'total_amount' => $amount]);
  }

  private function paid(): float {
    return (float) CRM_Core_BAO_FinancialTrxn::getTotalPayments($this->contributionId, TRUE);
  }

  /** @return float[] amounts of the bookings in the order they were made */
  private function bookings(?int $lineId = NULL): array {
    return array_map('floatval', array_column(CRM_Core_DAO::executeQuery(
      "SELECT amount FROM civicrm_financial_item WHERE entity_table = 'civicrm_line_item' AND entity_id = %1 ORDER BY id",
      [1 => [$lineId ?? $this->lineId, 'Integer']])->fetchAll(), 'amount'));
  }

  // ── amounts and bookings ─────────────────────────────────────────────

  public function testDifferenceIsBookedAndNothingOverwritten(): void {
    $this->assertSame([100.0], $this->bookings());
    $this->assertTrue(Change::apply($this->lineId, ['unit_price' => 120.0]));
    $this->assertSame([100.0, 20.0], $this->bookings());
    $this->assertTrue(Change::apply($this->lineId, ['qty' => 0.5]));
    $this->assertSame([100.0, 20.0, -60.0], $this->bookings());
    $this->assertEquals(['qty' => 0.5, 'unit_price' => 120, 'line_total' => 60], $this->row('qty, unit_price, line_total', 'civicrm_line_item', $this->lineId));
    $this->assertSame([60.0, 'Pending'], $this->state());
    $this->assertSame(0.0, $this->paid(), 'a correction is no payment');

    $this->assertFalse(Change::apply($this->lineId, ['qty' => 0.5, 'unit_price' => 120.0]), 'nothing to change');
    $this->assertCount(3, $this->bookings());
  }

  public function testLabelAlone(): void {
    $this->set('civicrm_contribution', $this->contributionId, 'total_amount = 90');
    $this->assertTrue(Change::apply($this->lineId, ['label' => 'Other']));
    $this->assertSame('Other', $this->row('label', 'civicrm_line_item', $this->lineId)['label']);
    $this->assertSame([90.0, 'Pending'], $this->state(), 'a new label does not touch amounts');
    $this->assertSame([100.0], $this->bookings());
    $this->assertFalse(Change::apply($this->lineId, ['label' => 'Other']));
  }

  /** H23: rows doubled by earlier versions are corrected with the next change, missing ones are added. */
  public function testEarlierBookingErrorsAreCorrected(): void {
    CRM_Core_DAO::executeQuery("INSERT INTO civicrm_financial_item (created_date, transaction_date, contact_id, description, amount, currency, financial_account_id, status_id, entity_table, entity_id)
      SELECT NOW(), NOW(), contact_id, description, amount, currency, financial_account_id, status_id, entity_table, entity_id
      FROM civicrm_financial_item WHERE entity_table = 'civicrm_line_item' AND entity_id = %1", [1 => [$this->lineId, 'Integer']]);
    $this->assertSame(200.0, array_sum($this->bookings()));
    Change::apply($this->lineId, ['unit_price' => 95.0]);
    $this->assertSame([100.0, 100.0, -105.0], $this->bookings());

    CRM_Core_DAO::executeQuery("DELETE FROM civicrm_financial_item WHERE entity_table = 'civicrm_line_item' AND entity_id = %1", [1 => [$this->lineId, 'Integer']]);
    Change::apply($this->lineId, ['unit_price' => 80.0]);
    $this->assertSame([80.0], $this->bookings());

    // booked without account: moved to the income account, also if the type has no account for deferred revenue
    $type = $this->taxedFinancialType();
    $income = (int) CRM_Contribute_PseudoConstant::getRelationalFinancialAccount($type, 'Income Account is');
    $this->assertGreaterThan(0, $income);
    $this->assertNull(CRM_Contribute_PseudoConstant::getRelationalFinancialAccount($type, 'Deferred Revenue Account is'));
    $this->set('civicrm_line_item', $this->lineId, "financial_type_id = $type");
    Change::apply($this->lineId, ['unit_price' => 100.0]);
    $this->assertEquals(100, CRM_Core_DAO::singleValueQuery("SELECT SUM(amount) FROM civicrm_financial_item
      WHERE entity_table = 'civicrm_line_item' AND entity_id = %1 AND financial_account_id = $income", [1 => [$this->lineId, 'Integer']]));
  }

  /** H46: four decimals in the line item, two in the bookings. */
  public function testRoundingOfBookings(): void {
    foreach ([[79.1667, 79.17], [83.3333, 83.33], [41.6667, 41.67]] as [$price, $booked]) {
      Change::apply($this->lineId, ['unit_price' => $price]);
      $this->assertEqualsWithDelta($booked, array_sum($this->bookings()), 0.0001);
      $this->assertSame($booked, $this->state()[0]);
    }
  }

  public function testTaxAndFinancialType(): void {
    $type = $this->taxedFinancialType();
    Change::apply($this->lineId, ['financial_type_id' => $type, 'unit_price' => 83.3333]);
    $this->assertSame(99.17, $this->state()[0]);
    $this->assertEquals(['tax_amount' => 15.83, 'net_amount' => 99.17, 'financial_type_id' => $type],
      $this->row('tax_amount, net_amount, financial_type_id', 'civicrm_contribution', $this->contributionId));
    $this->assertEquals(15.8333, $this->row('tax_amount', 'civicrm_line_item', $this->lineId)['tax_amount']);
    Change::apply($this->lineId, ['unit_price' => 100.0]);

    $sums = CRM_Core_DAO::executeQuery("SELECT financial_account_id, SUM(amount) AS amount FROM civicrm_financial_item
      WHERE entity_table = 'civicrm_line_item' AND entity_id = %1 GROUP BY financial_account_id HAVING SUM(amount) <> 0",
      [1 => [$this->lineId, 'Integer']])->fetchMap('financial_account_id', 'amount');
    $expected = [
      CRM_Contribute_PseudoConstant::getRelationalFinancialAccount($type, 'Income Account is') => 100,
      CRM_Contribute_PseudoConstant::getRelationalFinancialAccount($type, 'Sales Tax Account is') => 19,
    ];
    ksort($sums);
    ksort($expected);
    $this->assertEquals($expected, $sums);
  }

  public function testFeeStaysInTheNetAmount(): void {
    $this->set('civicrm_contribution', $this->contributionId, 'fee_amount = 2, net_amount = 98');
    Change::apply($this->lineId, ['unit_price' => 50.0]);
    $this->assertEquals(['total_amount' => 50, 'net_amount' => 48], $this->row('total_amount, net_amount', 'civicrm_contribution', $this->contributionId));
  }

  // ── status (decision E-6) ────────────────────────────────────────────

  public function testStatusOfAPaidInstalment(): void {
    $this->pay(100);
    $this->assertSame([100.0, 'Completed'], $this->state());
    foreach ([[120.0, 'Partially paid'], [80.0, 'Pending refund'], [130.0, 'Partially paid'], [100.0, 'Completed'], [0.0, 'Pending refund']] as $expected) {
      Change::apply($this->lineId, ['unit_price' => $expected[0]]);
      $this->assertSame($expected, $this->state());
      $this->assertSame(100.0, $this->paid(), 'the payment stays');
      $this->assertEqualsWithDelta($expected[0], array_sum($this->bookings()), 0.0001);
    }
  }

  public function testPayingTheRestCompletes(): void {
    $this->pay(100);
    Change::apply($this->lineId, ['unit_price' => 120.0]);
    $this->pay(20);
    $this->assertSame([120.0, 'Completed'], $this->state());
  }

  /** 83.3333 paid with 83.33 is paid. */
  public function testStatusComparesCents(): void {
    Change::apply($this->lineId, ['unit_price' => 83.33]);
    $this->pay(83.33);
    $this->assertSame([83.33, 'Completed'], $this->state());
    Change::apply($this->lineId, ['unit_price' => 83.3333]);
    $this->assertSame([83.33, 'Completed'], $this->state(), 'the total is the same');
    Change::apply($this->lineId, ['unit_price' => 90.0]);
    Change::apply($this->lineId, ['unit_price' => 83.3333]);
    $this->assertSame([83.33, 'Completed'], $this->state(), 'changed and changed back');
  }

  public function testUnpaidInstalmentsKeepTheirStatus(): void {
    foreach (['Pending', 'In Progress'] as $n => $status) {
      $this->setStatus($status);
      Change::apply($this->lineId, ['unit_price' => 50.0 + $n]);
      $this->assertSame([50.0 + $n, $status], $this->state());
    }
  }

  /** Completed without a recorded payment: counts as paid with the old amount, also for the second change. */
  public function testCompletedWithoutPayment(): void {
    $this->setStatus('Completed');
    Change::apply($this->lineId, ['unit_price' => 120.0]);
    $this->assertSame([120.0, 'Partially paid'], $this->state());
    $this->assertSame(100.0, $this->paid());
    Change::apply($this->lineId, ['unit_price' => 100.0]);
    $this->assertSame([100.0, 'Completed'], $this->state());
    $this->assertSame(100.0, $this->paid());

    // a completed instalment of 0 that now costs something is open
    Change::apply($this->lineId, ['unit_price' => 0.0]);
    CRM_Core_DAO::executeQuery("DELETE ft FROM civicrm_financial_trxn ft JOIN civicrm_entity_financial_trxn eft ON eft.financial_trxn_id = ft.id
      WHERE eft.entity_table = 'civicrm_contribution' AND eft.entity_id = %1", [1 => [$this->contributionId, 'Integer']]);
    $this->setStatus('Completed');
    Change::apply($this->lineId, ['unit_price' => 10.0]);
    $this->assertSame([10.0, 'Pending'], $this->state());
  }

  /** The pages skip cancelled instalments; the form can still open their items: they stay cancelled, nothing is booked. */
  public function testCancelledInstalmentStaysCancelled(): void {
    foreach (['Cancelled', 'Failed', 'Refunded', 'Chargeback'] as $n => $status) {
      $this->setStatus($status);
      Change::apply($this->lineId, ['unit_price' => 50.0 + $n]);
      $this->assertSame([50.0 + $n, $status], $this->state());
      $this->assertSame([100.0], $this->bookings());
    }
  }

  // ── payment plan ─────────────────────────────────────────────────────

  private function plan(): int {
    $recurId = (int) civicrm_api3('ContributionRecur', 'create', ['contact_id' => $this->contactId, 'amount' => 100, 'currency' => 'USD', 'frequency_unit' => 'month',
      'frequency_interval' => 1, 'installments' => 2, 'is_test' => 1, 'contribution_status_id' => 'In Progress'])['id'];
    $this->set('civicrm_contribution', $this->contributionId, "contribution_recur_id = $recurId, receive_date = '2027-01-01'");
    return $recurId;
  }

  private function planAmount(int $recurId): float {
    return (float) $this->row('amount', 'civicrm_contribution_recur', $recurId)['amount'];
  }

  public function testPlanFollowsItsLastInstalment(): void {
    $recurId = $this->plan();
    $first = [$this->contributionId, $this->lineId];
    $this->seedMembership();
    $second = (int) end($this->seedIds['order']);
    $this->set('civicrm_contribution', $second, "contribution_recur_id = $recurId, receive_date = '2027-02-01'");
    $lineId = $this->lineOf($second);

    Change::apply($first[1], ['unit_price' => 70.0]);
    $this->assertSame(100.0, $this->planAmount($recurId), 'an earlier instalment does not change the plan');
    Change::apply($lineId, ['unit_price' => 83.3333]);
    $this->assertSame(83.33, $this->planAmount($recurId));
    Change::apply($lineId, ['qty' => 0]);
    $this->assertSame(83.33, $this->planAmount($recurId), 'a plan of 0 makes no sense');
    $this->set('civicrm_contribution', $second, 'contribution_status_id = ' . $this->statusId('Cancelled'));
    Change::apply($first[1], ['unit_price' => 60.0]);
    $this->assertSame(60.0, $this->planAmount($recurId), 'the last one that is not cancelled counts');
  }

  /** Copy of the line item for the plan, as Membership Extras creates it. */
  private function planItem(int $recurId, string $entity = ''): int {
    $line = array_diff_key($this->row('*', 'civicrm_line_item', $this->lineId), ['id' => 1, 'contribution_id' => 1]);
    if ($entity) {
      $line['entity_id'] = $entity;
    }
    $id = (int) CRM_Price_BAO_LineItem::writeRecord($line)->id;
    civicrm_api3('ContributionRecurLineItem', 'create', ['contribution_recur_id' => $recurId, 'line_item_id' => $id, 'auto_renew' => 0, 'is_removed' => 0]);
    return $id;
  }

  /** H8: the items Membership Extras keeps for the plan follow its last instalment like the amount. */
  public function testItemsOfThePlanFollow(): void {
    $recurId = $this->plan();
    $item = $this->planItem($recurId);
    $removed = $this->planItem($recurId);
    $this->set('membershipextras_subscription_line', (int) CRM_Core_DAO::singleValueQuery("SELECT MAX(id) FROM membershipextras_subscription_line"), 'is_removed = 1');
    $otherMembership = $this->planItem($recurId, '999999');
    $values = fn($id) => array_map('floatval', $this->row('qty, unit_price, line_total, tax_amount, financial_type_id', 'civicrm_line_item', $id));
    $before = $values($item);

    $type = $this->taxedFinancialType();
    Change::apply($this->lineId, ['qty' => 2, 'unit_price' => 80.0, 'financial_type_id' => $type]);
    $this->assertEquals(['qty' => 2, 'unit_price' => 80, 'line_total' => 160, 'tax_amount' => 30.4, 'financial_type_id' => $type], $values($item));
    $this->assertEmpty($this->row('contribution_id', 'civicrm_line_item', $item)['contribution_id']);
    $this->assertSame([$before, $before], [$values($removed), $values($otherMembership)]);

    // also when the amount of the plan is already right
    $this->set('civicrm_line_item', $item, 'unit_price = 70');
    Change::apply($this->lineId, ['unit_price' => 80.0]);
    $this->assertEquals(80, $values($item)['unit_price']);
  }

  /** An item cancelled and added again: changing the cancelled one leaves the item of the plan alone. */
  public function testItemOfThePlanFollowsTheActiveItem(): void {
    $recurId = $this->plan();
    $item = $this->planItem($recurId);
    Change::apply($this->lineId, ['qty' => 0]);
    $new = Change::add(['contribution_id' => $this->contributionId, 'qty' => 1, 'unit_price' => 90]
      + $this->row('entity_table, entity_id, price_field_id, price_field_value_id, label, financial_type_id', 'civicrm_line_item', $this->lineId));
    $this->assertEquals(['qty' => 1, 'unit_price' => 90], $this->row('qty, unit_price', 'civicrm_line_item', $item));

    Change::apply($this->lineId, ['unit_price' => 90.0]);
    $this->assertEquals(['qty' => 1, 'line_total' => 90], $this->row('qty, line_total', 'civicrm_line_item', $item));
    $this->assertSame(90.0, $this->planAmount($recurId));

    Change::apply($new, ['qty' => 2]);
    $this->assertEquals(['qty' => 2, 'line_total' => 180], $this->row('qty, line_total', 'civicrm_line_item', $item));
  }

  public function testPlanWithMandateStays(): void {
    $recurId = $this->plan();
    $item = $this->planItem($recurId);
    CRM_Core_DAO::executeQuery("INSERT INTO civicrm_sdd_mandate (reference, type, status, entity_table, entity_id, contact_id, date, iban)
      VALUES ('UT-CHANGE', 'RCUR', 'RCUR', 'civicrm_contribution_recur', %1, %2, NOW(), 'DE02120300000000202051')",
      [1 => [$recurId, 'Integer'], 2 => [$this->contactId, 'Integer']]);
    Change::apply($this->lineId, ['unit_price' => 70.0]);
    $this->assertSame(100.0, $this->planAmount($recurId), 'this amount is collected from the bank account');
    $this->assertEquals(100, $this->row('unit_price', 'civicrm_line_item', $item)['unit_price']);
    $this->assertSame([70.0, 'Pending'], $this->state());
  }

  // ── all or nothing ───────────────────────────────────────────────────

  public function testErrorChangesNothing(): void {
    $fail = function ($event) {
      if ($event->entity === 'FinancialItem' || $event->entity === 'FinancialTrxn') {
        throw new CRM_Core_Exception('booking failed');
      }
    };
    Civi::dispatcher()->addListener('hook_civicrm_pre', $fail);
    Civi::dispatcher()->addListener('hook_civicrm_post', $fail);
    try {
      Change::apply($this->lineId, ['unit_price' => 70.0]);
      $this->fail('exception expected');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('booking failed', $e->getMessage());
    }
    finally {
      Civi::dispatcher()->removeListener('hook_civicrm_pre', $fail);
      Civi::dispatcher()->removeListener('hook_civicrm_post', $fail);
    }
    $this->assertSame([100.0, 'Pending'], $this->state());
    $this->assertEquals(100, $this->row('unit_price', 'civicrm_line_item', $this->lineId)['unit_price']);
    $this->assertSame([100.0], $this->bookings());
  }

  public function testUnknownLineItem(): void {
    $this->expectException(CRM_Core_Exception::class);
    Change::apply(99999999, ['unit_price' => 1.0]);
  }

}
