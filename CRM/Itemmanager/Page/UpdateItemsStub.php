<?php

/**
 * AJAX endpoint for "Update Items" on a single contact.
 *
 * Same analysis and update as the maintenance page (ItemMaintenanceStub),
 * limited to the contact given as cid: the analysis covers only this contact,
 * and an update only touches line items and membership payments of this contact.
 */
class CRM_Itemmanager_Page_UpdateItemsStub extends CRM_Itemmanager_Page_ItemMaintenanceStub {

    /** @var int */
    protected $contactId = 0;

    public function run() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = json_decode(file_get_contents('php://input'), TRUE);
            $this->contactId = (int) ($input['cid'] ?? 0);
        } else {
            $this->contactId = (int) CRM_Utils_Request::retrieve('cid', 'Positive');
        }

        if (!CRM_Itemmanager_Access::canChange($this->contactId)) {
            CRM_Itemmanager_Access::refuseContact();
        }

        parent::run();
    }

    protected function getTotalContactCount($date_from, $exclude_tag_ids = []) {
        return 1;
    }

    protected function getContactBatch($date_from, $offset, $limit, $exclude_tag_ids = []) {
        return $offset == 0 ? [$this->contactId] : [];
    }

    protected function getPageContactId(): ?int {
        return $this->contactId;
    }

    /**
     * Keep only line items and membership payments that belong to the contact.
     */
    protected function restrictSelection(array $lineItemIds, array $paymentIds, array $input) {
        return [
            CRM_Itemmanager_Access::ownLineItems($this->contactId, $lineItemIds),
            CRM_Itemmanager_Access::ownMembershipPayments($this->contactId, $paymentIds),
        ];
    }
}
