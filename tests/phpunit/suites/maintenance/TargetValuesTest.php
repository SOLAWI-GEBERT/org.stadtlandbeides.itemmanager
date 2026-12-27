<?php

/**
 * Target values of an instalment (price, tax, label, date), and that maintenance, future scan and
 * renewal agree on them.
 *
 * @group headless
 */
class CRM_Itemmanager_Test_TargetValuesTest extends CRM_Itemmanager_Test_MembershipSeededTestCase {

  private int $contributionId;
  private int $contactId;
  private int $valueId;
  private int $lineId;
  private int $periodId;
  private int $itemId;

  public function setUp(): void {
    parent::setUp();
    $this->contributionId = (int) $this->seedIds['order'][0];
    $this->contactId = (int) $this->seedIds['member_contact'][0];
    $this->valueId = (int) $this->seedIds['price_field_value'][0];
    $this->lineId = (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_line_item WHERE contribution_id = %1 AND price_field_value_id = %2',
      [1 => [$this->contributionId, 'Integer'], 2 => [$this->valueId, 'Integer']]);
    CRM_Core_DAO::executeQuery('INSERT INTO civicrm_itemmanager_periods (price_set_id, period_start_on, periods, period_type, reverse) VALUES (%1, %2, 12, 2, 0)',
      [1 => [$this->seedIds['price_set'][0], 'Integer'], 2 => ['2027-01-01', 'String']]);
    $this->periodId = (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
    CRM_Core_DAO::executeQuery('INSERT INTO civicrm_itemmanager_settings (price_field_value_id, itemmanager_periods_id, `ignore`, extend, novitiate, enable_period_exception)
      VALUES (%1, %2, 0, 0, 0, 0)', [1 => [$this->valueId, 'Integer'], 2 => [$this->periodId, 'Integer']]);
    $this->itemId = (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
    // 1000 € per year in 12 instalments: the price is not a round number
    $this->set('civicrm_price_field_value', $this->valueId, 'amount = 1000');
  }

  private function set(string $table, int $id, string $values): void {
    CRM_Core_DAO::executeQuery("UPDATE $table SET $values WHERE id = %1", [1 => [$id, 'Integer']]);
  }

  private function row(string $columns, string $table, int $id): array {
    return CRM_Core_DAO::executeQuery("SELECT $columns FROM $table WHERE id = %1", [1 => [$id, 'Integer']])->fetchAll()[0];
  }

  /** Findings of the line item and the answer after applying them. */
  private function find(string $tool): array {
    if ($tool === 'maintenance') {
      $items = (new \ReflectionMethod(CRM_Itemmanager_Page_ItemMaintenanceStub::class, 'analyzeContact'))
        ->invoke(new CRM_Itemmanager_Page_ItemMaintenanceStub(), $this->contactId, 1, 0, 0, '2000-01-01');
    }
    else {
      $items = (new \ReflectionMethod(CRM_Itemmanager_Page_FutureContributionScanStub::class, 'analyzeContribution'))
        ->invoke(new CRM_Itemmanager_Page_FutureContributionScanStub(), $this->contactId, [
          'contribution_id' => $this->contributionId,
          'membership_id' => (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_membership WHERE contact_id = %1', [1 => [$this->contactId, 'Integer']]),
        ], 1, 0);
    }
    return array_values(array_filter($items, fn($item) => (int) $item['line_id'] === $this->lineId));
  }

  private function apply(string $tool): array {
    $input = ['viewlist' => [$this->lineId], 'filter_sync' => 1, 'filter_harmonize' => 0, 'basis' => 'priceset'];
    ob_start();
    try {
      if ($tool === 'maintenance') {
        (new \ReflectionMethod(CRM_Itemmanager_Page_ItemMaintenanceStub::class, 'handleUpdate'))->invoke(new CRM_Itemmanager_Page_ItemMaintenanceStub(), $input);
      }
      else {
        (new \ReflectionMethod(CRM_Itemmanager_Page_FutureContributionScanStub::class, 'handleUpdate'))
          ->invoke(new CRM_Itemmanager_Page_FutureContributionScanStub(), $this->contactId, $input);
      }
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      return $e->errorData;
    }
    finally {
      ob_end_clean();
    }
    $this->fail('no answer');
  }

  /** @dataProvider divisors */
  public function testDivisor(int $expected, int $periods, bool $exception, int $exceptionPeriods, bool $reverse): void {
    $this->assertSame($expected, CRM_Itemmanager_Service_TargetValues::getDivisor($periods, $exception, $exceptionPeriods, $reverse));
  }

  public static function divisors(): array {
    return [
      'periods' => [12, 12, FALSE, 6, FALSE],
      'exception' => [6, 12, TRUE, 6, FALSE],
      'exception without number' => [1, 12, TRUE, 0, FALSE],
      'no periods' => [1, 0, FALSE, 0, FALSE],
      'reverse' => [1, 12, FALSE, 0, TRUE],
      'reverse with exception' => [1, 12, TRUE, 6, TRUE],
    ];
  }

  /** @dataProvider dates */
  public function testDate(string $expected, string $receiveDate, ?string $start): void {
    $this->assertSame("$expected 00:00:00", CRM_Itemmanager_Service_TargetValues::getDate($receiveDate, $start));
  }

  public static function dates(): array {
    return [
      'first of month' => ['2027-05-01', '2027-05-17 10:30:00', '2027-01-01'],
      '31st in February' => ['2027-02-28', '2027-02-10', '2027-01-31'],
      '29th in a leap year' => ['2028-02-29', '2028-02-01', '2027-01-29'],
      '31st in April' => ['2027-04-30', '2027-04-01', '2027-01-31'],
      '31st in May' => ['2027-05-31', '2027-05-31', '2027-01-31'],
      'no period' => ['2027-05-17', '2027-05-17 10:30:00', NULL],
    ];
  }

  public function testAmountsUseTheRoundedUnitPrice(): void {
    $type = $this->taxedFinancialType();
    $this->assertSame(['unit_price' => 83.3333, 'line_total' => 166.6666, 'tax_amount' => 31.6667],
      CRM_Itemmanager_Service_TargetValues::getAmounts('2.00', 1000 / 12, $type));
    $this->assertSame(0.0, CRM_Itemmanager_Service_TargetValues::getAmounts(1, 95, 99999)['tax_amount'], 'no tax without tax rate (H7)');
  }

  public function testPriceOfAPriceFieldValue(): void {
    $price = fn() => CRM_Itemmanager_Service_TargetValues::forPriceFieldValue($this->valueId);
    $this->assertSame([12, 83.3333], [$price()['periods'], $price()['unit_price']]);
    $this->set('civicrm_itemmanager_settings', $this->itemId, 'enable_period_exception = 1, exception_periods = 6');
    $this->assertSame([6, 166.6667], [$price()['periods'], $price()['unit_price']]);
    $this->set('civicrm_itemmanager_periods', $this->periodId, 'reverse = 1');
    $this->assertSame([1, 1000.0], [$price()['periods'], $price()['unit_price']]);
    CRM_Core_DAO::executeQuery('DELETE FROM civicrm_itemmanager_settings WHERE id = %1', [1 => [$this->itemId, 'Integer']]);
    $this->assertSame([1, 1000.0, NULL], [$price()['periods'], $price()['unit_price'], $price()['period_start_on']]);
    $this->assertNull(CRM_Itemmanager_Service_TargetValues::forPriceFieldValue(99999999));
  }

  public function testUnknownItemStaysAsItIs(): void {
    $line = ['price_field_value_id' => NULL, 'label' => 'Old', 'qty' => 1, 'unit_price' => '5.0000', 'line_total' => '5.0000', 'tax_amount' => NULL, 'financial_type_id' => 1];
    $target = CRM_Itemmanager_Service_TargetValues::forLine($line, '2027-05-17 10:30:00');
    $this->assertSame(['Old', 5.0, FALSE, '2027-05-17 00:00:00'], [$target['label'], $target['unit_price'], $target['price_differs'], $target['date']], 'deleted price field value (H29)');

    $line['price_field_value_id'] = $this->valueId;
    $target = CRM_Itemmanager_Service_TargetValues::forLine($line, '2027-05-17', []);
    $this->assertSame(['Old', 5.0, FALSE], [$target['label'], $target['unit_price'], $target['price_differs']], 'not in the template');
    $target = CRM_Itemmanager_Service_TargetValues::forLine($line, '2027-05-17', ['label' => 'Agreed', 'unit_price' => 4.0]);
    $this->assertSame(['Agreed', 4.0, TRUE], [$target['label'], $target['unit_price'], $target['price_differs']], 'price of the template, not of the price set');
    $target = CRM_Itemmanager_Service_TargetValues::forLine(['qty' => 0] + $line, '2027-05-17', ['label' => 'Agreed', 'unit_price' => 4.0]);
    $this->assertFalse($target['price_differs'], 'cancelled line');
  }

  /**
   * A line with the right price but a deviating tax or total is reported by both pages and is right after applying (H38).
   *
   * @dataProvider tools
   */
  public function testTaxAndTotalAreReportedAndRepaired(string $tool, string $other): void {
    $type = $this->taxedFinancialType();
    $this->set('civicrm_price_field_value', $this->valueId, "financial_type_id = $type");
    $recurId = (int) civicrm_api3('ContributionRecur', 'create', ['contact_id' => $this->contactId, 'amount' => 83.33, 'currency' => 'USD', 'frequency_unit' => 'month',
      'frequency_interval' => 1, 'installments' => 12, 'is_test' => 1, 'contribution_status_id' => 'In Progress'])['id'];
    CRM_Core_DAO::executeQuery('DELETE FROM civicrm_line_item WHERE contribution_id = %1 AND id <> %2', [1 => [$this->contributionId, 'Integer'], 2 => [$this->lineId, 'Integer']]);

    foreach ([['83.3333', '0'], ['80', '15.8333'], ['83.3333', '31.67']] as [$total, $tax]) {
      $this->set('civicrm_line_item', $this->lineId, "label = (SELECT label FROM civicrm_price_field_value WHERE id = $this->valueId), qty = 1,
        unit_price = 83.3333, line_total = $total, tax_amount = $tax, financial_type_id = $type");
      $this->set('civicrm_contribution', $this->contributionId, "total_amount = $total + $tax, net_amount = $total + $tax, tax_amount = $tax, contribution_recur_id = $recurId");

      foreach ([$tool, $other] as $page) {
        $found = $this->find($page);
        $this->assertCount(1, $found, "$page, total $total, tax $tax");
        $this->assertTrue($found[0]['update_price']);
        $this->assertSame([83.3333, 15.8333], [$found[0]['change_price'], $found[0]['change_tax']]);
      }
      $answer = $this->apply($tool);
      $this->assertSame([[], 1], [$answer['errors'], $answer['updated']]);
      $this->assertEquals(['tax_amount' => 15.8333, 'line_total' => 83.3333], $this->row('tax_amount, line_total', 'civicrm_line_item', $this->lineId));
      $this->assertEquals(['total_amount' => 99.17, 'net_amount' => 99.17, 'tax_amount' => 15.83],
        $this->row('total_amount, net_amount, tax_amount', 'civicrm_contribution', $this->contributionId));
      $this->assertEquals(99.17, $this->row('amount', 'civicrm_contribution_recur', $recurId)['amount'], 'plan amount with tax, like a renewal');
      $this->assertSame([[], []], [$this->find($tool), $this->find($other)], 'nothing left');
      $this->assertSame(0, $this->apply($tool)['updated']);
    }
  }

  /** Amounts rounded by core, Membership Extras or an earlier renewal are right (P-6b). */
  public function testRoundingIsNotReported(): void {
    $line = ['price_field_value_id' => $this->valueId, 'label' => 'x', 'financial_type_id' => $this->taxedFinancialType()];
    foreach ([[1, 83.3333, 15.83], [1, 83.3333, 15.8333], [3, 250.0, 47.5], [1, 83.33, 15.84]] as [$qty, $total, $tax]) {
      $values = $line + ['qty' => $qty, 'unit_price' => '83.3333', 'line_total' => $total, 'tax_amount' => $tax];
      $this->assertFalse(CRM_Itemmanager_Service_TargetValues::forLine($values, '2027-01-01')['price_differs'], "$qty, $total, $tax");
      $values['unit_price'] = '83.33';
      $this->assertTrue(CRM_Itemmanager_Service_TargetValues::forLine($values, '2027-01-01')['price_differs'], 'unit price exactly');
    }
  }

  /** The tax follows the financial type of the line in both comparisons, otherwise they would undo each other. */
  public function testTaxOfTheLinesOwnFinancialType(): void {
    $this->set('civicrm_price_field_value', $this->valueId, 'financial_type_id = ' . $this->taxedFinancialType());
    $line = ['price_field_value_id' => $this->valueId, 'label' => 'x', 'qty' => 1, 'unit_price' => '83.3333', 'line_total' => '83.3333', 'tax_amount' => 0,
      'financial_type_id' => 99999];
    $this->assertFalse(CRM_Itemmanager_Service_TargetValues::forLine($line, '2027-01-01')['price_differs']);
    $this->assertFalse(CRM_Itemmanager_Service_TargetValues::forLine($line, '2027-01-01', ['label' => 'x', 'unit_price' => 83.3333])['price_differs']);
  }

  public static function tools(): array {
    return ['maintenance' => ['maintenance', 'future scan'], 'future scan' => ['future scan', 'maintenance']];
  }

  /**
   * A renewed instalment must not be reported by the maintenance afterwards.
   */
  public function testRenewalCreatesTheTargetValues(): void {
    $this->set('civicrm_price_field_value', $this->valueId, 'financial_type_id = ' . $this->taxedFinancialType());
    $membershipId = (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_membership WHERE contact_id = %1', [1 => [$this->contactId, 'Integer']]);
    $before = (int) CRM_Core_DAO::singleValueQuery('SELECT MAX(id) FROM civicrm_line_item');
    $renewal = new CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan($membershipId, $this->contributionId, 1, date('Y-01-01', strtotime('+1 year')), 2, FALSE);
    $renewal->addLineItemPrototype($this->itemId, 2);
    $renewal->run();

    $line = CRM_Core_DAO::executeQuery('SELECT * FROM civicrm_line_item WHERE id > %1 AND price_field_value_id = %2 AND contribution_id IS NOT NULL ORDER BY id LIMIT 1',
      [1 => [$before, 'Integer'], 2 => [$this->valueId, 'Integer']])->fetchAll()[0];
    $this->assertEquals([83.3333, 166.6666, 31.6667], [$line['unit_price'], $line['line_total'], $line['tax_amount']]);
    $this->assertFalse(CRM_Itemmanager_Service_TargetValues::forLine($line, '2027-01-01')['price_differs']);
  }

}
