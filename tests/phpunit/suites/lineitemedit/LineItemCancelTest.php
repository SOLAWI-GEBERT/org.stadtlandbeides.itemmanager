<?php

/**
 * Cancelling a line item: the item is set to zero, the contribution follows,
 * and the membership is only cancelled with its last active item.
 *
 * @group headless
 */
class LineItemCancelTest extends CRM_Itemmanager_Test_MembershipSeededTestCase {

  protected function contributionId(): int {
    return (int) $this->seedIds['order'][0];
  }

  protected function seededLineItem(): array {
    return civicrm_api3('LineItem', 'getsingle', [
      'contribution_id' => $this->contributionId(),
      'options' => ['limit' => 1],
    ]);
  }

  protected function form(int $lineItemId): CRM_Itemmanager_Form_LineItemCancel {
    $form = new CRM_Itemmanager_Form_LineItemCancel();
    $form->_id = $lineItemId;
    $form->assignFormVariables();
    return $form;
  }

  protected function membershipStatus(int $membershipId): string {
    return (string) CRM_Core_DAO::singleValueQuery(
      'SELECT s.name FROM civicrm_membership m JOIN civicrm_membership_status s ON s.id = m.status_id WHERE m.id = %1',
      [1 => [$membershipId, 'Integer']]);
  }

  protected function contributionTotal(): float {
    return (float) CRM_Core_DAO::singleValueQuery('SELECT total_amount FROM civicrm_contribution WHERE id = %1',
      [1 => [$this->contributionId(), 'Integer']]);
  }

  public function testFormLoadsLineItemAndKnowsWhetherItIsTheOnlyOne(): void {
    $lineItem = $this->seededLineItem();
    $form = $this->form((int) $lineItem['id']);
    $this->assertSame((int) $lineItem['id'], (int) $form->_lineitemInfo['id']);
    $this->assertSame($this->contributionId(), (int) $form->_prevContributionID);
  }

  public function testCancellingTheOnlyItemZeroesContributionAndCancelsMembership(): void {
    $lineItem = $this->seededLineItem();
    $membershipId = (int) $lineItem['entity_id'];
    $this->assertSame('civicrm_membership', $lineItem['entity_table']);
    $this->assertNotSame('Cancelled', $this->membershipStatus($membershipId));

    $this->form((int) $lineItem['id'])->postProcess();

    $after = civicrm_api3('LineItem', 'getsingle', ['id' => $lineItem['id']]);
    $this->assertEquals(0.0, (float) $after['qty']);
    $this->assertEquals(0.0, (float) $after['line_total']);
    $this->assertEquals(0.0, (float) ($after['tax_amount'] ?? 0));
    $this->assertEquals(0.0, $this->contributionTotal(), 'the contribution follows its items');
    $this->assertSame('Cancelled', $this->membershipStatus($membershipId));
  }

  public function testMembershipStaysWhileAnotherItemIsActive(): void {
    $lineItem = $this->seededLineItem();
    $membershipId = (int) $lineItem['entity_id'];
    $statusBefore = $this->membershipStatus($membershipId);
    // a second active item of the same membership on a later instalment
    $later = civicrm_api3('Contribution', 'create', [
      'contact_id' => $this->seedIds['member_contact'][0],
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'total_amount' => 100,
      'is_test' => 1,
      'contribution_status_id' => 'Pending',
      'skipLineItem' => 1,
    ]);
    civicrm_api3('LineItem', 'create', [
      'entity_table' => 'civicrm_membership',
      'entity_id' => $membershipId,
      'contribution_id' => $later['id'],
      'price_field_id' => $lineItem['price_field_id'],
      'price_field_value_id' => $lineItem['price_field_value_id'],
      'label' => 'Folgerate',
      'qty' => 1,
      'unit_price' => 100,
      'line_total' => 100,
      'financial_type_id' => $this->seedIds['financial_type'][0],
    ]);

    $this->form((int) $lineItem['id'])->postProcess();

    $this->assertEquals(0.0, (float) civicrm_api3('LineItem', 'getvalue', ['id' => $lineItem['id'], 'return' => 'line_total']));
    $this->assertSame($statusBefore, $this->membershipStatus($membershipId), 'another instalment still carries the membership');
  }

