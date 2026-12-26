<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Form controller class
 *
 * @see https://docs.civicrm.org/dev/en/latest/framework/quickform/
 */
class CRM_Itemmanager_Form_RenewItemperiods extends CRM_Core_Form {

    public $_contact_id;
    public $_memberships;
    private $_errormessages;

    function __construct()
    {
        parent::__construct();
        $this->_memberships = array();
    }

    /**
     *
     * Get here the membership and price items
     *
     */
    public function preProcess()
    {


            $this->_contact_id = CRM_Utils_Request::retrieve('cid', 'Integer');
            if (!CRM_Itemmanager_Access::canChange((int) $this->_contact_id)) {
                CRM_Utils_System::permissionDenied();
            }
            $this->assign('contact_id', $this->_contact_id);


            // Get the given memberships
            $member_array = CRM_Itemmanager_Util::getLastMemberShipsFullRecordByContactId($this->_contact_id);

            if ($member_array['is_error']) {
                $this->processError("ERROR", E::ts('Retrieve memberships'), $member_array['error_message']);
                return;
            }

            $deceasedStatusId = (int) civicrm_api3('MembershipStatus', 'getvalue', [
                'name' => 'Deceased',
                'return' => 'id',
            ]);

            // Memberships can share a contribution: every item is offered once, under the membership it belongs to
            $offered_membership_ids = array_map(fn($m) => (int) $m['memberdata']['id'], $member_array['values']);
            // per contribution: successor items (item manager ids) which are already offered
            $reflists = array();

            //Create a logical form reference
            foreach ($member_array['values'] as $membership) {
                // Skip disabled or deceased memberships
                if (empty($membership['member_active'])) continue;
                if ((int) $membership['memberdata']['status_id'] === $deceasedStatusId) continue;

                try {
                    //region Related Contributions
                    //get the last record
                    $memberName = $membership['typeinfo']['name'] ?? ('ID ' . $membership['memberdata']['id']);
                    $contributions = array();
                    foreach ($membership['payinfo'] as $contribution_link)
                        if (!empty($contribution_link['contribution_id']))
                            $contributions[] = (int)$contribution_link['contribution_id'];

                    if (empty($contributions)) {
                        $this->_errormessages[] = E::ts('Membership "%1": No contributions found. The membership payment records may be incomplete.', [1 => $memberName]);
                        continue;
                    }

                    $lastid = CRM_Itemmanager_Util::getLastReceiveDateContribution($contributions);
                    if ($lastid <= 0) {
                        $this->_errormessages[] = E::ts('Membership "%1": Could not determine the latest contribution.', [1 => $memberName]);
                        continue;
                    }

                    $firstid = CRM_Itemmanager_Util::getFirstReceiveDateContribution($contributions);
                    if ($firstid <= 0) {
                        $this->_errormessages[] = E::ts('Membership "%1": Could not determine the earliest contribution.', [1 => $memberName]);
                        continue;
                    }

                    $last_contribution = civicrm_api3('Contribution', 'getsingle', array('id' => (int)$lastid));
                    $last_date = $last_contribution['receive_date'];
                    $first_contribution = civicrm_api3('Contribution', 'getsingle', array('id' => (int)$firstid));
                    $first_date = $first_contribution['receive_date'];
                    //endregion


                    //get the line items to the last contribution
                    $linerecords = CRM_Itemmanager_Util::getLineitemFullRecordByContributionId($lastid);
                    if (!empty($linerecords['is_error'])) {
                        $this->_errormessages[] = E::ts('Membership "%1": Could not retrieve line items for contribution %2.', [1 => $memberName, 2 => $lastid]);
                        continue;
                    }
                    if (empty($linerecords)) {
                        $this->_errormessages[] = E::ts('Membership "%1": No line items found for the latest contribution %2.', [1 => $memberName, 2 => $lastid]);
                        continue;
                    }


                    // The first membership of a contribution also takes the items without a membership of their own
                    $takes_unowned = !isset($reflists[$lastid]);
                    $reflists[$lastid] ??= array();
                    $reflist = &$reflists[$lastid];

                    $linelist = array();
                    $has_own_items = FALSE;
                    foreach ($linerecords as $lineitem) {
                        if (!is_array($lineitem) || empty($lineitem['linedata'])) continue;

                        $is_own = self::belongsToMembership($lineitem['linedata'], (int) $membership['memberdata']['id'],
                            $offered_membership_ids, $takes_unowned);
                        $has_own_items = $has_own_items || $is_own;

                        //get the itemmanager records
                        $choices = CRM_Itemmanager_Util::getChoicesOfPricefieldsByFieldID(
                            $lineitem['linedata']['price_field_value_id'], $last_date);

                        //ignore
                        $item_settings = new CRM_Itemmanager_BAO_ItemmanagerSettings();
                        $valid = $item_settings->get('price_field_value_id',
                            $lineitem['linedata']['price_field_value_id']);
                        if ($valid and $item_settings->ignore) continue;


                        // remember existing successor item manager id's
                        if (count($choices['itemmanager_selection']) > 0) {
                            $reflist[$choices['itemmanager_selection'][0]] = TRUE;
                        }

                        if (!$is_own) continue;

                        if (empty($choices['period_data'][0])) {
                            $pfvId = $lineitem['linedata']['price_field_value_id'];
                            $this->_errormessages[] = E::ts('Membership "%1": No period configuration found for price field value %2 ("%3"). Check the Itemmanager settings.', [
                                1 => $memberName,
                                2 => $pfvId,
                                3 => $lineitem['linedata']['label'] ?? $pfvId,
                            ]);
                            continue;
                        }

                        $defaultPeriodKey = max(array_keys($choices['period_data'][0]));
                        $linecollection = array(
                            'name' => '(' . $lineitem['setdata']['id'] . ') ' . $lineitem['linedata']['label'] . ' ' .
                                $lineitem['setdata']['title'],
                            'price_field_value_id' => $lineitem['linedata']['price_field_value_id'],
                            'price_field_id' => $lineitem['fielddata']['id'],
                            'price_set_id' => $lineitem['setdata']['id'],
                            'last_qty' => $lineitem['linedata']['qty'],
                            'last_price_per_interval' => CRM_Itemmanager_Util::formatLocaleMoney(
                                $lineitem['linedata']['unit_price']),
                            'element_item_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                'item_' . $lineitem['fielddata']['id'],
                            'element_hidden_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                'item_' . $lineitem['fielddata']['id'] . '_hidden',
                            'element_new_hidden_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                'item_' . $lineitem['fielddata']['id'] . '_new_hidden',
                            'element_quantity_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                'item_' . $lineitem['fielddata']['id'] . '_' .
                                'quantity_' . $lineitem['linedata']['price_field_value_id'],
                            'element_period_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                'item_' . $lineitem['fielddata']['id'] . '_' .
                                'period_' . $lineitem['linedata']['price_field_value_id'],
                            'choices' => $choices,
                            'new_active_on' => $choices['period_data'][0][$defaultPeriodKey]['active_on'],
                            'new_expire_on' => $choices['period_data'][0][$defaultPeriodKey]['expire_on'],
                            'new_interval_price' => $choices['period_data'][0][$defaultPeriodKey]['interval_price'],
                            'new_period_start_on' => $choices['period_data'][0][$defaultPeriodKey]['period_start_on'],
                            'new_period_end_on' => $choices['period_data'][0][$defaultPeriodKey]['period_end_on'],
                            'help_pre' => $choices['help_pre'][0] ?? '',
                            'new_field' => FALSE,
                            'extend' => $item_settings->extend == TRUE,
                            'bidding' => $item_settings->bidding == TRUE,
                        );
                        $linelist[$lineitem['linedata']['price_field_value_id']] = $linecollection;
                    }

                    if (!$has_own_items) {
                        $this->_errormessages[] = E::ts('Membership "%1": The latest contribution %2 has no items of this membership. It will not be renewed.', [1 => $memberName, 2 => $lastid]);
                    }

                    // add missing line items
                    if (count($linelist) != 0) {
                        $old_price_set_id = current($linelist)['price_set_id'];
                        $successor_array = CRM_Itemmanager_Util::getSuccessorItemsettingsByPriceId($old_price_set_id);
                        $successor_period = $successor_array[0];
                        $sucessor_items = $successor_array[1];

                        foreach ($sucessor_items as $item_setting) {
                            if (!array_key_exists($item_setting['id'], $reflist)) {
                                //get the itemmanager records
                                $choices = CRM_Itemmanager_Util::getMissingChoicesOfPricefieldsByFieldID($item_setting,
                                    $successor_period,
                                    $last_date);

                                //check still if exists
                                $fieldcount = civicrm_api3('PriceFieldValue', 'getcount',
                                    array('id' => (int)$item_setting['price_field_value_id']));

                                if($fieldcount == 0)
                                {
                                    continue;
                                }


                                $pricefieldvalue = civicrm_api3('PriceFieldValue', 'getsingle',
                                    array('id' => (int)$item_setting['price_field_value_id']));
                                $pricefield = civicrm_api3('PriceField', 'getsingle', array('id' => (int)$pricefieldvalue['price_field_id']));
                                $priceset = civicrm_api3('PriceSet', 'getsingle', array('id' => (int)$pricefield['price_set_id']));

                                // In case of an extension we want entries
                                $quantity = 0;
                                if ($item_setting['extend'] == TRUE)
                                    $quantity = 1;

                                if (empty($choices['period_data'][0])) {
                                    $this->_errormessages[] = E::ts('Membership "%1": No period configuration found for successor item "%2" (price field value %3). Check the Itemmanager settings.', [
                                        1 => $memberName,
                                        2 => $pricefieldvalue['label'] ?? '',
                                        3 => $item_setting['price_field_value_id'],
                                    ]);
                                    continue;
                                }

                                $defaultPeriodKey = max(array_keys($choices['period_data'][0]));
                                $linecollection = array(
                                    'name' => '(' . $priceset['id'] . ') ' . $pricefieldvalue['label'] . ' ' .
                                        $priceset['title'],
                                    'price_field_value_id' => $pricefieldvalue['id'],
                                    'price_field_id' => $pricefield['id'],
                                    'price_set_id' => $priceset['id'],
                                    'last_qty' => $quantity,
                                    'last_price_per_interval' => CRM_Itemmanager_Util::formatLocaleMoney(0),
                                    'element_item_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                        'item_' . $pricefield['id'],
                                    'element_hidden_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                        'item_' . $pricefield['id'] . '_hidden',
                                    'element_new_hidden_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                        'item_' . $pricefield['id'] . '_new_hidden',
                                    'element_quantity_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                        'item_' . $pricefield['id'] . '_' .
                                        'quantity_' . $pricefield['id'],
                                    'element_period_name' => 'member_' . $membership['memberdata']['id'] . '_' .
                                        'item_' . $pricefield['id'] . '_' .
                                        'period_' . $pricefieldvalue['id'],
                                    'choices' => $choices,
                                    'new_active_on' => $choices['period_data'][0][$defaultPeriodKey]['active_on'],
                                    'new_expire_on' => $choices['period_data'][0][$defaultPeriodKey]['expire_on'],
                                    'new_interval_price' => $choices['period_data'][0][$defaultPeriodKey]['interval_price'],
                                    'new_period_start_on' => $choices['period_data'][0][$defaultPeriodKey]['period_start_on'],
                                    'new_period_end_on' => $choices['period_data'][0][$defaultPeriodKey]['period_end_on'],
                                    'help_pre' => $choices['help_pre'][0] ?? '',
                                    'new_field' => TRUE,
                                    'extend' => $item_settings->extend == TRUE,
                                    'bidding' => $item_settings->bidding == TRUE,
                                );
                                $linelist[$pricefieldvalue['id']] = $linecollection;
                                $reflist[$item_setting['id']] = TRUE;

                            }

                        }


                    }

                    $form_collection = array(
                        'name' => $membership['typeinfo']['name'],
                        'member_id' => (int)$membership['memberdata']['id'],
                        'status' => $membership['status'],
                        'active' => $membership['member_active'],
                        'lastcontribution_id' => $lastid,
                        'start_date' => CRM_Utils_Date::customFormat(date_create($first_date)->format('Y-m-d'),
                            Civi::settings()->get('dateformatshortdate')),
                        'last_date' => CRM_Utils_Date::customFormat(date_create($last_date)->format('Y-m-d'),
                            Civi::settings()->get('dateformatshortdate')),
                        'line_items' => $linelist,
                        'show' => count($linelist) > 0,


                    );

                    if (!isset($linelist)) continue;

                    $this->_memberships[$membership['memberdata']['id']] = $form_collection;

            }
            catch (\Exception $e) {
                 $this->_errormessages[] = E::ts('Membership "%1": %2', [
                     1 => $memberName ?? ($membership['typeinfo']['name'] ?? '?'),
                     2 => $e->getMessage(),
                 ]);
             }

            }




        $this->assign('memberships', $this->_memberships);
        Civi::resources()->addVars('RenewItemperiods', $this->_memberships);
        $this->assign('errormessages',$this->_errormessages);
        parent::preProcess();
    }//public function preProcess()

