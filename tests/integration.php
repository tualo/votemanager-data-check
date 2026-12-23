<?php

use Pug\Pug;
use Tualo\Office\Basic\MYSQL\Database;
use Tualo\Office\VoteManagerDataCheck\Commands\Setup;
use Tualo\Office\VoteManagerDataCheck\Pug\CheckAccess;
use Tualo\Office\VoteManagerDataCheck\Routes\ConvertAccessCodes;
use Tualo\Office\VoteManagerDataCheck\Workflow;

if ($argc !== 3 || !getenv('DC_TEST_DB_PASSWORD')) {
    throw new RuntimeException('Usage: DC_TEST_DB_PASSWORD=... php tests/integration.php <autoload.php> <port>');
}
$loader = require $argv[1];
$loader->addPsr4('Tualo\\Office\\VoteManagerDataCheck\\', __DIR__ . '/../src/');
require_once __DIR__ . '/../src/functions.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = new Database('dc_test', getenv('DC_TEST_DB_PASSWORD'), 'dc_test', '127.0.0.1', (int) $argv[2]);
$sql = $db->mysqli;
expect($sql->query('show tables')->num_rows === 0, 'Use an empty, disposable dc_test database');
$sql->query('create table ds_pug_templates (id varchar(50) primary key, name varchar(50), note text, template longtext)');
$sql->query('create table scss (filename varchar(255) primary key, content longtext)');
$sql->query('create table tualocms_page (
    tualocms_page varchar(36) primary key, path varchar(255), pug_file varchar(50), title text,
    foreign key (pug_file) references ds_pug_templates (id)
)');
Setup::install($db, false);
expect((int) $sql->query('select count(*) from ds_pug_templates')->fetch_row()[0] === 4, 'Pug templates installed');
expect($sql->query('select path from tualocms_page')->fetch_row()[0] === '/datencheck', 'CMS page installed');
$sql->query("update ds_pug_templates set template = 'custom' where id = 'vm-data-check-config'");
$sql->query("update scss set content = 'custom'");
$sql->query("update tualocms_page set title = 'custom'");
Setup::install($db, false);
expect($sql->query("select template from ds_pug_templates where id = 'vm-data-check-config'")->fetch_row()[0] === 'custom', 'Template customization kept');
expect($sql->query('select content from scss')->fetch_row()[0] === 'custom', 'SCSS customization kept');
Setup::install($db, true);
expect(str_contains($sql->query("select template from ds_pug_templates where id = 'vm-data-check-config'")->fetch_row()[0], 'dcTestMode = false'), 'Force restored Pug');
expect(str_contains($sql->query('select content from scss')->fetch_row()[0], '.dc-card'), 'Force restored SCSS');
expect($sql->query('select title from tualocms_page')->fetch_row()[0] === 'custom', 'Force kept the existing page');

