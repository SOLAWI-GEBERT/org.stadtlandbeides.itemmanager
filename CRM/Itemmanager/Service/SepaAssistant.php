<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * AI assistant of the SEPA payment assignment (optional; needs an API key).
 *
 * Talks to a chat completion service with the interface of DeepSeek (OpenAI
 * compatible, with tool calls). The model gets a fixed list of tools that read
 * figures from CRM_Itemmanager_Service_SepaLink and can put up proposals. It
 * never books: proposals are checked here, shown to the user, and only booked
 * by SepaAssistantStub after the user confirmed them.
 *
 * What leaves the server: ids, dates, amounts and states - no names, no bank
 * data, no mandate references. The text the user types is sent as it is.
 */
class CRM_Itemmanager_Service_SepaAssistant {

    const MAX_ROUNDS = 8;
    const MAX_HISTORY = 20;
    const MAX_LIST = 200;
    const MAX_PROPOSALS = 100;
    const STATES = ['linkable', 'review', 'open', 'done'];

    /** @var int */
    protected $financialTypeId;

    /** @var string|null */
    protected $monthFrom;

    /** @var string|null */
    protected $monthTo;

    /** @var array contact id => state, as analysed by the page */
    protected $scope;

    /** @var int[] contacts selected on the page */
    protected $selected;

    /** @var array proposals put up in this call */
    protected $proposals = [];

    public function __construct(int $financialTypeId, ?string $monthFrom, ?string $monthTo, array $scope = [], array $selected = []) {
        $this->financialTypeId = $financialTypeId;
        $this->monthFrom = $monthFrom;
        $this->monthTo = $monthTo;
        $this->scope = [];
        foreach ($scope as $id => $state) {
            if ((int) $id > 0 && in_array($state, self::STATES, TRUE)) {
                $this->scope[(int) $id] = $state;
            }
        }
        $this->selected = array_values(array_unique(array_filter(array_map('intval', $selected))));
    }

    public static function isEnabled(): bool {
        return self::setting('itemmanager_ai_api_key') !== '';
    }

    protected static function setting(string $name): string {
        return trim((string) Civi::settings()->get($name));
    }