    /**
     * Decides whether a line item is renewed with the given membership.
     *
     * Items of another membership of the dialog (also of a cancelled one) stay out. Items without a membership,
     * or of a membership the dialog does not know, go to the first membership of the contribution.
     */
    private static function belongsToMembership(array $line, int $membershipId, array $knownMembershipIds, bool $takesUnowned): bool {
        $owner = $line['entity_table'] === 'civicrm_membership' ? (int) ($line['entity_id'] ?? 0) : 0;
        return $owner === $membershipId || ($takesUnowned && !in_array($owner, $knownMembershipIds, TRUE));
    }

    /**
     * Create Form
     *
     * @throws CRM_Core_Exception
     */
    public function buildQuickForm() {

        $contact = civicrm_api('Contact', 'getsingle', array('version' => 3, 'id' => $this->_contact_id));
        $this->assign("display_name", $contact['display_name']);
        CRM_Utils_System::setTitle(E::ts('Renew periods for booked items for contact ').$contact['display_name']);

        //add itemselections
        foreach ($this->_memberships as $membership) {
          foreach ($membership['line_items'] as $line_item)
          {

            // after a submit the periods of the chosen item are valid, not those of the preselected one
            $chosen_item = (int)($this->_submitValues[$line_item['element_item_name']] ?? 0);
            $period_options = $line_item['choices']['period_selection'][$chosen_item]
                ?? $line_item['choices']['period_selection'][0];

            //Selection of the price item
            $this->add(
            'select',
                $line_item['element_item_name'],
                E::ts('Item'),
                $line_item['choices']['item_selection'], // list of options
                TRUE, // is required
                ['style'=> 'width:100%',
                    'title' => $line_item['choices']['item_selection'][0] ?? '',
                    'onchange'=>"UpdateSettings(CRM.$, CRM._,".
                        $membership['member_id'].",".$line_item['price_field_id'].",".
                        $line_item['price_field_value_id'].",true)"],
            );


            $this->addElement(
                'hidden',
                $line_item['element_hidden_name'],
                $line_item['price_set_id'],
                array('id'=> $line_item['element_hidden_name'],)
            );

              $this->addElement(
                  'hidden',
                  $line_item['element_new_hidden_name'],
                  (int)($line_item['new_field'] == TRUE),
                  array('id'=> $line_item['element_new_hidden_name'],)
              );


              //Selection of the period
            $this->add(
                'select',
                $line_item['element_period_name'],
                E::ts('Periods'),
                $period_options, // list of options
                TRUE, // is required
                ['onchange'=>"UpdateSettings(CRM.$, CRM._,".
                        $membership['member_id'].",".$line_item['price_field_id'].",".
                    $line_item['price_field_value_id'].",false)"],
            );

            $qtyattributes = array(
                'placeholder' => $line_item['last_qty'],
                'size'=>"5",
                'value' => $line_item['last_qty']
            );

            //Selection of the quantity item
            $this->add(
                'text',
                $line_item['element_quantity_name'],
                E::ts('Quantity'),
                $qtyattributes, // list of options
                TRUE, // is required
            );
          }


    }






    $this->addButtons(array(
      array(
        'type' => 'submit',
        'name' => E::ts('Submit'),
        'isDefault' => TRUE,
      ),
    ));

    // export form elements
    $this->assign('elementNames', $this->getRenderableElementNames());
    parent::buildQuickForm();
  }

