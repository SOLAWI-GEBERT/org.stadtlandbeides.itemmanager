<?php
/*
 * ------------------------------------------------------------+
 * | stadt, land, beides - CSA Support                                       |
 * | Copyright (C) 2021 Stadt, Land, Beides                               |
 * | Author: A. Gebert (webmaster -at- stadt-land-beides.de)  |
 * | https://stadt-land-beides.de/                                              |
 * +-------------------------------------------------------------+
 * | This program is released as free software under the          |
 * | Affero GPL license. You can redistribute it and/or               |
 * | modify it under the terms of this license which you            |
 * | can read by viewing the included agpl.txt or online             |
 * | at www.gnu.org/licenses/agpl.html. Removal of this            |
 * | copyright header is strictly prohibited without                    |
 * | written permission from the original author(s).                   |
 * +-------------------------------------------------------------
 * Borrowed heavily from
 * https://civicrm.org/extensions/membership-extras
 *
 */

//use CRM_MembershipExtras_Service_MoneyUtilities as MoneyUtilities;
//use CRM_MembershipExtras_Service_MembershipEndDateCalculator as MembershipEndDateCalculator;

/**
 * Renews a payment plan.
 */
abstract class CRM_Itemmanager_Logic_RenewalPaymentPlanBase {
  /**
   * Array with the recurring contribution's data.
   *
   * @var array
   */
  protected $currentRecurringContribution;

  /**
   * ID for the current recurring contribution that is getting renewed.
   *
   * @var int
   */
  protected $currentRecurContributionID;

  /**
   * Array with the recurring contribution's data.
   *
   * @var array
   */
  protected $newRecurringContribution;

  /**
   * Holds the information of the new recurring contribution ID, once its created.
   *
   * @var int
   */
  protected $newRecurringContributionID;

  /**
   * Holds data for the last contribution of the current payment plan.
   *
   * @var array
   */
  protected $lastContribution;

  /**
   * Start date for the new period.
   *
   * @var string
   */
  protected $paymentPlanStartDate;

  /**
   * Start date for renewed memberships.
   *
   * @var
   */
  protected $membershipsStartDate;

  /**
   * The list of line items to be created.
   *
   * @var
   */
  protected $lineItems;


  /**
   * The calculated total amount that to be used to create the recurring
   * contribution as well as the installment contributions.
   *
   * @var int
   */
  protected $totalAmount;

  /**
   * The calculated tax amount that to be used to create the recurring
   * contribution as well as the installment contributions.
   *
   * @var int
   */
  protected $totalTaxAmount = 0;

  /**
     * ID's for the last membership to be updated.
     *
     * @var int
     */
    protected $lastMembershipID;

    /**
     * ID's of all memberships renewed with this plan.
     *
     * @var int[]
     */
    protected $membershipIDs = [];

    /**
     * ID's for the last contribution of the past period.
     *
     * @var int
     */
    protected $lastContributionID;

    /**
     * Count of the periods.
     *
     * @var int
     */
    protected $periods;

    /**
     * Count of the periods the memberships are extended by. Differs from the
     * count of the instalments ($periods) for items with a period exception.
     *
     * @var int
     */
    protected $membershipPeriods;

    /**
     * Type of the periods.
     *
     * @var int
     */
    protected $periodsIdx;

    /**
     * Periods are based on basic price
     *
     * @var bool
     */
    protected $reverse;

    /**
     * Start of the new period.
     *
     * @var DateTime
     */
    protected $newPeriodStartOn;

    protected $listofPlannedDates;


  /**
   * CRM_Itemmanager_Logic_RenewalPaymentPlanBase constructor.
   *
   * @param $lastMembershipID related membership for the renewal
   */
  public function __construct($lastMembershipID,$lastContributionID,$periods,$newisodate, $periodsIdx=2, $reverse=FALSE, $membershipPeriods=NULL) {


      $this->lastMembershipID = $lastMembershipID;
      $this->membershipIDs = [(int) $lastMembershipID];
      $this->lineItems = array();
      $this->listofPlannedDates = array();
      $this->lastContributionID = $lastContributionID;

      $this->newPeriodStartOn = new DateTime($newisodate);
      $this->newPeriodStartOn->setTime(12,0);
      $this->periods = $periods;
      $this->membershipPeriods = $membershipPeriods ?? $periods;
      $this->periodsIdx = $periodsIdx;
      $this->reverse = $reverse;

  }

