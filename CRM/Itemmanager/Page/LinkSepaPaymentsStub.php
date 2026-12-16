<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * One section of the SEPA payment assignment dialog (one financial type of one contact).
 *
 * GET  renders the section (rows of instalments and SEPA contributions).
 * POST runs an action (link, unlink, linkall, unlinkall, cross) and answers with JSON;
 *      the page then loads the section again, so it always shows what is stored.
 *
 * All logic is in CRM_Itemmanager_Service_SepaLink.
 */
class CRM_Itemmanager_Page_LinkSepaPaymentsStub extends CRM_Core_Page {

    public function run() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handleAction();
            return;
        }

        $contactId = (int) CRM_Utils_Request::retrieve('cid', 'Positive', $this, TRUE);
        $financialTypeId = (int) CRM_Utils_Request::retrieve('fid', 'Positive', $this, TRUE);
        if (!CRM_Contact_BAO_Contact_Permission::allow($contactId, CRM_Core_Permission::VIEW)) {
            CRM_Utils_System::permissionDenied();
        }
        $onlyOpen = (int) CRM_Utils_Request::retrieve('filteropen', 'Integer') === 1;
        $onlyPast = (int) CRM_Utils_Request::retrieve('filterfuture', 'Integer') === 1;

        $service = new CRM_Itemmanager_Service_SepaLink($contactId, $financialTypeId);
        // optional range of months (Y-m), used by the overview of all members
        $month = function ($name) {
            $value = CRM_Utils_Request::retrieve($name, 'String');
            return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : NULL;
        };
        $rows = $service->getOverview($onlyOpen, $onlyPast, $month('month_from'), $month('month_to'));

        $anyLinked = FALSE;
        $anyLinkable = FALSE;
        foreach ($rows as &$row) {
            $anyLinked = $anyLinked || $row['linked'];
            $anyLinkable = $anyLinkable || $row['linkable'];
            $row['total_display'] = $this->money($row['total']);
            foreach ($row['rates'] as &$rate) {
                $rate['date_display'] = CRM_Utils_Date::customFormat($rate['date'], Civi::settings()->get('dateformatshortdate'));
                $rate['amount_display'] = $this->money($rate['amount']);
                $rate['statusclass'] = $this->statusIcon($rate['status'], $rate['paid'] > 0);
            }
            foreach ($row['sdds'] as &$sdd) {
                $sdd['date_display'] = CRM_Utils_Date::customFormat($sdd['date'], Civi::settings()->get('dateformatshortdate'));
                $sdd['total_display'] = $this->money($sdd['total']);
                $sdd['remaining_display'] = $this->money($sdd['remaining']);
                $sdd['statusclass'] = $this->statusIcon($sdd['status'], TRUE);
            }
            unset($rate, $sdd);
        }
        unset($row);

        $this->assign('contact_id', $contactId);
        $this->assign('financial_id', $financialTypeId);
        $this->assign('rows', $rows);
        // the group switch is on when everything that can be linked is linked
        $this->assign('group_linked', $anyLinked && !$anyLinkable);
        $this->assign('group_possible', $anyLinked || $anyLinkable);

        parent::run();
    }

    protected function handleAction() {
        $input = json_decode(file_get_contents('php://input'), TRUE) ?: [];
        $contactId = (int) ($input['cid'] ?? 0);
        $financialTypeId = (int) ($input['fid'] ?? 0);

        // only calls of the dialog itself, by a user who may change this contact's contributions
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
            || $contactId <= 0 || $financialTypeId <= 0
            || !CRM_Core_Permission::check('edit contributions')
            || !CRM_Contact_BAO_Contact_Permission::allow($contactId, CRM_Core_Permission::EDIT)) {
            http_response_code(403);
            CRM_Utils_JSON::output(['linked' => 0, 'unlinked' => 0,
                'errors' => [E::ts('You are not allowed to change the payments of this contact.')]]);
        }

        $service = new CRM_Itemmanager_Service_SepaLink($contactId, $financialTypeId);
        try {
            switch ((string) ($input['action'] ?? '')) {
                case 'link':
                    $result = $service->linkRow((string) ($input['key'] ?? ''));
                    break;

                case 'unlink':
                    $result = $service->unlinkRow((string) ($input['key'] ?? ''));
                    break;

                case 'linkall':
                    $result = $service->linkAll();
                    break;

                case 'unlinkall':
                    $result = $service->unlinkAll();
                    break;

                case 'cross':
                    $result = $service->crossLink((array) ($input['rates'] ?? []), (array) ($input['sdds'] ?? []));
                    break;

                default:
                    $result = ['linked' => 0, 'unlinked' => 0, 'errors' => [E::ts('Unknown action.')]];
            }
        }
        catch (Exception $e) {
            $result = ['linked' => 0, 'unlinked' => 0, 'errors' => [$e->getMessage()]];
        }
        CRM_Utils_JSON::output($result);
    }

    protected function money($amount): string {
        return CRM_Itemmanager_Util::formatLocaleMoney($amount) . ' ' . Civi::settings()->get('defaultCurrency');
    }

    protected function statusIcon(string $status, bool $hasPayment): string {
        switch ($status) {
            case 'Completed':
                return $hasPayment ? 'fa-check-circle' : 'fa-flash';

            case 'Pending':
            case 'Overdue':
                return 'fa-circle-o';

            case 'In Progress':
                return 'fa-spinner';

            case 'Partially paid':
                return 'fa-adjust';

            case 'Cancelled':
                return 'fa-times-circle';

            case 'Refunded':
            case 'Pending refund':
            case 'Chargeback':
                return 'fa-arrow-circle-left';
        }
        return 'fa-flash';
    }
}
