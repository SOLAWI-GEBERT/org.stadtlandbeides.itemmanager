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

/**
 * Stub page that loads line-item details for a single membership.
 * Called via AJAX from the Dashboard accordion.
 */
class CRM_Itemmanager_Page_DashboardStub extends CRM_Core_Page {

    public function run() {
        $contact_id = (int) CRM_Utils_Request::retrieve('cid', 'Integer');
        $membership_id = (int) CRM_Utils_Request::retrieve('mid', 'Integer');

        if ($membership_id <= 0 || $contact_id <= 0) {
            $this->assign('data_error', TRUE);
            $this->processError("ERROR", E::ts('Invalid parameters'), 'Missing cid or mid');
            parent::run();
            return;
        }

        // Clean up only on a click in the dashboard, not by opening the address
        $cleanup_action = CRM_Utils_Request::retrieve('cleanup_orphans', 'String');
        if ($cleanup_action === '1') {
            if (!CRM_Itemmanager_Access::isOwnPost() || !CRM_Itemmanager_Access::canChange($contact_id)
                || !$this->isMembershipOf($membership_id, $contact_id)) {
                CRM_Itemmanager_Access::refuseContact();
            }
            $this->cleanupOrphanedPayments($membership_id);
            CRM_Utils_JSON::output(['status' => 'ok']);
            return;
        }

        if (!CRM_Itemmanager_Access::canView($contact_id)) {
            CRM_Utils_System::permissionDenied();
        }

        $error = FALSE;
        $end_time = microtime(TRUE) + $this->getTimeLimit();
        $incomplete = FALSE;
        $cancelled = CRM_Itemmanager_Util::getCancelledContributionStatusIds();

        $field_data = [];
        $orphaned_payments = [];

        $member_array = CRM_Itemmanager_Util::getLastMemberShipsFullRecordByContactId($contact_id);

        if ($member_array['is_error']) {
            $error = TRUE;
            $this->assign('data_error', $error);
            $this->processError("ERROR", E::ts('Retrieve memberships'), $member_array['error_message']);
            parent::run();
            return;
        }

        $membership = NULL;
        foreach ($member_array['values'] as $m) {
            if ((int) $m['memberdata']['id'] === $membership_id) {
                $membership = $m;
                break;
            }
        }

        if ($membership === NULL) {
            $error = TRUE;
            $this->assign('data_error', $error);
            $this->processError("ERROR", E::ts('Membership not found'), 'ID: ' . $membership_id);
            parent::run();
            return;
        }

        foreach ($membership['payinfo'] as $contribution_link) {
            // Skip payment records with no contribution (valid state after contribution deletion)
            if (empty($contribution_link['contribution_id'])) {
                continue;
            }

            if (microtime(TRUE) > $end_time) {
                $incomplete = TRUE;
                break;
            }

            $linerecords = CRM_Itemmanager_Util::getLineitemFullRecordByContributionId((int) $contribution_link['contribution_id']);
            if (!empty($linerecords['is_error'])) {
                $error = TRUE;
                $this->assign('data_error', $error);
                $this->processError("ERROR", E::ts('Retrieve line items'), $linerecords['error_message']);
                $this->processDetail($membership['typeinfo']['name'], (int) $contribution_link['contribution_id']);
                continue;
            }

            $contribution = \Civi\Api4\Contribution::get(FALSE)
                ->addSelect('receive_date', 'contribution_status_id')
                ->addWhere('id', '=', (int) $contribution_link['contribution_id'])
                ->execute()->first();
            if (!$contribution) {
                $orphaned_payments[] = [
                    'pay_id' => (int) $contribution_link['id'],
                    'contribution_id' => (int) $contribution_link['contribution_id'],
                ];
                continue;
            }
            if (in_array((int) $contribution['contribution_status_id'], $cancelled, TRUE)) {
                continue;
            }

            $line_timestamp = date_create((string) $contribution['receive_date']);

            if (empty($contribution['receive_date']) || !$line_timestamp) {
                $error = TRUE;
                $this->assign('data_error', $error);
                $this->processError("ERROR", E::ts('Invalid contribution date'),
                    E::ts('Contribution %1 has no valid date', [1 => (int) $contribution_link['contribution_id']]));
                $this->processDetail($membership['typeinfo']['name'], (int) $contribution_link['contribution_id']);
                continue;
            }

            foreach ($linerecords as $lineitem) {
                try {
                    $max_field_id = CRM_Itemmanager_Util::getLastPricefieldSuccessor(
                        $lineitem['valuedata']['id']);

                    // an instalment for a quarter or year also covers the following months
                    $months = CRM_Itemmanager_PeriodType::getMonths(CRM_Itemmanager_Util::getPeriodTypeOfValue((int) $lineitem['valuedata']['id']));
                    $covered_until = $months > 1
                        ? (clone $line_timestamp)->modify('first day of this month')->modify('+' . ($months - 1) . ' months') : $line_timestamp;
                    // the season of a member who joined later is shorter
                    $member_end = $membership['memberdata']['end_date'] ?? NULL;
                    if ($months > 1 && $member_end) {
                        $covered_until = max($line_timestamp, min($covered_until, new DateTime($member_end)));
                    }

                    $item_quantity = (string) $lineitem['linedata']['qty'];
                    $field_data[$max_field_id][$item_quantity] ??= [
                        'item_quantity' => $item_quantity,
                        'item_label' => $lineitem['linedata']['label'],
                        'first' => $line_timestamp,
                        'last' => $covered_until,
                    ];
                    $_item = &$field_data[$max_field_id][$item_quantity];
                    $_item['first'] = min($_item['first'], $line_timestamp);
                    $_item['last'] = max($_item['last'], $covered_until);
                    unset($_item);

                } catch (\Exception $e) {
                    $error = TRUE;
                    $this->assign('data_error', $error);
                    $this->processError("ERROR", E::ts('Combine line items'), $e->getMessage());
                    $this->processDetail(
                        $membership['typeinfo']['name'],
                        (int) $contribution_link['contribution_id'],
                        $lineitem['linedata']['label']
                    );
                    continue;
                }
            }
        }

        foreach ($field_data as &$quantities) {
            foreach ($quantities as &$_item) {
                $_item['period'] = E::ts('%1 to %2', [1 => $_item['first']->format('Y-M'), 2 => $_item['last']->format('Y-M')]);
            }
            unset($_item);
        }
        unset($quantities);

        $this->assign('field_data', $field_data);
        $this->assign('incomplete', $incomplete);
        $this->assign('data_error', $error);
        $this->assign('orphaned_payments', $orphaned_payments);
        $this->assign('can_change', CRM_Itemmanager_Access::canChange($contact_id));
        $this->assign('cleanup_url', CRM_Utils_System::url('civicrm/items/tabstub',
            "cid=$contact_id&mid=$membership_id&cleanup_orphans=1"));

        parent::run();
    }

