<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Permission checks shared by the pages and AJAX endpoints of the Itemmanager.
 *
 * Reading the data of a contact needs access to the contact; changing line items, contributions and their
 * bookings needs "edit contributions" and the right to edit the contact. The checks are done here and not
 * only in xml/Menu, which has no check per contact.
 */
class CRM_Itemmanager_Access {

    public static function canView(int $contactId): bool {
        return $contactId > 0 && CRM_Contact_BAO_Contact_Permission::allow($contactId, CRM_Core_Permission::VIEW);
    }

    /**
     * @param int|null $contactId NULL for pages which cover all contacts
     */
    public static function canChange(?int $contactId = NULL): bool {
        return CRM_Core_Permission::check('edit contributions')
            && ($contactId === NULL
                || ($contactId > 0 && CRM_Contact_BAO_Contact_Permission::allow($contactId, CRM_Core_Permission::EDIT)));
    }

    /**
     * POST of a script of our own pages. Other sites cannot set this header, so a link or form
     * elsewhere cannot trigger a change with the session of a logged in user.
     */
    public static function isOwnPost(): bool {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    /**
     * Answer an AJAX call with 403 and stop.
     */
    public static function refuse(string $message) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        CRM_Utils_JSON::output(['is_error' => 1, 'error_message' => $message, 'errors' => [$message]]);
    }

    public static function refuseContact() {
        self::refuse(E::ts('You are not allowed to change this contact.'));
    }

    /**
     * The contributions of the list that belong to the contact: own ones and those paying a membership of the contact.
     *
     * @return int[]
     */
    public static function ownContributions(int $contactId, array $contributionIds, bool $skipCancelled = FALSE): array {
        return self::filter($contributionIds, "
            SELECT c.id FROM civicrm_contribution c
            WHERE c.id IN (%IDS%) AND " . self::BELONGS_TO_CONTACT . self::skipCancelled($skipCancelled), $contactId);
    }

    /**
     * @return int[]
     */
    public static function ownLineItems(int $contactId, array $lineItemIds, bool $skipCancelled = FALSE): array {
        return self::filter($lineItemIds, "
            SELECT li.id FROM civicrm_line_item li
            INNER JOIN civicrm_contribution c ON c.id = li.contribution_id
            WHERE li.id IN (%IDS%) AND " . self::BELONGS_TO_CONTACT . self::skipCancelled($skipCancelled), $contactId);
    }

    /**
     * @return int[] ids of civicrm_membership_payment
     */
    public static function ownMembershipPayments(int $contactId, array $paymentIds): array {
        return self::filter($paymentIds, "
            SELECT mp.id FROM civicrm_membership_payment mp
            INNER JOIN civicrm_membership m ON m.id = mp.membership_id
            WHERE mp.id IN (%IDS%) AND m.contact_id = %1", $contactId);
    }

    /** Condition which leaves out line items and contributions of cancelled instalments. */
    private static function skipCancelled(bool $skip): string {
        return $skip ? ' AND c.contribution_status_id NOT IN (' . implode(',', CRM_Itemmanager_Util::getCancelledContributionStatusIds()) . ')' : '';
    }

    private const BELONGS_TO_CONTACT = "(c.contact_id = %1 OR EXISTS (
            SELECT 1 FROM civicrm_membership_payment mp
            INNER JOIN civicrm_membership m ON m.id = mp.membership_id
            WHERE mp.contribution_id = c.id AND m.contact_id = %1))";

    /**
     * Ids of the list which the query returns, in the order of the list.
     */
    private static function filter(array $ids, string $query, int $contactId): array {
        $ids = array_values(array_unique(array_filter(array_map(fn($id) => is_scalar($id) ? (int) $id : 0, $ids), fn($id) => $id > 0)));
        if (!$ids) {
            return [];
        }
        $dao = CRM_Core_DAO::executeQuery(str_replace('%IDS%', implode(',', $ids), $query), [1 => [$contactId, 'Integer']]);
        $own = [];
        while ($dao->fetch()) {
            $own[] = (int) $dao->id;
        }
        return array_values(array_intersect($ids, $own));
    }

}
