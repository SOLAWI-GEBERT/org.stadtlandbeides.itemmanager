<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * "Update Items" for a single contact (button on the contact's item dashboard).
 *
 * Uses the same page and script as the maintenance page (Item Maintenance);
 * the data comes from UpdateItemsStub, which is limited to this contact.
 */
class CRM_Itemmanager_Page_UpdateItems extends CRM_Core_Page {

    public function run() {
        $contactId = (int) CRM_Utils_Request::retrieve('cid', 'Positive', $this, TRUE);
        if (!CRM_Itemmanager_Access::canChange($contactId)) {
            CRM_Utils_System::permissionDenied();
        }

        $contact = \Civi\Api4\Contact::get(FALSE)
            ->addSelect('display_name')
            ->addWhere('id', '=', $contactId)
            ->execute()->first();
        if (!$contact) {
            CRM_Core_Error::statusBounce(E::ts("Couldn't find contact #%1", [1 => $contactId]));
        }

        CRM_Utils_System::setTitle(E::ts('Update Items: %1', [1 => $contact['display_name']]));

        $this->assign('contact_id', $contactId);
        $this->assign('display_name', $contact['display_name']);
        $this->assign('default_date', date('Y-m-d', strtotime('-1 year')));
        // filters as preselected by the calling link (harm / sync / orphan)
        $this->assign('preset_sync', CRM_Utils_Request::retrieve('sync', 'Integer') === NULL
            ? 1 : (int) CRM_Utils_Request::retrieve('sync', 'Integer'));
        $this->assign('preset_harmonize', (int) CRM_Utils_Request::retrieve('harm', 'Integer'));
        $this->assign('preset_orphan', (int) CRM_Utils_Request::retrieve('orphan', 'Integer'));
        $this->assign('analyze_url', CRM_Utils_System::url(
            'civicrm/items/updatestub', '', TRUE, NULL, FALSE
        ));
        $this->assign('tags', []);

        parent::run();
    }
}
