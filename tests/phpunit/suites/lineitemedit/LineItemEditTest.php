<?php

use Civi\Test\HookInterface;
use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Form double for LineItemEdit — overrides assign() to capture template vars,
 * and exposes private methods via public wrappers.
 */
class CRM_Itemmanager_Test_LineItemEditFormDouble extends CRM_Itemmanager_Form_LineItemEdit {

  /** @var array Captured template assignments. */
  public array $assignments = [];

  /** @var array|null Submitted values to inject for postProcess testing. */
  public ?array $testSubmittedValues = NULL;

  public function assign($var, $value = NULL) {
    $this->assignments[$var] = $value;
  }

  public function getSubmittedValues(): array {
    if ($this->testSubmittedValues !== NULL) {
      return $this->testSubmittedValues;
    }
    return parent::getSubmittedValues();
  }

  public function publicAssignFormVariables(array $params = []): void {
    $this->assignFormVariables($params);
  }

  public function publicCountFutureLineItems(): int {
    $method = new \ReflectionMethod($this, 'countFutureLineItems');
    $method->setAccessible(true);
    return $method->invoke($this);
  }

  public function publicApplyToFutureContributions(array $params): void {
    $method = new \ReflectionMethod($this, 'applyToFutureContributions');
    $method->setAccessible(true);
    $method->invoke($this, $params);
  }

  public function getLineitemInfo(): array {
    return $this->_lineitemInfo;
  }

  public function getValues(): array {
    return $this->_values;
  }

  public function getIsQuickConfig(): bool {
    return $this->_isQuickConfig;
  }

  public function getPriceFieldInfo(): array {
    return $this->_priceFieldInfo;
  }
}

/**
 * Tests for LineItemEdit form.
 *
 * @group headless
 */
class CRM_Itemmanager_Test_LineItemEditTest extends CRM_Itemmanager_Test_MembershipSeededTestCase implements HookInterface {

  /** @var int[] Contribution IDs created per test. */
  protected array $contributionIds = [];

  public function tearDown(): void {
    // Clean up contributions created per test (cascade deletes line items).
    $ids = array_values(array_unique(array_filter($this->contributionIds, fn($id) => (int) $id > 0)));
    foreach ($ids as $contribId) {
      try {
        \Civi\Api4\Contribution::delete(FALSE)
          ->addWhere('id', '=', $contribId)
          ->execute();
      }
      catch (\Exception $e) {
        // ignore
      }
    }
    parent::tearDown();
  }

  // ── Group B: formRule() ──────────────────────────────────────────────

  public function testFormRuleAcceptsWholeNumber(): void {
    $errors = CRM_Itemmanager_Form_LineItemEdit::formRule(['qty' => '3'], [], NULL);
    $this->assertEmpty($errors);
  }

  public function testFormRuleAcceptsWholeNumberWithWhitespace(): void {
    $errors = CRM_Itemmanager_Form_LineItemEdit::formRule(['qty' => ' 5 '], [], NULL);
    $this->assertEmpty($errors);
  }

  public function testFormRuleRejectsDecimal(): void {
    $errors = CRM_Itemmanager_Form_LineItemEdit::formRule(['qty' => '2.5'], [], NULL);
    $this->assertArrayHasKey('qty', $errors);
  }

  public function testFormRuleRejectsNegativeNumber(): void {
    $errors = CRM_Itemmanager_Form_LineItemEdit::formRule(['qty' => '-1'], [], NULL);
    $this->assertArrayHasKey('qty', $errors);
  }

  public function testFormRuleRejectsNonNumeric(): void {
    $errors = CRM_Itemmanager_Form_LineItemEdit::formRule(['qty' => 'abc'], [], NULL);
    $this->assertArrayHasKey('qty', $errors);
  }

  public function testFormRuleRejectsEmptyString(): void {
    $errors = CRM_Itemmanager_Form_LineItemEdit::formRule(['qty' => ''], [], NULL);
    $this->assertArrayHasKey('qty', $errors);
  }

  public function testFormRuleAcceptsZero(): void {
    $errors = CRM_Itemmanager_Form_LineItemEdit::formRule(['qty' => '0'], [], NULL);
    $this->assertEmpty($errors);
  }

  // ── Group H: Money precision and locale ──────────────────────────────

  public function testRoundMoneyHandlesDivisionResults(): void {
    // 100/3 = 33.333333... should round to 33.3333
    $result = CRM_Itemmanager_Util::roundMoney(100 / 3);
    $this->assertSame(33.3333, $result);
  }

  public function testMoneyEqualsComparesAtFourDecimalPrecision(): void {
    // 33.33331 and 33.33334 both round to 33.3333
    $this->assertTrue(CRM_Itemmanager_Util::moneyEquals(33.33331, 33.33334));
    // 33.3333 and 33.3334 should differ
    $this->assertFalse(CRM_Itemmanager_Util::moneyEquals(33.3333, 33.3334));
  }

  public function testToMachineMoneyFormatsWithFourDecimals(): void {
    $result = CRM_Itemmanager_Util::toMachineMoney(8.3333);
    $this->assertSame('8.3333', $result);
  }

  public function testToMachineMoneyFromDivision(): void {
    // 100/12 = 8.33333... → should produce "8.3333"
    $result = CRM_Itemmanager_Util::toMachineMoney(100 / 12);
    $this->assertSame('8.3333', $result);
  }

  public function testRoundMoneyPreservesExactValues(): void {
    $this->assertSame(100.0, CRM_Itemmanager_Util::roundMoney(100));
    $this->assertSame(12.5, CRM_Itemmanager_Util::roundMoney(12.50));
    $this->assertSame(0.0, CRM_Itemmanager_Util::roundMoney(0));
  }

  // ── Group A: assignFormVariables() ───────────────────────────────────

  public function testAssignFormVariablesLoadsLineItemData(): void {
    $lineItemId = $this->getSeededLineItemId();
    $this->assertGreaterThan(0, $lineItemId, 'Seeded line item must exist.');

    $form = $this->createFormDouble($lineItemId);

    $values = $form->getValues();
    $this->assertArrayHasKey('label', $values);
    $this->assertArrayHasKey('qty', $values);
    $this->assertArrayHasKey('unit_price', $values);
    $this->assertArrayHasKey('financial_type_id', $values);
    $this->assertArrayHasKey('currency', $values);
    $this->assertIsInt($values['qty']);
  }

  public function testAssignFormVariablesSetsTaxAmountToZeroWhenNull(): void {
    $lineItemId = $this->getSeededLineItemId();
    $form = $this->createFormDouble($lineItemId);

    $info = $form->getLineitemInfo();
    // tax_amount should be a numeric value (0 if null)
    $this->assertNotNull($info['tax_amount']);
    $this->assertIsNumeric($info['tax_amount']);
  }

  public function testAssignFormVariablesDetectsQuickConfigFalse(): void {
    $lineItemId = $this->getSeededLineItemId();
    $form = $this->createFormDouble($lineItemId);

    // Our seeded price set is not quick config
    $this->assertFalse($form->getIsQuickConfig());
  }

