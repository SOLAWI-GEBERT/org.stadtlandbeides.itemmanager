<?php

use CRM_Itemmanager_Service_SepaLink as SepaLink;

/**
 * SEPA payment assignment: linking SEPA contributions to instalments.
 *
 * @group headless
 */
class SepaLinkTest extends CRM_Itemmanager_Test_SepaTestCase {

  public function testOverviewPutsSepaContributionNextToInstalmentOfItsMonth(): void {
    $rate = $this->rate($this->day(2, 1), 100);
    $sdd = $this->sdd($this->day(2, 5), 100);

    $rows = $this->service()->getOverview();
    $this->assertCount(1, $rows);
    $row = $rows[0];
    $this->assertSame(substr($this->day(2), 0, 7), $row['month']);
    $this->assertSame([$rate], array_keys($row['rates']));
    $this->assertSame([$sdd], array_keys($row['sdds']));
    $this->assertFalse($row['sdds'][$sdd]['is_linked']);
    $this->assertEquals(100.0, $row['open']);
    $this->assertEquals(100.0, $row['available']);
    $this->assertEquals(100.0, $row['total']);
    $this->assertTrue($row['linkable']);
    $this->assertFalse($row['linked']);

    $summary = $this->service()->getSummary();
    $this->assertSame('linkable', $summary['state']);
    $this->assertSame(1, $summary['exact_rows']);
    $this->assertEquals(100.0, $summary['exact_amount']);
  }

  public function testLinkRowBooksPaymentAndKeepsBillingDate(): void {
    $rateDate = $this->day(2, 1);
    $rate = $this->rate($rateDate, 100);
    $sdd = $this->sdd($this->day(2, 5), 100);
    $service = $this->service();
    $key = (string) $service->getOverview()[0]['key'];

    $result = $service->linkRow($key);
    $this->assertSame(['linked' => 1, 'unlinked' => 0, 'errors' => []], $result);

    $this->assertSame('Completed', $this->statusName($rate));
    $this->assertSame($rateDate, $this->contributionField($rate, 'receive_date'), 'the instalment keeps its billing date');
    $payments = $this->payments($rate);
    $this->assertCount(1, $payments);
    $this->assertEquals(100.0, $payments[0]['amount']);
    $this->assertSame(
      'SDD@' . $this->mandateReference . '#finance#' . $this->financialTypeId . '#contribution#' . $sdd . '#rate#' . $rate,
      $payments[0]['trxn_id']);
    $this->assertMatchesRegularExpression(SepaLink::TRXN_PATTERN, $payments[0]['trxn_id']);
    $this->assertSame(substr($this->day(2, 5), 0, 10), substr($payments[0]['date'], 0, 10), 'paid on the day of the direct debit');

    $row = $this->service()->getOverview()[0];
    $this->assertTrue($row['linked']);
    $this->assertFalse($row['linkable']);
    $this->assertTrue($row['sdds'][$sdd]['is_linked']);
    $this->assertEquals(0.0, $row['sdds'][$sdd]['remaining']);
    $summary = $this->service()->getSummary();
    $this->assertSame('done', $summary['state']);
    $this->assertEquals(100.0, $summary['linked_amount']);

    // a second attempt finds nothing to do
    $again = $this->service()->linkRow($key);
    $this->assertSame(0, $again['linked']);
    $this->assertNotEmpty($again['errors']);
  }

  public function testUnlinkRowReopensInstalment(): void {
    $rateDate = $this->day(2, 1);
    $rate = $this->rate($rateDate, 100);
    $this->sdd($this->day(2, 5), 100);
    $service = $this->service();
    $key = (string) $service->getOverview()[0]['key'];
    $service->linkRow($key);

    $result = $this->service()->unlinkRow($key);
    $this->assertSame(1, $result['unlinked']);
    $this->assertSame([], $result['errors']);
    $this->assertSame('Pending', $this->statusName($rate));
    $this->assertSame($rateDate, $this->contributionField($rate, 'receive_date'));
    $this->assertNull($this->contributionField($rate, 'trxn_id'));
    $this->assertSame([], $this->payments($rate));
    $this->assertSame('linkable', $this->service()->getSummary()['state'], 'can be linked anew');
  }

