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
 *
 * Borrowed heavily from
 * https://civicrm.org/extensions/membership-extras
 */

use CRM_MembershipExtras_Service_MembershipInstallmentsHandler as MembershipInstallmentsHandler;
use CRM_MembershipExtras_Service_InstallmentReceiveDateCalculator as InstallmentReceiveDateCalculator;
use CRM_MembershipExtras_Service_MoneyUtilities as MoneyUtilities;

/**
 * Renews a payment plan with multiple installments.
 */
class CRM_Itemmanager_Logic_RenewalMultipleInstallmentPlan extends CRM_Itemmanager_Logic_RenewalPaymentPlanBase {

  /**
   * List of line items to be renewed.
   *
   * @var array
   */
  private $linesToBeRenewed = [];


  /**
   * @inheritdoc
   */
  public function renew() {

    $this->extendExistingMembership();
    $this->setTotalAndTaxAmount();
    $this->createRecurringContribution();
      foreach ($this->listofPlannedDates as $date) {
          $this->recordPaymentPlanFirstContribution($date);
      }
  }

    /**
     * @inheritdoc
     */
    public function clone($contributionParams) {

        $this->setTotalAndTaxAmount();
        $this->createRecurringContribution($contributionParams);
        foreach ($this->listofPlannedDates as $date) {
            $this->recordPaymentPlanFirstContribution($date);
        }
    }

  /**
   * Renews the current membership recurring contribution by creating a new one
   * based on its data.
   *
   * The new recurring contribution will then be set to be the current recurring
   * contribution.
   *
   * @throws \Exception
   */
  private function createRecurringContribution($contributionParams=null) {
    $currentRecurContribution = $this->currentRecurringContribution;
    // Ein verlängerter Plan ist immer ein ME-Ratenplan: trägt der alte Plan keinen Zahlungsprozessor,
    // bekommt der neue den Standardprozessor der Ratenpläne („Ratenplan (Abrechnung)“).
    $paymentProcessorID = !empty($currentRecurContribution['payment_processor_id'])
      ? $currentRecurContribution['payment_processor_id']
      : (CRM_MembershipExtras_SettingsManager::getDefaultProcessorID() ?: NULL);

    $this->paymentPlanStartDate = $this->newPeriodStartOn;
    $this->membershipsStartDate = $this->newPeriodStartOn;
    $paymentInstrumentName = $this->getPaymentMethodNameFromItsId($currentRecurContribution['payment_instrument_id']);


    $params=  [
          'sequential' => 1,
          'contact_id' => $currentRecurContribution['contact_id'],
          'amount' => $this->totalAmount,
          'currency' => $currentRecurContribution['currency'],
          'frequency_unit' => $currentRecurContribution['frequency_unit'],
          'frequency_interval' => $currentRecurContribution['frequency_interval'],
          // a repaired plan keeps the number of the old plan, a renewed one gets its own
          'installments' => $contributionParams ? $currentRecurContribution['installments'] : $this->periods,
          'contribution_status_id' => '2',
          'is_test' => $currentRecurContribution['is_test'],
          // ME-Auto-Renewal ist entfernt; verlängert wird nur über dieses Formular
          'auto_renew' => 0,
          'cycle_day' => $currentRecurContribution['cycle_day'],
          'payment_processor_id' => $paymentProcessorID,
          'financial_type_id' => $currentRecurContribution['financial_type_id'],
          'payment_instrument_id' => $paymentInstrumentName,
          'start_date' => $this->newPeriodStartOn->format('Y-m-d'),
      ];

    if($contributionParams)
    {
        $params['contribution_status_id'] = $contributionParams['contribution_status_id'];
    }


    $newRecurringContribution = civicrm_api3('ContributionRecur', 'create',$params )['values'][0];

//  ToDo: Install Mmbership Extras  CRM_MembershipExtras_Service_CustomFieldsCopier::copy(
//      $currentRecurContribution['id'],
//      $newRecurringContribution['id'],
//      'ContributionRecur'
//    );
    $this->updateFieldsLinkingPeriods($currentRecurContribution['id'], $newRecurringContribution['id']);
  //ToDo: Copy to membership extra  $this->copyRecurringLineItems($currentRecurContribution, $newRecurringContribution);
    $this->newRecurringContribution = $newRecurringContribution;
    $this->newRecurringContributionID = $newRecurringContribution['id'];
  }


  /**
   * Obtains payment method name, given its ID.
   *
   * @param int $paymentMethodId
   *
   * @return array
   */
  private function getPaymentMethodNameFromItsId($paymentMethodId) {
    return civicrm_api3('OptionValue', 'getvalue', [
      'return' => 'name',
      'option_group_id' => 'payment_instrument',
      'value' => $paymentMethodId,
    ]);
  }

  /**
   * Uses given ID's to set 'previous period' on new payment plan, and 'next
   * period' on current payment plan.
   *
   * @param int $currentContributionID
   * @param int $nextContributionID
   */
  private function updateFieldsLinkingPeriods($currentContributionID, $nextContributionID) {
    // The custom group "related_payment_plan_periods" was removed from Membership Extras in 2021.
    // Older installations still have it and keep the link; new installations skip it.
    $fields = \Civi\Api4\CustomField::get(FALSE)
      ->addSelect('id', 'name')
      ->addWhere('custom_group_id:name', '=', 'related_payment_plan_periods')
      ->addWhere('name', 'IN', ['previous_period', 'next_period'])
      ->execute()
      ->indexBy('name')
      ->column('id');
    if (count($fields) < 2) {
      return;
    }
    $previousPeriodFieldID = $fields['previous_period'];
    $nextPeriodFieldID = $fields['next_period'];

    civicrm_api3('ContributionRecur', 'create', [
      'id' => $currentContributionID,
      'custom_' . $nextPeriodFieldID => $nextContributionID,
    ]);

    civicrm_api3('ContributionRecur', 'create', [
      'id' => $nextContributionID,
      'custom_' . $previousPeriodFieldID => $currentContributionID,
    ]);
  }


}
