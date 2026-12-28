<?php

use CRM_Itemmanager_ExtensionUtil as E;

require_once 'CRM/Core/Form.php';

/**
 * Form controller for editing a single line item.
 *
 * Integrated from biz.jmaconsulting.lineitemedit (CRM_Lineitemedit_Form_Edit).
 *
 * @see http://wiki.civicrm.org/confluence/display/CRMDOC43/QuickForm+Reference
 */
class CRM_Itemmanager_Form_LineItemEdit extends CRM_Core_Form {

  public $_id;

  public $_values;

  public $_isQuickConfig = FALSE;

  public $_priceFieldInfo = [];

  protected $_lineitemInfo;

  protected $submittableMoneyFields = ['unit_price', 'line_total', 'tax_amount'];

  public function preProcess() {
    $this->_id = CRM_Utils_Request::retrieve('id', 'Positive', $this);
    $this->assignFormVariables();
  }

  private function isTaxEnabledInFinancialType($financialTypeId) {
    return CRM_Itemmanager_Util::isTaxEnabledInFinancialType($financialTypeId);
  }

  public function assignFormVariables($params = []) {

    $this->_lineitemInfo = civicrm_api3('lineItem', 'getsingle', array('id' => $this->_id));
    $this->_lineitemInfo['tax_amount'] = $this->_lineitemInfo['tax_amount'] ?? 0.00;
    foreach (CRM_Itemmanager_Util_LineItemEditor::getLineitemFieldNames() as $attribute) {
      if (in_array($attribute, $this->submittableMoneyFields)) {
        $this->_values[$attribute] = CRM_Itemmanager_Util::formatLocaleMoney(abs($this->_lineitemInfo[$attribute]));
      }
      elseif ($attribute === 'qty') {
        $this->_values[$attribute] = (int) abs($this->_lineitemInfo[$attribute]);
      }
      else {
        $this->_values[$attribute] = $this->_lineitemInfo[$attribute] ?? 0;
      }
    }
    $this->_values['currency'] = CRM_Core_DAO::getFieldValue(
      'CRM_Financial_DAO_Currency',
      CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $this->_lineitemInfo['contribution_id'], 'currency'),
      'symbol',
      'name'
    );

    $this->_isQuickConfig = empty($this->_lineitemInfo['price_field_id']);