    /** Seconds until the list is cut off with a notice, so that PHP does not stop the page without one. */
    protected function getTimeLimit(): float {
        return 0.75 * max((int) ini_get('max_execution_time'), 30);
    }

    protected function processError($status, $title, $message) {
        CRM_Core_Session::setStatus(
            $status . "<br/>" . $message,
            ts('Error', ['domain' => 'org.stadtlandbeides.itemmanager']),
            'error'
        );
        $this->assign("error_title", $title);
        $this->assign("error_message", $message);
    }

    protected function processDetail($membership, $contribution, $lineitem = null) {
        $this->assign("detail_member", $membership);
        $this->assign("detail_contribution", $contribution);
        $this->assign("detail_lineitem", $lineitem);
    }

    private function isMembershipOf(int $membershipId, int $contactId): bool {
        return (bool) CRM_Core_DAO::singleValueQuery('SELECT 1 FROM civicrm_membership WHERE id = %1 AND contact_id = %2',
            [1 => [$membershipId, 'Integer'], 2 => [$contactId, 'Integer']]);
    }

    /**
     * Delete orphaned membership_payment records for a given membership
     * where the linked contribution no longer exists.
     */
    private function cleanupOrphanedPayments($membership_id) {
        $deleted = CRM_Itemmanager_Util_OrphanedPayment::deleteOfMembership((int) $membership_id);

        CRM_Core_Session::setStatus(
            E::ts('Deleted %1 orphaned membership payment relation(s).', [1 => $deleted]),
            E::ts('Success'), 'success'
        );
    }
}
