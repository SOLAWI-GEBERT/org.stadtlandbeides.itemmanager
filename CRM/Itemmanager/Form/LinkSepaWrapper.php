<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * SEPA payment assignment of a contact: frame with the filters and one section per
 * financial type. The sections are loaded from civicrm/sepastub when opened.
 *
 * @see CRM_Itemmanager_Service_SepaLink
 */
class CRM_Itemmanager_Form_LinkSepaWrapper extends CRM_Core_Form {

    public $_contact_id;

    public function preProcess() {
        $this->_contact_id = (int) CRM_Utils_Request::retrieve('cid', 'Positive', $this, TRUE);
        if (!CRM_Itemmanager_Access::canView($this->_contact_id)) {
            CRM_Utils_System::permissionDenied();
        }

        $contact = \Civi\Api4\Contact::get(FALSE)
            ->addSelect('display_name')
            ->addWhere('id', '=', $this->_contact_id)
            ->execute()->first();
        if (!$contact) {
            CRM_Core_Error::statusBounce(E::ts("Couldn't find contact #%1", [1 => $this->_contact_id]));
        }

        CRM_Utils_System::setTitle(E::ts('Payments relation for') . ' ' . $contact['display_name']);
        $this->assign('contact_id', $this->_contact_id);
    }

    public function buildQuickForm() {
        $this->addButtons([
            [
                'type' => 'cancel',
                'name' => E::ts('Complete'),
                'isDefault' => TRUE,
            ],
        ]);

        $this->assign('financial_types', CRM_Itemmanager_Service_SepaLink::getFinancialTypes());
        $this->assign('filter_open', (bool) CRM_Itemmanager_Util::getSetting('itemmanager_filter_open_payments'));
        $this->assign('filter_past', (bool) CRM_Itemmanager_Util::getSetting('itemmanager_filter_past_payments'));

        parent::buildQuickForm();
    }
}