    if (!empty($this->_lineitemInfo['price_field_id'])) {
      $this->_priceFieldInfo = civicrm_api3('PriceField', 'getsingle', array('id' => $this->_lineitemInfo['price_field_id']));
      $this->_isQuickConfig = (bool) CRM_Core_DAO::getFieldValue('CRM_Price_DAO_PriceSet', $this->_priceFieldInfo['price_set_id'], 'is_quick_config');

      $helpTexts = [];
      $priceSet = civicrm_api3('PriceSet', 'getsingle', [
        'id' => $this->_priceFieldInfo['price_set_id'],
        'return' => ['title', 'help_pre', 'help_post'],
      ]);
      if (!empty($priceSet['help_pre'])) {
        $helpTexts[] = $priceSet['help_pre'];
      }
      if (!empty($priceSet['help_post'])) {
        $helpTexts[] = $priceSet['help_post'];
      }
      if (!empty($this->_priceFieldInfo['help_pre'])) {
        $helpTexts[] = $this->_priceFieldInfo['help_pre'];
      }
      if (!empty($this->_priceFieldInfo['help_post'])) {
        $helpTexts[] = $this->_priceFieldInfo['help_post'];
      }
      $this->assign('helpTexts', $helpTexts);
    }
  }

  public function setDefaultValues() {
    return $this->_values;
  }

  public function buildQuickForm() {
    $fieldNames = array_keys($this->_values);
    $this->assign('currency', $this->_values['currency']);
    foreach ($fieldNames as $fieldName) {
      $required = TRUE;
      if ($fieldName == 'line_total') {
        $this->add('text', 'line_total', E::ts('Total amount'), array(
          'size' => 6,
          'maxlength' => 14,
          'readonly' => TRUE)
        );
        continue;
      }
      elseif ($fieldName == 'currency') {
        continue;
      }
      $properties = array(
        'entity' => 'LineItem',
        'name' => $fieldName,
        'context' => 'create',
        'action' => 'create',
      );
      if ($fieldName == 'financial_type_id') {
        CRM_Financial_BAO_FinancialType::getAvailableFinancialTypes($financialTypes);
        $properties['options'] = $financialTypes;
      }
      elseif ($fieldName == 'tax_amount') {
        $properties['readonly'] = TRUE;
        $required = FALSE;
      }

      $ele = $this->addField($fieldName, $properties, $required);
    }
    $this->assign('taxRates', json_encode(CRM_Core_PseudoConstant::getTaxRates()));

    $this->assign('isTaxEnabled', $this->isTaxEnabledInFinancialType($this->_values['financial_type_id']));

    // Count future contributions with the same price_field_value_id
    $futureCount = $this->countFutureLineItems();
    $this->assign('futureCount', $futureCount);
    if ($futureCount > 0) {
      $this->add('checkbox', 'apply_future', E::ts('Apply to %1 future contributions', [1 => $futureCount]));
    }

    $this->addFormRule(array(__CLASS__, 'formRule'), $this);

    $this->addButtons(array(
      array(
        'type' => 'submit',
        'name' => ts('Submit'),
        'isDefault' => TRUE,
      ),
      array(
        'type' => 'cancel',
        'name' => ts('Close'),
      ),
    ));

    parent::buildQuickForm();
  }

  public static function formRule($fields, $files, $self) {
    $errors = array();

    if (!ctype_digit(trim($fields['qty']))) {
      $errors['qty'] = E::ts('Please enter a whole number for quantity');
    }

    return $errors;
  }

  /** The edited item is cancelled and no other item of its membership is active. */
  private bool $restoresLastItem = FALSE;

  public function postProcess() {
    $values = $this->getSubmittedValues();
    $contactId = CRM_Core_DAO::getFieldValue('CRM_Contribute_BAO_Contribution',
      $this->_lineitemInfo['contribution_id'],
      'contact_id'
    );

    // Total and tax are calculated by the service, not taken from the browser (CRM.formatMoney rounds
    // to 2 decimals, H25), so an edited line is not reported again by the repair pages.
    $params = array(
      'financial_type_id' => $values['financial_type_id'],
      'label' => $values['label'],
      'qty' => (int) $values['qty'],
      'unit_price' => CRM_Itemmanager_Util::toMachineMoney($values['unit_price']),
    );

    // read before the transaction, the lock must be its first query
    $future = empty($values['apply_future']) ? [] : $this->getFutureLineItems();

    $this->restoresLastItem = (float) $this->_lineitemInfo['qty'] == 0
      && CRM_Itemmanager_Service_LineItemCancel::endsMembership($this->_lineitemInfo);

    // Line item, contribution, bookings and membership change together or not at all
    CRM_Core_Transaction::create(TRUE)->run(function () use ($params, $future, $contactId) {
      CRM_Itemmanager_Service_LineItemChange::lock(array_merge([$this->_lineitemInfo['contribution_id']], $future));
      CRM_Itemmanager_Service_LineItemChange::apply((int) $this->_id, $params);
      $lineItem = civicrm_api3('LineItem', 'getsingle', ['id' => $this->_id]);

      // Apply to future contributions if checkbox was checked
      if ($future) {
        $this->applyToFutureContributions($params);
      }

      if (in_array($this->_lineitemInfo['entity_table'], ['civicrm_membership', 'civicrm_participant']) && !empty($lineItem['entity_id'])) {
        // The saved line item: the record read before the edit still has the old quantity.
        $this->updateEntityRecord($lineItem);
        $entityTab = ($this->_lineitemInfo['entity_table'] == 'civicrm_membership') ? 'member' : 'participant';
        $this->ajaxResponse['updateTabs']['#tab_' . $entityTab] = CRM_Contact_BAO_Contact::getCountComponent(str_replace('civicrm_', '', $this->_lineitemInfo['entity_table']), $contactId);
      }
    });
    parent::postProcess();
  }

  /**
   * FROM/WHERE part and parameters for the line items the edit can be applied
   * to: same price_field_value_id, same contact and - if the edited line belongs
   * to a membership - no line of another membership; contributions from the
   * current one onwards, also paid and submitted ones, but no cancelled
   * contributions or items. Used for counting and for applying, so that the number
   * shown in the form is the number of line items changed.
   *
   * @return array [string $sql, array $params]
   */
  private function getFutureLineItemsQuery(): array {
    $contribution = CRM_Core_DAO::executeQuery(
      'SELECT contact_id, receive_date FROM civicrm_contribution WHERE id = %1',
      [1 => [(int) $this->_lineitemInfo['contribution_id'], 'Integer']]
    );
    $contribution->fetch();
    $sql = "
      FROM civicrm_line_item li
      INNER JOIN civicrm_contribution c ON li.contribution_id = c.id
      WHERE li.price_field_value_id = %1
      AND li.id != %2
      AND c.receive_date >= %3
      AND c.contribution_status_id NOT IN (%4)
      AND c.is_template = 0
      AND c.contact_id = %5
    ";
    $params = [
      1 => [(int) $this->_lineitemInfo['price_field_value_id'], 'Integer'],
      2 => [(int) $this->_id, 'Integer'],
      3 => [$contribution->receive_date, 'String'],
      4 => [implode(',', CRM_Itemmanager_Util::getCancelledContributionStatusIds()), 'CommaSeparatedIntegers'],
      5 => [(int) $contribution->contact_id, 'Integer'],
    ];
    // A cancelled item (quantity 0) stays cancelled, unless the edit starts from a cancelled one to restore it
    if ((float) $this->_lineitemInfo['qty'] != 0) {
      $sql .= ' AND li.qty <> 0';
    }
    if (($this->_lineitemInfo['entity_table'] ?? '') === 'civicrm_membership' && !empty($this->_lineitemInfo['entity_id'])) {
      $sql .= " AND (li.entity_table <> 'civicrm_membership' OR li.entity_id = %6)";
      $params[6] = [(int) $this->_lineitemInfo['entity_id'], 'Integer'];
    }
    return [$sql, $params];
  }

  /**
   * Count the line items the edit can be applied to.
   */
  private function countFutureLineItems() {
    if (empty($this->_lineitemInfo['price_field_value_id'])) {
      return 0;
    }
    [$sql, $params] = $this->getFutureLineItemsQuery();
    return (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(DISTINCT li.id)' . $sql, $params);
  }

  /**
   * @return array [line item id => contribution id]
   */
  private function getFutureLineItems(): array {
    if (empty($this->_lineitemInfo['price_field_value_id'])) {
      return [];
    }
    [$sql, $params] = $this->getFutureLineItemsQuery();
    return CRM_Core_DAO::executeQuery('SELECT li.id AS line_id, li.contribution_id' . $sql . ' ORDER BY c.receive_date, li.id', $params)
      ->fetchMap('line_id', 'contribution_id');
  }

  /**
   * Apply the same edit (label, unit_price, qty, financial_type) to the
   * line items of the same member from the current contribution onwards.
   */
  private function applyToFutureContributions($params) {
    foreach (array_keys($this->getFutureLineItems()) as $lineId) {
      CRM_Itemmanager_Service_LineItemChange::apply($lineId, $params);
    }
  }

  protected function updateEntityRecord($lineItem) {
    $params = ['id' => $lineItem['entity_id']];
    if (($lineItem['entity_table'] == 'civicrm_membership')) {
      // Quantity 0 on one instalment must not end the membership, only on the last active one
      if ($lineItem['qty'] == 0 && CRM_Itemmanager_Service_LineItemCancel::endsMembership($lineItem)) {
        CRM_Itemmanager_Service_LineItemCancel::cancelMembership((int) $lineItem['entity_id']);
        return;
      }
      if ($this->restoresLastItem && $lineItem['qty'] > 0) {
        CRM_Itemmanager_Service_LineItemCancel::restoreMembership((int) $lineItem['entity_id']);
      }
      // A status fixed by hand stays: without this check core would calculate a new one and leave it fixed
      if (CRM_Core_DAO::singleValueQuery('SELECT is_override FROM civicrm_membership WHERE id = %1', [1 => [$lineItem['entity_id'], 'Integer']])) {
        return;
      }
      $membership = \Civi\Api4\Membership::update(TRUE)
        ->addWhere('id', '=', $lineItem['entity_id']);

      if (!empty($lineItem['price_field_value_id'])) {
        $memberNumTerms = CRM_Core_DAO::getFieldValue('CRM_Price_DAO_PriceFieldValue', $lineItem['price_field_value_id'], 'membership_num_terms');
        $memberNumTerms = empty($memberNumTerms) ? 1 : $memberNumTerms;
        $memberNumTerms = $lineItem['qty'] * $memberNumTerms;
        $membership->addValue('num_terms', $memberNumTerms);
        // The membership type stays as it is: the form cannot change the price option, and an item may
        // belong to a membership of another type (e.g. a supporter fee on a share).
      }
      $membership->addValue('skipStatusCal', FALSE);

      $membership->execute();
    }
    else {
      $line = array();
      $lineTotal = 0;
      $getUpdatedLineItems = CRM_Utils_SQL_Select::from('civicrm_line_item')
                              ->where([
                                "entity_table = '!et'",
                                "entity_id = #eid",
                                "qty > 0",
                              ])
                              ->param('!et', $lineItem['entity_table'])
                              ->param('#eid', $lineItem['entity_id'])
                              ->execute()
                              ->fetchAll();
      foreach ($getUpdatedLineItems as $updatedLineItem) {
        $line[] = $updatedLineItem['label'] . ' - ' . (float) $updatedLineItem['qty'];
        $lineTotal += $updatedLineItem['line_total'] + (float) $updatedLineItem['tax_amount'];
      }
      $params['fee_level'] = implode(', ', $line);
      $params['fee_amount'] = $lineTotal;
      civicrm_api3('Participant', 'create', $params);

      CRM_Event_BAO_Participant::addActivityForSelection($lineItem['entity_id'], 'Change Registration');
    }
  }

}
