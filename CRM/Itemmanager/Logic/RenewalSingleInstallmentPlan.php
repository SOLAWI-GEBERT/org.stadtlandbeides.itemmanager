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
*/

use CRM_MembershipExtras_Service_MoneyUtilities as MoneyUtilities;
use CRM_MembershipExtras_Service_InstallmentReceiveDateCalculator as InstallmentReceiveDateCalculator;

/**
 * Renews the payment plan and the related memberships if it paid by once and
 * not using installments.
 *
 * Paid by once (no installments) payment plan get renewed by creating single
 * pending contribution that links to the already existing recurring
 * contribution.
 */
class CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan extends CRM_Itemmanager_Logic_RenewalPaymentPlanBase {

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
   //ToDo: Decide to support recurring lineitems $this->endCurrentLineItemsAndCreateNewOnesForNextPeriod($this->currentRecurContributionID);
    $this->setTotalAndTaxAmount();
    if($this->currentRecurContributionID != null)
    {
        $this->updateRecurringContributionAmount();
        $this->setNewRecurringContribution();
    }
    $this->recordPaymentPlanFirstContribution($this->newPeriodStartOn);
    $this->extendExistingMembership();

  }

    /**
     * @inheritdoc
     */
    public function clone($contributionParams) {

        $this->setTotalAndTaxAmount();
        foreach ($this->listofPlannedDates as $date) {
            $this->recordPaymentPlanFirstContribution($date);
        }
    }

  /**
   * Sets new recurring contribution from current recurring contribution.
   */
  private function setNewRecurringContribution() {
    $this->newRecurringContributionID = $this->currentRecurContributionID;
    $this->newRecurringContribution = civicrm_api3('ContributionRecur', 'getsingle', [
      'id' => $this->newRecurringContributionID,
    ]);
  }


}