  private function addInstalment(array $lineItem, array $contribution = []): int {
    $id = (int) civicrm_api3('Contribution', 'create', $contribution + [
      'contact_id' => $this->seedIds['member_contact'][0], 'financial_type_id' => $lineItem['financial_type_id'],
      'total_amount' => 100, 'receive_date' => date('Y-m-d', strtotime('+1 month')), 'contribution_status_id' => 'Pending', 'skipLineItem' => 1,
    ])['id'];
    civicrm_api3('MembershipPayment', 'create', ['membership_id' => $lineItem['entity_id'], 'contribution_id' => $id]);
    CRM_Core_DAO::executeQuery("INSERT INTO civicrm_line_item (entity_table, entity_id, contribution_id, price_field_id, price_field_value_id, label, qty, unit_price, line_total, financial_type_id)
      SELECT entity_table, entity_id, %1, price_field_id, price_field_value_id, label, 1, 100, 100, financial_type_id FROM civicrm_line_item WHERE id = %2",
      [1 => [$id, 'Integer'], 2 => [$lineItem['id'], 'Integer']]);
    return $id;
  }

  private function contribution(int $id): array {
    $row = CRM_Core_DAO::executeQuery('SELECT total_amount, contribution_status_id FROM civicrm_contribution WHERE id = %1', [1 => [$id, 'Integer']])->fetchAll()[0];
    return [(float) $row['total_amount'], CRM_Core_PseudoConstant::getName('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $row['contribution_status_id'])];
  }

  private function lines(int $contributionId): array {
    return CRM_Core_DAO::executeQuery('SELECT * FROM civicrm_line_item WHERE contribution_id = %1 ORDER BY id', [1 => [$contributionId, 'Integer']])->fetchAll();
  }

  private function booked(int $lineId): float {
    return (float) CRM_Core_DAO::singleValueQuery("SELECT SUM(amount) FROM civicrm_financial_item WHERE entity_table = 'civicrm_line_item' AND entity_id = %1", [1 => [$lineId, 'Integer']]);
  }

  private function scan(array $input): array {
    ob_start();
    try {
      (new \ReflectionMethod(CRM_Itemmanager_Page_FutureContributionScanStub::class, 'handleUpdate'))
        ->invoke(new CRM_Itemmanager_Page_FutureContributionScanStub(), (int) $this->seedIds['member_contact'][0], ['basis' => 'priceset'] + $input);
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $this->assertSame([], $e->errorData['errors']);
      return $e->errorData;
    }
    finally {
      ob_end_clean();
    }
    $this->fail('no answer');
  }

  /** H22: the template items of Membership Extras belong to no contribution; they neither keep the membership nor get lost. */
  public function testTemplateItemsAndCancelledInstalmentsDoNotKeepTheMembership(): void {
    $lineItem = $this->seededLineItem();
    $membershipId = (int) $lineItem['entity_id'];
    $cancelled = $this->addInstalment($lineItem);
    $this->assertFalse(CRM_Itemmanager_Service_LineItemCancel::endsMembership($lineItem));
    CRM_Core_DAO::executeQuery('UPDATE civicrm_contribution SET contribution_status_id = %1 WHERE id = %2', [
      1 => [CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Cancelled'), 'Integer'], 2 => [$cancelled, 'Integer']]);
    CRM_Core_DAO::executeQuery("INSERT INTO civicrm_line_item (entity_table, entity_id, contribution_id, price_field_id, price_field_value_id, label, qty, unit_price, line_total, financial_type_id)
      SELECT entity_table, entity_id, NULL, price_field_id, price_field_value_id, 'Template', 1, 100, 100, financial_type_id FROM civicrm_line_item WHERE id = %1", [1 => [$lineItem['id'], 'Integer']]);
    $template = (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
    $this->assertTrue(CRM_Itemmanager_Service_LineItemCancel::endsMembership($lineItem));

    $this->form((int) $lineItem['id'])->postProcess();

    $this->assertSame('Cancelled', $this->membershipStatus($membershipId));
    $this->assertEquals(1, CRM_Core_DAO::singleValueQuery('SELECT is_override FROM civicrm_membership WHERE id = %1', [1 => [$membershipId, 'Integer']]));
    $this->assertEquals(100, CRM_Core_DAO::singleValueQuery('SELECT line_total FROM civicrm_line_item WHERE id = %1', [1 => [$template, 'Integer']]));
    $this->assertSame([100.0, 'Cancelled'], $this->contribution($cancelled));
  }

  public function testCancellingAPaidItemWaitsForTheRefund(): void {
    $lineItem = $this->seededLineItem();
    civicrm_api3('Payment', 'create', ['contribution_id' => $this->contributionId(), 'total_amount' => 100]);
    $this->form((int) $lineItem['id'])->postProcess();
    $this->assertSame([0.0, 'Pending refund'], $this->contribution($this->contributionId()));
    $this->assertSame(0.0, $this->booked((int) $lineItem['id']));
    $this->assertSame('Cancelled', $this->membershipStatus((int) $lineItem['entity_id']));
  }

  /** The future scan cancels and sets to 0 like the form. */
  public function testFutureScanCancelsLikeTheForm(): void {
    $lineItem = $this->seededLineItem();
    $membershipId = (int) $lineItem['entity_id'];
    $second = $this->addInstalment($lineItem);
    $status = $this->membershipStatus($membershipId);

    $this->assertSame(1, $this->scan(['cancellist' => [$this->lines($second)[0]['id']]])['cancelled']);
    $this->assertSame([0.0, 'Pending'], $this->contribution($second));
    $this->assertSame($status, $this->membershipStatus($membershipId));

    $this->assertSame(1, $this->scan(['syncqtylist' => [['line_id' => $lineItem['id'], 'target_qty' => 0]]])['synced']);
    $this->assertSame([0.0, 'Pending'], $this->contribution($this->contributionId()));
    $this->assertSame('Cancelled', $this->membershipStatus($membershipId));
  }

  /** The future scan restores a cancelled item and adds a missing one: status and payment plan follow. */
  public function testFutureScanRestoresAndAdds(): void {
    $lineItem = $this->seededLineItem();
    $recurId = (int) civicrm_api3('ContributionRecur', 'create', [
      'contact_id' => $this->seedIds['member_contact'][0], 'amount' => 100, 'frequency_interval' => 1, 'frequency_unit' => 'month', 'installments' => 2,
    ])['id'];
    $second = $this->addInstalment($lineItem);
    CRM_Core_DAO::executeQuery('UPDATE civicrm_contribution SET contribution_recur_id = %1 WHERE id = %2', [1 => [$recurId, 'Integer'], 2 => [$second, 'Integer']]);
    $line = (int) $this->lines($second)[0]['id'];
    civicrm_api3('Payment', 'create', ['contribution_id' => $second, 'total_amount' => 100]);
    CRM_Itemmanager_Service_LineItemChange::apply($line, ['qty' => 0]);
    $this->assertSame([0.0, 'Pending refund'], $this->contribution($second));
    CRM_Core_DAO::executeQuery('UPDATE civicrm_line_item SET unit_price = 120, line_total = 120 WHERE id = %1', [1 => [$lineItem['id'], 'Integer']]);
    $add = ['addlist' => [['contribution_id' => $second, 'price_field_value_id' => $lineItem['price_field_value_id']]]];

    $this->assertSame(1, $this->scan($add)['added']);
    $this->assertCount(1, $this->lines($second), 'restored, not added a second time');
    $this->assertSame([120.0, 'Partially paid'], $this->contribution($second));
    $this->assertSame(120.0, $this->booked($line));
    $planAmount = fn() => (float) CRM_Core_DAO::singleValueQuery('SELECT amount FROM civicrm_contribution_recur WHERE id = %1', [1 => [$recurId, 'Integer']]);
    $this->assertSame(120.0, $planAmount());
    $this->assertSame(0, $this->scan($add)['added'], 'already there');

    // the item is missing completely
    CRM_Core_DAO::executeQuery('DELETE FROM civicrm_line_item WHERE id = %1', [1 => [$line, 'Integer']]);
    CRM_Core_DAO::executeQuery('UPDATE civicrm_line_item SET unit_price = 100, line_total = 100 WHERE id = %1', [1 => [$lineItem['id'], 'Integer']]);
    $this->assertSame(1, $this->scan($add)['added']);
    $added = $this->lines($second);
    $this->assertCount(1, $added);
    $this->assertEquals([1, 100, 100, $lineItem['entity_id'], 'civicrm_membership'],
      [$added[0]['qty'], $added[0]['unit_price'], $added[0]['line_total'], $added[0]['entity_id'], $added[0]['entity_table']]);
    $this->assertSame([100.0, 'Completed'], $this->contribution($second));
    $this->assertSame(100.0, $this->booked((int) $added[0]['id']));
    $this->assertSame(100.0, $planAmount());
  }

}
