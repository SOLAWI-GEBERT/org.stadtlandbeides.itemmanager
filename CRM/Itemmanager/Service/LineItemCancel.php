<?php

/**
 * The only way to cancel a line item: quantity 0 through LineItemChange, and the membership or registration
 * ends with its last active item.
 */
class CRM_Itemmanager_Service_LineItemCancel {

    /**
     * @throws CRM_Core_Exception
     */
    public static function apply(int $lineId): void {
        CRM_Core_Transaction::create(TRUE)->run(function () use ($lineId) {
            CRM_Itemmanager_Service_LineItemChange::apply($lineId, ['qty' => 0]);
            CRM_Core_DAO::executeQuery('UPDATE civicrm_line_item SET participant_count = 0 WHERE id = %1', [1 => [$lineId, 'Integer']]);
            $line = CRM_Core_DAO::executeQuery('SELECT id, entity_table, entity_id FROM civicrm_line_item WHERE id = %1',
                [1 => [$lineId, 'Integer']])->fetchAll()[0];
            if ($line['entity_table'] === 'civicrm_participant') {
                civicrm_api3('Participant', 'create', [
                    'id' => $line['entity_id'],
                    'status_id' => CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'status_id', 'Cancelled'),
                ]);
            }
            elseif (self::endsMembership($line)) {
                self::cancelMembership((int) $line['entity_id']);
            }
        });
    }

    /**
     * Does the membership end when this item is cancelled? Only instalments that are still valid keep it: neither
     * cancelled ones nor the template items of Membership Extras, which belong to no contribution.
     *
     * @param array $line id, entity_table and entity_id of the line item
     */
    public static function endsMembership(array $line): bool {
        if ($line['entity_table'] !== 'civicrm_membership' || empty($line['entity_id'])) {
            return FALSE;
        }
        return !CRM_Core_DAO::singleValueQuery("
            SELECT COUNT(*) FROM civicrm_line_item li
            INNER JOIN civicrm_contribution c ON c.id = li.contribution_id
            WHERE li.entity_table = 'civicrm_membership' AND li.entity_id = %1 AND li.id <> %2 AND li.line_total > 0
              AND COALESCE(c.is_template, 0) = 0 AND c.contribution_status_id NOT IN (%3)", [
                1 => [(int) $line['entity_id'], 'Integer'],
                2 => [(int) $line['id'], 'Integer'],
                3 => [implode(',', CRM_Itemmanager_Util::getCancelledContributionStatusIds()), 'CommaSeparatedIntegers'],
            ]);
    }

    /**
     * API v4 on purpose: Membership.create of API v3 deletes the template items of Membership Extras.
     * The status is fixed, otherwise a later payment or the status job would make the membership active again.
     */
    public static function cancelMembership(int $id): void {
        \Civi\Api4\Membership::update(FALSE)
            ->addWhere('id', '=', $id)
            ->addValue('status_id:name', 'Cancelled')
            ->addValue('is_override', TRUE)
            ->addValue('status_override_end_date', NULL)
            ->execute();
    }

    /**
     * Undo cancelMembership() when the last cancelled item is active again: the status follows the dates again.
     */
    public static function restoreMembership(int $id): void {
        \Civi\Api4\Membership::update(FALSE)
            ->addWhere('id', '=', $id)
            ->addWhere('status_id:name', '=', 'Cancelled')
            ->addValue('is_override', FALSE)
            ->addValue('status_override_end_date', NULL)
            ->execute();
    }

}