  /**
   * Sets given recurring contribution ID as the current one and loads its data
   * into a clss attribute.
   *
   * @param $recurringContributionID
   */
  private function setCurrentRecurringContribution($recurringContributionID) {
    $this->currentRecurContributionID = (int)$recurringContributionID;
    if($this->currentRecurContributionID == null)
    {
        return;
    }
    $this->currentRecurringContribution = civicrm_api3('ContributionRecur', 'getsingle', [
      'id' =>(int) $this->currentRecurContributionID,
    ]);
  }


    /**
     *  Set the list of new planned dates
     * @throws Exception
     */
  protected function setListofPlannedReceivedDate()
  {

      for($period=0;$period<$this->periods;$period++)
      {
          $new_date = clone $this->newPeriodStartOn;
          $new_date->add(new DateInterval('P'.$period.'M'));
          $this->listofPlannedDates[] = $new_date;
      }

  }

    /**
     *  Set the list of new planned dates
     * @throws Exception
     */
    protected function setListofPlannedReceivedDateForRepair()
    {

        $new_date = clone $this->newPeriodStartOn;
        $new_date->add(new DateInterval('P1M'));
        $this->listofPlannedDates[] = $new_date;

    }


    /**
     * Repair the given lineitems.
     *
     * @throws \CRM_Core_Exception
     */
    public function repair($contributionParams) {
        $exceptions = [];

        try {
            $this->setListofPlannedReceivedDateForRepair();
            $this->setLastContribution();
            $this->setCurrentRecurringContribution($this->lastContribution['contribution_recur_id']);

        } catch (CRM_Core_Exception $e) {
            $exceptions[] = "An error occurred renewing a payment plan: " . $e->getMessage();

        }

        // without the last contribution there is nothing to copy from
        if (count($exceptions)) {
            throw new CRM_Core_Exception(implode(";\n", $exceptions));
        }

        $transaction = new CRM_Core_Transaction();
        try {
            $this->clone($contributionParams);
        } catch (CRM_Core_Exception $e) {
            $transaction->rollback();
            $exceptions[] = "An error occurred renewing a payment plan: " . $e->getMessage();
        }

        $transaction->commit();

        if (count($exceptions)) {
            throw new CRM_Core_Exception(implode(";\n", $exceptions));
        }
    }

  /**
   * Renews the given payment plan.
   *
   * @throws \CRM_Core_Exception
   */
  public function run() {
    $exceptions = [];

    try {
          $this->setListofPlannedReceivedDate();
          $this->setLastContribution();
          $this->setCurrentRecurringContribution($this->lastContribution['contribution_recur_id']);

      } catch (CRM_Core_Exception $e) {
          $exceptions[] = "An error occurred renewing a payment plan: " . $e->getMessage();

      }

      // without the last contribution there is nothing to renew from
      if (count($exceptions)) {
          throw new CRM_Core_Exception(implode(";\n", $exceptions));
      }

      $transaction = new CRM_Core_Transaction(TRUE);
      try {
          $this->renew();
      } catch (\Throwable $e) {
        // every error: an open transaction would otherwise be committed with half of the plan
        $transaction->rollback();
        $exceptions[] = "An error occurred renewing a payment plan: " . $e->getMessage();
      }

      $transaction->commit();

    if (count($exceptions)) {
      throw new CRM_Core_Exception(implode(";\n", $exceptions));
    }
  }


  /**
   * Renews the current payment plan.
   */
  abstract public function renew();

    /**
     * Clones the current contribution.
     */
    abstract public function clone($contributionParams);


  /**
   * Sets $lastContribution
   */
  private function setLastContribution() {

    $contribution = civicrm_api3('Contribution', 'getsingle',
          array('id' => (int) $this->lastContributionID));

    $softContribution = civicrm_api3('ContributionSoft', 'get', [
      'sequential' => 1,
      'return' => ['contact_id', 'soft_credit_type_id'],
      'contribution_id' => $contribution['id'],
    ]);
    if (!empty($softContribution['values'][0])) {
      $softContribution = $softContribution['values'][0];
      $contribution['soft_credit'] = [
        'soft_credit_type_id' => $softContribution['soft_credit_type_id'],
        'contact_id' => $softContribution['contact_id'],
      ];
    }

    $this->lastContribution = $contribution;
  }


  /**
   * Checks if given line item is a memberhip.
   *
   * @param array $lineItem
   * @param array $priceFieldValue
   *
   * @return boolean
   */
  protected function isMembershipLineItem($lineItem, $priceFieldValue = null) {
    if ($lineItem['entity_table'] == 'civicrm_membership') {
      return TRUE;
    }

    if (isset($priceFieldValue) && !empty($priceFieldValue['membership_type_id'])) {
      return TRUE;
    }

    return FALSE;
  }


