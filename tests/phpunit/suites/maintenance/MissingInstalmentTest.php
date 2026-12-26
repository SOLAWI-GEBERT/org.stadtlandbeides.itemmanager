<?php

/**
 * Creating instalments which are missing in a payment plan (maintenance, future scan).
 *
 * @group headless
 */
class CRM_Itemmanager_Test_MissingInstalmentTest extends CRM_Itemmanager_Test_MembershipSeededTestCase {

  private int $contactId;
  private int $recurId;
  private string $year;

  /** @var int[] contribution ids of January to May */
  private array $rates = [];

  /** A plan of five instalments with two line items each, starting next January. */
  public function setUp(): void {
    parent::setUp();
    $this->contactId = (int) $this->seedIds['member_contact'][0];
    $first = (int) $this->seedIds['order'][0];
    $membershipId = (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_membership WHERE contact_id = %1', [1 => [$this->contactId, 'Integer']]);
    $this->year = date('Y', strtotime('+1 year'));

    CRM_Core_DAO::executeQuery('INSERT INTO civicrm_itemmanager_periods (price_set_id, period_start_on, periods, period_type, reverse) VALUES (%1, %2, 5, 2, 0)',
      [1 => [$this->seedIds['price_set'][0], 'Integer'], 2 => ["{$this->year}-01-01", 'String']]);
    $periodId = (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
    $recur = civicrm_api3('ContributionRecur', 'create', [
      'contact_id' => $this->contactId, 'amount' => 100, 'currency' => 'USD', 'frequency_unit' => 'month', 'frequency_interval' => 1,
      'installments' => 12, 'cycle_day' => 1, 'is_test' => 1, 'financial_type_id' => $this->seedIds['financial_type'][0],
      'payment_instrument_id' => 'EFT', 'contribution_status_id' => 'In Progress', 'start_date' => date('Y-01-01', strtotime('-1 year')),
    ]);
    CRM_Core_DAO::executeQuery('UPDATE civicrm_contribution SET contribution_recur_id = %1 WHERE id = %2', [1 => [$recur['id'], 'Integer'], 2 => [$first, 'Integer']]);

    $renewal = new CRM_Itemmanager_Logic_RenewalMultipleInstallmentPlan($membershipId, $first, 5, "{$this->year}-01-01", 2, FALSE);
    foreach ([0, 1] as $i) {
      CRM_Core_DAO::executeQuery('INSERT INTO civicrm_itemmanager_settings (price_field_value_id, itemmanager_periods_id, `ignore`, extend, novitiate, enable_period_exception) VALUES (%1, %2, 0, 0, 0, 0)',
        [1 => [$this->seedIds['price_field_value'][$i], 'Integer'], 2 => [$periodId, 'Integer']]);
      $renewal->addLineItemPrototype((int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()'), $i + 1);
    }
    $renewal->run();
    $this->rates = [];
    $dao = CRM_Core_DAO::executeQuery('SELECT id, contribution_recur_id FROM civicrm_contribution WHERE contact_id = %1 AND id <> %2 ORDER BY receive_date',
      [1 => [$this->contactId, 'Integer'], 2 => [$first, 'Integer']]);
    while ($dao->fetch()) {
      $this->rates[] = (int) $dao->id;
      $this->recurId = (int) $dao->contribution_recur_id;
    }
    $this->assertCount(5, $this->rates);
  }

  private function date(int $month): string {
    return sprintf('%s-%02d-01', $this->year, $month);
  }

  private function delete(int $month): void {
    civicrm_api3('Contribution', 'delete', ['id' => $this->rates[$month - 1]]);
  }

  private function gaps(): array {
    return array_column(CRM_Itemmanager_Util::findMissingInstalments($this->contactId, $this->date(1)), 'expected_date');
  }

  private function row(string $query, int $id): array {
    $dao = CRM_Core_DAO::executeQuery($query, [1 => [$id, 'Integer']]);
    $rows = [];
    while ($dao->fetch()) {
      $rows[] = $dao->toArray();
    }
    return $rows;
  }

  /** Everything of an instalment which the copy has to share with its neighbour. */
  private function content(int $id): array {
    return [
      $this->row('SELECT contact_id, contribution_recur_id, financial_type_id, payment_instrument_id, currency, total_amount, net_amount, tax_amount, contribution_status_id, is_pay_later, is_test FROM civicrm_contribution WHERE id = %1', $id),
      $this->row('SELECT entity_table, entity_id, price_field_id, price_field_value_id, label, qty, unit_price, line_total, tax_amount, financial_type_id, membership_num_terms FROM civicrm_line_item WHERE contribution_id = %1 ORDER BY id', $id),
      $this->row('SELECT membership_id FROM civicrm_membership_payment WHERE contribution_id = %1', $id),
      $this->row("SELECT fi.amount, fi.status_id, fi.financial_account_id FROM civicrm_financial_item fi INNER JOIN civicrm_line_item li ON li.id = fi.entity_id AND fi.entity_table = 'civicrm_line_item' WHERE li.contribution_id = %1 ORDER BY fi.id", $id),
      $this->row("SELECT eft.amount, ft.total_amount, ft.is_payment FROM civicrm_entity_financial_trxn eft INNER JOIN civicrm_financial_trxn ft ON ft.id = eft.financial_trxn_id WHERE eft.entity_table = 'civicrm_contribution' AND eft.entity_id = %1 ORDER BY ft.id", $id),
    ];
  }

  public function testCreatesTheMissingInstalmentLikeItsNeighbour(): void {
    $this->delete(3);
    $this->assertSame([$this->date(3)], $this->gaps());

    $id = CRM_Itemmanager_Util_MissingInstalment::create($this->contactId, $this->recurId, $this->date(3));

    $this->assertGreaterThan(0, $id);
    $this->assertSame([], $this->gaps());
    $this->assertSame($this->content($this->rates[1]), $this->content($id));
    $this->assertSame($this->date(3) . ' 00:00:00', $this->row('SELECT receive_date FROM civicrm_contribution WHERE id = %1', $id)[0]['receive_date']);
  }

  public function testMembershipStatusStays(): void {
    $this->delete(3);
    $cancelled = (int) CRM_Core_DAO::singleValueQuery("SELECT id FROM civicrm_membership_status WHERE name = 'Cancelled'");
    CRM_Core_DAO::executeQuery('UPDATE civicrm_membership SET status_id = %1, is_override = 0 WHERE contact_id = %2', [1 => [$cancelled, 'Integer'], 2 => [$this->contactId, 'Integer']]);
    $this->assertGreaterThan(0, CRM_Itemmanager_Util_MissingInstalment::create($this->contactId, $this->recurId, $this->date(3)));
    $this->assertSame($cancelled, (int) CRM_Core_DAO::singleValueQuery('SELECT status_id FROM civicrm_membership WHERE contact_id = %1', [1 => [$this->contactId, 'Integer']]));
  }

  public function testASecondRequestCreatesNothing(): void {
    $this->delete(3);
    $row = ['contact_id' => $this->contactId, 'recur_id' => $this->recurId, 'expected_date' => $this->date(3)];
    $this->assertSame([1, []], CRM_Itemmanager_Util_MissingInstalment::createSelected([$row, $row]));
    $this->assertSame([0, []], CRM_Itemmanager_Util_MissingInstalment::createSelected([$row]));
  }

  public function testOnlyRealGapsOfTheContactAreFilled(): void {
    $this->delete(3);
    $other = (int) \Civi\Api4\Contact::create(FALSE)->setValues(['contact_type' => 'Individual', 'first_name' => 'Other', 'last_name' => 'Contact'])->execute()->first()['id'];
    $row = ['contact_id' => $this->contactId, 'recur_id' => $this->recurId, 'expected_date' => $this->date(3)];
    foreach ([
      [[$row], $other],
      [[['expected_date' => $this->date(2)] + $row], NULL],
      [[['expected_date' => $this->date(9)] + $row], NULL],
      [[['expected_date' => "x' OR 1"] + $row], NULL],
      [[['expected_date' => ['x']] + $row, 'x'], NULL],
    ] as [$rows, $contactId]) {
      $this->assertSame([0, []], CRM_Itemmanager_Util_MissingInstalment::createSelected($rows, $contactId));
    }
    $this->assertSame([$this->date(3)], $this->gaps());
  }

  public function testCancelledNeighbourIsNotCopied(): void {
    $this->delete(3);
    foreach ([2, 4] as $month) {
      civicrm_api3('Contribution', 'create', ['id' => $this->rates[$month - 1], 'contribution_status_id' => 'Cancelled']);
    }
    $id = CRM_Itemmanager_Util_MissingInstalment::create($this->contactId, $this->recurId, $this->date(3));
    $this->assertSame($this->content($this->rates[0]), $this->content($id));
  }

  public function testPreferredInstalmentIsCopiedForLaterGapsOnly(): void {
    // special agreement in February: only the option, one piece less
    $line = $this->row('SELECT id, unit_price FROM civicrm_line_item WHERE contribution_id = %1 ORDER BY id DESC LIMIT 1', $this->rates[1])[0];
    CRM_Core_DAO::executeQuery('UPDATE civicrm_line_item SET qty = 0, line_total = 0, tax_amount = 0 WHERE contribution_id = %1 AND id <> %2', [1 => [$this->rates[1], 'Integer'], 2 => [$line['id'], 'Integer']]);
    CRM_Core_DAO::executeQuery("UPDATE civicrm_line_item SET qty = 1, unit_price = 7, line_total = 7, tax_amount = 0, label = 'Special' WHERE id = %1", [1 => [$line['id'], 'Integer']]);
    $this->delete(1);
    $this->delete(5);

    $lines = array_column(CRM_Itemmanager_Util_MissingInstalment::find($this->contactId, $this->date(1), $this->rates[1]), 'lines', 'expected_date');
    $this->assertSame([$this->date(1), $this->date(5)], array_keys($lines));
    $this->assertSame([['label' => 'Special', 'qty' => 1.0, 'unit_price' => 7.0, 'line_total' => 7.0, 'tax_amount' => 0.0]], $lines[$this->date(5)]);

    $id = CRM_Itemmanager_Util_MissingInstalment::create($this->contactId, $this->recurId, $this->date(5), $this->rates[1]);
    $this->assertSame(['Special'], array_column($this->content($id)[1], 'label'));
    $this->assertEquals(7, $this->content($id)[0][0]['total_amount']);
  }

}