  public function postProcess() {
    $formvalues = $this->controller->exportValues($this->_name);
    // Memberships of the same contribution with the same new period are renewed in one common plan
    $plans = array();

    foreach ($this->_memberships as $membership)
    {
        // number of periods, start and type of the plan come from the booked items only
        $item_prototypes = array();
        // periods the membership is extended by; more than the instalments with a period exception
        $covered = 0;
        foreach ($membership['line_items'] as $line_item)
        {
            $choices = $line_item['choices'];
            $item_id = (int)($formvalues[$line_item['element_item_name']] ?? 0);
            //skip if the empty item is chosen
            if(!isset($choices['field_value_selection'][$item_id]))
                continue;

            $line_periods = (int)($formvalues[$line_item['element_period_name']]
                ?? max(array_keys($choices['period_selection'][$item_id])));
            $quantity = (float)($formvalues[$line_item['element_quantity_name']] ?? $line_item['last_qty']);
            if($quantity == 0.0 or $line_periods == 0)
                continue;

            $periods = $line_periods;
            $startdate = $choices['period_data'][$item_id][$periods]['period_iso_start_on'] ?? '-';
            $covered = max($covered, $choices['period_data'][$item_id][$periods]['covered_periods'] ?? $periods);
            $periodsIdx = $choices['periodtype'][$item_id];
            $fieldValueId = $choices['field_value_selection'][$item_id];

            $item_prototypes[] = array(
                'manager_id'=> (int)$choices['itemmanager_selection'][$item_id],
                'quantity' => $quantity,
            );
        }

        if(count($item_prototypes) == 0)
            continue;

        //get the itemmanager records
        $item_settings = new CRM_Itemmanager_BAO_ItemmanagerSettings();
        $valid=$item_settings->get('price_field_value_id',
            $fieldValueId);

        $period = new CRM_Itemmanager_BAO_ItemmanagerPeriods();
        $valid = $period->get('id',$item_settings->itemmanager_periods_id);

        $key = implode('|', [$membership['lastcontribution_id'], $periods, $covered, $startdate, $periodsIdx, (int)$period->reverse]);
        $plans[$key] ??= array(
            'lastcontribution_id' => $membership['lastcontribution_id'],
            'periods' => $periods,
            'covered' => $covered,
            'startdate' => $startdate,
            'periodsIdx' => $periodsIdx,
            'reverse' => (bool)$period->reverse,
            'memberships' => array(),
        );
        $plans[$key]['memberships'][] = array(
            'member_id' => $membership['member_id'],
            'name' => $membership['name'],
            'items' => $item_prototypes,
        );

    }//foreach ($this->_memberships as $membership)

    foreach ($plans as $plan)
    {
        $names = implode(', ', array_column($plan['memberships'], 'name'));
        try {
            $planclass = $plan['periods'] == 1
                ? CRM_Itemmanager_Logic_RenewalSingleInstallmentPlan::class
                : CRM_Itemmanager_Logic_RenewalMultipleInstallmentPlan::class;
            $renewal = new $planclass($plan['memberships'][0]['member_id'], $plan['lastcontribution_id'],
                $plan['periods'], $plan['startdate'], $plan['periodsIdx'], $plan['reverse'], $plan['covered']);

            foreach ($plan['memberships'] as $member)
                foreach ($member['items'] as $prototype)
                    $renewal->addLineItemPrototype($prototype['manager_id'], $prototype['quantity'], $member['member_id']);

            $renewal->run();

            $this->processSuccess(E::ts('Membership "%1" has been updated.', [1 => $names]));
        }
        catch (\Throwable $e) {
            // the other plans of the contact are still renewed
            Civi::log()->error('Itemmanager renewal failed: ' . $e->getMessage(), ['exception' => $e]);
            $this->processError(
                E::ts('Membership "%1" could not be updated.', [1 => $names]),
                $e->getMessage(),
                E::ts('Update Membership'));
        }
    }

    parent::postProcess();

  }


