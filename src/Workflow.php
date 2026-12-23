<?php

namespace Tualo\Office\VoteManagerDataCheck;

use Tualo\Office\Basic\TualoApplication as App;

class Workflow
{
    private const CONTACT_FIELDS = [
        'first_name' => 100,
        'last_name' => 100,
        'company_role' => 150,
        'phone' => 50,
        'email' => 254,
    ];

    public function __construct(private \mysqli $db) {}

    public function handle(?array $post, array &$state, callable $checkAccess, bool $testMode): array
    {
        App::logger('votemanager-data-check')->info('state: ' . ($state['test_mode'] ?? ''));
        if (($state['test_mode'] ?? null) !== $testMode) {
            $state = ['test_mode' => $testMode];
        }
        $state['csrf'] ??= bin2hex(random_bytes(32));
        $view = ['step' => 'login', 'error' => '', 'csrf' => $state['csrf']];
        $action = $post['action'] ?? null;

        if ($post !== null && !hash_equals($state['csrf'], self::text($post, 'csrf'))) {
            $view['error'] = 'vm/datacheck/page/error-invalid-form';
            $action = null;
        }

        App::logger('votemanager-data-check')->info('Access code login attempt: ' . ($post['access_code'] ?? ''));
        if (App::configuration('votemanager-data-check', 'use_access_code', '1') == '0') {
            if (!isset($state['access_hash']) && $action === 'login') {
                $login = self::text($post, 'access_code');
                App::logger('votemanager-data-check')->info('Access code login attempt: ' . $login);
                $login = self::text($post, 'access_code');
                $state['company_id'] = $login;
                $state['access_user'] = $login;
                $state['access_hash'] = hash('sha256', $login);
                $state['step'] = 'review';
                $state['csrf'] = $view['csrf'] = bin2hex(random_bytes(32));
                App::logger('votemanager-data-check')->info('Access code login successful', $state);
                $action = null;
            }
        } else {

            if (!isset($state['access_hash']) && $action === 'login') {
                $login = self::text($post, 'access_code');
                $loginLength = mb_strlen($login);
                $credentials = $loginLength >= 7 && $loginLength <= 12
                    ? $checkAccess($this->db, $login, $testMode)
                    : null;
                if (
                    !is_array($credentials)
                    || !is_string($credentials['company_id'] ?? null)
                    || $credentials['company_id'] === ''
                    || !is_string($credentials['pwgen_user'] ?? null)
                    || $credentials['pwgen_user'] === ''
                    || !is_string($credentials['pwgen_hash'] ?? null)
                    || $credentials['pwgen_hash'] === ''
                ) {
                    $view['error'] = 'vm/datacheck/login/error-invalid-credentials';
                    return $view;
                }
                $state['company_id'] = $credentials['company_id'];
                $state['access_user'] = $credentials['pwgen_user'];
                $state['access_hash'] = hash('sha256', $credentials['pwgen_hash']);
                $state['step'] = 'review';
                $state['csrf'] = $view['csrf'] = bin2hex(random_bytes(32));
                $action = null;
            }
        }

        if (!isset($state['access_hash'], $state['access_user'], $state['company_id'])) {
            App::logger('votemanager-data-check')->info('Access code login required', $state);
            if ($action !== null) {
                $view['error'] = 'vm/datacheck/login/error-login-required';
            }
            return $view;
        }

        $company = $this->db->execute_query(
            'select c.id,c.wahlbezirk,c.wahlgruppe, c.firma_1,  c.firma_2, c.firma_3, c.firma_4,  c.strasse,  c.plz, c.ort,  n.code, n.label, r.company_id as submitted
             from vm_access_codes a
             join vm_company_data c on c.id = a.company_id
             join vm_nace_codes n on n.code = c.nace_code
             left join vm_company_data_response r on r.company_id = c.id
             where a.company_id = ? and a.pwgen_user = ?
               and unhex(sha2(a.pwgen_hash, 256)) = unhex(?)
               and (? = 0 or c.is_test = 1)',
            [$state['company_id'], $state['access_user'], $state['access_hash'], (int) $testMode]
        )->fetch_assoc();
        App::logger('votemanager-data-check')->info('Company lookup', $state);
        if ($company === null || (
            isset($state['original_code']) && $state['original_code'] !== $company['code']
        )) {
            App::logger('votemanager-data-check')->info('Company lookup failed or stale data', $state);

            $state = ['test_mode' => $testMode, 'csrf' => bin2hex(random_bytes(32))];
            $view['error'] = 'vm/datacheck/login/error-stale-data';
            $view['csrf'] = $state['csrf'];
            return $view;
        }
        if ($company['submitted'] !== null) {
            App::logger('votemanager-data-check')->info('Company already submitted', $state);
            $state = [];
            return ['step' => 'already-submitted', 'error' => ''];
        }
        $state['company_id'] = $company['id'];
        $state['original_code'] = $company['code'];
        $state['wahlgruppe'] ??= $company['wahlgruppe'];
        $state['wahlbezirk'] ??= $company['wahlbezirk'];
        $view['original'] = $company['label'] . ' (' . $company['code'] . ')';
        $view['wahlbezirk'] = $state['wahlbezirk'];
        $view['wahlgruppe'] = $state['wahlgruppe'];
        $view['firma_1'] = $company['firma_1'];
        $view['firma_2'] = $company['firma_2'];
        $view['firma_3'] = $company['firma_3'];
        $view['firma_4'] = $company['firma_4'];
        $view['strasse'] = $company['strasse'];
        $view['plz'] = $company['plz'];
        $view['ort'] = $company['ort'];

        $allowedActions = match ($state['step']) {
            'review' => ['review'],
            'search' => ['search', 'choose'],
            'description' => ['describe'],
            'summary' => ['submit'],
        };
        if ($action !== null && !in_array($action, $allowedActions, true)) {
            $view['error'] = 'vm/datacheck/page/error-wrong-step';
            $action = null;
        }

        switch ($state['step']) {
            case 'review':
                if ($action === 'review') {
                    $decision = $post['decision'] ?? null;
                    if (in_array($decision, ['confirm', 'change', 'closed'], true)) {
                        $state['decision'] = $decision;
                        $state['step'] = $decision === 'change' ? 'search' : 'summary';
                    } else {
                        $view['error'] = 'vm/datacheck/review/error-invalid-decision';
                    }
                }
                break;

            case 'search':
                if ($action === 'search') {
                    $query = self::text($post, 'query');
                    if (mb_strlen($query) <= 100) {
                        $state['query'] = $query;
                    } else {
                        $view['error'] = 'vm/datacheck/search/error-query-too-long';
                    }
                } elseif ($action === 'choose') {
                    if (array_key_exists('wg', $post ?? []) || array_key_exists('wb', $post ?? [])) {
                        $wahlgruppe = filter_var(
                            self::text($post ?? [], 'wg'),
                            FILTER_VALIDATE_INT,
                            ['options' => ['min_range' => 1]]
                        );
                        $wahlbezirk = filter_var(
                            self::text($post ?? [], 'wb'),
                            FILTER_VALIDATE_INT,
                            ['options' => ['min_range' => 1]]
                        );
                        if ($wahlgruppe === false || $wahlbezirk === false) {
                            $view['error'] = 'vm/datacheck/search/error-invalid-election-choice';
                        } elseif ($this->db->execute_query(
                            'select 1 from view_vm_wg_wz_combies where wg_id = ? and wz_id = ? limit 1',
                            [$wahlgruppe, $wahlbezirk]
                        )->fetch_assoc() === null) {
                            $view['error'] = 'vm/datacheck/search/error-invalid-election-choice';
                        } else {
                            $state['wahlgruppe'] = $wahlgruppe;
                            $state['wahlbezirk'] = $wahlbezirk;
                            $state['step'] = 'description';
                        }
                    } else {
                        $code = self::text($post ?? [], 'nace_code');
                        if ($code === '') {
                            $state['step'] = 'description';
                        } elseif (mb_strlen($code) <= 16 && ($choice = $this->db->execute_query(
                            'select code, label from vm_nace_codes where code = ?',
                            [$code]
                        )->fetch_assoc()) !== null) {
                            $state['requested_code'] = $choice['code'];
                            $state['requested_label'] = $choice['label'];
                            $state['step'] = 'summary';
                        } else {
                            $view['error'] = 'vm/datacheck/search/error-invalid-activity';
                        }
                    }
                }
                break;

            case 'description':
                $view['description'] = '';
                if ($action === 'describe') {
                    $description = self::text($post, 'description');
                    if ($description === '' || mb_strlen($description) > 2000) {
                        $view['error'] = 'vm/datacheck/description/error-invalid-description';
                        $view['description'] = mb_substr($description, 0, 2000);
                    } else {
                        $state['description'] = $description;
                        $state['step'] = 'summary';
                    }
                }
                break;

            case 'summary':
                if ($action === 'submit') {
                    $contact = [];
                    foreach (self::CONTACT_FIELDS as $field => $limit) {
                        $value = self::text($post, $field);
                        if (($value === '' && $field !== 'phone') || mb_strlen($value) > $limit) {
                            $view['error'] = 'vm/datacheck/summary/error-invalid-contact';
                        }
                        $contact[$field] = mb_substr($value, 0, $limit);
                    }
                    $view['contact'] = $contact;
                    if ($view['error'] === '' && !filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) {
                        $view['error'] = 'vm/datacheck/summary/error-invalid-email';
                    }
                    if ($view['error'] === '') {
                        $step = $this->submit($state, $contact, $testMode);
                        $mailData = null;
                        if ($step === 'submitted' && $state['decision'] === 'change') {
                            $mailData = $this->db->execute_query(
                                'select company_id, decision, original_nace_code, requested_nace_code,
                                        activity_description, first_name, last_name, company_role, phone, email,
                                        submitted_at, strasse, plz, ort, land, wahlgruppe, wahlbezirk
                                 from vm_company_data_response
                                 where company_id = ? and decision = ?',
                                [$state['company_id'], 'change']
                            )->fetch_assoc();
                            if ($mailData === null) {
                                throw new \RuntimeException('Saved change response could not be loaded for email');
                            }
                        }
                        $state = [];
                        $result = [
                            'step' => $step,
                            'error' => $step === 'unavailable' ? 'vm/datacheck/unavailable/error-data-changed' : '',
                        ];
                        if ($mailData !== null) {
                            $result['mailData'] = $mailData;
                        }
                        return $result;
                    }
                }
                break;
        }

        $view['step'] = $state['step'];
        if ($view['step'] === 'search') {
            $query = $state['query'] ?? '';
            $rows = $this->db->execute_query(
                'select code, label from vm_nace_codes
                 where locate(?, code) > 0 or locate(?, label) > 0
                 order by code limit 51',
                [$query, $query]
            )->fetch_all(MYSQLI_ASSOC);
            $view['query'] = $query;
            $view['choices'] = array_slice($rows, 0, 50);
            $view['more_choices'] = count($rows) > 50;
        } elseif ($view['step'] === 'summary') {
            $view['decision'] = $state['decision'];
            $view['proposal'] = isset($state['requested_code'])
                ? $state['requested_label'] . ' (' . $state['requested_code'] . ')'
                : ($state['description'] ?? '');
            $view['contact'] ??= array_fill_keys(array_keys(self::CONTACT_FIELDS), '');
        }

        return $view;
    }

