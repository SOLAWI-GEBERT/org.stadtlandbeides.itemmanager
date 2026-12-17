<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Chat and actions of the AI assistant of the SEPA payment assignment.
 *
 * POST {action: "chat", fid, month_from, month_to, scope, selected, history, message}
 *      -> {reply, proposals, error}
 * POST {action: "apply", fid, proposals: [{contact_id, rate_ids, sdd_ids}]}
 *      -> {results: [{contact_id, linked, errors}], errors}
 */
class CRM_Itemmanager_Page_SepaAssistantStub extends CRM_Core_Page {

    const MAX_PROPOSALS_PER_CALL = 10;
    const MAX_SCOPE = 5000;

    public function run() {
        $input = json_decode(file_get_contents('php://input'), TRUE) ?: [];
        $action = (string) ($input['action'] ?? '');
        $financialTypeId = (int) ($input['fid'] ?? 0);

        // only calls of the page itself, by a user who may change contributions
        if ($_SERVER['REQUEST_METHOD'] !== 'POST'
            || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
            || !CRM_Core_Permission::check('edit contributions')) {
            $this->fail(403, E::ts('You are not allowed to change payments.'));
        }
        if (!CRM_Itemmanager_Service_SepaAssistant::isEnabled()) {
            $this->fail(400, E::ts('The AI assistant is not set up.'));
        }
        if ($financialTypeId <= 0 || !isset(CRM_Itemmanager_Service_SepaLink::getFinancialTypes()[$financialTypeId])) {
            $this->fail(400, E::ts('Invalid request.'));
        }

        if ($action === 'chat') {
            $this->chat($input, $financialTypeId);
        }
        if ($action === 'apply') {
            $this->apply($input, $financialTypeId);
        }
        $this->fail(400, E::ts('Invalid request.'));
    }

    protected function chat(array $input, int $financialTypeId) {
        $message = trim((string) ($input['message'] ?? ''));
        $scope = (array) ($input['scope'] ?? []);
        if ($message === '' || count($scope) > self::MAX_SCOPE) {
            $this->fail(400, E::ts('Invalid request.'));
        }
        $assistant = new CRM_Itemmanager_Service_SepaAssistant(
            $financialTypeId,
            self::month($input['month_from'] ?? NULL),
            self::month($input['month_to'] ?? NULL),
            $scope,
            (array) ($input['selected'] ?? [])
        );
        CRM_Utils_JSON::output($assistant->chat((array) ($input['history'] ?? []), $message));
    }

    protected function apply(array $input, int $financialTypeId) {
        $proposals = array_values((array) ($input['proposals'] ?? []));
        if (!$proposals || count($proposals) > self::MAX_PROPOSALS_PER_CALL) {
            $this->fail(400, E::ts('Invalid request.'));
        }
        $results = [];
        foreach ($proposals as $proposal) {
            $contactId = (int) ($proposal['contact_id'] ?? 0);
            $result = ['contact_id' => $contactId, 'linked' => 0, 'errors' => []];
            if ($contactId <= 0 || !CRM_Contact_BAO_Contact_Permission::allow($contactId, CRM_Core_Permission::EDIT)) {
                $result['errors'][] = E::ts('You are not allowed to change the payments of this contact.');
            }
            else {
                try {
                    $service = new CRM_Itemmanager_Service_SepaLink($contactId, $financialTypeId);
                    $done = $service->crossLink((array) ($proposal['rate_ids'] ?? []), (array) ($proposal['sdd_ids'] ?? []));
                    $result['linked'] = $done['linked'];
                    $result['errors'] = $done['errors'];
                }
                catch (Exception $e) {
                    $result['errors'][] = $e->getMessage();
                }
            }
            $results[] = $result;
        }
        CRM_Utils_JSON::output(['results' => $results, 'errors' => []]);
    }

    protected function fail(int $status, string $message) {
        http_response_code($status);
        CRM_Utils_JSON::output(['reply' => '', 'proposals' => [], 'results' => [], 'error' => $message, 'errors' => [$message]]);
    }

    /**
     * @return string|null Y-m, or NULL if not given or not a month
     */
    protected static function month($value): ?string {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : NULL;
    }
}