    /**
     * If your form requires special validation, add one or more callbacks here
     */
    public function addRules() {
        $this->addFormRule(array('CRM_Itemmanager_Form_RenewItemperiods', 'checkIntegrityRule'), $this);
    }

    /**
     * We validate, that the pricefields for one membership are not mixed.
     * Memberships of the same contribution get one common plan, so they are checked together.
     */
    public static function checkIntegrityRule($values, $files = NULL, $form = NULL) {
        $errors = array();
        $keys = array_keys($values);

        // memberships with at least one booked item, skipped ones (all quantities 0) do not enter the common plan
        $booked = array();
        // items with quantity 0 are not booked, their period count does not matter
        $unbooked_items = array();
        foreach ($values as $key => $value)
            if (preg_match('/^(member_(\d+)_item_\d+)_quantity_/', $key, $match)) {
                if ((float)$value != 0.0)
                    $booked[$match[2]] = TRUE;
                else
                    $unbooked_items[$match[1]] = TRUE;
            }
        $plan_of = function ($member_id) use ($form, $booked) {
            $contribution_id = $form instanceof self ? ($form->_memberships[$member_id]['lastcontribution_id'] ?? NULL) : NULL;
            return ($contribution_id and isset($booked[$member_id])) ? 'contribution_' . $contribution_id : $member_id;
        };
        $items = array();
        $periods = array();
        foreach ($keys as $key) {
            if (strpos($key, 'member_') === 0) {
                $split = explode('_',$key);
                if(count($split)==5 and $split[4] == 'hidden')
                {
                    if($values[$key] == "") continue;
                    $plan = $plan_of($split[1]);

                    //Decide here, if pricesets are equal
                    if(!isset($items[$plan]))
                    {
                        $items[$plan] = $values[$key];
                    }
                    else
                    {
                        //check if all pricesets are equal
                        if($items[$plan] != $values[$key])
                        {
                            $new = $values[$split[0].'_'.$split[1].'_'.$split[2].'_'.$split[3].'_new_hidden'] == 1;

                            if(!$new)
                                $errors[$split[0].'_'.$split[1].'_'.$split[2].'_'.$split[3]] =
                                    '</br>'.ts('The price field has been chosen from a different price set!');

                        }

                    }


                }//if(count($split)==5 and $split[4] == 'hidden')


                if(count($split)==6 and $split[4] == 'period')
                {
                    if(($values[$key])==0 or isset($unbooked_items[implode('_', array_slice($split, 0, 4))])) continue;

                    //Decide here, if pricesets are equal
                    if(!isset($periods [$split[1]]))
                    {
                        $periods [$split[1]] = $values[$key];
                    }
                    else
                    {
                        //check if all pricesets are equal
                        if($periods [$split[1]] != $values[$key])
                            $errors[$key] =
                                '</br>'.ts('The period count for all items has to be equal');
                    }


                }//if(count($split)==5 and $split[4] == 'hidden')


            }
        }

        return empty($errors) ? TRUE : $errors;
    }



