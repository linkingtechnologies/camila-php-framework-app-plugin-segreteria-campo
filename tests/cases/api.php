<?php
// The plugin's own endpoints (api/handlers.inc.php).

PHP_SAPI === 'cli' || exit;

test('api: the status needs a user', function (TestApp $app) {
    $anonymous = $app->visitor()->request('GET', SC_API . '/status');
    check(in_array($anonymous->status, array(401, 403), true), "anonymous got {$anonymous->status}: {$anonymous->body}");
    $response = $app->visitor()->api('GET', 'segreteria-campo/status', null, 'token-admin1');
    same('ok', $response->json()['status'] ?? null, $response->body);
}, array('quick' => true));

test('api: the radio endpoints refuse a wrong password', function (TestApp $app) {
    same(403, sc_radio($app, 'GET', 'radio/health', null, 'wrong')->status, 'health with a wrong password');
    same(403, sc_radio($app, 'PUT', 'radio/messages', array('messagesPayload' => array(array('id' => '1'))), 'wrong')->status,
        'messages with a wrong password');
    $health = sc_radio($app, 'GET', 'radio/health');
    same('ok', $health->json()['status'] ?? null, $health->body);
}, array('quick' => true));

test('api: a radio message sent twice is one row, with the new text', function (TestApp $app) {
    $sheet = sc_sheet($app, 'Com. Digitali');
    $message = array('id' => '17', 'timestamp' => 1800000000, 'from' => 'Squadra 1', 'to' => 'Sala Radio', 'text' => 'first');

    $first = sc_radio($app, 'PUT', 'radio/messages', array('messagesPayload' => array($message)));
    same(1, $first->json()['inserted_count'] ?? null, $first->body);
    $message['text'] = 'corrected';
    $second = sc_radio($app, 'PUT', 'radio/messages', array('messagesPayload' => array($message)));
    same(1, $second->json()['updated_count'] ?? null, $second->body);

    $rows = $app->sql("SELECT {$sheet['columns']['Messaggio']} AS text FROM {$sheet['table']}");
    same(array(array('text' => 'corrected')), $rows, 'rows of the communications sheet');
});

test('api: Telegram messages need the secret and are recorded once', function (TestApp $app) {
    $sheet = sc_sheet($app, 'Com. Digitali');
    // no bot_token: nothing is sent to Telegram
    file_put_contents("{$app->dir}/var/segreteria-campo-telegram.json", json_encode(array('webhook_secret' => 'test-secret')));
    $update = array('update_id' => 5, 'message' => array('message_id' => 9, 'date' => 1800000000,
        'from' => array('id' => 1, 'first_name' => 'Test'), 'chat' => array('id' => 1), 'text' => 'hello'));
    $send = function (string $secret) use ($app, $update) {
        return $app->visitor()->request('POST', SC_API . '/telegram/webhook', json_encode($update),
            array('Content-Type: application/json', "X-Telegram-Bot-Api-Secret-Token: $secret"));
    };
    $count = "SELECT COUNT(*) FROM {$sheet['table']}";

    same(200, $send('wrong')->status, 'the answer to a wrong secret');
    same(0, (int) $app->value($count), 'a message with a wrong secret was recorded');
    $send('test-secret');
    same(1, (int) $app->value($count), 'the message was not recorded');
    $send('test-secret');
    same(1, (int) $app->value($count), 'the same update was recorded twice');
});

/* The numeric codes of the organizations, as the API gives them. */
function sc_codes(TestApp $app, string $path = 'organization-codes'): array
{
    $response = $app->visitor()->api('GET', "segreteria-campo/$path", null, 'token-admin1');
    same(200, $response->status, $response->body);
    return $response->json()['data'] ?? array();
}

function sc_load_volunteers(TestApp $app): void
{
    foreach (glob(SC_PLUGIN . '/examples/it/VOLONTARI PREACCREDITATI_*.xlsx') as $file) {
        sc_import($app, $file);
    }
}

test('api: every organization has a numeric code, the same each time', function (TestApp $app) {
    sc_load_volunteers($app);
    $rows = sc_codes($app);
    check(count($rows) > 0, 'no organization from the example volunteers');
    foreach ($rows as $row) {
        check(is_int($row['code']) && $row['code'] > 0, 'no code for ' . $row['organizzazione']);
    }
    same($rows, sc_codes($app), 'the codes changed between two requests');
});

// The totem takes the first organization with the code typed (views/massive-check-in).
test('api: two organizations never share a numeric code', function (TestApp $app) {
    sc_load_volunteers($app);
    $byCode = array();
    foreach (sc_codes($app) as $row) {
        $byCode[$row['code']][] = $row['organizzazione'];
    }
    $shared = array_values(array_filter($byCode, function ($names) { return count($names) > 1; }));
    check(!$shared, count($shared) . ' codes are shared by more organizations, for example: '
        . implode(' = ', array_slice($shared[0] ?? array(), 0, 3)));
});

