<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * SEPA payment assignment for all members (administration).
 *
 * Shows per contact what there is to link for one financial type and a range of
 * months, and links or unlinks the selected contacts in one go. The figures and
 * the actions come from CRM_Itemmanager_Service_SepaLink via SepaLinkAllStub.
 */
class CRM_Itemmanager_Page_SepaLinkAll extends CRM_Core_Page {

    public function run() {
        CRM_Utils_System::setTitle(E::ts('SEPA Payment Assignment (all members)'));

        $this->assign('stub_url', CRM_Utils_System::url('civicrm/items/sepalinkallstub', '', TRUE, NULL, FALSE));
        $this->assign('section_url', CRM_Utils_System::url('civicrm/sepastub', 'action=browse', TRUE, NULL, FALSE));
        $this->assign('contact_url', CRM_Utils_System::url('civicrm/contact/view', 'reset=1', TRUE, NULL, FALSE));
        $this->assign('assistant_url', CRM_Itemmanager_Service_SepaAssistant::isEnabled()
            ? CRM_Utils_System::url('civicrm/items/sepaassistantstub', '', TRUE, NULL, FALSE) : '');
        $this->assign('financial_types', CRM_Itemmanager_Service_SepaLink::getFinancialTypes());
        $this->assign('month_from', date('Y') . '-01');
        $this->assign('month_to', date('Y-m'));

        $tags = \Civi\Api4\Tag::get(FALSE)
            ->addSelect('id', 'name', 'label')
            ->addWhere('used_for', 'CONTAINS', 'civicrm_contact')
            ->addOrderBy('label', 'ASC')
            ->execute();
        $tagList = [];
        foreach ($tags as $tag) {
            $tagList[] = ['id' => (int) $tag['id'], 'label' => $tag['label'] ?? $tag['name']];
        }
        $this->assign('tags', $tagList);

        parent::run();
    }
}
