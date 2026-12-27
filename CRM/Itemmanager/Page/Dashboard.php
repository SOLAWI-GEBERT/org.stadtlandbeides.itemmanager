<?php
/*
 * ------------------------------------------------------------+
 * | stadt, land, beides - CSA Support                                       |
 * | Copyright (C) 2022 Stadt, Land, Beides                               |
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
 */

use CRM_Itemmanager_ExtensionUtil as E;

class CRM_Itemmanager_Page_Dashboard extends CRM_Core_Page {

  public function run() {
    CRM_Utils_System::setTitle(E::ts('Items Dashboard'));

      $member_list = array();
      $error = False;

      $this->_contact_id = CRM_Utils_Request::retrieve('cid', 'Integer');
      if (!CRM_Itemmanager_Access::canView((int) $this->_contact_id)) {
          CRM_Utils_System::permissionDenied();
      }
      $this->assign('contact_id', $this->_contact_id);
      $this->assign('can_change', CRM_Itemmanager_Access::canChange((int) $this->_contact_id));
      $this->assign('can_link_sepa', CRM_Core_Permission::check('access CiviContribute'));

      // Get the given memberships (lightweight — no line-item details)
      $member_array = CRM_Itemmanager_Util::getLastMemberShipsFullRecordByContactId($this->_contact_id);

      if($member_array['is_error'])
      {
          $error = True;
          $this->assign('data_error',$error);
          $this->processError("ERROR",E::ts('Retrieve memberships'),$member_array['error_message']);
          return;
      }

    foreach ($member_array['values'] As $membership)
    {
        $member_list[] = array(
            'membership_id' => (int)$membership['memberdata']['id'],
            'member_name' => $membership['typeinfo']['name'],
            'status' => $membership['status'],
            'active' => $membership['member_active'],
        );
    }

      $this->assign('member_list',$member_list);
      $this->assign('data_error',$error);

      parent::run();
  }


    /**
     * report error data
     */
    protected function processError($status, $title, $message) {
        CRM_Core_Session::setStatus($status . "<br/>" . $message, ts('Error', array('domain' => 'org.stadtlandbeides.itemmanager')), 'error');
        $this->assign("error_title",   $title);
        $this->assign("error_message", $message);


    }

}
