<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Consistency check: display only. Shows how many records each check finds
 * and, for one check, the first records with a link to the contact.
 */
class CRM_Itemmanager_Page_ConsistencyCheck extends CRM_Core_Page {

  public function run() {
    CRM_Utils_System::setTitle(E::ts('Consistency Check'));

    $key = CRM_Utils_Request::retrieve('check', 'String');
    $baseUrl = CRM_Utils_System::url('civicrm/items/consistency', 'reset=1');
    $this->assign('base_url', $baseUrl);
    $this->assign('levels', [
      CRM_Itemmanager_Util_ConsistencyCheck::LEVEL_CHECK => E::ts('Check'),
      CRM_Itemmanager_Util_ConsistencyCheck::LEVEL_NOTE => E::ts('Note'),
    ]);

    $detail = NULL;
    $detailError = NULL;
    if ($key !== NULL && $key !== '') {
      try {
        $detail = CRM_Itemmanager_Util_ConsistencyCheck::details($key);
      }
      catch (Exception $e) {
        $detailError = $e->getMessage();
      }
      if ($detail === NULL && $detailError === NULL) {
        $detailError = E::ts('Unknown check.');
      }
    }
    $this->assign('detail', $detail);
    $this->assign('detail_error', $detailError);

    if ($detail === NULL) {
      $checks = CRM_Itemmanager_Util_ConsistencyCheck::run();
      $groups = [];
      $findings = 0;
      foreach (CRM_Itemmanager_Util_ConsistencyCheck::groups() as $groupKey => $label) {
        $groups[$groupKey] = ['label' => $label, 'checks' => []];
      }
      foreach ($checks as $check) {
        $check['url'] = CRM_Utils_System::url('civicrm/items/consistency', 'reset=1&check=' . $check['key']);
        $groups[$check['group']]['checks'][] = $check;
        if ($check['number']) {
          $findings++;
        }
      }
      $this->assign('groups', array_filter($groups, function ($group) {
        return !empty($group['checks']);
      }));
      $this->assign('findings', $findings);
      $this->assign('checks_total', count($checks));
    }

    parent::run();
  }

}