    /**
     * One turn of the chat.
     *
     * @param array $history earlier turns: [['role' => 'user'|'assistant', 'content' => string], ...]
     * @param string $message what the user asks now
     * @return array ['reply' => string, 'proposals' => array, 'error' => string|null]
     */
    public function chat(array $history, string $message): array {
        $messages = [['role' => 'system', 'content' => $this->systemPrompt()]];
        foreach (array_slice($history, -self::MAX_HISTORY) as $turn) {
            $role = $turn['role'] ?? '';
            $content = trim((string) ($turn['content'] ?? ''));
            if (in_array($role, ['user', 'assistant'], TRUE) && $content !== '') {
                $messages[] = ['role' => $role, 'content' => mb_substr($content, 0, 4000)];
            }
        }
        $messages[] = ['role' => 'user', 'content' => mb_substr($message, 0, 4000)];

        try {
            for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
                $answer = $this->request($messages);
                $calls = $answer['tool_calls'] ?? [];
                if (!$calls) {
                    return $this->done((string) ($answer['content'] ?? ''));
                }
                // back as received: models that reason expect their reasoning_content in the next round
                $messages[] = ['role' => 'assistant', 'content' => $answer['content'] ?? ''] + $answer;
                foreach ($calls as $call) {
                    $arguments = json_decode((string) ($call['function']['arguments'] ?? ''), TRUE);
                    $result = is_array($arguments)
                        ? $this->callTool((string) ($call['function']['name'] ?? ''), $arguments)
                        : ['error' => 'The arguments are not valid JSON.'];
                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => (string) ($call['id'] ?? ''),
                        'content' => json_encode($result),
                    ];
                }
            }
            return $this->done(E::ts('The assistant needed too many steps and was stopped. Please narrow the question.'));
        }
        catch (Exception $e) {
            return ['reply' => '', 'proposals' => $this->proposals, 'error' => $e->getMessage()];
        }
    }

    protected function done(string $reply): array {
        return ['reply' => trim($reply), 'proposals' => $this->proposals, 'error' => NULL];
    }

    // ------------------------------------------------------------------ service

    /**
     * @return array the message of the model: content and/or tool_calls
     */
    protected function request(array $messages): array {
        $base = rtrim(self::setting('itemmanager_ai_base_url') ?: 'https://api.deepseek.com', '/');
        $client = new \GuzzleHttp\Client(['timeout' => 90, 'connect_timeout' => 10, 'http_errors' => FALSE]);
        try {
            $response = $client->post($base . '/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . self::setting('itemmanager_ai_api_key'),
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => self::setting('itemmanager_ai_model') ?: 'deepseek-chat',
                    'messages' => $messages,
                    'tools' => $this->tools(),
                    'tool_choice' => 'auto',
                    'temperature' => 0,
                ],
            ]);
        }
        catch (\GuzzleHttp\Exception\GuzzleException $e) {
            throw new Exception(E::ts('The AI service could not be reached.'));
        }
        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), TRUE);
        if ($status === 401) {
            throw new Exception(E::ts('The AI service rejected the API key.'));
        }
        if ($status === 402) {
            throw new Exception(E::ts('The balance of the AI service account is used up.'));
        }
        if ($status < 200 || $status >= 300 || !isset($body['choices'][0]['message'])) {
            $detail = is_array($body) ? (string) ($body['error']['message'] ?? '') : '';
            throw new Exception(E::ts('The AI service answered with an error (%1). %2', [1 => $status, 2 => mb_substr($detail, 0, 200)]));
        }
        return $body['choices'][0]['message'];
    }

    protected function systemPrompt(): string {
        $counts = array_count_values($this->scope);
        $scope = $this->scope
            ? 'The page has analysed ' . count($this->scope) . ' contacts: ' . json_encode($counts) . '.'
            : 'The page has not run an analysis yet, so list_contacts returns nothing; ask the user to start the analysis, or work on contacts the user names by id.';
        $selected = $this->selected
            ? 'The user has selected these contacts on the page: ' . implode(', ', $this->selected) . '.'
            : 'The user has selected no contacts on the page.';
        return <<<TXT
You help the treasurer of a community supported agriculture (CSA) with the SEPA payment assignment in CiviCRM.

Background: every member has a payment plan with instalments ("rates"). The money is collected independently by SEPA direct debits ("sdds"). Linking books a payment on an instalment that refers to a direct debit. The page links automatically when the direct debits of a period give exactly the open amount of the instalments of that period. You are needed for the other cases: amounts that differ, direct debits in another month than the instalment, one direct debit that pays several instalments, or several that pay one.

Current filter: financial type {$this->financialTypeId}, months {$this->monthFrom} to {$this->monthTo}. {$scope} {$selected}
States: "linkable" = amounts match exactly, "review" = amounts differ or SEPA money without an instalment, "open" = open instalments without SEPA money, "done" = nothing to do.

How to work:
- Use the tools to read figures. Never invent ids or amounts.
- To suggest a link call propose_link. It checks the link and tells you what would be booked; it books nothing. The user sees your proposals as a list and confirms them. You cannot book.
- One proposal links one instalment with one or more direct debits, or one direct debit with one or more instalments (1:n or n:1), for one contact.
- Money is distributed oldest first, never more than an instalment has open, never more than a direct debit has remaining.
- Prefer links where dates are close and amounts add up.
- A direct debit that is smaller than the open amount of the instalment of its own period is a partial payment: propose it and say in the reason that the instalment stays partly open.
- If it is not obvious which instalment money belongs to (for example it fits several instalments equally well and covers none), do not propose; explain what is unclear instead.
- Do not propose links for instalments that have nothing open or direct debits with nothing remaining.
- You only know contacts by id. Refer to a contact as [[contact:ID]], the page shows the name there.
- Answer briefly, in the language of the user, as plain text without Markdown. Say how many proposals you made and what you left out and why. Describe instalments and direct debits by date and amount, not by their ids.
TXT;
    }

    protected function tools(): array {
        $tool = function (string $name, string $description, array $properties, array $required) {
            return ['type' => 'function', 'function' => [
                'name' => $name,
                'description' => $description,
                'parameters' => ['type' => 'object', 'properties' => (object) $properties, 'required' => $required],
            ]];
        };
        $ids = function (string $description) {
            return ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => $description];
        };
        return [
            $tool('list_contacts',
                'Ids of the contacts the page has analysed, optionally only those of one state. At most ' . self::MAX_LIST . ' per call.',
                [
                    'state' => ['type' => 'string', 'enum' => self::STATES],
                    'offset' => ['type' => 'integer', 'description' => 'Skip this many ids (default 0).'],
                ], []),
            $tool('get_contact',
                'Instalments and SEPA direct debits of one contact for the current filter, with open and remaining amounts and existing links.',
                ['contact_id' => ['type' => 'integer']], ['contact_id']),
            $tool('propose_link',
                'Put up a proposal to link instalments with SEPA direct debits of one contact. Checks it and returns what would be booked. Books nothing.',
                [
                    'contact_id' => ['type' => 'integer'],
                    'rate_ids' => $ids('Instalments (rate_id).'),
                    'sdd_ids' => $ids('SEPA direct debits (sdd_id).'),
                    'reason' => ['type' => 'string', 'description' => 'One short sentence for the user why these belong together.'],
                ], ['contact_id', 'rate_ids', 'sdd_ids', 'reason']),
        ];
    }

    // ------------------------------------------------------------------ tools

    protected function callTool(string $name, array $arguments): array {
        try {
            switch ($name) {
                case 'list_contacts':
                    return $this->toolListContacts($arguments);

                case 'get_contact':
                    return $this->toolGetContact((int) ($arguments['contact_id'] ?? 0));

                case 'propose_link':
                    return $this->toolProposeLink($arguments);
            }
            return ['error' => 'Unknown tool.'];
        }
        catch (Exception $e) {
            return ['error' => 'The tool failed.'];
        }
    }

    protected function toolListContacts(array $arguments): array {
        $state = $arguments['state'] ?? NULL;
        $ids = [];
        foreach ($this->scope as $id => $contactState) {
            if (!$state || $state === $contactState) {
                $ids[] = ['contact_id' => $id, 'state' => $contactState];
            }
        }
        $offset = max(0, (int) ($arguments['offset'] ?? 0));
        return [
            'total' => count($ids),
            'contacts' => array_slice($ids, $offset, self::MAX_LIST),
        ];
    }

    protected function allowed(int $contactId, int $permission): bool {
        return $contactId > 0
            && (!$this->scope || isset($this->scope[$contactId]) || in_array($contactId, $this->selected, TRUE))
            && CRM_Contact_BAO_Contact_Permission::allow($contactId, $permission);
    }

    protected function toolGetContact(int $contactId): array {
        if (!$this->allowed($contactId, CRM_Core_Permission::VIEW)) {
            return ['error' => 'This contact is not part of the analysis.'];
        }
        $service = new CRM_Itemmanager_Service_SepaLink($contactId, $this->financialTypeId);
        $summary = $service->getSummary($this->monthFrom, $this->monthTo);
        return ['contact_id' => $contactId, 'state' => $summary['state']]
            + $service->getFigures($this->monthFrom, $this->monthTo);
    }

    protected function toolProposeLink(array $arguments): array {
        $contactId = (int) ($arguments['contact_id'] ?? 0);
        if (!$this->allowed($contactId, CRM_Core_Permission::EDIT)) {
            return ['error' => 'This contact is not part of the analysis.'];
        }
        if (count($this->proposals) >= self::MAX_PROPOSALS) {
            return ['error' => 'Too many proposals in one answer. Stop here and tell the user to confirm these first.'];
        }
        $rateIds = array_values(array_unique(array_map('intval', (array) ($arguments['rate_ids'] ?? []))));
        $sddIds = array_values(array_unique(array_map('intval', (array) ($arguments['sdd_ids'] ?? []))));
        $proposal = self::describeProposal($contactId, $this->financialTypeId, $rateIds, $sddIds);
        if ($proposal['errors']) {
            return ['ok' => FALSE, 'errors' => $proposal['errors']];
        }
        foreach ($this->proposals as $other) {
            if ($other['contact_id'] === $contactId
                && (array_intersect($other['rate_ids'], $rateIds) || array_intersect($other['sdd_ids'], $sddIds))) {
                return ['ok' => FALSE, 'errors' => ['Overlaps with an earlier proposal of this answer. Put instalments and direct debits that belong together into one proposal.']];
            }
        }
        unset($proposal['errors']);
        $proposal['reason'] = mb_substr(trim((string) ($arguments['reason'] ?? '')), 0, 300);
        $this->proposals[] = $proposal;
        return ['ok' => TRUE, 'would_book' => array_map(function ($step) {
            return ['rate_id' => $step['rate_id'], 'sdd_id' => $step['sdd_id'], 'amount' => $step['amount']];
        }, $proposal['steps']), 'amount' => $proposal['amount']];
    }

    /**
     * A link of instalments and SEPA contributions as it would be booked now,
     * with what the page needs to show it.
     *
     * @return array contact_id, name, rate_ids, sdd_ids, steps, amount, errors
     */
    public static function describeProposal(int $contactId, int $financialTypeId, array $rateIds, array $sddIds): array {
        $service = new CRM_Itemmanager_Service_SepaLink($contactId, $financialTypeId);
        $plan = $service->preview($rateIds, $sddIds);
        $figures = $service->getFigures();
        $rateDates = array_column($figures['rates'], 'date', 'rate_id');
        $sddDates = array_column($figures['sdds'], 'date', 'sdd_id');
        $steps = [];
        $amount = 0.0;
        foreach ($plan['steps'] as $step) {
            $steps[] = $step + [
                'rate_date' => $rateDates[$step['rate_id']] ?? '',
                'sdd_date' => $sddDates[$step['sdd_id']] ?? '',
            ];
            $amount += $step['amount'];
        }
        return [
            'contact_id' => $contactId,
            'name' => (string) CRM_Core_DAO::singleValueQuery(
                'SELECT sort_name FROM civicrm_contact WHERE id = %1', [1 => [$contactId, 'Integer']]),
            'rate_ids' => $rateIds,
            'sdd_ids' => $sddIds,
            'steps' => $steps,
            'amount' => round($amount, 2),
            'errors' => $plan['errors'],
        ];
    }
}