$sql->query("insert into vm_nace_codes values ('01.01', 'Landwirtschaft'), ('02.02', 'Forstwirtschaft')");
$sql->query("insert into vm_company_data (id, nace_code, is_test) values
    ('confirm', '01.01', 1), ('change', '01.01', 1), ('free', '01.01', 1),
    ('closed', '01.01', 1), ('real', '01.01', 0)");
$sql->query("update vm_company_data set wahlgruppe = 12, wahlbezirk = 34 where id = 'confirm'");
$sql->query("update vm_company_data set
    firma_1 = 'Muster GmbH', firma_2 = 'Gebäude A', firma_3 = 'Abteilung 1', firma_4 = 'Zusatz',
    strasse = 'Beispielstraße 1', plz = '12345', ort = 'Musterstadt'
    where id = 'confirm'");
$testCredentials = [
    'confirm' => ['CONFIRM', 'ID000001', 'AB123'],
    'change' => ['CHANGE', 'ID000002', 'CD456'],
    'free' => ['FREE00', 'ID000003', 'EF789'],
    'closed' => ['CLOSE', 'ID000004', 'GH234'],
    'real' => ['REAL0', 'ID000005', 'JK567'],
];
foreach ($testCredentials as $companyId => [$username, $pwgenId, $password]) {
    $sql->execute_query(
        'insert into vm_access_codes (pwgen_user, pwgen_id, pwgen_hash, id, company_id) values (?, ?, ?, ?, ?)',
        [$username, $pwgenId, password_hash($password, PASSWORD_BCRYPT), $companyId, $companyId]
    );
}

$existingHash = $sql->query("select pwgen_hash from vm_access_codes where company_id = 'confirm'")->fetch_row()[0];
for ($i = 1; $i <= 25; $i++) {
    $companyId = sprintf('batch-%02d', $i);
    $sql->execute_query("insert into vm_company_data (id, nace_code, is_test) values (?, '02.02', 1)", [$companyId]);
    $sql->execute_query('insert into vm_access_codes (id, company_id, pwgen_hash) values (?, ?, ?)', [$companyId, $companyId, $existingHash]);
}
$sql->execute_query("update vm_access_codes set pwgen_hash = ?, converted = null where company_id = 'change'", [$testCredentials['change'][2]]);
$sql->execute_query("update vm_access_codes set pwgen_hash = ? where company_id = 'real'", [str_repeat('x', 73)]);
$firstBatch = ConvertAccessCodes::convert($sql);
expect($firstBatch === ['converted' => 0, 'next_after' => 'batch-25'], 'An unchanged batch must still advance without processing the next row');
try {
    ConvertAccessCodes::convert($sql, $firstBatch['next_after']);
    throw new RuntimeException('Migration accepted a password exceeding the bcrypt limit');
} catch (InvalidArgumentException) {
    expect($sql->query("select pwgen_hash from vm_access_codes where company_id = 'change'")->fetch_row()[0] === $testCredentials['change'][2], 'Failed migration did not roll back earlier writes');
}
$sql->execute_query("update vm_access_codes set pwgen_hash = ? where company_id = 'real'", [password_hash($testCredentials['real'][2], PASSWORD_BCRYPT)]);
expect(ConvertAccessCodes::convert($sql, $firstBatch['next_after']) === ['converted' => 1, 'next_after' => null], 'Expected one plaintext access code in the final batch');
$migrated = $sql->query("select pwgen_hash, converted from vm_access_codes where company_id = 'change'")->fetch_assoc();
expect((int) $migrated['converted'] === 1 && password_verify($testCredentials['change'][2], $migrated['pwgen_hash']), 'Migrated access code does not verify');
expect($sql->query("select pwgen_hash from vm_access_codes where company_id = 'confirm'")->fetch_row()[0] === $existingHash, 'Existing hash was changed');
expect(ConvertAccessCodes::convert($sql, $firstBatch['next_after']) === ['converted' => 0, 'next_after' => null], 'Repeating a finished batch must not change anything');

$pug = new Pug(['basedir' => __DIR__ . '/../src/Templates']);
$check = CheckAccess::register()['function'];
$workflow = new Workflow($sql);
$render = static fn(array $view): string => $pug->renderFile('vm-data-check', [
    'check_access' => $check,
    'vm_data_check' => static fn(callable $access, bool $mode): array => $view,
]);

$state = [];
$request = static function (?array $form = null, bool $testMode = true) use ($workflow, $check, &$state): array {
    if ($form !== null) {
        $form += ['csrf' => $state['csrf'] ?? ''];
    }
    return $workflow->handle($form, $state, $check, $testMode);
};
$login = static fn(string $companyId): string => $testCredentials[$companyId][0] . $testCredentials[$companyId][2];
$contact = [
    'first_name' => 'Erika',
    'last_name' => 'Muster',
    'company_role' => 'Geschäftsführung',
    'email' => 'test@example.invalid',
];

$request(null, false);
$view = $request(['action' => 'login', 'access_code' => $login('confirm')], false);
expect($view['step'] === 'review', 'Valid credentials did not grant access');
expect(
    array_intersect_key($view, array_flip(['firma_1', 'firma_2', 'firma_3', 'firma_4', 'strasse', 'plz', 'ort']))
        === [
            'firma_1' => 'Muster GmbH',
            'firma_2' => 'Gebäude A',
            'firma_3' => 'Abteilung 1',
            'firma_4' => 'Zusatz',
            'strasse' => 'Beispielstraße 1',
            'plz' => '12345',
            'ort' => 'Musterstadt',
        ],
    'Company identity fields were not returned in the view'
);
expect(!in_array($testCredentials['confirm'][2], $state, true), 'Plaintext password was stored in session');
expect(strlen($state['access_hash']) === 64, 'Session did not store only a credential fingerprint');
$state = [];
$request(null, true);
$view = $request();
expect(str_contains($render($view), 'Zugangscode'), 'Login form rendered');
foreach ([
    'UNKNOWN1AB123',
    $testCredentials['confirm'][0] . 'ZZ999',
    $testCredentials['real'][0] . $testCredentials['real'][2],
    substr($login('confirm'), 0, 11),
] as $invalid) {
    expect($request(['action' => 'login', 'access_code' => $invalid])['step'] === 'login', 'Invalid credentials were accepted');
}
$state = [];
$request(null, false);
expect($request(['action' => 'login', 'access_code' => $login('real')], false)['step'] === 'review', 'Valid non-test credentials were refused outside test mode');
$state = [];
$request(null, true);
expect($request(['action' => 'login', 'access_code' => 'confirm1', 'csrf' => 'bad'])['step'] === 'login', 'Invalid CSRF refused');
$state = [];
$request(null, true);
$request(['action' => 'login', 'access_code' => $login('confirm')]);
$request(['action' => 'review', 'decision' => 'change']);
$invalidElectionChoice = $request(['action' => 'choose', 'wg' => 'invalid', 'wb' => '34']);
expect(
    $invalidElectionChoice['step'] === 'search' && $invalidElectionChoice['error'] !== '',
    'Invalid election group or district was accepted'
);
$state = [];

foreach (['confirm' => 'confirm', 'change' => 'change', 'free' => 'change', 'closed' => 'closed'] as $id => $decision) {
    $request();
    $view = $request(['action' => 'login', 'access_code' => $login($id)]);
    expect($view['step'] === 'review' && str_contains($render($view), 'Landwirtschaft (01.01)'), 'Stored activity displayed');
    expect($request(['action' => 'submit'] + $contact)['step'] === 'review', 'Direct submit could not skip review');
    $view = $request(['action' => 'review', 'decision' => $decision]);
    if ($decision === 'change') {
        expect($view['step'] === 'search', 'Change starts with a search');
        foreach (['02.02', 'Forst'] as $query) {
            $view = $request(['action' => 'search', 'query' => $query]);
            expect(array_column($view['choices'], 'code') === ['02.02'], 'Filtered by code and label');
            expect(str_contains($render($view), '02.02 – Forstwirtschaft'), 'Search choice rendered');
        }
        $view = $request(['action' => 'choose', 'nace_code' => $id === 'free' ? '' : '02.02']);
        if ($id === 'free') {
            expect($view['step'] === 'description', 'Empty choice opened the description step');
            expect(str_contains($render($view), 'Tätigkeit beschreiben'), 'Description step rendered');
            $view = $request(['action' => 'describe', 'description' => ' ']);
            expect($view['step'] === 'description' && $view['error'] !== '', 'Blank description refused');
            $view = $request(['action' => 'describe', 'description' => '<Tätigkeit>']);
            expect(str_contains($render($view), '&lt;Tätigkeit&gt;'), 'Description rendered as text');
        }
    }
    expect($view['step'] === 'summary' && str_contains($render($view), 'Ihre Kontaktdaten'), 'Summary with contact form rendered');
    $invalidEmail = $request(['action' => 'submit', 'email' => 'ungültig'] + $contact);
    expect($invalidEmail['step'] === 'summary' && $invalidEmail['error'] !== '', 'Invalid email refused');
    $view = $request(['action' => 'submit'] + $contact);
    expect($state === [] && $view['step'] === 'submitted' && str_contains($render($view), 'Vielen Dank'), 'Response saved');
    if ($decision === 'change') {
        expect(
            ($view['mailData']['decision'] ?? null) === 'change'
                && ($view['mailData']['company_id'] ?? null) === $id,
            'Stored change response was not made available to its email template'
        );
        $mailHtml = $pug->renderFile('vm-data-check-mail', ['response' => $view['mailData']]);
        expect(
            str_contains($mailHtml, $id) && str_contains($mailHtml, $contact['email']),
            'Change email template did not render stored response data'
        );
    } else {
        expect(!isset($view['mailData']), 'A non-change response was made available for email');
    }
    $request();
    $view = $request(['action' => 'login', 'access_code' => $login($id)]);
    expect($view['step'] === 'already-submitted', 'Another response cannot be entered');
}

$savedElectionData = $sql->query("select wahlgruppe, wahlbezirk from vm_company_data_response where company_id = 'confirm'")->fetch_assoc();
expect(
    (int) $savedElectionData['wahlgruppe'] === 12 && (int) $savedElectionData['wahlbezirk'] === 34,
    'Election group and district were not stored'
);
$rows = $sql->query('select company_id, decision, original_nace_code, requested_nace_code, activity_description, phone
    from vm_company_data_response order by company_id')->fetch_all();
expect($rows === [
    ['change', 'change', '01.01', '02.02', null, null],
    ['closed', 'closed', '01.01', null, null, null],
    ['confirm', 'confirm', '01.01', null, null, null],
    ['free', 'change', '01.01', null, '<Tätigkeit>', null],
], 'Each decision stored the correct response');
expect((int) $sql->query("select count(*) from vm_company_data where nace_code = '01.01'")->fetch_row()[0] === 5, 'Master data remained unchanged');
echo "Data check installation and workflow passed.\n";
