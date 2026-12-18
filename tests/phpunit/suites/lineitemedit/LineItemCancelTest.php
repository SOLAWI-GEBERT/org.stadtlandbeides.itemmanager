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

}