    private function submit(array $state, array $contact, bool $testMode): string
    {
        try {
            $ok = $this->db->execute_query(
                'insert into vm_company_data_response
                 (company_id, original_nace_code, wahlgruppe, wahlbezirk, decision, requested_nace_code, activity_description,
                  first_name, last_name, company_role, phone, email)
                 select c.id, c.nace_code, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                 from vm_access_codes a join vm_company_data c on c.id = a.company_id
                 where a.company_id = ? and a.pwgen_user = ?
                   and unhex(sha2(a.pwgen_hash, 256)) = unhex(?)
                   and c.id = ? and c.nace_code = ? and (? = 0 or c.is_test = 1)',
                [
                    $state['wahlgruppe'] ?? null,
                    $state['wahlbezirk'] ?? null,
                    $state['decision'],
                    $state['requested_code'] ?? null,
                    $state['description'] ?? null,
                    $contact['first_name'],
                    $contact['last_name'],
                    $contact['company_role'],
                    $contact['phone'] !== '' ? $contact['phone'] : null,
                    $contact['email'],
                    $state['company_id'],
                    $state['access_user'],
                    $state['access_hash'],
                    $state['company_id'],
                    $state['original_code'],
                    (int) $testMode,
                ]
            );
            if ($ok !== true) {
                throw new \RuntimeException('Data check response could not be stored');
            }
            return $this->db->affected_rows === 1 ? 'submitted' : 'unavailable';
        } catch (\mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                return 'already-submitted';
            }
            throw $e;
        }
    }

    private static function text(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
    }
}