  /**
   * Updates amount on recurring contribution by calculating from associated line
   * items.
   *
   */
  protected function updateRecurringContributionAmount() {
    civicrm_api3('ContributionRecur', 'create', [
      'id' => (int)$this->currentRecurContributionID,
      'amount' => $this->totalAmount,
    ]);
  }


  /**
   * Extend all memberships of this plan.
   *
   */
  protected function extendExistingMembership() {

      $typemap = array();
      $typemap[0] = 'D';
      $typemap[1] = 'D';
      $typemap[2] = 'M';
      $typemap[3] = 'Y';
      $period_selected = $typemap[$this->periodsIdx];
      $correctionmap = array();
      $correctionmap[0] = 0;
      $correctionmap[1] = 7;
      $correctionmap[2] = 0;
      $correctionmap[3] = 0;
      $correction_selected = $correctionmap[$this->periodsIdx];


      $new_end_date = clone $this->newPeriodStartOn;
    //overcome last period
    $duration = $this->membershipPeriods + $correction_selected;
    $new_end_date->add(new DateInterval('P'.($duration).$period_selected));
    //go to the last day - 1
    $new_end_date->sub(new DateInterval('P1D'));

    foreach ($this->membershipIDs as $membershipID) {
      $membership = new CRM_Member_DAO_Membership();
      $membership->id = $membershipID;
      $membership->start_date = $this->newPeriodStartOn->format('Ymd');
      $membership->end_date = $new_end_date->format('Ymd');
      $membership->save();
    }
  }


    /**
     * Takes the base data for one lineitem in an inner list. This prototype is used for the installments.
     * This has to be called befor run()
     *
     * @param $itemmanagerID
     * @param $quantity
     * @param int|null $membershipID membership of the item, default: the membership of the plan
     * @throws API_Exception
     * @throws CRM_Core_Exception
     * @throws CiviCRM_API3_Exception
     * @throws \Civi\API\Exception\UnauthorizedException
     */
  public function addLineItemPrototype($itemmanagerID,$quantity,$membershipID = NULL){

      $membershipID = (int) ($membershipID ?? $this->lastMembershipID);
      if (!in_array($membershipID, $this->membershipIDs, TRUE))
          $this->membershipIDs[] = $membershipID;

      $manager_item = new CRM_Itemmanager_BAO_ItemmanagerSettings();
      $valid=$manager_item->get('id',(int) $itemmanagerID);

      $period_item = new CRM_Itemmanager_BAO_ItemmanagerPeriods();
      $valid = $period_item->get('id',$manager_item->itemmanager_periods_id);

      $pricefieldvalue = civicrm_api3('PriceFieldValue', 'getsingle',
          array('id' => (int)$manager_item->price_field_value_id));

      $periods = (int)$period_item->periods;
      if ($manager_item->enable_period_exception)
          $periods = $manager_item->exception_periods;
      if (!$valid or $periods == 0 or $period_item->reverse) $periods = 1;

      //calculate the interval price
      $unit_price = $pricefieldvalue['amount']/$periods;

      $tax = 0.0;
      if(CRM_Itemmanager_Util::isTaxEnabledInFinancialType((int) $pricefieldvalue['financial_type_id']))
          $tax = CRM_Itemmanager_Util::getTaxRateInFinancialType((int) $pricefieldvalue['financial_type_id']);
      $total = $quantity * $unit_price;
      $new_tax = $quantity * $unit_price * $tax/100.0;

      // API3 omits the key for a price field value without membership type (PHP 8: undefined key)
      if (($pricefieldvalue['membership_type_id'] ?? NULL) != 'NULL')
      {
          $entity = 'civicrm_membership';
          $entity_id = $membershipID;
      }
      else
      {
          $entity = 'civicrm_contribution';
          $entity_id = 'NULL';
      }

      $lineItemParams = [
          'entity_table' => $entity,
          'entity_id' => $entity_id,
          'price_field_id' => (int)$pricefieldvalue['price_field_id'],
          'label' => $pricefieldvalue['label'],
          'qty' => $quantity,
          'unit_price' => $unit_price,
          'line_total' => $total,
          'tax_amount' => $new_tax,
          'price_field_value_id' => (int)$pricefieldvalue['id'],
          'financial_type_id' => (int)$pricefieldvalue['financial_type_id'],
          'non_deductible_amount' => (int)$pricefieldvalue['non_deductible_amount'],
      ];

    $this->lineItems[] = $lineItemParams;
  }


