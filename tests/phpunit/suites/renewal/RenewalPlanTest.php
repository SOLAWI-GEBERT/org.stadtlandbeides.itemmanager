<?php

/**
 * Renewal logic: what a renewal writes - membership dates, payment plan,
 * instalments and their line items.
 *
 * @group headless
 */
class RenewalPlanTest extends CRM_Itemmanager_Test_MembershipSeededTestCase {

  /** @var int */
  protected $membershipId;

  /** @var int */
  protected $lastContributionId;

  /** @var int */
  protected $contactId;

  /** @var int settings row of the membership fee (100 per year) */
  protected $feeItem;

  /** @var int settings row of the optional fee (10 per year) */
  protected $optionItem;

  /** @var int */
  protected $periodId;

  public function setUp(): void {
    parent::setUp();
    $this->lastContributionId = (int) $this->seedIds['order'][0];
    $this->contactId = (int) $this->seedIds['member_contact'][0];
    $this->membershipId = (int) CRM_Core_DAO::singleValueQuery(
      'SELECT id FROM civicrm_membership WHERE contact_id = %1', [1 => [$this->contactId, 'Integer']]);

    CRM_Core_DAO::executeQuery(
      'INSERT INTO civicrm_itemmanager_periods (price_set_id, period_start_on, periods, period_type, reverse) VALUES (%1, %2, 12, 2, 0)',
      [1 => [$this->seedIds['price_set'][0], 'Integer'], 2 => [date('Y-01-01'), 'String']]);
    $this->periodId = (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
    $this->feeItem = $this->item((int) $this->seedIds['price_field_value'][0]);
    $this->optionItem = $this->item((int) $this->seedIds['price_field_value'][1]);
  }

  protected function item(int $priceFieldValueId): int {
    CRM_Core_DAO::executeQuery(
      'INSERT INTO civicrm_itemmanager_settings (price_field_value_id, itemmanager_periods_id, `ignore`, extend, novitiate, enable_period_exception)
       VALUES (%1, %2, 0, 0, 0, 0)',
      [1 => [$priceFieldValueId, 'Integer'], 2 => [$this->periodId, 'Integer']]);
    return (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
  }

  /** Gives the last contribution a payment plan, as a membership with instalments has. */
  protected function attachPaymentPlan(): int {
    $recur = civicrm_api3('ContributionRecur', 'create', [
      'contact_id' => $this->contactId,
      'amount' => 100,
      'currency' => 'USD',
      'frequency_unit' => 'month',
      'frequency_interval' => 1,
      'installments' => 12,
      'cycle_day' => 1,
      'is_test' => 1,
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'payment_instrument_id' => 'EFT',
      'contribution_status_id' => 'In Progress',
      'start_date' => date('Y-01-01', strtotime('-1 year')),
    ]);
    CRM_Core_DAO::executeQuery('UPDATE civicrm_contribution SET contribution_recur_id = %1 WHERE id = %2',
      [1 => [$recur['id'], 'Integer'], 2 => [$this->lastContributionId, 'Integer']]);
    return (int) $recur['id'];
  }

  protected function taxRate(): float {
    $type = (int) $this->seedIds['financial_type'][0];
    return CRM_Itemmanager_Util::isTaxEnabledInFinancialType($type)
      ? (float) CRM_Itemmanager_Util::getTaxRateInFinancialType($type) : 0.0;
  }

  /** New contributions of the contact, without the seeded one: list of rows by receive date. */
  protected function newContributions(): array {
    $rows = [];
    $dao = CRM_Core_DAO::executeQuery(
      'SELECT id, receive_date, total_amount, contribution_status_id, contribution_recur_id, is_pay_later, is_test
       FROM civicrm_contribution WHERE contact_id = %1 AND id <> %2 ORDER BY receive_date, id',
      [1 => [$this->contactId, 'Integer'], 2 => [$this->lastContributionId, 'Integer']]);
    while ($dao->fetch()) {
      $rows[] = $dao->toArray();
    }
    return $rows;
  }

  protected function lineItems(int $contributionId): array {
    $rows = [];
    $dao = CRM_Core_DAO::executeQuery(
      'SELECT entity_table, entity_id, label, qty, unit_price, line_total, tax_amount, price_field_value_id
       FROM civicrm_line_item WHERE contribution_id = %1 ORDER BY id', [1 => [$contributionId, 'Integer']]);
    while ($dao->fetch()) {
      $rows[] = $dao->toArray();
    }
    return $rows;
  }

  protected function membership(): array {
    $dao = CRM_Core_DAO::executeQuery('SELECT start_date, end_date FROM civicrm_membership WHERE id = %1',
      [1 => [$this->membershipId, 'Integer']]);
    $dao->fetch();
    return $dao->toArray();
  }

  public function testMultipleInstalmentsCreateNewPlanWithOneContributionPerMonth(): void {
    $oldPlan = $this->attachPaymentPlan();
    $start = date('Y-01-01', strtotime('+1 year'));

    $renewal = new CRM_Itemmanager_Logic_RenewalMultipleInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 3, $start, 2, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $renewal->addLineItemPrototype($this->optionItem, 2);
    $renewal->run();

    // 100/12 for the fee, 2 x 10/12 for the option, plus tax
    $net = 100 / 12 + 2 * 10 / 12;
    $gross = $net * (1 + $this->taxRate() / 100);

    $membership = $this->membership();
    $this->assertSame($start, $membership['start_date']);
    $this->assertSame(date('Y-03-31', strtotime($start)), $membership['end_date'], 'three months, ending the day before the next period');

    $contributions = $this->newContributions();
    $this->assertCount(3, $contributions);
    $year = substr($start, 0, 4);
    $this->assertSame(["$year-01-01", "$year-02-01", "$year-03-01"],
      array_map(function ($c) {
        return substr($c['receive_date'], 0, 10);
      }, $contributions));

    $newPlan = (int) $contributions[0]['contribution_recur_id'];
    $this->assertNotSame($oldPlan, $newPlan, 'the renewal gets a payment plan of its own');
    $pending = (int) CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending');
    foreach ($contributions as $contribution) {
      $this->assertSame($newPlan, (int) $contribution['contribution_recur_id']);
      $this->assertSame($pending, (int) $contribution['contribution_status_id']);
      $this->assertSame(1, (int) $contribution['is_pay_later']);
      $this->assertSame(1, (int) $contribution['is_test'], 'test flag is inherited');
      $this->assertEqualsWithDelta($gross, (float) $contribution['total_amount'], 0.011);

      $items = $this->lineItems((int) $contribution['id']);
      $this->assertCount(2, $items);
      $this->assertEqualsWithDelta(100 / 12, (float) $items[0]['line_total'], 0.0001);
      $this->assertEquals(1.0, (float) $items[0]['qty']);
      $this->assertSame('civicrm_membership', $items[0]['entity_table']);
      $this->assertSame($this->membershipId, (int) $items[0]['entity_id']);
      $this->assertEqualsWithDelta(20 / 12, (float) $items[1]['line_total'], 0.0001);
      $this->assertEquals(2.0, (float) $items[1]['qty']);
      $this->assertEqualsWithDelta(10 / 12, (float) $items[1]['unit_price'], 0.0001);

      $this->assertSame(1, (int) CRM_Core_DAO::singleValueQuery(
        'SELECT COUNT(*) FROM civicrm_membership_payment WHERE contribution_id = %1 AND membership_id = %2',
        [1 => [$contribution['id'], 'Integer'], 2 => [$this->membershipId, 'Integer']]),
        'every instalment is linked to the membership exactly once');
    }

    $plan = civicrm_api3('ContributionRecur', 'getsingle', ['id' => $newPlan]);
    $this->assertEqualsWithDelta($gross, (float) $plan['amount'], 0.011);
    $this->assertSame($this->contactId, (int) $plan['contact_id']);
    $this->assertSame(0, (int) $plan['auto_renew'], 'auto renewal of Membership Extras stays off');
    $this->assertSame($start, substr($plan['start_date'], 0, 10));
    $this->assertSame('month', $plan['frequency_unit']);
    $this->assertSame(12, (int) $plan['installments']);
    $this->assertNotEmpty($plan['payment_processor_id'], 'a renewed plan is a Membership Extras plan');
  }

  public function testSingleInstalmentKeepsPlanAndUpdatesItsAmount(): void {
    $plan = $this->attachPaymentPlan();
    $start = date('Y-01-01', strtotime('+1 year'));

    $renewal = new CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 1, $start, 2, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 3);
    $renewal->run();

    $gross = 3 * 100 / 12 * (1 + $this->taxRate() / 100);
    $contributions = $this->newContributions();
    $this->assertCount(1, $contributions);
    $this->assertSame($start, substr($contributions[0]['receive_date'], 0, 10));
    $this->assertSame($plan, (int) $contributions[0]['contribution_recur_id'], 'no new plan');
    $this->assertEqualsWithDelta($gross, (float) $contributions[0]['total_amount'], 0.011);
    $this->assertEqualsWithDelta($gross, (float) civicrm_api3('ContributionRecur', 'getvalue', ['id' => $plan, 'return' => 'amount']), 0.011);

    $membership = $this->membership();
    $this->assertSame($start, $membership['start_date']);
    $this->assertSame(date('Y-01-31', strtotime($start)), $membership['end_date']);
  }

  public function testSingleInstalmentWithoutPaymentPlan(): void {
    $start = date('Y-01-01', strtotime('+1 year'));
    $renewal = new CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 1, $start, 2, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $renewal->run();

    $contributions = $this->newContributions();
    $this->assertCount(1, $contributions);
    $this->assertEmpty($contributions[0]['contribution_recur_id']);
    $this->assertCount(1, $this->lineItems((int) $contributions[0]['id']));
  }

  public function testYearlyPeriodExtendsMembershipByYears(): void {
    $start = date('Y-01-01', strtotime('+1 year'));
    $renewal = new CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 1, $start, 3, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $renewal->run();
    $this->assertSame(date('Y-12-31', strtotime($start)), $this->membership()['end_date']);
  }

  public function testPricePerPeriodIsNotDividedWhenReverse(): void {
    CRM_Core_DAO::executeQuery('UPDATE civicrm_itemmanager_periods SET reverse = 1 WHERE id = %1',
      [1 => [$this->periodId, 'Integer']]);
    $start = date('Y-01-01', strtotime('+1 year'));
    $renewal = new CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 1, $start, 2, TRUE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $renewal->run();

    $items = $this->lineItems((int) $this->newContributions()[0]['id']);
    $this->assertEquals(100.0, (float) $items[0]['unit_price'], 'the price of the price set is the price of one period');
  }

  public function testExceptionPeriodsReplacePeriodCount(): void {
    CRM_Core_DAO::executeQuery('UPDATE civicrm_itemmanager_settings SET enable_period_exception = 1, exception_periods = 4 WHERE id = %1',
      [1 => [$this->feeItem, 'Integer']]);
    $start = date('Y-01-01', strtotime('+1 year'));
    $renewal = new CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 1, $start, 2, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $renewal->run();

    $items = $this->lineItems((int) $this->newContributions()[0]['id']);
    $this->assertEquals(25.0, (float) $items[0]['unit_price'], '100 spread over 4 periods instead of 12');
  }

  public function testRepairAddsOneContributionInTheFollowingMonthAndLeavesMembership(): void {
    $plan = $this->attachPaymentPlan();
    $before = $this->membership();
    $after = date('Y-03-01');

    $repair = new CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 1, $after, 2, FALSE);
    $repair->addLineItemPrototype($this->feeItem, 1);
    $repair->repair(['contribution_status_id' => 2]);

    $contributions = $this->newContributions();
    $this->assertCount(1, $contributions);
    $this->assertSame(date('Y-04-01'), substr($contributions[0]['receive_date'], 0, 10), 'one month after the given contribution');
    $this->assertSame($before, $this->membership(), 'a repair does not move the membership');
    $this->assertSame(1, (int) CRM_Core_DAO::singleValueQuery(
      'SELECT COUNT(*) FROM civicrm_membership_payment WHERE contribution_id = %1', [1 => [$contributions[0]['id'], 'Integer']]));
    $this->assertEquals(100.0, (float) civicrm_api3('ContributionRecur', 'getvalue', ['id' => $plan, 'return' => 'amount']),
      'the plan keeps its amount');
  }

  public function testUnknownLastContributionFails(): void {
    $renewal = new CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan(
      $this->membershipId, 99999999, 1, date('Y-01-01'), 2, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $this->expectException(CRM_Core_Exception::class);
    $renewal->run();
  }

}