test('api: the totem path gives the same codes', function (TestApp $app) {
    sc_load_volunteers($app);
    same(sc_codes($app), sc_codes($app, 'totem/organization-codes'), 'the codes of the totem');
});

const SC_REPORT = 'HOME_Elenco preaccreditamenti intervento';

// The printed QR codes must be the ones the check-in looks up.
test('api: the report prints the codes of the API', function (TestApp $app) {
    sc_load_volunteers($app);
    $script = "{$app->dir}/render-report.php";
    file_put_contents($script, <<<'CODE'
<?php
require __DIR__ . '/../../tests/lib/bootstrap.php';
$folder = __DIR__ . '/plugins/segreteria-campo/templates';
$wt = new CamilaWorkTable();
$wt->db = $_CAMILA['db'];
$report = new CamilaReport('it', $wt, $folder, $argv[1]);
foreach (simplexml_load_file("$folder/it/{$argv[1]}.xml")->report as $node) {
    if ((string) $node->id === '4') {
        echo "\nRESULT ", json_encode($report->generateHtmlContent($node, 0, 'Codici', true)), "\n";
    }
}
CODE);
    list($exit, $output) = $app->php($script, array(SC_REPORT));
    check($exit === 0 && preg_match('/^RESULT (.*)$/m', $output, $match) === 1,
        "the report did not run:\n" . substr($output, -800));
    $html = json_decode($match[1], true);

    $rows = sc_codes($app);
    same(count($rows), substr_count($html, '<img '), 'QR codes in the report');
    foreach ($rows as $row) {
        check(str_contains($html, htmlspecialchars($row['organizzazione']) . '</td>'), "not in the report: {$row['organizzazione']}");
        check(str_contains($html, ">{$row['code']}</td>"), "the report has another code for {$row['organizzazione']}");
    }
});

test('api: the whole report becomes a PDF', function (TestApp $app) {
    foreach (glob(SC_PLUGIN . '/examples/it/*PREACCREDITATI_*.xlsx') as $file) {
        sc_import($app, $file);
    }
    $response = $app->login('admin1')->get('index.php?' . http_build_query(
        array('camila_xml2pdf' => SC_REPORT . '.xml', 'filename' => 'elenco')));
    check(str_starts_with($response->body, '%PDF'), 'not a PDF: ' . substr(strip_tags($response->body), 0, 600));
});

// The totem and the check-in pages look one code up; only an administrator sees them all.
test('api: a user who is not an administrator gets one code at a time', function (TestApp $app) {
    sc_load_volunteers($app);
    $all = sc_codes($app);
    $one = $all[0];
    $ask = function (string $path, string $token) use ($app) {
        return $app->visitor()->api('GET', "segreteria-campo/$path", null, $token);
    };
    foreach (array('organization-codes', 'totem/organization-codes') as $path) {
        same(403, $ask($path, 'token-oper1')->status, "$path: the whole list for an ordinary user");
        same(array($one), $ask("$path?code={$one['code']}", 'token-oper1')->json()['data'] ?? null, "$path: one code");
        foreach (array('1', '') as $wrong) {
            same(array(), $ask("$path?code=$wrong", 'token-oper1')->json()['data'] ?? null, "$path: the code '$wrong'");
        }
    }
    $anonymous = $app->visitor()->request('GET', SC_API . "/organization-codes?code={$one['code']}");
    check(in_array($anonymous->status, array(401, 403), true), "anonymous got {$anonymous->status}: {$anonymous->body}");
});

// The report has every code and the volunteers' tax codes: a totem account must not get it.
test('api: a totem account does not get the report by its address', function (TestApp $app) {
    $users = $app->table('camila_users');
    $columns = array_column($app->sql("PRAGMA table_info($users)"), 'name');
    $copy = array_map(function ($column) {
        $values = array('id' => '900', 'username' => "'totem1'", 'grp' => "'totem'", 'token' => "'token-totem1'");
        return $values[$column] ?? $column;
    }, $columns);
    $app->sql("INSERT INTO $users (" . implode(',', $columns) . ') SELECT ' . implode(',', $copy)
        . " FROM $users WHERE username='oper1'");
    sc_load_volunteers($app);

    $address = 'index.php?' . http_build_query(array('camila_xml2pdf' => SC_REPORT . '.xml', 'filename' => 'elenco'));
    check(!str_starts_with($app->login('totem1')->get($address)->body, '%PDF'), 'the totem got the report');
    check(str_starts_with($app->login('oper1')->get($address)->body, '%PDF'), 'an operator does not get the report');
});