  /** E-6: the price of a linked instalment goes down, afterwards the payment is removed. */
  public function testUnlinkingAnInstalmentWithPendingRefund(): void {
    $rate = $this->rate($this->day(2, 1), 100);
    $first = $this->sdd($this->day(2, 5), 60);
    $second = $this->sdd($this->day(1, 5), 40);
    $this->assertSame(2, $this->service()->crossLink([$rate], [$first, $second])['linked']);
    $lineId = (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_line_item WHERE contribution_id = %1', [1 => [$rate, 'Integer']]);
    CRM_Itemmanager_Service_LineItemChange::apply($lineId, ['unit_price' => 60.0]);
    $this->assertSame('Pending refund', $this->statusName($rate));

    // without the second payment it is exactly paid
    $payment = CRM_Core_DAO::singleValueQuery("SELECT ft.id FROM civicrm_financial_trxn ft WHERE ft.trxn_id LIKE %1", [1 => ["%#contribution#$second#%", 'String']]);
    civicrm_api3('Payment', 'delete', ['id' => $payment]);
    $service = $this->service();
    $loaded = (new ReflectionProperty($service, 'rates'));
    $service->getOverview();
    (new ReflectionMethod($service, 'reopen'))->invoke($service, $loaded->getValue($service)[$rate]);
    $this->assertSame('Completed', $this->statusName($rate));

    CRM_Itemmanager_Service_LineItemChange::apply($lineId, ['unit_price' => 50.0]);
    $this->assertSame('Pending refund', $this->statusName($rate));
    $this->service()->unlinkAll();
    $this->assertSame('Pending', $this->statusName($rate), 'open again without payment');
    $this->assertEquals(50.0, $this->service()->getOverview()[0]['open'], 'can be linked anew');
  }

  public function testUnknownRowIsReported(): void {
    $this->rate($this->day(2, 1), 100);
    $this->assertNotEmpty($this->service()->linkRow('gibt-es-nicht')['errors']);
    $this->assertNotEmpty($this->service()->unlinkRow('gibt-es-nicht')['errors']);
  }

  public function testDifferingAmountNeedsReviewAndIsSkippedByExactLinking(): void {
    $rate = $this->rate($this->day(2, 1), 100);
    $this->sdd($this->day(2, 5), 80);

    $summary = $this->service()->getSummary();
    $this->assertSame('review', $summary['state']);
    $this->assertSame(1, $summary['differ_rows']);
    $this->assertEquals(80.0, $summary['differ_amount']);

    $exact = $this->service()->linkAll(TRUE);
    $this->assertSame(0, $exact['linked']);
    $this->assertSame('Pending', $this->statusName($rate));

    $all = $this->service()->linkAll(FALSE);
    $this->assertSame(1, $all['linked']);
    $this->assertSame('Partially paid', $this->statusName($rate));
    $row = $this->service()->getOverview()[0];
    $this->assertEquals(20.0, $row['open'], 'the instalment stays partly open');
    $this->assertSame('open', $this->service()->getSummary()['state']);
  }

  public function testLinkAllLinksEveryMatchingMonthAndRespectsMonthFilter(): void {
    $old = $this->rate($this->day(3, 1), 100);
    $new = $this->rate($this->day(2, 1), 100);
    $this->sdd($this->day(3, 5), 100);
    $this->sdd($this->day(2, 5), 100);
    $month = substr($this->day(2), 0, 7);

    $result = $this->service()->linkAll(TRUE, $month, $month);
    $this->assertSame(1, $result['linked']);
    $this->assertSame('Pending', $this->statusName($old));
    $this->assertSame('Completed', $this->statusName($new));

    $result = $this->service()->linkAll(TRUE);
    $this->assertSame(1, $result['linked']);
    $this->assertSame('Completed', $this->statusName($old));

    // unlink only the older month
    $oldMonth = substr($this->day(3), 0, 7);
    $result = $this->service()->unlinkAll($oldMonth, $oldMonth);
    $this->assertSame(1, $result['unlinked']);
    $this->assertSame('Pending', $this->statusName($old));
    $this->assertSame('Completed', $this->statusName($new));

    $result = $this->service()->unlinkAll();
    $this->assertSame(1, $result['unlinked']);
    $this->assertSame('Pending', $this->statusName($new));
  }

  public function testOpenInstalmentWithoutSepaMoney(): void {
    $this->rate($this->day(2, 1), 100);
    $summary = $this->service()->getSummary();
    $this->assertSame('open', $summary['state']);
    $this->assertSame(1, $summary['open_rows']);
    $this->assertEquals(100.0, $summary['open_amount']);
  }

  public function testNothingAtAll(): void {
    $this->assertSame('none', $this->service()->getSummary()['state']);
    $this->assertSame([], $this->service()->getOverview());
  }

  /** An instalment of a price field value with the given duration unit; every unit needs a value of its own. */
  private function rateOf(int $type, int $value, string $date, float $amount): int {
    $id = $this->rate($date, $amount);
    $valueId = $this->seedIds['price_field_value'][$value];
    if (!CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_itemmanager_settings WHERE price_field_value_id = %1', [1 => [$valueId, 'Integer']])) {
      CRM_Core_DAO::executeQuery("INSERT INTO civicrm_itemmanager_periods (price_set_id, period_start_on, periods, period_type, reverse) VALUES (%1, '2026-04-01', 1, %2, 0)",
        [1 => [$this->seedIds['price_set'][0], 'Integer'], 2 => [$type, 'Integer']]);
      CRM_Core_DAO::executeQuery('INSERT INTO civicrm_itemmanager_settings (price_field_value_id, itemmanager_periods_id, `ignore`, extend, novitiate, enable_period_exception) VALUES (%1, LAST_INSERT_ID(), 0, 0, 0, 0)',
        [1 => [$valueId, 'Integer']]);
    }
    CRM_Core_DAO::executeQuery('UPDATE civicrm_line_item SET price_field_value_id = %1 WHERE contribution_id = %2', [1 => [$valueId, 'Integer'], 2 => [$id, 'Integer']]);
    return $id;
  }

  /** @return int[] SEPA contributions shown next to the instalment */
  private function sddsOf(int $rate): array {
    foreach ($this->service()->getOverview() as $row) {
      if (isset($row['rates'][$rate])) {
        return array_keys($row['sdds']);
      }
    }
    $this->fail('the instalment is not shown');
  }

  /** The year of an instalment begins with its month: collections until March belong to the instalment of the April before. */
  public function testYearlyInstalmentCoversTheSeasonNotTheCalendarYear(): void {
    $year = CRM_Itemmanager_PeriodType::YEAR;
    $old = $this->rateOf($year, 0, '2026-04-01', 1200);
    $new = $this->rateOf($year, 0, '2027-04-01', 1200);
    $may = $this->sdd('2026-05-04', 100);
    $march = $this->sdd('2027-03-01', 100);
    $april = $this->sdd('2027-04-01', 100);
    $this->assertSame([$may, $march], $this->sddsOf($old));
    $this->assertSame([$april], $this->sddsOf($new));

    // an instalment which begins later in the season takes the collections from then on
    $added = $this->rateOf($year, 0, '2026-07-01', 600);
    $this->assertSame([$may], $this->sddsOf($old));
    $this->assertSame([$march], $this->sddsOf($added));
  }

  public function testQuarterBeginsWithTheMonthOfTheInstalment(): void {
    $first = $this->rateOf(CRM_Itemmanager_PeriodType::QUARTER, 0, '2026-11-01', 300);
    $second = $this->rateOf(CRM_Itemmanager_PeriodType::QUARTER, 0, '2027-02-01', 300);
    $january = $this->sdd('2027-01-04', 100);
    $april = $this->sdd('2027-04-30', 100);
    $may = $this->sdd('2027-05-03', 100);
    $this->assertSame([$january], $this->sddsOf($first));
    $this->assertSame([$april], $this->sddsOf($second));
    $free = array_values(array_filter($this->service()->getOverview(), fn($row) => !$row['rates']));
    $this->assertCount(1, $free);
    $this->assertSame([$may], array_keys($free[0]['sdds']));
    $this->service()->linkRow('2026-11-P3');
    $this->assertEquals(100.0, array_sum(array_column($this->payments($first), 'amount')));
  }

  /** Week 4 and April are not the same period. */
  public function testWeeklyAndMonthlyInstalmentsStayApart(): void {
    $week = $this->rateOf(CRM_Itemmanager_PeriodType::WEEK, 0, '2028-01-24', 25);
    $month = $this->rateOf(CRM_Itemmanager_PeriodType::MONTH, 1, '2028-04-01', 100);
    $january = $this->sdd('2028-01-26', 25);
    $april = $this->sdd('2028-04-03', 100);
    $this->assertSame([$january], $this->sddsOf($week));
    $this->assertSame([$april], $this->sddsOf($month));
  }

  public function testSepaMoneyWithoutInstalmentGetsRowOfItsOwn(): void {
    $this->rate($this->day(3, 1), 100);
    $sdd = $this->sdd($this->day(1, 5), 100);

    $rows = $this->service()->getOverview();
    $this->assertCount(2, $rows);
    $this->assertSame('sdd-' . substr($this->day(1), 0, 7), $rows[1]['key']);
    $this->assertSame([], $rows[1]['rates']);
    $this->assertSame([$sdd], array_keys($rows[1]['sdds']));
    $this->assertFalse($rows[1]['linkable']);

    $summary = $this->service()->getSummary();
    $this->assertSame('review', $summary['state']);
    $this->assertSame(1, $summary['free_sdds']);
    $this->assertEquals(100.0, $summary['free_amount']);
    $this->assertSame(1, $summary['open_rows']);
  }

  public function testMonthFilterAndOnlyOpen(): void {
    $this->rate($this->day(3, 1), 100);
    $this->rate($this->day(2, 1), 100);
    $this->sdd($this->day(3, 5), 100);
    $this->service()->linkAll(TRUE);

    $this->assertCount(2, $this->service()->getOverview());
    $open = $this->service()->getOverview(TRUE);
    $this->assertCount(1, $open, 'paid instalments are hidden');
    $this->assertSame(substr($this->day(2), 0, 7), $open[0]['month']);
    $month = substr($this->day(3), 0, 7);
    $this->assertCount(1, $this->service()->getOverview(FALSE, FALSE, $month, $month));
  }

  public function testOnlyPastHidesFutureMonths(): void {
    $future = date('Y-m-01 00:00:00', strtotime('first day of +2 months'));
    $this->rate($future, 100);
    $this->rate($this->day(1, 1), 100);
    $this->assertCount(2, $this->service()->getOverview());
    $this->assertCount(1, $this->service()->getOverview(FALSE, TRUE));
  }

  public function testPendingSepaContributionIsNoPayment(): void {
    $rate = $this->rate($this->day(2, 1), 100);
    $sdd = $this->sdd($this->day(2, 5), 100, 'Pending');

    $row = $this->service()->getOverview()[0];
    $this->assertFalse($row['linkable']);
    $this->assertEquals(0.0, $row['available']);
    $result = $this->service()->crossLink([$rate], [$sdd]);
    $this->assertSame(0, $result['linked']);
    $this->assertNotEmpty($result['errors']);
    $this->assertSame('Pending', $this->statusName($rate));
  }

  public function testCrossLinkRejectsInvalidSelections(): void {
    $r1 = $this->rate($this->day(3, 1), 100);
    $r2 = $this->rate($this->day(2, 1), 100);
    $s1 = $this->sdd($this->day(3, 5), 100);
    $s2 = $this->sdd($this->day(2, 5), 100);
    $service = $this->service();

    $this->assertNotEmpty($service->crossLink([], [$s1])['errors'], 'both sides are needed');
    $this->assertNotEmpty($service->crossLink([$r1], [])['errors']);
    $this->assertNotEmpty($service->crossLink([$r1, $r2], [$s1, $s2])['errors'], 'n:m is not allowed');
    $this->assertNotEmpty($service->preview([], [$s1])['errors']);
    $this->assertNotEmpty($service->preview([$r1, $r2], [$s1, $s2])['errors']);

    // ids of another contact
    $other = $this->createMember('Anderes', 'Mitglied');
    $otherMembership = $this->createMembership($other);
    $foreignRate = $this->rate($this->day(2, 1), 100, $other, $otherMembership);
    $result = $service->crossLink([$foreignRate], [$s1]);
    $this->assertSame(0, $result['linked']);
    $this->assertNotEmpty($result['errors']);
    $this->assertSame('Pending', $this->statusName($foreignRate));
    $this->assertSame('Pending', $this->statusName($r1));
  }

  public function testCrossLinkOneDirectDebitPaysTwoInstalmentsOldestFirst(): void {
    $r1 = $this->rate($this->day(3, 1), 100);
    $r2 = $this->rate($this->day(2, 1), 100);
    $sdd = $this->sdd($this->day(1, 5), 150);

    $preview = $this->service()->preview([$r2, $r1], [$sdd]);
    $this->assertSame([], $preview['errors']);
    $this->assertEquals([
      ['rate_id' => $r1, 'sdd_id' => $sdd, 'amount' => 100.0],
      ['rate_id' => $r2, 'sdd_id' => $sdd, 'amount' => 50.0],
    ], $preview['steps']);
    $this->assertSame('Pending', $this->statusName($r1), 'the preview books nothing');

    $result = $this->service()->crossLink([$r2, $r1], [$sdd]);
    $this->assertSame(2, $result['linked']);
    $this->assertSame('Completed', $this->statusName($r1));
    $this->assertSame('Partially paid', $this->statusName($r2));

    $figures = $this->service()->getFigures();
    $byRate = array_column($figures['rates'], NULL, 'rate_id');
    $this->assertEquals(0.0, $byRate[$r1]['open']);
    $this->assertEquals(50.0, $byRate[$r2]['open']);
    $this->assertEquals([['sdd_id' => $sdd, 'amount' => 50.0]], $byRate[$r2]['linked_to']);
    $this->assertEquals(0.0, $figures['sdds'][0]['remaining']);

    $this->assertNotEmpty($this->service()->preview([$r1], [$sdd])['errors'], 'nothing left to link');
  }

  public function testCrossLinkTwoDirectDebitsPayOneInstalment(): void {
    $rate = $this->rate($this->day(3, 1), 100);
    $s1 = $this->sdd($this->day(2, 5), 60);
    $s2 = $this->sdd($this->day(1, 5), 60);

    $result = $this->service()->crossLink([$rate], [$s1, $s2]);
    $this->assertSame(2, $result['linked']);
    $this->assertSame('Completed', $this->statusName($rate));
    $payments = $this->payments($rate);
    $this->assertEquals([60.0, 40.0], array_column($payments, 'amount'), 'never more than the instalment has open');
    $figures = array_column($this->service()->getFigures()['sdds'], 'remaining', 'sdd_id');
    $this->assertEquals(0.0, $figures[$s1]);
    $this->assertEquals(20.0, $figures[$s2]);
  }

  public function testFiguresCarryNoNamesAndRespectMonths(): void {
    $rate = $this->rate($this->day(3, 1), 100);
    $this->sdd($this->day(2, 5), 100);
    $month = substr($this->day(3), 0, 7);

    $figures = $this->service()->getFigures($month, $month);
    $this->assertCount(1, $figures['rates']);
    $this->assertCount(0, $figures['sdds']);
    $this->assertSame($rate, $figures['rates'][0]['rate_id']);
    $this->assertSame(substr($this->day(3, 1), 0, 10), $figures['rates'][0]['date']);
    $this->assertSame('Pending', $figures['rates'][0]['status']);
    $json = json_encode($this->service()->getFigures());
    $this->assertStringNotContainsString('Mitglied', $json);
    $this->assertStringNotContainsString($this->mandateReference, $json);
    $this->assertStringNotContainsString('DE02', $json);
  }

  public function testOtherContactsAndTestContributionsAreInvisible(): void {
    $other = $this->createMember('Anderes', 'Mitglied');
    $otherMembership = $this->createMembership($other);
    $this->rate($this->day(2, 1), 100, $other, $otherMembership);
    [$otherRecur] = $this->createMandate($other);
    $this->sdd($this->day(2, 5), 100, 'Completed', $other, $otherRecur);
    $test = $this->sdd($this->day(2, 6), 100);
    CRM_Core_DAO::executeQuery("UPDATE civicrm_contribution SET is_test = 1 WHERE id = $test");

    $this->assertSame('none', $this->service()->getSummary()['state']);
    $this->assertSame('linkable', $this->service($other)->getSummary()['state']);
  }

  public function testFinancialTypesComeFromManagedPriceFieldValues(): void {
    $this->assertSame([], SepaLink::getFinancialTypes(), 'nothing managed yet');

    CRM_Core_DAO::executeQuery('INSERT INTO civicrm_itemmanager_periods (price_set_id, period_start_on, periods, period_type) VALUES (%1, %2, 12, 2)',
      [1 => [$this->seedIds['price_set'][0], 'Integer'], 2 => [date('Y-01-01'), 'String']]);
    $periodId = (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
    $insert = 'INSERT INTO civicrm_itemmanager_settings (price_field_value_id, itemmanager_periods_id, `ignore`, novitiate) VALUES (%1, %2, %3, %4)';
    CRM_Core_DAO::executeQuery($insert, [
      1 => [$this->seedIds['price_field_value'][0], 'Integer'], 2 => [$periodId, 'Integer'], 3 => [0, 'Integer'], 4 => [0, 'Integer'],
    ]);
    $types = SepaLink::getFinancialTypes();
    $this->assertSame([$this->seedIds['financial_type'][0] => 'Membership VAT 19'], $types);

    // ignored and not a novitiate: no section
    CRM_Core_DAO::executeQuery('UPDATE civicrm_itemmanager_settings SET `ignore` = 1, novitiate = 0');
    $this->assertSame([], SepaLink::getFinancialTypes());
    CRM_Core_DAO::executeQuery('UPDATE civicrm_itemmanager_settings SET `ignore` = 1, novitiate = 1');
    $this->assertCount(1, SepaLink::getFinancialTypes());
  }

}
