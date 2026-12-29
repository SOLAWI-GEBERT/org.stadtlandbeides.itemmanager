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
      'SELECT entity_table, entity_id, label, qty, unit_price, line_total, tax_amount, price_field_value_id, financial_type_id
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

    $renewal = new CRM_Itemmanager_Logic_RenewalInstallmentPlan(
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
    $this->assertSame(3, (int) $plan['installments'], 'the instalments of the new plan, not of the old one');
    $this->assertNotEmpty($plan['payment_processor_id'], 'a renewed plan is a Membership Extras plan');
  }

  /** H15: the old plan may be a SEPA mandate; it stays as it is. */
  public function testSingleInstalmentGetsItsOwnPlan(): void {
    $plan = $this->attachPaymentPlan();
    $amount = civicrm_api3('ContributionRecur', 'getvalue', ['id' => $plan, 'return' => 'amount']);
    $start = date('Y-01-01', strtotime('+1 year'));

    $renewal = new CRM_Itemmanager_Logic_RenewalInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 1, $start, 2, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 3);
    $renewal->run();

    $gross = 3 * 100 / 12 * (1 + $this->taxRate() / 100);
    $contributions = $this->newContributions();
    $this->assertCount(1, $contributions);
    $this->assertSame($start, substr($contributions[0]['receive_date'], 0, 10));
    $newPlan = civicrm_api3('ContributionRecur', 'getsingle', ['id' => $contributions[0]['contribution_recur_id']]);
    $this->assertNotSame($plan, (int) $newPlan['id'], 'a plan of its own');
    $this->assertSame(1, (int) $newPlan['installments']);
    $this->assertEqualsWithDelta($gross, (float) $contributions[0]['total_amount'], 0.011);
    $this->assertEqualsWithDelta($gross, (float) $newPlan['amount'], 0.011);
    $this->assertEquals($amount, civicrm_api3('ContributionRecur', 'getvalue', ['id' => $plan, 'return' => 'amount']), 'the old plan keeps its amount');

    $membership = $this->membership();
    $this->assertSame($start, $membership['start_date']);
    $this->assertSame(date('Y-01-31', strtotime($start)), $membership['end_date']);
  }

  public function testSingleInstalmentWithoutPaymentPlan(): void {
    $start = date('Y-01-01', strtotime('+1 year'));
    $renewal = new CRM_Itemmanager_Logic_RenewalInstallmentPlan(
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
    $renewal = new CRM_Itemmanager_Logic_RenewalInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 1, $start, 3, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $renewal->run();
    $this->assertSame(date('Y-12-31', strtotime($start)), $this->membership()['end_date']);
  }

  public static function periodTypes(): array {
    $year = (int) date('Y') + 1;
    return [
      'weeks' => [CRM_Itemmanager_PeriodType::WEEK, 3, ["$year-01-01", "$year-01-08", "$year-01-15"], "$year-01-21", ['week', 1]],
      'quarters' => [CRM_Itemmanager_PeriodType::QUARTER, 4, ["$year-01-01", "$year-04-01", "$year-07-01", "$year-10-01"], "$year-12-31", ['month', 3]],
      'one quarter' => [CRM_Itemmanager_PeriodType::QUARTER, 1, ["$year-01-01"], "$year-03-31", ['month', 3]],
      'one year' => [CRM_Itemmanager_PeriodType::YEAR, 1, ["$year-01-01"], "$year-12-31", ['year', 1]],
      'two years' => [CRM_Itemmanager_PeriodType::YEAR, 2, ["$year-01-01", ($year + 1) . '-01-01'], ($year + 1) . '-12-31', ['year', 1]],
    ];
  }

  /**
   * H16: distance of the instalments, end of the membership and frequency of the plan follow the duration unit.
   *
   * @dataProvider periodTypes
   */
  public function testInstalmentsFollowTheDurationUnit(int $type, int $periods, array $dates, string $end, array $frequency): void {
    $this->attachPaymentPlan();
    CRM_Core_DAO::executeQuery('UPDATE civicrm_itemmanager_periods SET periods = %2, period_type = %3 WHERE id = %1',
      [1 => [$this->periodId, 'Integer'], 2 => [$periods, 'Integer'], 3 => [$type, 'Integer']]);

    // the dialog and the renewal agree
    $lastDate = date('Y-m-d', strtotime($dates[0] . ' -1 month'));
    $value = (int) CRM_Core_DAO::singleValueQuery('SELECT price_field_value_id FROM civicrm_itemmanager_settings WHERE id = %1', [1 => [$this->feeItem, 'Integer']]);
    $offered = CRM_Itemmanager_Util::getChoicesOfPricefieldsByFieldID($value, $lastDate)['period_data'][0][$periods];
    $this->assertSame(CRM_Utils_Date::customFormat($end, Civi::settings()->get('dateformatshortdate')), $offered['period_end_on']);

    $renewal = new CRM_Itemmanager_Logic_RenewalInstallmentPlan($this->membershipId, $this->lastContributionId, $periods, $dates[0], $type, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $renewal->run();

    $contributions = $this->newContributions();
    $received = array_map(fn($c) => substr($c['receive_date'], 0, 10), $contributions);
    sort($received);
    $this->assertSame($dates, $received);
    $this->assertSame($end, $this->membership()['end_date']);
    $plan = civicrm_api3('ContributionRecur', 'getsingle', ['id' => $contributions[0]['contribution_recur_id']]);
    $this->assertSame($frequency, [$plan['frequency_unit'], (int) $plan['frequency_interval']]);
    $this->assertSame($periods, (int) $plan['installments']);

    // the repair pages find nothing to do, and a deleted instalment is found again
    foreach ($this->lineItems((int) $contributions[0]['id']) as $line) {
      $target = CRM_Itemmanager_Service_TargetValues::forLine($line, $contributions[0]['receive_date']);
      $this->assertFalse($target['price_differs']);
      $this->assertSame(substr($contributions[0]['receive_date'], 0, 10), substr($target['date'], 0, 10));
    }
    $gaps = fn() => array_column(array_filter(
      CRM_Itemmanager_Util::findMissingInstalments($this->contactId, $dates[0]), fn($gap) => $gap['recur_id'] === (int) $plan['id']), 'expected_date');
    $this->assertSame([], $gaps());
    if ($periods > 1) {
      $second = current(array_filter($contributions, fn($c) => substr($c['receive_date'], 0, 10) === $dates[1]));
      if (CRM_Itemmanager_PeriodType::getMonths($type) > 1) {
        CRM_Core_DAO::executeQuery('UPDATE civicrm_contribution SET receive_date = DATE_ADD(receive_date, INTERVAL 35 DAY) WHERE id = %1', [1 => [$second['id'], 'Integer']]);
        $this->assertSame([], $gaps(), 'an instalment moved within its quarter or year is not missing');
      }
      civicrm_api3('Contribution', 'delete', ['id' => $second['id']]);
      $this->assertSame([$dates[1]], $gaps());
    }
  }

  public static function splitPeriods(): array {
    return [
      'a year in four' => [CRM_Itemmanager_PeriodType::YEAR, 1, 4, 3],
      'a year in twelve' => [CRM_Itemmanager_PeriodType::YEAR, 1, 12, 1],
      'four quarters in twelve' => [CRM_Itemmanager_PeriodType::QUARTER, 4, 12, 1],
    ];
  }

  /**
   * A period exception with more instalments than periods: all of them are due within the time covered.
   *
   * @dataProvider splitPeriods
   */
  public function testMoreInstalmentsThanPeriodsStayWithinTheMembership(int $type, int $periods, int $instalments, int $months): void {
    $this->attachPaymentPlan();
    CRM_Core_DAO::executeQuery('UPDATE civicrm_itemmanager_periods SET periods = %2, period_type = %3 WHERE id = %1',
      [1 => [$this->periodId, 'Integer'], 2 => [$periods, 'Integer'], 3 => [$type, 'Integer']]);
    CRM_Core_DAO::executeQuery('UPDATE civicrm_itemmanager_settings SET enable_period_exception = 1, exception_periods = %2 WHERE id = %1',
      [1 => [$this->feeItem, 'Integer'], 2 => [$instalments, 'Integer']]);
    $start = date('Y-01-01', strtotime('+1 year'));
    $renewal = new CRM_Itemmanager_Logic_RenewalInstallmentPlan(
      $this->membershipId, $this->lastContributionId, $instalments, $start, $type, FALSE, $periods);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $renewal->run();

    $contributions = $this->newContributions();
    $received = array_map(fn($c) => substr($c['receive_date'], 0, 10), $contributions);
    sort($received);
    $this->assertSame(array_map(fn($i) => date('Y-m-d', strtotime($start . ' +' . ($i * $months) . ' months')), range(0, $instalments - 1)), $received);
    $this->assertSame(date('Y-12-31', strtotime($start)), $this->membership()['end_date']);
    $plan = civicrm_api3('ContributionRecur', 'getsingle', ['id' => $contributions[0]['contribution_recur_id']]);
    $this->assertSame(['month', $months, $instalments], [$plan['frequency_unit'], (int) $plan['frequency_interval'], (int) $plan['installments']]);
    $this->assertEqualsWithDelta(100 / $instalments, (float) $this->lineItems((int) $contributions[0]['id'])[0]['unit_price'], 0.01);
    $this->assertSame([], array_filter(CRM_Itemmanager_Util::findMissingInstalments($this->contactId, $start),
      fn($gap) => $gap['recur_id'] === (int) $plan['id']));
  }

  public function testPricePerPeriodIsNotDividedWhenReverse(): void {
    CRM_Core_DAO::executeQuery('UPDATE civicrm_itemmanager_periods SET reverse = 1 WHERE id = %1',
      [1 => [$this->periodId, 'Integer']]);
    $start = date('Y-01-01', strtotime('+1 year'));
    $renewal = new CRM_Itemmanager_Logic_RenewalInstallmentPlan(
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
    $renewal = new CRM_Itemmanager_Logic_RenewalInstallmentPlan(
      $this->membershipId, $this->lastContributionId, 1, $start, 2, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $renewal->run();

    $items = $this->lineItems((int) $this->newContributions()[0]['id']);
    $this->assertEquals(25.0, (float) $items[0]['unit_price'], '100 spread over 4 periods instead of 12');
  }

  public function testUnknownLastContributionFails(): void {
    $renewal = new CRM_Itemmanager_Logic_RenewalInstallmentPlan(
      $this->membershipId, 99999999, 1, date('Y-01-01'), 2, FALSE);
    $renewal->addLineItemPrototype($this->feeItem, 1);
    $this->expectException(CRM_Core_Exception::class);
    $renewal->run();
  }

  /**
   * Two memberships in one plan: the last contribution holds the fee (first membership)
   * and the option (second membership). Returns the second membership.
   */
  protected function shareContribution(): int {
    $this->attachPaymentPlan();
    $type = \Civi\Api4\MembershipType::get(FALSE)->addWhere('id', '=', $this->seedIds['membership_type'][0])->execute()->first();
    unset($type['id']);
    $typeId = \Civi\Api4\MembershipType::create(FALSE)->setValues(['name' => 'Unit Second ' . uniqid()] + $type)->execute()->first()['id'];
    $second = (int) civicrm_api3('Membership', 'create', [
      'contact_id' => $this->contactId,
      'membership_type_id' => $typeId,
      'status_id' => 'Current',
    ])['id'];
    CRM_Core_DAO::executeQuery(
      "UPDATE civicrm_membership SET start_date = %1, end_date = %2, is_override = 1,
         status_id = (SELECT id FROM civicrm_membership_status WHERE name = 'Current') WHERE contact_id = %3",
      [1 => [date('Y-01-01'), 'String'], 2 => [date('Y-12-31'), 'String'], 3 => [$this->contactId, 'Integer']]);
    CRM_Core_DAO::executeQuery('INSERT INTO civicrm_membership_payment (membership_id, contribution_id) VALUES (%1, %2)',
      [1 => [$second, 'Integer'], 2 => [$this->lastContributionId, 'Integer']]);
    $this->addOptionLine('civicrm_membership', $second);
    return $second;
  }

  protected function addOptionLine(string $entityTable, int $entityId): void {
    CRM_Core_DAO::executeQuery(
      "INSERT INTO civicrm_line_item (entity_table, entity_id, contribution_id, price_field_id, label, qty, unit_price, line_total, price_field_value_id, financial_type_id)
       SELECT %1, %2, %3, price_field_id, label, 1, 10, 10, id, financial_type_id FROM civicrm_price_field_value WHERE id = %4",
      [
        1 => [$entityTable, 'String'],
        2 => [$entityId, 'Integer'],
        3 => [$this->lastContributionId, 'Integer'],
        4 => [$this->seedIds['price_field_value'][1], 'Integer'],
      ]);
  }

  protected function openRenewForm(): CRM_Itemmanager_Form_RenewItemperiods {
    $level = error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
    $_REQUEST['cid'] = $_GET['cid'] = $this->contactId;
    try {
      $form = new CRM_Itemmanager_Form_RenewItemperiods();
      $form->preProcess();
    }
    finally {
      unset($_REQUEST['cid'], $_GET['cid']);
      error_reporting($level);
    }
    return $form;
  }

  protected function submit(CRM_Itemmanager_Form_RenewItemperiods $form, array $values = []): void {
    $form->controller = new class($values) {

      public function __construct(private array $values) {}

      public function exportValues() {
        return $this->values;
      }

    };
    $form->postProcess();
  }

  /** Price field values the dialog offers, by membership. */
  protected function offered(CRM_Itemmanager_Form_RenewItemperiods $form): array {
    $offered = array_map(fn($m) => array_map('intval', array_keys($m['line_items'])), $form->_memberships);
    ksort($offered);
    return $offered;
  }

  protected function errors(CRM_Itemmanager_Form_RenewItemperiods $form): array {
    return (new ReflectionProperty($form, '_errormessages'))->getValue($form) ?? [];
  }

  protected function endDate(int $membershipId): string {
    return (string) CRM_Core_DAO::singleValueQuery('SELECT end_date FROM civicrm_membership WHERE id = %1', [1 => [$membershipId, 'Integer']]);
  }

  public function testTwoMembershipsOfOneContributionAreRenewedInOnePlan(): void {
    $second = $this->shareContribution();
    [$fee, $option] = array_map('intval', array_slice($this->seedIds['price_field_value'], 0, 2));

    $form = $this->openRenewForm();
    $this->assertSame([], $this->errors($form));
    $this->assertSame([$this->membershipId => [$fee], $second => [$option]], $this->offered($form), 'every item once, under its own membership');

    $before = [$this->endDate($this->membershipId), $this->endDate($second)];
    $this->submit($form);

    $contributions = $this->newContributions();
    $this->assertCount(12, $contributions);
    $this->assertCount(1, array_unique(array_column($contributions, 'contribution_recur_id')), 'one new plan');
    foreach ($contributions as $contribution) {
      $owners = array_column($this->lineItems((int) $contribution['id']), 'entity_id', 'price_field_value_id');
      $this->assertEquals([$fee => $this->membershipId, $option => $second], $owners);
      $this->assertEquals(2, CRM_Core_DAO::singleValueQuery(
        'SELECT COUNT(DISTINCT membership_id) FROM civicrm_membership_payment WHERE contribution_id = %1', [1 => [$contribution['id'], 'Integer']]));
    }
    $this->assertGreaterThan($before[0], $this->endDate($this->membershipId));
    $this->assertSame($this->endDate($this->membershipId), $this->endDate($second), 'both memberships are extended');
  }

  public function testSkippedMembershipIsNotRenewedWithTheOther(): void {
    $second = $this->shareContribution();
    $end = $this->endDate($second);
    $form = $this->openRenewForm();
    $line = reset($form->_memberships[$second]['line_items']);
    $this->submit($form, [$line['element_quantity_name'] => '0']);

    $contributions = $this->newContributions();
    $this->assertCount(12, $contributions);
    $this->assertSame([(string) $this->membershipId], array_map('strval', array_column($this->lineItems((int) $contributions[0]['id']), 'entity_id')));
    $this->assertSame($end, $this->endDate($second));
  }

  public function testCancelledMembershipDoesNotPassItsItemsOn(): void {
    $second = $this->shareContribution();
    CRM_Core_DAO::executeQuery("UPDATE civicrm_membership SET status_id = (SELECT id FROM civicrm_membership_status WHERE name = 'Deceased') WHERE id = %1",
      [1 => [$second, 'Integer']]);
    $this->assertSame([$this->membershipId => [(int) $this->seedIds['price_field_value'][0]]], $this->offered($this->openRenewForm()));
  }

  public function testItemsWithoutMembershipAreOfferedOnceAndEmptyMembershipIsReported(): void {
    $second = $this->shareContribution();
    CRM_Core_DAO::executeQuery("UPDATE civicrm_line_item SET entity_table = 'civicrm_contribution', entity_id = contribution_id WHERE entity_table = 'civicrm_membership' AND entity_id = %1 AND contribution_id = %2",
      [1 => [$second, 'Integer'], 2 => [$this->lastContributionId, 'Integer']]);
    $form = $this->openRenewForm();
    $offered = array_filter($this->offered($form));
    $all = array_merge(...array_values($offered));
    sort($all);
    $this->assertSame(array_map('intval', array_slice($this->seedIds['price_field_value'], 0, 2)), $all, 'no item is lost or offered twice');
    if (count($offered) === 1) {
      $this->assertCount(1, $this->errors($form), 'the membership without items is reported');
    }
  }

  public function testMixedPriceSetsAreRejectedAcrossMembershipsOfOnePlan(): void {
    $second = $this->shareContribution();
    $form = $this->openRenewForm();
    $values = [];
    $set = 4;
    foreach ([$this->membershipId, $second] as $id) {
      $line = reset($form->_memberships[$id]['line_items']);
      $values += [$line['element_hidden_name'] => $set++, $line['element_new_hidden_name'] => 0, $line['element_quantity_name'] => '1'];
    }
    $this->assertArrayHasKey($line['element_item_name'], (array) CRM_Itemmanager_Form_RenewItemperiods::checkIntegrityRule($values, [], $form));

    // a skipped membership is not part of the plan
    $values[$line['element_quantity_name']] = '0';
    $this->assertTrue(CRM_Itemmanager_Form_RenewItemperiods::checkIntegrityRule($values, [], $form));
  }

  /** The membership of the seed is current and has fee and option in its last contribution. */
  protected function currentMembershipWithOption(): void {
    $this->attachPaymentPlan();
    CRM_Core_DAO::executeQuery(
      "UPDATE civicrm_membership SET start_date = %1, end_date = %2, is_override = 1,
         status_id = (SELECT id FROM civicrm_membership_status WHERE name = 'Current') WHERE id = %3",
      [1 => [date('Y-01-01'), 'String'], 2 => [date('Y-12-31'), 'String'], 3 => [$this->membershipId, 'Integer']]);
    $this->addOptionLine('civicrm_membership', $this->membershipId);
  }

  /** Dialog line of a seeded price field value. */
  protected function dialogLine(CRM_Itemmanager_Form_RenewItemperiods $form, int $index): array {
    return $form->_memberships[$this->membershipId]['line_items'][(int) $this->seedIds['price_field_value'][$index]];
  }

  /** H42: an item which is not booked must not set the number of periods and the start. */
  public function testPeriodsComeFromTheBookedItems(): void {
    $this->currentMembershipWithOption();
    foreach ([0, 1] as $unbooked) {
      foreach ([['element_period_name', '0'], ['element_quantity_name', '0']] as [$field, $value]) {
        $known = count($this->newContributions());
        $form = $this->openRenewForm();
        $skip = $this->dialogLine($form, $unbooked);
        $keep = $this->dialogLine($form, 1 - $unbooked);
        $this->submit($form, [$skip['element_period_name'] => '5', $keep['element_period_name'] => '3', $keep['element_quantity_name'] => '1', $skip[$field] => $value]);
        $new = array_slice($this->newContributions(), $known);
        $this->assertCount(3, $new, "item $unbooked skipped by $field: three instalments of the booked item");
        foreach ($new as $contribution) {
          $this->assertEquals([$this->seedIds['price_field_value'][1 - $unbooked]], array_column($this->lineItems((int) $contribution['id']), 'price_field_value_id'));
        }
        CRM_Core_DAO::executeQuery('UPDATE civicrm_membership SET end_date = %1 WHERE id = %2',
          [1 => [date('Y-12-31'), 'String'], 2 => [$this->membershipId, 'Integer']]);
        foreach ($new as $contribution) {
          civicrm_api3('Contribution', 'delete', ['id' => $contribution['id']]);
        }
      }
    }
  }

  public function testUnbookedItemMayHaveAnotherPeriodCount(): void {
    $values = ['member_1_item_10_period_100' => '6', 'member_1_item_20_period_200' => '12', 'member_1_item_10_quantity_100' => '1'];
    $this->assertTrue(CRM_Itemmanager_Form_RenewItemperiods::checkIntegrityRule($values + ['member_1_item_20_quantity_20' => '0']));
    $this->assertIsArray(CRM_Itemmanager_Form_RenewItemperiods::checkIntegrityRule($values + ['member_1_item_20_quantity_20' => '1']));
  }

  public function testFailingPlanIsReportedAndTheOtherMembershipStillRenewed(): void {
    $second = $this->shareContribution();
    $ends = [$this->endDate($this->membershipId), $this->endDate($second)];
    $form = $this->openRenewForm();
    foreach ($form->_memberships[$this->membershipId]['line_items'] as &$line) {
      foreach ($line['choices']['period_data'][0] as &$data) {
        $data['period_iso_start_on'] = '-';
      }
    }
    unset($line, $data);
    CRM_Core_Session::singleton()->getStatus(TRUE);
    $this->submit($form);

    $this->assertSame($ends[0], $this->endDate($this->membershipId));
    $this->assertGreaterThan($ends[1], $this->endDate($second));
    $this->assertCount(12, $this->newContributions());
    $this->assertContains('error', array_column(CRM_Core_Session::singleton()->getStatus(TRUE) ?: [], 'type'));
  }

  public function testAnyErrorRollsTheRenewalBack(): void {
    $end = $this->endDate($this->membershipId);
    $renewal = new class($this->membershipId, $this->lastContributionId, 12, date('Y-01-01', strtotime('+1 year')), 2) extends CRM_Itemmanager_Logic_RenewalPaymentPlanBase {

      public function renew() {
        $this->extendExistingMembership();
        throw new TypeError('broken');
      }

    };
    try {
      $renewal->run();
      $this->fail('the error is not reported');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('broken', $e->getMessage());
    }
    $this->assertSame($end, $this->endDate($this->membershipId), 'nothing is written');
  }

  /** H35: a fee paid in 6 of 12 months – amount, number of instalments and end of the membership fit together. */
  public function testPeriodExceptionSetsTheNumberOfInstalments(): void {
    $this->currentMembershipWithOption();
    CRM_Core_DAO::executeQuery('UPDATE civicrm_itemmanager_settings SET enable_period_exception = 1, exception_periods = 6 WHERE id = %1',
      [1 => [$this->feeItem, 'Integer']]);
    $form = $this->openRenewForm();
    $fee = $this->dialogLine($form, 0);
    $option = $this->dialogLine($form, 1);
    $this->assertSame([6, 5, 4, 3, 2, 1, 0], array_values($fee['choices']['period_selection'][0]));
    $this->assertSame(CRM_Itemmanager_Util::formatLocaleMoney(100 / 6), $fee['new_interval_price']);

    $this->submit($form, [$option['element_quantity_name'] => '0']);

    $contributions = $this->newContributions();
    $this->assertCount(6, $contributions);
    $this->assertEqualsWithDelta(100 * (1 + $this->taxRate() / 100), array_sum(array_column($contributions, 'total_amount')), 0.06, 'the price of one year');
    $this->assertEquals(6, CRM_Core_DAO::singleValueQuery('SELECT installments FROM civicrm_contribution_recur WHERE id = %1',
      [1 => [$contributions[0]['contribution_recur_id'], 'Integer']]));
    $start = substr($contributions[0]['receive_date'], 0, 10);
    $this->assertSame(date('Y-m-d', strtotime("$start +12 months -1 day")), $this->endDate($this->membershipId), 'the membership covers the whole period');
  }

}
