<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Orphaned payments: records of civicrm_membership_payment whose contribution does not exist any more.
 */
class CRM_Itemmanager_Util_OrphanedPayment {

    /**
     * Rows for the result list of the repair pages.
     */
    public static function getRows(int $contactId): array {
        $dao = CRM_Core_DAO::executeQuery('
            SELECT mp.id, mt.name AS member_name, contact.display_name
            FROM civicrm_membership_payment mp
            INNER JOIN civicrm_membership m ON m.id = mp.membership_id
            INNER JOIN civicrm_contact contact ON contact.id = m.contact_id
            LEFT JOIN civicrm_membership_type mt ON mt.id = m.membership_type_id
            LEFT JOIN civicrm_contribution c ON c.id = mp.contribution_id
            WHERE m.contact_id = %1 AND c.id IS NULL
            ORDER BY mp.id
        ', [1 => [$contactId, 'Integer']]);
        $rows = [];
        while ($dao->fetch()) {
            $rows[] = [
                'contact_id' => $contactId,
                'display_name' => $dao->display_name,
                'member_name' => $dao->member_name,
                'line_id' => NULL,
                'empty_relation_id' => (int) $dao->id,
                'change_error' => E::ts('Membership contribution relation %1 is missing', [1 => (int) $dao->id]),
            ];
        }
        return $rows;
    }

    /**
     * Delete the orphaned ones of the given payments; payments with a contribution are left alone.
     *
     * @return int number of deleted records
     */
    public static function delete(array $paymentIds): int {
        $deleted = 0;
        foreach (array_unique(array_filter(array_map('intval', $paymentIds), fn($id) => $id > 0)) as $id) {
            $deleted += CRM_Core_DAO::executeQuery(
                'DELETE mp FROM civicrm_membership_payment mp LEFT JOIN civicrm_contribution c ON c.id = mp.contribution_id
                 WHERE mp.id = %1 AND c.id IS NULL', [1 => [$id, 'Integer']]
            )->affectedRows();
        }
        return $deleted;
    }

    public static function deleteOfMembership(int $membershipId): int {
        $dao = CRM_Core_DAO::executeQuery('SELECT id FROM civicrm_membership_payment WHERE membership_id = %1', [1 => [$membershipId, 'Integer']]);
        return self::delete(array_column($dao->fetchAll(), 'id'));
    }

}
