<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Data and actions of the SEPA payment assignment for all members.
 *
 * GET  analyses a batch of contacts (offset, limit) or one contact (cid) and
 *      returns their figures as JSON.
 * POST links or unlinks the given contacts and returns their new figures.
 */
class CRM_Itemmanager_Page_SepaLinkAllStub extends CRM_Core_Page {

    const MAX_CONTACTS_PER_CALL = 25;

    public function run() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handleAction();
        }
        else {
            $this->handleAnalyze();
        }
    }

    protected function handleAnalyze() {
        $financialTypeId = (int) CRM_Utils_Request::retrieve('fid', 'Positive', $this, TRUE);
        $from = self::month(CRM_Utils_Request::retrieve('month_from', 'String'));
        $to = self::month(CRM_Utils_Request::retrieve('month_to', 'String'));
        $contactId = (int) CRM_Utils_Request::retrieve('cid', 'Positive');

        if ($contactId) {
            CRM_Utils_JSON::output(['contacts' => [$this->describe($contactId, $financialTypeId, $from, $to)]]);
        }

        $offset = max(0, (int) CRM_Utils_Request::retrieve('offset', 'Integer'));
        $limit = (int) CRM_Utils_Request::retrieve('limit', 'Integer') ?: 10;
        $limit = max(1, min(50, $limit));
        $excludeTags = array_filter(array_map('intval',
            explode(',', (string) CRM_Utils_Request::retrieve('exclude_tag_ids', 'String'))));

        [$sql, $params] = $this->contactQuery($financialTypeId, $from, $to, $excludeTags);
        $total = (int) CRM_Core_DAO::singleValueQuery("SELECT COUNT(*) FROM ($sql) contacts", $params);
        $dao = CRM_Core_DAO::executeQuery("$sql ORDER BY contact_id LIMIT $limit OFFSET $offset", $params);

        $contacts = [];
        while ($dao->fetch()) {
            $one = $this->describe((int) $dao->contact_id, $financialTypeId, $from, $to);
            if ($one['summary']['state'] !== 'none') {
                $contacts[] = $one;
            }
        }
        $processed = min($offset + $limit, $total);
        CRM_Utils_JSON::output([
            'contacts' => $contacts,
            'processed' => $processed,
            'total' => $total,
            'done' => $processed >= $total,
        ]);
    }

    protected function handleAction() {
        $input = json_decode(file_get_contents('php://input'), TRUE) ?: [];
        $financialTypeId = (int) ($input['fid'] ?? 0);
        $contactIds = array_values(array_unique(array_filter(array_map('intval', (array) ($input['contacts'] ?? [])))));
        $action = (string) ($input['action'] ?? '');
        $from = self::month($input['month_from'] ?? NULL);
        $to = self::month($input['month_to'] ?? NULL);

        // only calls of the page itself, by a user who may change contributions
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
            || !CRM_Core_Permission::check('edit contributions')) {
            http_response_code(403);
            CRM_Utils_JSON::output(['results' => [], 'errors' => [E::ts('You are not allowed to change payments.')]]);
        }
        if ($financialTypeId <= 0 || !$contactIds || count($contactIds) > self::MAX_CONTACTS_PER_CALL
            || !in_array($action, ['link', 'unlink'], TRUE)) {
            http_response_code(400);
            CRM_Utils_JSON::output(['results' => [], 'errors' => [E::ts('Invalid request.')]]);
        }

        $results = [];
        foreach ($contactIds as $contactId) {
            if (!CRM_Contact_BAO_Contact_Permission::allow($contactId, CRM_Core_Permission::EDIT)) {
                $results[] = ['id' => $contactId, 'linked' => 0, 'unlinked' => 0,
                    'errors' => [E::ts('You are not allowed to change the payments of this contact.')]];
                continue;
            }
            $service = new CRM_Itemmanager_Service_SepaLink($contactId, $financialTypeId);
            try {
                $result = $action === 'link'
                    ? $service->linkAll(!empty($input['exact']), $from, $to)
                    : $service->unlinkAll($from, $to);
            }
            catch (Exception $e) {
                $result = ['linked' => 0, 'unlinked' => 0, 'errors' => [$e->getMessage()]];
            }
            $results[] = ['id' => $contactId] + $result
                + ['contact' => $this->describe($contactId, $financialTypeId, $from, $to)];
        }
        CRM_Utils_JSON::output(['results' => $results, 'errors' => []]);
    }

    /**
     * Contacts that can have something to link: instalments (contributions of
     * memberships) with line items of the financial type, or SEPA contributions
     * of the financial type, in the given months.
     */
    protected function contactQuery(int $financialTypeId, ?string $from, ?string $to, array $excludeTags): array {
        $params = [1 => [$financialTypeId, 'Integer']];
        $range = '';
        if ($from) {
            $range .= ' AND c.receive_date >= %2';
            $params[2] = [$from . '-01 00:00:00', 'String'];
        }
        if ($to) {
            $range .= ' AND c.receive_date < %3';
            $params[3] = [date('Y-m-d', strtotime($to . '-01 +1 month')) . ' 00:00:00', 'String'];
        }
        $tags = '';
        if ($excludeTags) {
            $tags = "WHERE u.contact_id NOT IN (
                SELECT et.entity_id FROM civicrm_entity_tag et
                WHERE et.entity_table = 'civicrm_contact' AND et.tag_id IN (" . implode(',', $excludeTags) . "))";
        }
        $sql = "
            SELECT u.contact_id FROM (
                SELECT ms.contact_id
                FROM civicrm_membership ms
                INNER JOIN civicrm_membership_payment mp ON mp.membership_id = ms.id
                INNER JOIN civicrm_contribution c ON c.id = mp.contribution_id AND c.contact_id = ms.contact_id AND c.is_test = 0
                INNER JOIN civicrm_line_item li ON li.contribution_id = c.id AND li.financial_type_id = %1
                WHERE 1 $range
                UNION
                SELECT m.contact_id
                FROM civicrm_sdd_mandate m
                INNER JOIN civicrm_contribution c
                  ON (m.entity_table = 'civicrm_contribution_recur' AND c.contribution_recur_id = m.entity_id)
                  OR (m.entity_table = 'civicrm_contribution' AND c.id = m.entity_id)
                WHERE c.financial_type_id = %1 AND c.is_test = 0 $range
            ) u
            INNER JOIN civicrm_contact contact ON contact.id = u.contact_id AND contact.is_deleted = 0
            $tags
        ";
        return [$sql, $params];
    }

    protected function describe(int $contactId, int $financialTypeId, ?string $from, ?string $to): array {
        $service = new CRM_Itemmanager_Service_SepaLink($contactId, $financialTypeId);
        $tags = [];
        $dao = CRM_Core_DAO::executeQuery("
            SELECT t.id, COALESCE(t.label, t.name) AS label
            FROM civicrm_entity_tag et INNER JOIN civicrm_tag t ON t.id = et.tag_id
            WHERE et.entity_table = 'civicrm_contact' AND et.entity_id = %1 ORDER BY label
        ", [1 => [$contactId, 'Integer']]);
        while ($dao->fetch()) {
            $tags[] = ['id' => (int) $dao->id, 'label' => $dao->label];
        }
        return [
            'id' => $contactId,
            'name' => (string) CRM_Core_DAO::singleValueQuery(
                'SELECT sort_name FROM civicrm_contact WHERE id = %1', [1 => [$contactId, 'Integer']]),
            'tags' => $tags,
            'summary' => $service->getSummary($from, $to),
        ];
    }

    /**
     * @return string|null Y-m, or NULL if not given or not a month
     */
    protected static function month($value): ?string {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : NULL;
    }
}
