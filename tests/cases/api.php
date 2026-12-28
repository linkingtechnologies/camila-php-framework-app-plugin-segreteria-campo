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
    sc_add_totem_account($app);
    sc_load_volunteers($app);

    $address = 'index.php?' . http_build_query(array('camila_xml2pdf' => SC_REPORT . '.xml', 'filename' => 'elenco'));
    check(!str_starts_with($app->login('totem1')->get($address)->body, '%PDF'), 'the totem got the report');
    check(str_starts_with($app->login('oper1')->get($address)->body, '%PDF'), 'an operator does not get the report');
});

test('api: the radio endpoints need credentials and a list of messages', function (TestApp $app) {
    $sheet = sc_sheet($app, 'Com. Digitali');
    $call = function (string $method, string $path, $body, array $headers = array()) use ($app) {
        return $app->visitor()->request($method, SC_API . "/$path", $body === null ? null : json_encode($body),
            array_merge(array('Content-Type: application/json'), $headers));
    };
    $messages = array('messagesPayload' => array(array('id' => '1', 'text' => 'x')));

    same(401, $call('GET', 'radio/health', null)->status, 'health without credentials');
    same(401, $call('PUT', 'radio/messages', $messages)->status, 'messages without credentials');
    // no account configured: an empty one must not open the door (other tests may have left one)
    @unlink("{$app->dir}/var/segreteria-campo-radio.json");
    $empty = array('Authorization: Basic ' . base64_encode(':'));
    same(403, $call('PUT', 'radio/messages', $messages, $empty)->status, 'empty account, nothing configured');

    foreach (array(null, array(), array('messagesPayload' => array()), array('messagesPayload' => 'text')) as $body) {
        same(400, sc_radio($app, 'PUT', 'radio/messages', $body)->status, 'payload ' . json_encode($body));
    }
    same(0, (int) $app->value("SELECT COUNT(*) FROM {$sheet['table']}"), 'something was recorded');
}, array('quick' => true));

test('api: radio messages are recorded with their priority', function (TestApp $app) {
    $sheet = sc_sheet($app, 'Com. Digitali');
    $response = sc_radio($app, 'PUT', 'radio/messages', array('messagesPayload' => array(
        array('id' => '1', 'timestamp' => 1800000000, 'from' => 'Squadra 1', 'to' => 'Sala Radio', 'text' => 'urgent',
            'highPriority' => true),
        array('id' => '2', 'from' => 'Squadra 2', 'to' => 'Sala Radio', 'text' => 'routine'),
    )));
    $answer = $response->json();
    same('2|0|0', "{$answer['inserted_count']}|{$answer['updated_count']}|{$answer['error_count']}", $response->body);

    $c = $sheet['columns'];
    $rows = $app->sql("SELECT {$c['Chiamante']} AS a, {$c['Chiamato']} AS b, {$c['Messaggio']} AS c, {$c['Priorità']} AS d, "
        . "{$c['Canale origine']} AS e, {$c['Servizio']} AS f FROM {$sheet['table']} ORDER BY id");
    same(array('Squadra 1|Sala Radio|urgent|ALTA|Radio|Sala Radio', 'Squadra 2|Sala Radio|routine|MEDIA|Radio|Sala Radio'),
        array_map(fn($row) => implode('|', $row), $rows), 'recorded messages');
});

test('api: emoji from the radio do not reach the database', function (TestApp $app) {
    $sheet = sc_sheet($app, 'Com. Digitali');
    $c = $sheet['columns'];
    $message = array('id' => '1', 'from' => "Squadra \u{1F692}1", 'to' => "Sala\u{1F4FB} Radio");
    $stored = "SELECT {$c['Chiamante']} AS a, {$c['Chiamato']} AS b, {$c['Messaggio']} AS c, {$c['Payload']} AS d FROM {$sheet['table']}";

    // a new message, then the same one corrected: two different queries
    foreach (array("fire \u{1F525}" => 'fire [emoji]', "out \u{1F44D}" => 'out [emoji]') as $text => $expected) {
        sc_radio($app, 'PUT', 'radio/messages', array('messagesPayload' => array(array('text' => $text) + $message)));
        $rows = $app->sql($stored);
        same(1, count($rows), 'rows');
        same("Squadra 1|Sala Radio|$expected", "{$rows[0]['a']}|{$rows[0]['b']}|{$rows[0]['c']}", 'recorded message');
        check(preg_match('/[\x{10000}-\x{10FFFF}]/u', $rows[0]['d']) === 0, "an emoji is in the payload: {$rows[0]['d']}");
    }
});

/* A call of Telegram to the webhook, with the secret header when there is one. */
function sc_telegram(TestApp $app, ?array $update, ?string $secret = null): void
{
    $headers = array('Content-Type: application/json');
    if ($secret !== null) {
        $headers[] = "X-Telegram-Bot-Api-Secret-Token: $secret";
    }
    $response = $app->visitor()->request('POST', SC_API . '/telegram/webhook',
        $update === null ? null : json_encode($update), $headers);
    same(200, $response->status, 'answer to Telegram: ' . $response->body);
}