  /**
   * Sets $totalAmount and $totalTaxAmount
   * based on the line items to be created
   * data.
   */
  protected function setTotalAndTaxAmount() {
    $totalAmount = 0;
    $taxAmount = 0;
    foreach ($this->lineItems  as $lineItem) {
      $totalAmount += $lineItem['line_total'];
      if (!empty($lineItem['tax_amount'])) {
        $totalAmount += $lineItem['tax_amount'];
        $taxAmount += $lineItem['tax_amount'];
      }
    }

    $this->totalAmount = $totalAmount;
    $this->totalTaxAmount = $taxAmount;
  }

  /**
   * Records the payment plan first contribution.
   */
  protected function recordPaymentPlanFirstContribution($newPaymentDate) {
    $params =  [
      'currency' => $this->lastContribution['currency'],
      'source' => $this->lastContribution['contribution_source'],
      'contact_id' => $this->lastContribution['contact_id'],
      'fee_amount' => $this->lastContribution['fee_amount'],
      'net_amount' =>  $this->totalAmount - $this->lastContribution['fee_amount'],
      'total_amount' => $this->totalAmount,
      'receive_date' => $newPaymentDate->format('Y-m-d'),
      'payment_instrument_id' => $this->lastContribution['payment_instrument_id'],
      'financial_type_id' => $this->lastContribution['financial_type_id'],
      'is_test' => $this->lastContribution['is_test'],
      'contribution_status_id' => 2,
      'is_pay_later' => TRUE,
      'skipLineItem' => 1,
      'skipCleanMoney' => TRUE,
      'contribution_recur_id' => $this->newRecurringContributionID,
    ];

    if (!empty($this->totalTaxAmount)) {
      $params['tax_amount'] = $this->totalTaxAmount;
    }

    if (!empty($this->lastContribution['soft_credit'])) {
      $params['soft_credit'] = $this->lastContribution['soft_credit'];
    }

    $contribution = CRM_Contribute_BAO_Contribution::create($params);

    $contributionSoftParams = $params['soft_credit'] ?? NULL;
    if (!empty($contributionSoftParams)) {
      $contributionSoftParams['contribution_id'] = $contribution->id;
      $contributionSoftParams['currency'] = $contribution->currency;
      $contributionSoftParams['amount'] = $contribution->total_amount;
      CRM_Contribute_BAO_ContributionSoft::add($contributionSoftParams);
    }

    CRM_MembershipExtras_Service_CustomFieldsCopier::copy(
      $this->lastContribution['id'],
      $contribution->id,
      'Contribution'
    );

    foreach($this->lineItems as &$lineItem) {
      $lineItem['contribution_id'] = $contribution->id;

      if ($lineItem['entity_table'] === 'civicrm_contribution') {
        $lineItem['entity_id'] = $contribution->id;
      }

      if ($this->isDuplicateLineItem($lineItem)) {
        continue;
      }

      $newLineItem = CRM_Price_BAO_LineItem::create($lineItem);
      CRM_Financial_BAO_FinancialItem::add($newLineItem, $contribution);

      if (!empty($contribution->tax_amount) && !empty($newLineItem->tax_amount)) {
        CRM_Financial_BAO_FinancialItem::add($newLineItem, $contribution, TRUE);
      }

      if ($this->isMembershipLineItem($lineItem)) {
        CRM_Member_BAO_MembershipPayment::create([
          'membership_id' => $lineItem['entity_id'],
          'contribution_id' => $contribution->id,
        ]);
      }
    }
  }

  /**
   * Checks if given line item already exists.
   *
   * Checks if there is already a similar line item related to the contribution,
   * by checking if there is already a line item with same entity_table,
   * entity_id, contribution_id, price_field_value_id, and price_field_id.
   *
   * @param array $lineItem
   *   Data for the line item to be used to check if it already exists.
   *
   * @return bool
   *   TRUE if it finds a line item with the same combination of fields, FALSE
   *   otherwise.
   *
   * @throws \CiviCRM_API3_Exception
   */
  private function isDuplicateLineItem($lineItem) {
    $priceFieldID = $lineItem['price_field_id'];
    $priceFieldValueID = $lineItem['price_field_value_id'];
    if (!$priceFieldID || !$priceFieldValueID) {
      return FALSE;
    }

    $result = civicrm_api3('LineItem', 'get', [
      'entity_table' => $lineItem['entity_table'],
      'entity_id' => $lineItem['entity_id'],
      'contribution_id' => $lineItem['contribution_id'],
      'price_field_id' => $priceFieldID,
      'price_field_value_id' => $priceFieldValueID,
    ]);

    if ($result['count'] > 0) {
      return TRUE;
    }

    return FALSE;
  }


}