  public function testAssignFormVariablesLoadsHelpTexts(): void {
    $lineItemId = $this->getSeededLineItemId();

    // Add help text to our price set
    $priceSetId = $this->seedIds['price_set'][0];
    \Civi\Api4\PriceSet::update(FALSE)
      ->addWhere('id', '=', $priceSetId)
      ->addValue('help_pre', 'Test help pre')
      ->execute();

    $form = $this->createFormDouble($lineItemId);

    $helpTexts = $form->assignments['helpTexts'] ?? [];
    $this->assertContains('Test help pre', $helpTexts);

    // Restore
    \Civi\Api4\PriceSet::update(FALSE)
      ->addWhere('id', '=', $priceSetId)
      ->addValue('help_pre', '')
      ->execute();
  }

  // ── Group A (continued): assignFormVariables() ─────────────────────

  public function testAssignFormVariablesDetectsQuickConfigTrueWhenNoPriceFieldId(): void {
    $lineItemId = $this->getSeededLineItemId();

    // Remove price_field_id temporarily to trigger quick config path
    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_line_item SET price_field_id = NULL WHERE id = %1',
      [1 => [$lineItemId, 'Integer']]
    );

    $form = $this->createFormDouble($lineItemId);
    $this->assertTrue($form->getIsQuickConfig());