test('api: what Telegram sends is recorded only if it is a text or a position', function (TestApp $app) {
    $sheet = sc_sheet($app, 'Com. Digitali');
    // no secret configured: it is optional, and then anyone can post (specs/api/comms-ingest)
    @unlink("{$app->dir}/var/segreteria-campo-telegram.json");
    $message = array('message_id' => 1, 'date' => 1800000000, 'chat' => array('id' => 1),
        'from' => array('id' => 1, 'first_name' => 'Mario', 'last_name' => 'Prova'));

    sc_telegram($app, null);
    sc_telegram($app, array('update_id' => 1, 'callback_query' => array('id' => '1')));
    sc_telegram($app, array('update_id' => 2, 'message' => $message + array('text' => '/start')));
    foreach (array('photo', 'document', 'voice', 'video', 'sticker') as $i => $attachment) {
        sc_telegram($app, array('update_id' => 3 + $i, 'message' => $message + array($attachment => array())));
    }
    same(0, (int) $app->value("SELECT COUNT(*) FROM {$sheet['table']}"), 'something was recorded');

    sc_telegram($app, array('update_id' => 10,
        'message' => $message + array('location' => array('latitude' => 45.5, 'longitude' => 10.25))));
    sc_telegram($app, array('update_id' => 11, 'message' => $message + array('text' => "ok \u{1F44D}")));
    sc_telegram($app, array('update_id' => 12, 'edited_message' => $message + array('text' => 'corrected')));

    $c = $sheet['columns'];
    $rows = $app->sql("SELECT {$c['Chiamante']} AS a, {$c['Tipo Contenuto']} AS b, {$c['Messaggio']} AS c, "
        . "{$c['Latitudine']} AS d, {$c['Longitudine']} AS e, {$c['Update Type']} AS f, {$c['Canale origine']} AS g "
        . "FROM {$sheet['table']} ORDER BY id");
    same(array(
        'Mario Prova|Posizione||45.5|10.25|message|Telegram',
        'Mario Prova|Testo|ok [emoji]|||message|Telegram',
        'Mario Prova|Testo|corrected|||edited_message|Telegram',
    ), array_map(fn($row) => implode('|', $row), $rows), 'recorded messages');
});

test('api: operators change every sheet, the registers of movements only grow', function (TestApp $app) {
    sc_add_totem_account($app);
    $registers = array('MOV. RISORSE', 'MOV. CONSUMABILI', 'TRASFERIMENTI RISORSE');
    $expected = array();
    $actual = array();
    $titles = array_column($app->sql('SELECT DISTINCT upper(short_title) AS t FROM ' . $app->table('camila_worktables')), 't');
    // RUBRICA is a sheet of the test application too
    foreach (array_diff($titles, array('RUBRICA')) as $title) {
        $name = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
        $response = $app->visitor()->api('GET', "permissions/$name", null, 'token-oper1');
        same(200, $response->status, "permissions/$name: " . substr($response->body, 0, 200));
        $expected[$title] = in_array($title, $registers, true) ? 'create read' : 'create read update delete';
        $actual[$title] = implode(' ', array_keys(array_filter($response->json()['can'])));
        $anonymous = $app->visitor()->request('GET', "cf_api.php/records/$name?size=1");
        check(in_array($anonymous->status, array(401, 403), true), "anonymous reads $name: {$anonymous->status}");
    }
    check(count($expected) > 30 && count(array_intersect($registers, $titles)) === 3, 'sheets are missing');
    same($expected, $actual, 'what an operator may do');

    // a line of a register stays as it was written, for operators and for the totem
    $admin = function (string $method, string $path, $body = null) use ($app) {
        $response = $app->visitor()->api($method, $path, $body, 'token-admin1');
        same(200, $response->status, "$method $path: " . substr($response->body, 0, 200));
        return $response->json();
    };
    $id = $admin('POST', 'records/mov-risorse', array('gruppo' => 'x', 'risorsa' => 'first'));
    foreach (array('oper1', 'totem1') as $user) {
        foreach (array(array('PUT', array('risorsa' => 'changed')), array('DELETE', null)) as list($method, $body)) {
            $response = $app->visitor()->api($method, "records/mov-risorse/$id", $body, "token-$user");
            same(403, $response->status, "$method as $user: {$response->body}");
        }
    }
    same('first', $admin('GET', "records/mov-risorse/$id")['risorsa'], 'the line was changed');
});

test('api: the parameters of the plugin, their values and who reads them', function (TestApp $app) {
    $v = $app->visitor();
    $list = function (string $token) use ($v) {
        $response = $v->api('GET', 'params?plugin=segreteria-campo', null, $token);
        same(200, $response->status, $response->body);
        return array_column($response->json()['params'], null, 'name');
    };
    $declared = array();
    foreach (simplexml_load_file(SC_PLUGIN . '/conf/params.xml')->xpath('param|group/param') as $param) {
        $declared[] = (string) $param['name'];
    }

    $admin = $list('token-admin1');
    same($declared, array_keys($admin), 'the parameters of the page, in the order of the plugin');
    // every default suits its type and is among the choices offered
    foreach ($admin as $name => $param) {
        if (isset($param['options'])) {
            check(in_array($param['value'], $param['options'], true), "$name: '{$param['value']}' is not offered");
        }
        $response = $v->api('PUT', "params/$name", array('value' => $param['value']), 'token-admin1');
        same(200, $response->status, "$name: {$response->body}");
    }

    $operator = $list('token-oper1');
    same(array('evento', 'comune', 'segreteriacampo', 'nomecampo'), array_keys($operator), 'what an operator reads');
    same(array(), array_filter(array_column($operator, 'writable')), 'what an operator writes');
    // the Smart Assistant asks for it, for every user
    same($admin['comune']['value'], $v->api('GET', 'templates/comune', null, 'token-oper1')->json()['value'] ?? null, 'comune');
});