    /**
   * Get the fields/elements defined in this form.
   *
   * @return array (string)
   */
  public function getRenderableElementNames() {
    // The _elements list includes some items which should not be
    // auto-rendered in the loop -- such as "qfKey" and "buttons".  These
    // items don't have labels.  We'll identify renderable by filtering on
    // the 'label'.
    $elementNames = array();
    foreach ($this->_elements as $element) {
      /** @var HTML_QuickForm_Element $element */
      $label = $element->getLabel();
      if (!empty($label)) {
        $elementNames[] = $element->getName();
      }
    }
    return $elementNames;
  }


    /**
     * report error data
     */
    protected function processError($status, $title, $message) {
        CRM_Core_Session::setStatus($status . "<br/>" . $message, ts('Error', array('domain' => 'org.stadtlandbeides.itemmanager')), 'error');
        $this->assign("error_title",   $title);
        $this->assign("error_message", $message);


    }

    protected function processSuccess($message) {
        CRM_Core_Session::setStatus($message, ts('Success', array('domain' => 'org.stadtlandbeides.itemmanager')), 'success');



    }

    protected function processInfo($message) {
        CRM_Core_Session::setStatus($message, ts('Info', array('domain' => 'org.stadtlandbeides.itemmanager')), 'info');



    }

}