    // Restore
    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_line_item SET price_field_id = %1 WHERE id = %2',
      [
        1 => [$this->seedIds['price_field'][0], 'Integer'],
        2 => [$lineItemId, 'Integer'],
      ]
    );
  }

  public function testAssignFormVariablesSkipsHelpTextsWhenNoPriceFieldId(): void {
    $lineItemId = $this->getSeededLineItemId();

    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_line_item SET price_field_id = NULL WHERE id = %1',
      [1 => [$lineItemId, 'Integer']]
    );

    $form = $this->createFormDouble($lineItemId);
    $this->assertArrayNotHasKey('helpTexts', $form->assignments);
    $this->assertEmpty($form->getPriceFieldInfo());

    // Restore
    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_line_item SET price_field_id = %1 WHERE id = %2',
      [
        1 => [$this->seedIds['price_field'][0], 'Integer'],
        2 => [$lineItemId, 'Integer'],
      ]
    );
  }

  // ── Group C: countFutureLineItems() ──────────────────────────────────

  public function testCountFutureLineItemsReturnsZeroWhenNoPriceFieldValueId(): void {
    $lineItemId = $this->getSeededLineItemId();

    // Remove price_field_value_id temporarily
    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_line_item SET price_field_value_id = NULL WHERE id = %1',
      [1 => [$lineItemId, 'Integer']]
    );

    $form = $this->createFormDouble($lineItemId);
    $count = $form->publicCountFutureLineItems();

    $this->assertSame(0, $count);

    // Restore
    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_line_item SET price_field_value_id = %1 WHERE id = %2',
      [
        1 => [$this->seedIds['price_field_value'][0], 'Integer'],
        2 => [$lineItemId, 'Integer'],
      ]
    );
  }

  public function testCountFutureLineItemsReturnsZeroWhenNoFutureItems(): void {
    $lineItemId = $this->getSeededLineItemId();
    $form = $this->createFormDouble($lineItemId);

    // With only the seeded order, there should be no future items
    $count = $form->publicCountFutureLineItems();
    $this->assertSame(0, $count);
  }

  public function testCountFutureLineItemsCountsCorrectlyWithFutureOrders(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];

    // Get the receive_date of the seeded contribution
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');
    $futureDate1 = date('Y-m-d', strtotime($receiveDate . ' +30 days'));
    $futureDate2 = date('Y-m-d', strtotime($receiveDate . ' +60 days'));
    $futureDate3 = date('Y-m-d', strtotime($receiveDate . ' +90 days'));

    $this->createFutureOrder($futureDate1);
    $this->createFutureOrder($futureDate2);
    $this->createFutureOrder($futureDate3);

    $form = $this->createFormDouble($lineItemId);
    $count = $form->publicCountFutureLineItems();

    $this->assertSame(3, $count);
  }

  public function testCountFutureLineItemsExcludesCurrentItem(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];

    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');
    // Create an order AFTER the seeded one — it should be counted
    $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +1 day')));

    $form = $this->createFormDouble($lineItemId);
    $count = $form->publicCountFutureLineItems();

    // Future order: counted. Current item: excluded.
    $this->assertSame(1, $count);
  }

  public function testCountFutureLineItemsExcludesPastContributions(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');

    // Create one future and one past order
    $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +30 days')));
    $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' -30 days')));

    $form = $this->createFormDouble($lineItemId);
    $count = $form->publicCountFutureLineItems();

    // Only the future order should be counted, not the past one
    $this->assertSame(1, $count);
  }

  // ── Group F: updateEntityRecord() ────────────────────────────────────

  public function testUpdateEntityRecordRunsWithoutErrorForPositiveQty(): void {
    $lineItemId = $this->getSeededLineItemId();
    $lineItem = civicrm_api3('LineItem', 'getsingle', ['id' => $lineItemId]);

    $form = $this->createFormDouble($lineItemId);
    $lineItem['qty'] = 2;

    // Call updateEntityRecord — should not throw
    $method = new \ReflectionMethod($form, 'updateEntityRecord');
    $method->setAccessible(true);
    $method->invoke($form, $lineItem);

    // Verify membership still exists and is not cancelled
    $dao = CRM_Core_DAO::executeQuery(
      'SELECT status_id FROM civicrm_membership WHERE id = %1',
      [1 => [(int) $lineItem['entity_id'], 'Integer']]
    );
    $dao->fetch();

    $cancelledStatusId = CRM_Core_PseudoConstant::getKey('CRM_Member_BAO_Membership', 'status_id', 'Cancelled');
    $this->assertNotSame((int) $cancelledStatusId, (int) $dao->status_id);
  }

  public function testUpdateEntityRecordCancelsMembershipWhenQtyZero(): void {
    $lineItemId = $this->getSeededLineItemId();
    $lineItem = civicrm_api3('LineItem', 'getsingle', ['id' => $lineItemId]);

    $form = $this->createFormDouble($lineItemId);
    $lineItem['qty'] = 0;

    $method = new \ReflectionMethod($form, 'updateEntityRecord');
    $method->setAccessible(true);
    $method->invoke($form, $lineItem);

    // Use direct SQL to check status — the production code uses checkPermissions=TRUE
    $dao = CRM_Core_DAO::executeQuery(
      'SELECT status_id, is_override FROM civicrm_membership WHERE id = %1',
      [1 => [(int) $lineItem['entity_id'], 'Integer']]
    );
    $dao->fetch();

    $cancelledStatusId = CRM_Core_PseudoConstant::getKey('CRM_Member_BAO_Membership', 'status_id', 'Cancelled');
    $this->assertSame((int) $cancelledStatusId, (int) $dao->status_id);
    $this->assertTrue((bool) $dao->is_override);

    // Restore membership
    $currentStatusId = CRM_Core_PseudoConstant::getKey('CRM_Member_BAO_Membership', 'status_id', 'Current');
    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_membership SET status_id = %1, is_override = 0 WHERE id = %2',
      [
        1 => [(int) $currentStatusId, 'Integer'],
        2 => [(int) $lineItem['entity_id'], 'Integer'],
      ]
    );
  }

  /** Restoring the last item ends the fixed status "Cancelled"; a status fixed by hand is not changed. */
  public function testRestoringTheLastItemRestoresTheMembership(): void {
    $lineItemId = $this->getSeededLineItemId();
    $membershipId = (int) civicrm_api3('LineItem', 'getvalue', ['id' => $lineItemId, 'return' => 'entity_id']);
    $state = fn() => array_values(CRM_Core_DAO::executeQuery('SELECT s.name, COALESCE(m.is_override, 0) AS o, m.status_override_end_date AS d FROM civicrm_membership m
      JOIN civicrm_membership_status s ON s.id = m.status_id WHERE m.id = %1', [1 => [$membershipId, 'Integer']])->fetchAll()[0]);
    $save = function (string $qty) use ($lineItemId) {
      $form = $this->createFormDouble($lineItemId);
      $form->testSubmittedValues = ['label' => 'Item', 'financial_type_id' => $this->seedIds['financial_type'][0], 'qty' => $qty,
        'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(100), 'line_total' => 0, 'tax_amount' => 0];
      $form->postProcess();
    };
    CRM_Core_DAO::executeQuery("UPDATE civicrm_membership SET is_override = 1, status_override_end_date = '2030-01-31' WHERE id = %1", [1 => [$membershipId, 'Integer']]);

    CRM_Itemmanager_Service_LineItemCancel::apply($lineItemId);
    $this->assertEquals(['Cancelled', 1, NULL], $state(), 'no end date that would lift the status');
    $save('1');
    $this->assertEquals(['New', 0, NULL], $state(), 'calculated from the dates');

    CRM_Itemmanager_Service_LineItemCancel::cancelMembership($membershipId);
    $save('2');
    $this->assertEquals(['Cancelled', 1, NULL], $state(), 'cancelled by hand, the item was active all the time');
  }

  public function testPostProcessKeepsMembershipWhenAnotherInstalmentIsActive(): void {
    $lineItemId = $this->getSeededLineItemId();
    $membershipId = (int) civicrm_api3('LineItem', 'getvalue', ['id' => $lineItemId, 'return' => 'entity_id']);
    // a second instalment of the same membership
    $this->contributionIds[] = $this->createFutureOrder(date('Y-m-d', strtotime('+1 month')));
    CRM_Core_DAO::executeQuery(
      "UPDATE civicrm_line_item SET entity_id = %1 WHERE contribution_id = %2 AND entity_table = 'civicrm_membership'",
      [1 => [$membershipId, 'Integer'], 2 => [end($this->contributionIds), 'Integer']]
    );
    $form = $this->createFormDouble($lineItemId);
    $form->testSubmittedValues = [
      'label' => 'Zero on one instalment',
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'qty' => '0',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(100),
      'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(0),
      'tax_amount' => CRM_Itemmanager_Util::formatLocaleMoney(0),
    ];
    $form->postProcess();

    $this->assertEquals(0.0, (float) civicrm_api3('LineItem', 'getvalue', ['id' => $lineItemId, 'return' => 'qty']));
    $dao = CRM_Core_DAO::executeQuery('SELECT status_id, is_override FROM civicrm_membership WHERE id = %1', [1 => [$membershipId, 'Integer']]);
    $dao->fetch();
    $cancelled = (int) CRM_Core_PseudoConstant::getKey('CRM_Member_BAO_Membership', 'status_id', 'Cancelled');
    $this->assertNotSame($cancelled, (int) $dao->status_id, 'the other instalment still carries the membership');
    $this->assertFalse((bool) $dao->is_override, 'the status is not fixed');
  }

  /**
   * An item can belong to a membership of another type than its price option (e.g. a supporter fee on a
   * share). Editing the item must not turn the membership into that other type.
   */
  public function testPostProcessKeepsTheMembershipType(): void {
    $lineItemId = $this->getSeededLineItemId();
    $lineItem = civicrm_api3('LineItem', 'getsingle', ['id' => $lineItemId]);
    $membershipId = (int) $lineItem['entity_id'];
    $optionType = (int) CRM_Core_DAO::getFieldValue('CRM_Price_DAO_PriceFieldValue', $lineItem['price_field_value_id'], 'membership_type_id');
    $this->assertGreaterThan(0, $optionType, 'the price option names a membership type');
    $type = civicrm_api3('MembershipType', 'getsingle', ['id' => $optionType]);
    $otherType = (int) civicrm_api3('MembershipType', 'create', [
      'name' => 'Other type ' . uniqid(),
      'domain_id' => $type['domain_id'],
      'member_of_contact_id' => $type['member_of_contact_id'],
      'financial_type_id' => $type['financial_type_id'],
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
    ])['id'];
    CRM_Core_DAO::executeQuery('UPDATE civicrm_membership SET membership_type_id = %1 WHERE id = %2',
      [1 => [$otherType, 'Integer'], 2 => [$membershipId, 'Integer']]);

    $form = $this->createFormDouble($lineItemId);
    $form->testSubmittedValues = [
      'label' => $lineItem['label'],
      'financial_type_id' => $lineItem['financial_type_id'],
      'qty' => '1',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(7),
      'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(7),
      'tax_amount' => CRM_Itemmanager_Util::formatLocaleMoney(0),
    ];
    $form->postProcess();

    $this->assertEquals(7.0, (float) civicrm_api3('LineItem', 'getvalue', ['id' => $lineItemId, 'return' => 'unit_price']));
    $this->assertSame($otherType, (int) CRM_Core_DAO::singleValueQuery(
      'SELECT membership_type_id FROM civicrm_membership WHERE id = %1', [1 => [$membershipId, 'Integer']]));
  }

  public function testUpdateEntityRecordDoesNotCancelMembershipWhenQtyPositive(): void {
    $lineItemId = $this->getSeededLineItemId();
    $lineItem = civicrm_api3('LineItem', 'getsingle', ['id' => $lineItemId]);

    $form = $this->createFormDouble($lineItemId);
    $lineItem['qty'] = 1;

    $method = new \ReflectionMethod($form, 'updateEntityRecord');
    $method->setAccessible(true);
    $method->invoke($form, $lineItem);

    // With qty > 0, the membership should NOT be cancelled
    $dao = CRM_Core_DAO::executeQuery(
      'SELECT status_id FROM civicrm_membership WHERE id = %1',
      [1 => [(int) $lineItem['entity_id'], 'Integer']]
    );
    $dao->fetch();

    $cancelledStatusId = CRM_Core_PseudoConstant::getKey('CRM_Member_BAO_Membership', 'status_id', 'Cancelled');
    $this->assertNotSame((int) $cancelledStatusId, (int) $dao->status_id);
  }

  // ── Group D: postProcess() ───────────────────────────────────────────

  public function testPostProcessUpdatesLineItemFields(): void {
    $lineItemId = $this->getSeededLineItemId();

    $form = $this->createFormDouble($lineItemId);
    $form->testSubmittedValues = [
      'label' => 'Updated Label',
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'qty' => '2',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(50),
      'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(100),
      'tax_amount' => CRM_Itemmanager_Util::formatLocaleMoney(0),
    ];

    $form->postProcess();

    $updatedItem = civicrm_api3('LineItem', 'getsingle', ['id' => $lineItemId]);
    $this->assertSame('Updated Label', $updatedItem['label']);
    $this->assertEquals(2, (int) $updatedItem['qty']);
    $this->assertEquals(50.0, (float) $updatedItem['unit_price'], '', 0.01);

    // Restore
    $this->restoreSeededLineItem($lineItemId);
  }

  public function testPostProcessUpdatesContributionTotal(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];

    $form = $this->createFormDouble($lineItemId);
    $form->testSubmittedValues = [
      'label' => 'Test Item',
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'qty' => '1',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(200),
      'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(200),
      'tax_amount' => CRM_Itemmanager_Util::formatLocaleMoney(0),
    ];

    $form->postProcess();

    $contrib = \Civi\Api4\Contribution::get(FALSE)
      ->addWhere('id', '=', $contribId)
      ->addSelect('total_amount')
      ->execute()
      ->first();

    $this->assertEquals(200.0, (float) $contrib['total_amount'], '', 0.01);

    // Restore
    $this->restoreSeededLineItem($lineItemId);
  }

  public function testPostProcessSetsTaxAmountToZeroWhenTaxDisabled(): void {
    $lineItemId = $this->getSeededLineItemId();

    $form = $this->createFormDouble($lineItemId);
    $form->testSubmittedValues = [
      'label' => 'Tax Test',
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'qty' => '1',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(100),
      'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(100),
      'tax_amount' => CRM_Itemmanager_Util::formatLocaleMoney(19),
    ];

    $form->postProcess();

    // Since our seeded financial type has no tax, tax_amount should be 0
    $updatedItem = civicrm_api3('LineItem', 'getsingle', ['id' => $lineItemId]);
    $this->assertEquals(0.0, (float) $updatedItem['tax_amount'], '', 0.01);

    $this->restoreSeededLineItem($lineItemId);
  }

  public function testPostProcessCancelsMembershipWhenQtyZero(): void {
    $lineItemId = $this->getSeededLineItemId();

    $form = $this->createFormDouble($lineItemId);
    $form->testSubmittedValues = [
      'label' => 'Cancel Test',
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'qty' => '0',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(100),
      'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(0),
      'tax_amount' => CRM_Itemmanager_Util::formatLocaleMoney(0),
    ];

    $form->postProcess();

    $lineItem = civicrm_api3('LineItem', 'getsingle', ['id' => $lineItemId]);

    // Use direct SQL — production code uses checkPermissions=TRUE
    $dao = CRM_Core_DAO::executeQuery(
      'SELECT status_id, is_override FROM civicrm_membership WHERE id = %1',
      [1 => [(int) $lineItem['entity_id'], 'Integer']]
    );
    $dao->fetch();

    $cancelledStatusId = CRM_Core_PseudoConstant::getKey('CRM_Member_BAO_Membership', 'status_id', 'Cancelled');
    $this->assertSame((int) $cancelledStatusId, (int) $dao->status_id);
    $this->assertTrue((bool) $dao->is_override);

    // Restore membership and line item
    $currentStatusId = CRM_Core_PseudoConstant::getKey('CRM_Member_BAO_Membership', 'status_id', 'Current');
    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_membership SET status_id = %1, is_override = 0 WHERE id = %2',
      [
        1 => [(int) $currentStatusId, 'Integer'],
        2 => [(int) $lineItem['entity_id'], 'Integer'],
      ]
    );
    $this->restoreSeededLineItem($lineItemId);
  }

  public function testPostProcessWithApplyFutureUpdatesFutureLineItems(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');

    $futureContribId = $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +30 days')));

    $form = $this->createFormDouble($lineItemId);
    $form->testSubmittedValues = [
      'label' => 'Synced Label',
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'qty' => '3',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(25),
      'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(75),
      'tax_amount' => CRM_Itemmanager_Util::formatLocaleMoney(0),
      'apply_future' => 1,
    ];

    $form->postProcess();

    // Check the future line item was updated
    $futureLineItem = $this->getLineItemByContributionId($futureContribId);
    $this->assertSame('Synced Label', $futureLineItem['label']);
    $this->assertEquals(3, (int) $futureLineItem['qty']);
    $this->assertEquals(25.0, (float) $futureLineItem['unit_price'], '', 0.01);

    // Restore
    $this->restoreSeededLineItem($lineItemId);
  }

  public function testPostProcessWithoutApplyFutureDoesNotUpdateFutureItems(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');

    $futureContribId = $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +30 days')));

    $futureItemBefore = $this->getLineItemByContributionId($futureContribId);

    $form = $this->createFormDouble($lineItemId);
    $form->testSubmittedValues = [
      'label' => 'Changed Label Only Current',
      'financial_type_id' => $this->seedIds['financial_type'][0],
      'qty' => '1',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(100),
      'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(100),
      'tax_amount' => CRM_Itemmanager_Util::formatLocaleMoney(0),
    ];

    $form->postProcess();

    $futureItemAfter = $this->getLineItemByContributionId($futureContribId);
    $this->assertSame($futureItemBefore['label'], $futureItemAfter['label']);

    // Restore
    $this->restoreSeededLineItem($lineItemId);
  }

  // ── Group E: applyToFutureContributions() ───────────────────────────

  public function testApplyToFutureContributionsUpdatesLabelAndPrice(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');

    $futureContribId = $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +30 days')));

    $form = $this->createFormDouble($lineItemId);
    $params = [
      'id' => $lineItemId,
      'label' => 'Future Updated',
      'qty' => 2,
      'unit_price' => CRM_Itemmanager_Util::toMachineMoney(50),
      'line_total' => CRM_Itemmanager_Util::toMachineMoney(100),
      'tax_amount' => CRM_Itemmanager_Util::toMachineMoney(0),
      'financial_type_id' => $this->seedIds['financial_type'][0],
    ];

    $form->publicApplyToFutureContributions($params);

    $futureItem = $this->getLineItemByContributionId($futureContribId);
    $this->assertSame('Future Updated', $futureItem['label']);
    $this->assertEquals(2, (int) $futureItem['qty']);
    $this->assertEquals(50.0, (float) $futureItem['unit_price'], '', 0.01);
    $this->assertEquals(100.0, (float) $futureItem['line_total'], '', 0.01);
  }

  public function testApplyToFutureContributionsUpdatesContributionTotal(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');

    $futureContribId = $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +30 days')));

    $form = $this->createFormDouble($lineItemId);
    $params = [
      'id' => $lineItemId,
      'label' => 'Total Test',
      'qty' => 1,
      'unit_price' => CRM_Itemmanager_Util::toMachineMoney(200),
      'line_total' => CRM_Itemmanager_Util::toMachineMoney(200),
      'tax_amount' => CRM_Itemmanager_Util::toMachineMoney(0),
      'financial_type_id' => $this->seedIds['financial_type'][0],
    ];

    $form->publicApplyToFutureContributions($params);

    $contrib = \Civi\Api4\Contribution::get(FALSE)
      ->addWhere('id', '=', $futureContribId)
      ->addSelect('total_amount')
      ->execute()
      ->first();

    $this->assertEquals(200.0, (float) $contrib['total_amount'], '', 0.01);
  }

  public function testApplyToFutureContributionsDoesNotAffectPastItems(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');

    $pastContribId = $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' -60 days')));
    $pastItemBefore = $this->getLineItemByContributionId($pastContribId);

    $form = $this->createFormDouble($lineItemId);
    $params = [
      'id' => $lineItemId,
      'label' => 'Should Not Propagate',
      'qty' => 5,
      'unit_price' => CRM_Itemmanager_Util::toMachineMoney(999),
      'line_total' => CRM_Itemmanager_Util::toMachineMoney(4995),
      'tax_amount' => CRM_Itemmanager_Util::toMachineMoney(0),
      'financial_type_id' => $this->seedIds['financial_type'][0],
    ];

    $form->publicApplyToFutureContributions($params);

    $pastItemAfter = $this->getLineItemByContributionId($pastContribId);
    $this->assertSame($pastItemBefore['label'], $pastItemAfter['label']);
    $this->assertEquals((float) $pastItemBefore['unit_price'], (float) $pastItemAfter['unit_price'], '', 0.01);
  }

  public function testApplyToFutureContributionsSkipsWhenNoPriceFieldValueId(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');

    $futureContribId = $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +30 days')));
    $futureItemBefore = $this->getLineItemByContributionId($futureContribId);

    // Remove price_field_value_id from the seeded line item
    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_line_item SET price_field_value_id = NULL WHERE id = %1',
      [1 => [$lineItemId, 'Integer']]
    );

    $form = $this->createFormDouble($lineItemId);
    $params = [
      'id' => $lineItemId,
      'label' => 'No PFV',
      'qty' => 1,
      'unit_price' => CRM_Itemmanager_Util::toMachineMoney(100),
      'line_total' => CRM_Itemmanager_Util::toMachineMoney(100),
      'tax_amount' => CRM_Itemmanager_Util::toMachineMoney(0),
      'financial_type_id' => $this->seedIds['financial_type'][0],
    ];

    $form->publicApplyToFutureContributions($params);

    $futureItemAfter = $this->getLineItemByContributionId($futureContribId);
    $this->assertSame($futureItemBefore['label'], $futureItemAfter['label']);

    // Restore
    CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_line_item SET price_field_value_id = %1 WHERE id = %2',
      [
        1 => [$this->seedIds['price_field_value'][0], 'Integer'],
        2 => [$lineItemId, 'Integer'],
      ]
    );
  }

  public function testApplyToFutureContributionsUpdatesMultipleOrders(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');

    $futureId1 = $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +30 days')));
    $futureId2 = $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +60 days')));

    $form = $this->createFormDouble($lineItemId);
    $params = [
      'id' => $lineItemId,
      'label' => 'Batch Update',
      'qty' => 3,
      'unit_price' => CRM_Itemmanager_Util::toMachineMoney(10),
      'line_total' => CRM_Itemmanager_Util::toMachineMoney(30),
      'tax_amount' => CRM_Itemmanager_Util::toMachineMoney(0),
      'financial_type_id' => $this->seedIds['financial_type'][0],
    ];

    $form->publicApplyToFutureContributions($params);

    $item1 = $this->getLineItemByContributionId($futureId1);
    $item2 = $this->getLineItemByContributionId($futureId2);

    $this->assertSame('Batch Update', $item1['label']);
    $this->assertSame('Batch Update', $item2['label']);
    $this->assertEquals(3, (int) $item1['qty']);
    $this->assertEquals(3, (int) $item2['qty']);
  }

  /**
   * H1: other members with the same price keep their instalments, and so does
   * another membership of the same contact. The number shown in the form is the
   * number of instalments changed.
   */
  public function testApplyToFutureContributionsOnlyChangesTheSameMembership(): void {
    $lineItemId = $this->getSeededLineItemId();
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $this->seedIds['order'][0], 'receive_date');
    $later = function (int $days) use ($receiveDate) {
      return date('Y-m-d', strtotime($receiveDate . " +$days days"));
    };
    $otherMember = (int) civicrm_api3('Contact', 'create', [
      'contact_type' => 'Individual', 'first_name' => 'Other', 'last_name' => 'Member',
    ])['id'];

    $own = [$this->createFutureOrder($later(30)), $this->createFutureOrder($later(60))];
    $foreign = [
      'other member' => $this->createFutureOrder($later(30), $otherMember),
      'other membership' => $this->createFutureOrder($later(30), NULL, TRUE),
    ];
    $seededMembership = (int) civicrm_api3('LineItem', 'getvalue', ['id' => $lineItemId, 'return' => 'entity_id']);
    $this->assertNotSame($seededMembership, (int) $this->getLineItemByContributionId($foreign['other membership'])['entity_id']);

    $form = $this->createFormDouble($lineItemId);
    $this->assertSame(2, $form->publicCountFutureLineItems());
    $form->publicApplyToFutureContributions([
      'id' => $lineItemId,
      'label' => 'Only mine',
      'qty' => 1,
      'unit_price' => CRM_Itemmanager_Util::toMachineMoney(50),
      'line_total' => CRM_Itemmanager_Util::toMachineMoney(50),
      'tax_amount' => CRM_Itemmanager_Util::toMachineMoney(0),
      'financial_type_id' => $this->seedIds['financial_type'][0],
    ]);

    $total = function (int $contributionId) {
      return (float) CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contributionId, 'total_amount', 'id', TRUE);
    };
    foreach ($own as $id) {
      $this->assertSame('Only mine', $this->getLineItemByContributionId($id)['label']);
      $this->assertEquals(50.0, $total($id));
    }
    foreach ($foreign as $what => $id) {
      $this->assertNotSame('Only mine', $this->getLineItemByContributionId($id)['label'], $what);
      $this->assertEquals(100.0, (float) $this->getLineItemByContributionId($id)['line_total'], $what);
      $this->assertEquals(100.0, $total($id), $what);
    }
  }

  /**
   * Paid and submitted instalments follow the edit and keep their payment; what was paid too much is to be refunded (E-6),
   * instalments without payment keep their status; cancelled ones stay as they are.
   */
  public function testApplyToFutureContributionsAlsoChangesPaidInstalments(): void {
    $lineItemId = $this->getSeededLineItemId();
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $this->seedIds['order'][0], 'receive_date');
    $status = fn(string $name) => (int) CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $name);
    $changes = [
      'Pending' => TRUE, 'Completed' => TRUE, 'In Progress' => TRUE, 'Partially paid' => TRUE, 'Pending refund' => TRUE,
      'Cancelled' => FALSE, 'Failed' => FALSE, 'Refunded' => FALSE, 'Chargeback' => FALSE,
    ];
    $ids = [];
    $day = 0;
    foreach (array_keys($changes) as $name) {
      $day += 10;
      $ids[$name] = $this->createFutureOrder(date('Y-m-d', strtotime("$receiveDate +$day days")));
      if ($name === 'Completed') {
        civicrm_api3('Payment', 'create', ['contribution_id' => $ids[$name], 'total_amount' => 100]);
      }
      elseif ($name !== 'Pending') {
        CRM_Core_DAO::executeQuery('UPDATE civicrm_contribution SET contribution_status_id = %1 WHERE id = %2',
          [1 => [$status($name), 'Integer'], 2 => [$ids[$name], 'Integer']]);
      }
    }
    $cancelledItem = $this->createFutureOrder(date('Y-m-d', strtotime("$receiveDate +200 days")));
    CRM_Core_DAO::executeQuery('UPDATE civicrm_line_item SET qty = 0, line_total = 0 WHERE contribution_id = %1', [1 => [$cancelledItem, 'Integer']]);
    $paid = $this->trxnSum($ids['Completed'], 1);
    $this->assertEquals(100.0, $paid);

    $params = [
      'id' => $lineItemId,
      'label' => 'Corrected',
      'qty' => 1,
      'unit_price' => CRM_Itemmanager_Util::toMachineMoney(50),
      'line_total' => CRM_Itemmanager_Util::toMachineMoney(50),
      'tax_amount' => CRM_Itemmanager_Util::toMachineMoney(0),
      'financial_type_id' => $this->seedIds['financial_type'][0],
    ];
    $form = $this->createFormDouble($lineItemId);
    $this->assertSame(5, $form->publicCountFutureLineItems());
    $form->publicApplyToFutureContributions($params);

    foreach ($changes as $name => $changed) {
      $contribution = CRM_Core_DAO::executeQuery('SELECT total_amount, contribution_status_id FROM civicrm_contribution WHERE id = %1',
        [1 => [$ids[$name], 'Integer']])->fetchAll()[0];
      $this->assertEquals($changed ? 50.0 : 100.0, $contribution['total_amount'], $name);
      $this->assertSame($changed, $this->getLineItemByContributionId($ids[$name])['label'] === 'Corrected', $name);
      $this->assertSame($status($name === 'Completed' ? 'Pending refund' : $name), (int) $contribution['contribution_status_id'], "status of $name");
    }
    $this->assertEquals($paid, $this->trxnSum($ids['Completed'], 1), 'the paid amount does not change');
    $this->assertEquals(0, $this->getLineItemByContributionId($cancelledItem)['qty'], 'cancelled item stays cancelled');

    // starting from a cancelled item, the cancelled ones are restored as well
    CRM_Core_DAO::executeQuery('UPDATE civicrm_line_item SET qty = 0, line_total = 0 WHERE id = %1', [1 => [$lineItemId, 'Integer']]);
    $form = $this->createFormDouble($lineItemId);
    $this->assertSame(6, $form->publicCountFutureLineItems());
    $form->publicApplyToFutureContributions($params);
    $this->assertEquals(1, $this->getLineItemByContributionId($cancelledItem)['qty']);
  }

  // ── Group G: buildQuickForm() ─────────────────────────────────────────

  /** H45: with line_item_number above 10 every submitted row is saved, also the rows after the tenth. */
  public function testEditingAContributionSavesMoreThanTenAdditionalRows(): void {
    Civi::settings()->set('line_item_number', 15);
    $contribId = (int) $this->seedIds['order'][0];
    $before = \Civi\Api4\LineItem::get(FALSE)->addWhere('contribution_id', '=', $contribId)->addSelect('financial_type_id', 'line_total')->execute();
    $total = array_sum($before->column('line_total'));
    $params = ['id' => $contribId, 'source' => 'edited'];
    // 13 filled rows with a gap, the last ones empty like in the form
    foreach (range(0, 14) as $row) {
      $filled = $row !== 4 && $row !== 14;
      $params['item_label'][$row] = $filled ? "Row $row" : '';
      $params['item_financial_type_id'][$row] = $filled ? $before[0]['financial_type_id'] : '';
      $params['item_qty'][$row] = 1;
      $params['item_unit_price'][$row] = $params['item_line_total'][$row] = $filled ? 2 : '';
      $params['item_price_field_value_id'][$row] = 'new';
    }

    CRM_Contribute_BAO_Contribution::create($params);

    $labels = \Civi\Api4\LineItem::get(FALSE)->addWhere('contribution_id', '=', $contribId)->addWhere('label', 'LIKE', 'Row %')
      ->addOrderBy('id')->execute()->column('label');
    $this->assertSame(array_map(fn($row) => "Row $row", [0, 1, 2, 3, 5, 6, 7, 8, 9, 10, 11, 12, 13]), $labels);
    $this->assertEquals($total + 26, CRM_Price_BAO_LineItem::getLineTotal($contribId));
    $contribution = civicrm_api3('Contribution', 'getsingle', ['id' => $contribId]);
    $this->assertEquals($total + 26, $contribution['total_amount']);
    $this->assertSame('edited', $contribution['contribution_source']);

    civicrm_api3('Contribution', 'create', ['id' => $contribId, 'source' => 'again']);
    $this->assertEquals($total + 26, CRM_Price_BAO_LineItem::getLineTotal($contribId), 'the rows are added once');
  }

  public static function additionalRowCases(): array {
    return ['open' => ['Pending', 'Pending'], 'paid' => ['Completed', 'Partially paid'], 'cancelled' => ['Cancelled', 'Cancelled']];
  }

  /**
   * An additional row of the form "Edit contribution": total, tax, status, bookings and the amount of the plan follow.
   *
   * @dataProvider additionalRowCases
   */
  public function testAdditionalRowOfAContribution(string $status, string $expected): void {
    $contribId = (int) $this->seedIds['order'][0];
    $recurId = (int) civicrm_api3('ContributionRecur', 'create', ['contact_id' => $this->seedIds['member_contact'][0], 'amount' => 100, 'currency' => 'USD',
      'frequency_unit' => 'month', 'frequency_interval' => 1, 'installments' => 1, 'is_test' => 1, 'contribution_status_id' => 'In Progress'])['id'];
    CRM_Core_DAO::executeQuery("UPDATE civicrm_contribution SET contribution_recur_id = $recurId WHERE id = $contribId");
    if ($status === 'Completed') {
      civicrm_api3('Payment', 'create', ['contribution_id' => $contribId, 'total_amount' => 100, 'trxn_date' => date('Ymd')]);
    }
    elseif ($status === 'Cancelled') {
      civicrm_api3('Contribution', 'create', ['id' => $contribId, 'contribution_status_id' => 'Cancelled']);
    }
    $paid = $this->trxnSum($contribId, 1);
    $receivable = $this->trxnSum($contribId, 0);
    $type = $this->taxedFinancialType();

    // the form submits the total and the status of before
    $params = [
      'id' => $contribId,
      'total_amount' => 100,
      'contribution_status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $status),
      'item_label' => ['Extra'],
      'item_financial_type_id' => [$type],
      'item_qty' => [2],
      'item_unit_price' => [CRM_Itemmanager_Util::formatLocaleMoney(10)],
      'item_line_total' => [CRM_Itemmanager_Util::formatLocaleMoney(20)],
      'item_price_field_value_id' => ['new'],
    ];
    $object = CRM_Contribute_BAO_Contribution::create($params);

    $contribution = \Civi\Api4\Contribution::get(FALSE)->addWhere('id', '=', $contribId)
      ->addSelect('total_amount', 'net_amount', 'tax_amount', 'contribution_status_id:name')->execute()->single();
    $this->assertEquals([123.8, 123.8, 3.8, $expected], [$contribution['total_amount'], $contribution['net_amount'], $contribution['tax_amount'], $contribution['contribution_status_id:name']]);
    $this->assertEquals(123.8, $object->total_amount, 'core goes on with the new amount');
    $line = \Civi\Api4\LineItem::get(FALSE)->addWhere('contribution_id', '=', $contribId)->addWhere('label', '=', 'Extra')->execute()->single();
    $this->assertEquals([2, 10, 20, 3.8], [$line['qty'], $line['unit_price'], $line['line_total'], $line['tax_amount']]);
    $this->assertEquals($paid, $this->trxnSum($contribId, 1), 'the paid amount does not change');
    $isCancelled = $status === 'Cancelled';
    $this->assertEquals($isCancelled ? 0 : 23.8, array_sum($this->bookedByAccount((int) $line['id'])));
    $this->assertEqualsWithDelta($receivable + ($isCancelled ? 0 : 23.8), $this->trxnSum($contribId, 0), 0.001);
    $this->assertEquals($isCancelled ? 100 : 123.8, civicrm_api3('ContributionRecur', 'getvalue', ['id' => $recurId, 'return' => 'amount']));
  }

  /** H45: a new contribution adds up every submitted row; rows without an amount do not count. */
  public function testCreatingAContributionAddsUpAllSubmittedRows(): void {
    $params = ['total_amount' => 0, 'amount' => 0, 'fee_amount' => 0, 'tax_amount' => 0, 'item_label' => [], 'item_tax_amount' => []];
    foreach (range(0, 12) as $row) {
      $params['item_label'][$row] = "Row $row";
      $params['item_financial_type_id'][$row] = 1;
      $params['item_qty'][$row] = 1;
      $params['item_unit_price'][$row] = $params['item_line_total'][$row] = $row === 5 ? '' : '2.00';
      $params['item_tax_amount'][$row] = 0;
    }

    itemmanager_civicrm_pre('create', 'Contribution', NULL, $params);

    $this->assertEquals(24, $params['total_amount']);
    $this->assertEquals(1, $params['financial_type_id']);

    $plain = ['total_amount' => 50, 'financial_type_id' => 2];
    itemmanager_civicrm_pre('create', 'Contribution', NULL, $plain);
    $this->assertSame(['total_amount' => 50, 'financial_type_id' => 2], $plain, 'without rows nothing changes');
  }

  /** Sum of the transactions of a contribution: payments or adjustments of the receivable. */
  private function trxnSum(int $contribId, int $isPayment): float {
    return (float) CRM_Core_DAO::singleValueQuery("SELECT SUM(ft.total_amount) FROM civicrm_financial_trxn ft
      JOIN civicrm_entity_financial_trxn eft ON eft.financial_trxn_id = ft.id AND eft.entity_table = 'civicrm_contribution'
      WHERE eft.entity_id = %1 AND ft.is_payment = %2", [1 => [$contribId, 'Integer'], 2 => [$isPayment, 'Integer']]);
  }

  /** Booked amounts of a line item by financial account, without accounts that are balanced. */
  private function bookedByAccount(int $lineItemId): array {
    $sums = [];
    $dao = CRM_Core_DAO::executeQuery("SELECT financial_account_id, SUM(amount) AS amount FROM civicrm_financial_item
      WHERE entity_table = 'civicrm_line_item' AND entity_id = %1 GROUP BY financial_account_id HAVING SUM(amount) <> 0", [1 => [$lineItemId, 'Integer']]);
    while ($dao->fetch()) {
      $sums[(int) $dao->financial_account_id] = (float) $dao->amount;
    }
    ksort($sums);
    return $sums;
  }

  public static function financialTypeCases(): array {
    return ['one item, open' => [FALSE, FALSE], 'one item, paid' => [FALSE, TRUE], 'two items, open' => [TRUE, FALSE], 'two items, paid' => [TRUE, TRUE]];
  }

  /**
   * H39/H47: another financial type and price – item, contribution and bookings fit together, the paid amount stays.
   *
   * @dataProvider financialTypeCases
   */
  public function testChangingTheFinancialType(bool $secondItem, bool $paid): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = (int) $this->seedIds['order'][0];
    $oldType = (int) $this->seedIds['financial_type'][0];
    $newType = $this->taxedFinancialType();
    if ($secondItem) {
      CRM_Itemmanager_Service_LineItemChange::add(['contribution_id' => $contribId, 'entity_table' => 'civicrm_contribution', 'entity_id' => $contribId,
        'price_field_id' => $this->seedIds['price_field'][0], 'price_field_value_id' => $this->seedIds['price_field_value'][1],
        'label' => 'Second', 'qty' => 1, 'unit_price' => 10, 'financial_type_id' => $oldType]);
    }
    $other = $secondItem ? 10 : 0;
    if ($paid) {
      civicrm_api3('Payment', 'create', ['contribution_id' => $contribId, 'total_amount' => 100 + $other, 'trxn_date' => date('Ymd')]);
    }

    // the seeded order is not "pay later": its receivable of 100 is not booked, so compare the change
    $receivable = $this->trxnSum($contribId, 0);
    $form = $this->createFormDouble($lineItemId);
    $form->testSubmittedValues = ['label' => 'Taxed', 'financial_type_id' => $newType, 'qty' => '1',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(200), 'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(200),
      'tax_amount' => CRM_Itemmanager_Util::formatLocaleMoney(38)];
    $form->postProcess();

    $contribution = \Civi\Api4\Contribution::get(FALSE)->addWhere('id', '=', $contribId)
      ->addSelect('total_amount', 'tax_amount', 'financial_type_id', 'contribution_status_id:name')->execute()->single();
    $this->assertEquals(238 + $other, $contribution['total_amount']);
    $this->assertEquals(38, $contribution['tax_amount']);
    $this->assertSame($secondItem ? $oldType : $newType, $contribution['financial_type_id']);
    $this->assertSame($paid ? 'Partially paid' : 'Pending', $contribution['contribution_status_id:name']);

    $expected = [
      CRM_Contribute_PseudoConstant::getRelationalFinancialAccount($newType, 'Income Account is') => 200.0,
      CRM_Contribute_PseudoConstant::getRelationalFinancialAccount($newType, 'Sales Tax Account is') => 38.0,
    ];
    ksort($expected);
    $this->assertSame($expected, $this->bookedByAccount($lineItemId), 'nothing is left on the accounts of the old type');
    $this->assertEquals($paid ? 100 + $other : 0, $this->trxnSum($contribId, 1), 'the paid amount does not change');
    $this->assertEquals($receivable + 138, $this->trxnSum($contribId, 0), 'the receivable changes by the difference');
  }

  /** An error on the way must not leave a half changed instalment behind. */
  public function testFailingEditChangesNothing(): void {
    $lineItemId = $this->getSeededLineItemId();
    $form = new class() extends CRM_Itemmanager_Test_LineItemEditFormDouble {

      protected function updateEntityRecord($lineItem) {
        throw new CRM_Core_Exception('broken');
      }

    };
    $form->_id = $lineItemId;
    $form->publicAssignFormVariables();
    $form->testSubmittedValues = ['label' => 'Half', 'financial_type_id' => $this->seedIds['financial_type'][0], 'qty' => '1',
      'unit_price' => CRM_Itemmanager_Util::formatLocaleMoney(200), 'line_total' => CRM_Itemmanager_Util::formatLocaleMoney(200), 'tax_amount' => 0];
    try {
      $form->postProcess();
      $this->fail('the error is swallowed');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('broken', $e->getMessage());
    }
    $this->assertEquals(100, civicrm_api3('LineItem', 'getvalue', ['id' => $lineItemId, 'return' => 'line_total']));
    $this->assertEquals(100, civicrm_api3('Contribution', 'getvalue', ['id' => $this->seedIds['order'][0], 'return' => 'total_amount']));
  }

  public function testBuildQuickFormAddsExpectedFields(): void {
    $lineItemId = $this->getSeededLineItemId();
    $form = $this->createFormDouble($lineItemId);
    $this->initFormController($form);

    $form->buildQuickForm();

    // Verify key form elements exist
    $this->assertTrue($form->elementExists('label'));
    $this->assertTrue($form->elementExists('qty'));
    $this->assertTrue($form->elementExists('unit_price'));
    $this->assertTrue($form->elementExists('line_total'));
    $this->assertTrue($form->elementExists('financial_type_id'));
  }

  public function testBuildQuickFormAssignsFutureCount(): void {
    $lineItemId = $this->getSeededLineItemId();
    $form = $this->createFormDouble($lineItemId);
    $this->initFormController($form);

    $form->buildQuickForm();

    $this->assertArrayHasKey('futureCount', $form->assignments);
    $this->assertIsInt($form->assignments['futureCount']);
  }

  public function testBuildQuickFormAddsApplyFutureCheckboxWhenFutureItemsExist(): void {
    $lineItemId = $this->getSeededLineItemId();
    $contribId = $this->seedIds['order'][0];
    $receiveDate = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $contribId, 'receive_date');

    $this->createFutureOrder(date('Y-m-d', strtotime($receiveDate . ' +30 days')));

    $form = $this->createFormDouble($lineItemId);
    $this->initFormController($form);

    $form->buildQuickForm();

    $this->assertGreaterThan(0, $form->assignments['futureCount']);
    $this->assertTrue($form->elementExists('apply_future'));
  }

  // ── Group H (continued): Money precision and locale ────────────────

  public function testAssignFormVariablesFormatsMoneyFieldsWithLocale(): void {
    $lineItemId = $this->getSeededLineItemId();
    $form = $this->createFormDouble($lineItemId);

    $values = $form->getValues();
    // unit_price and line_total are always present as locale-formatted strings
    foreach (['unit_price', 'line_total'] as $field) {
      $this->assertArrayHasKey($field, $values);
      $this->assertIsString($values[$field], "$field should be a locale-formatted string");
    }
    // Verify the value matches formatLocaleMoney output
    $rawUnitPrice = abs(civicrm_api3('LineItem', 'getvalue', [
      'id' => $lineItemId,
      'return' => 'unit_price',
    ]));
    $expected = CRM_Itemmanager_Util::formatLocaleMoney($rawUnitPrice);
    $this->assertSame($expected, $values['unit_price']);
  }

  public function testRoundMoneyHandlesFourDecimalUnitPrice(): void {
    // Simulate a price like 33.3333 (100/3 rounded to 4 decimals)
    $unitPrice = CRM_Itemmanager_Util::roundMoney(100 / 3);
    $this->assertSame(33.3333, $unitPrice);

    // toMachineMoney should preserve all 4 decimals
    $machine = CRM_Itemmanager_Util::toMachineMoney($unitPrice);
    $this->assertSame('33.3333', $machine);

    // formatLocaleMoney should also handle it
    $formatted = CRM_Itemmanager_Util::formatLocaleMoney($unitPrice);
    $this->assertNotEmpty($formatted);
  }

  // ── Helper Methods ───────────────────────────────────────────────────

  private function getSeededLineItemId(): int {
    $contribId = $this->seedIds['order'][0] ?? 0;
    $this->assertGreaterThan(0, $contribId, 'Seeded order must exist.');

    $lineItem = civicrm_api3('LineItem', 'getsingle', [
      'contribution_id' => $contribId,
      'options' => ['limit' => 1],
    ]);
    return (int) $lineItem['id'];
  }

  private function createFormDouble(int $lineItemId): CRM_Itemmanager_Test_LineItemEditFormDouble {
    $form = new CRM_Itemmanager_Test_LineItemEditFormDouble();
    $form->_id = $lineItemId;
    $form->publicAssignFormVariables();
    return $form;
  }

  /**
   * Instalment of the given date. By default for the seeded member and the
   * seeded membership, like the instalments of one payment plan.
   */
  private function createFutureOrder(string $receiveDate, ?int $contactId = NULL, bool $ownMembership = FALSE): int {
    $seededMember = $contactId === NULL;
    $contactId = $contactId ?? $this->seedIds['member_contact'][0];
    $priceFieldId = $this->seedIds['price_field'][0];
    $priceFieldValueId = $this->seedIds['price_field_value'][0];
    $financialTypeId = $this->seedIds['financial_type'][0];
    $membershipTypeId = $this->seedIds['membership_type'][0];

    $order = civicrm_api3('Order', 'create', [
      'contact_id' => $contactId,
      'total_amount' => 100,
      'financial_type_id' => $financialTypeId,
      'receive_date' => $receiveDate,
      'is_test' => 1,
      'line_items' => [
        [
          'params' => [
            'contact_id' => $contactId,
            'membership_type_id' => $membershipTypeId,
          ],
          'line_item' => [
            [
              'price_field_id' => $priceFieldId,
              'price_field_value_id' => $priceFieldValueId,
              'qty' => 1,
              'unit_price' => 100,
              'line_total' => 100,
              'financial_type_id' => $financialTypeId,
              'membership_type_id' => $membershipTypeId,
            ],
          ],
        ],
      ],
    ]);

    $contribId = (int) $order['id'];
    if ($seededMember && !$ownMembership) {
      // Order.create makes a membership per order; instalments share one
      CRM_Core_DAO::executeQuery(
        'UPDATE civicrm_line_item li INNER JOIN civicrm_line_item seeded ON seeded.id = %1
         SET li.entity_table = seeded.entity_table, li.entity_id = seeded.entity_id WHERE li.contribution_id = %2',
        [1 => [$this->getSeededLineItemId(), 'Integer'], 2 => [$contribId, 'Integer']]
      );
    }
    $this->contributionIds[] = $contribId;
    return $contribId;
  }

  private function getLineItemByContributionId(int $contribId): array {
    return civicrm_api3('LineItem', 'getsingle', [
      'contribution_id' => $contribId,
      'options' => ['limit' => 1],
    ]);
  }

  private function createControllerStub(array $formValues): object {
    return new class($formValues) {
      private array $values;

      public function __construct(array $values) {
        $this->values = $values;
      }

      public function exportValues($name): array {
        return $this->values;
      }
    };
  }

  private function restoreSeededLineItem(int $lineItemId): void {
    $priceFieldValueId = $this->seedIds['price_field_value'][0];
    $financialTypeId = $this->seedIds['financial_type'][0];
    $contribId = $this->seedIds['order'][0];

    $pfv = civicrm_api3('PriceFieldValue', 'getsingle', ['id' => $priceFieldValueId]);

    CRM_Core_DAO::executeQuery(
      "UPDATE civicrm_line_item SET label = %1, qty = 1, unit_price = %2, line_total = %2, tax_amount = 0, financial_type_id = %3 WHERE id = %4",
      [
        1 => [$pfv['label'], 'String'],
        2 => [(float) $pfv['amount'], 'Float'],
        3 => [$financialTypeId, 'Integer'],
        4 => [$lineItemId, 'Integer'],
      ]
    );

    // Restore contribution total
    $lineTotal = CRM_Price_BAO_LineItem::getLineTotal($contribId);
    $taxTotal = CRM_Itemmanager_Util::getTaxAmountTotalFromContributionID($contribId);
    CRM_Core_DAO::executeQuery(
      "UPDATE civicrm_contribution SET total_amount = %1, net_amount = %1 WHERE id = %2",
      [
        1 => [$lineTotal + $taxTotal, 'Float'],
        2 => [$contribId, 'Integer'],
      ]
    );
  }

  private function initFormController(CRM_Itemmanager_Test_LineItemEditFormDouble $form): void {
    $form->controller = new CRM_Core_Controller_Simple(
      'CRM_Itemmanager_Form_LineItemEdit',
      'Line Item Edit'
    );
  }

  private function filterIds(array $ids): array {
    return array_values(array_filter(array_unique($ids), fn($id) => (int) $id > 0));
  }
}
