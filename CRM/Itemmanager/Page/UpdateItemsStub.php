<?php

use CRM_Itemmanager_ExtensionUtil as E;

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

        if ($this->contactId <= 0
            || !CRM_Contact_BAO_Contact_Permission::allow($this->contactId, CRM_Core_Permission::EDIT)) {
            CRM_Utils_System::setHttpHeader('Content-Type', 'application/json');
            http_response_code(403);
            echo json_encode(['is_error' => 1, 'error_message' => E::ts('You are not allowed to change this contact.')]);
            CRM_Utils_System::civiExit();
        }

        parent::run();
    }

    protected function getTotalContactCount($date_from, $exclude_tag_ids = []) {
        return 1;
    }

    protected function getContactBatch($date_from, $offset, $limit, $exclude_tag_ids = []) {
        return $offset == 0 ? [$this->contactId] : [];
    }

    /**
     * Keep only line items and membership payments that belong to the contact.
     */
    protected function restrictSelection(array $lineItemIds, array $paymentIds, array $input) {
        $lineItemIds = array_filter(array_map('intval', $lineItemIds));
        $paymentIds = array_filter(array_map('intval', $paymentIds));

        $ownLineItems = [];
        if ($lineItemIds) {
            $dao = CRM_Core_DAO::executeQuery("
                SELECT li.id
                FROM civicrm_line_item li
                INNER JOIN civicrm_contribution c ON c.id = li.contribution_id
                WHERE c.contact_id = %1 AND li.id IN (" . implode(',', $lineItemIds) . ")
            ", [1 => [$this->contactId, 'Integer']]);
            while ($dao->fetch()) {
                $ownLineItems[] = (int) $dao->id;
            }
        }

        $ownPayments = [];
        if ($paymentIds) {
            $dao = CRM_Core_DAO::executeQuery("
                SELECT mp.id
                FROM civicrm_membership_payment mp
                INNER JOIN civicrm_membership m ON m.id = mp.membership_id
                WHERE m.contact_id = %1 AND mp.id IN (" . implode(',', $paymentIds) . ")
            ", [1 => [$this->contactId, 'Integer']]);
            while ($dao->fetch()) {
                $ownPayments[] = (int) $dao->id;
            }
        }

        return [$ownLineItems, $ownPayments];
    }
}
