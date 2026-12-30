<?php
PHP_SAPI === 'cli' || exit;

// The single page applications, in a real browser: their logic is JavaScript, which the
// other tests do not run. Needs Node, "npm install" in tests/browser, and Edge or Chrome.

const SC_BROWSER = SC_PLUGIN . '/tests/browser';

/* Runs a script of tests/browser against the test application: what it prints after "RESULT ". */
function sc_browser(TestApp $app, string $script, array $input): array
{
    $input += array('base' => $app->url(''), 'password' => TestApp::PASSWORD);
    // the installer only sets up Bulma, the framework's test settings ask for Bootstrap
    $settings = "{$app->dir}/var/1270014001.inc.php";
    $original = file_get_contents($settings);
    file_put_contents($settings, str_replace("'bootstrap3'", "'bulma'", $original));

    $process = proc_open(
        array('node', SC_BROWSER . "/$script"),
        array(1 => array('pipe', 'w'), 2 => array('redirect', 1)),
        $pipes,
        SC_BROWSER,
        array('BROWSER_TEST' => json_encode($input)) + getenv()
    );
    $output = stream_get_contents($pipes[1]);
    $exit = proc_close($process);
    file_put_contents($settings, $original);
    check($exit === 0 && preg_match('/^RESULT (.*)$/m', $output, $match) === 1,
        "$script failed:\n" . substr($output, 0, 1500));
    return json_decode($match[1], true);
}

exec('node --version 2>&1', $scNode, $scNoNode);
if ($scNoNode !== 0 || !is_dir(SC_BROWSER . '/node_modules/playwright-core')) {
    if (!getenv('CI')) {
        echo "Browser tests NOT run: they need Node and \"npm install\" in tests/browser.\n";
        return;
    }
    test('browser: the tools for the tests are installed', function () {
        check(false, 'Node or tests/browser/node_modules is missing');
    });
    return;
}

test('browser: every single page application starts without errors', function (TestApp $app) {
    foreach (glob(SC_PLUGIN . '/examples/it/*.xlsx') as $file) {
        sc_import($app, $file);
    }
    // every app-<name>.js but the shared bootstrap, so that a new one is covered too
    $apps = array();
    foreach (glob(SC_PLUGIN . '/app-*.js') as $file) {
        $name = substr(basename($file, '.js'), 4);
        if ($name === 'boot') {
            continue;
        }
        $dashboard = $name === 'smart-assistant' ? 'm0' : $name;
        check(is_file(SC_PLUGIN . "/dashboard_$dashboard.inc.php"), "no dashboard for app-$name.js");
        $apps[$name] = $dashboard;
    }
    $broken = array_filter(sc_browser($app, 'pages.js', array('apps' => $apps)));
    same(array(), $broken, 'pages with errors');
});

/* The texts and the numbers of the cells of an .xlsx, in order; an empty cell is not written. */
function sc_xlsx_cells(string $file): array
{
    $zip = new ZipArchive();
    check($zip->open($file) === true, 'the export is not a zip');
    preg_match_all('~(?:<t xml:space="preserve">|<v>)([^<]*)<~', $zip->getFromName('xl/worksheets/sheet1.xml'), $cells);
    $zip->close();
    return $cells[1];
}

test('browser: the summary of the pre-accreditations is exported to Excel', function (TestApp $app) {
    $admin = $app->login('admin1');
    $trial = array('organizzazione' => 'GRUPPO DI PROVA', 'codice-organizzazione' => '00304940190', 'provincia' => 'CR');
    foreach (array(
        array('volontari-preaccreditati', $trial + array('cognome' => 'ROSSI', 'nome' => 'ANNA')),
        array('volontari-preaccreditati', $trial + array('cognome' => 'VERDI', 'nome' => 'LUCA')),
        array('mezzi-preaccreditati', $trial + array('targa' => 'PR001VA')),
        array('materiali-preaccreditati', array('organizzazione' => 'ALTRA ASSOCIAZIONE', 'id-materiale' => 'MAT-1')),
    ) as list($sheet, $record)) {
        $response = $admin->api('POST', "records/$sheet", $record);
        same(200, $response->status, $response->body);
    }

    $all = "{$app->dir}/summary.xlsx";
    $searched = "{$app->dir}/summary-searched.xlsx";
    $r = sc_browser($app, 'summary-export.js', array('all' => $all, 'searched' => $searched, 'search' => 'prova'));
    same(array(), $r['problems'], 'errors in the browser');
    check(preg_match('/^riepilogo-preaccreditamenti_\d{4}-\d{2}-\d{2}\.xlsx$/', $r['files'][0]) === 1, "file name: {$r['files'][0]}");

    $headers = array('Organizzazione', 'Codice', 'Prov', 'Vol', 'Mezzi', 'Mat');
    $row = array('GRUPPO DI PROVA', '00304940190', 'CR', '2', '1', '0');
    // the other organization has no code and no province
    same(array_merge($headers, array('ALTRA ASSOCIAZIONE', '0', '0', '1'), $row), sc_xlsx_cells($all), 'all the summary');
    same(array_merge($headers, $row), sc_xlsx_cells($searched), 'the summary after a search');
});

test('browser: the pages of the framework raise no script error', function (TestApp $app) {
    foreach (glob(SC_PLUGIN . '/examples/it/*.xlsx') as $file) {
        sc_import($app, $file);
    }
    $admin = $app->login('admin1');
    $response = $admin->api('POST', 'records/mezzi', array('targa' => 'EDIT001', 'marca' => 'Before editing'));
    same(200, $response->status, $response->body);
    $sheet = $app->sql('SELECT id FROM ' . $app->table('camila_worktables') . " WHERE upper(short_title) = 'MEZZI'");
    $sheet = 'cf_worktable' . $sheet[0]['id'] . '.php';
    // the home page, the preferences, a sheet, a page refused to the user and a plain table
    $r = sc_browser($app, 'classic-pages.js', array('pages' => array('index.php',
        'index.php?camila_preferences', 'cf_worktable1.php', 'cf_admin.php'),
        'table' => 'index.php?dashboard=m1',
        'sheet' => $sheet, 'from' => 'Before editing', 'to' => 'After editing'));
    check($r['cells'] > 1, 'no table to select cells in');
    same(array(), $r['problems'], 'errors in the browser');
    $records = $app->visitor()->api('GET', 'records/mezzi?filter=targa,eq,EDIT001', null, 'token-admin1')->json()['records'];
    same('After editing', (string) $records[0]['marca'], 'the cell changed in place');
});

test('browser: volunteers are checked in with the totem code and checked out', function (TestApp $app) {
    sc_load_volunteers($app);
    $organization = sc_codes($app)[0];
    $name = $organization['organizzazione'];
    $records = function (string $sheet, string $field) use ($app, $name) {
        $response = $app->visitor()->api('GET', "records/$sheet?size=5000&filter=$field,eq," . rawurlencode($name),
            null, 'token-admin1');
        return $response->json()['records'];
    };
    $expected = count(array_unique(array_column($records('volontari-preaccreditati', 'organizzazione'), 'codice-fiscale')));
    check($expected > 0, 'no pre-accredited volunteers for ' . $name);
    same(0, count($records('volontari', 'organizzazione')), 'volunteers before the check-in');

    $r = sc_browser($app, 'check-in-out.js', array('code' => $organization['code'],
        'organization' => $name, 'volunteers' => $expected));
    same(array(), $r['problems'], 'errors in the browser');

    $volunteers = $records('volontari', 'organizzazione');
    same($expected, count($volunteers), 'volunteers after the check-in');
    foreach ($volunteers as $volunteer) {
        same('USCITA DEFINITIVA', $volunteer['servizio'], 'service after the check-out');
        check((string) $volunteer['data-fine-attestato'] !== '', 'no end date after the check-out');
    }
    $movements = $records('mov-risorse', 'gruppo');
    $out = array_filter($movements, function ($movement) { return $movement['a'] === 'USCITA DEFINITIVA'; });
    same($expected, count($out), 'movements of the check-out');
    same($expected * 2, count($movements), 'movements of the check-in and of the check-out');
});

test('browser: vehicles and materials are checked out', function (TestApp $app) {
    $operator = function (string $method, string $path, $body = null) use ($app) {
        $response = $app->visitor()->api($method, $path, $body, 'token-oper1');
        same(200, $response->status, "$method $path");
        return $response->json();
    };
    $organization = 'Gruppo Prova';
    $count = 3;
    for ($i = 1; $i <= $count; $i++) {
        $common = array('organizzazione' => $organization, 'codice-organizzazione' => '001',
            'provincia' => 'CR', 'servizio' => 'IN SERVIZIO', 'data-inizio-attestato' => date('Y-m-d'));
        $operator('POST', 'records/mezzi', $common + array('targa' => "TEST00$i", 'marca' => 'Marca'));
        $operator('POST', 'records/materiali', $common + array('id-materiale' => "MAT00$i"));
    }

    $r = sc_browser($app, 'check-out-resources.js', array('organization' => $organization, 'count' => $count));
    same(array(), $r['problems'], 'errors in the browser');

    foreach (array('mezzi', 'materiali') as $sheet) {
        $records = $operator('GET', "records/$sheet?size=5000")['records'];
        same($count, count($records), "$sheet after the check-out");
        foreach ($records as $record) {
            same('USCITA DEFINITIVA', $record['servizio'], "$sheet: service after the check-out");
            check((string) $record['data-fine-attestato'] !== '', "$sheet: no end date");
        }
    }
    same($count * 2, count($operator('GET', 'records/mov-risorse?size=5000')['records']), 'movements');
});

/* An organization with two pre-accredited volunteers, vehicles and materials enters the camp
   and leaves it. */
function sc_full_cycle(TestApp $app, string $user, bool $totem): void
{
    $api = function (string $method, string $path, $body = null) use ($app) {
        $response = $app->visitor()->api($method, $path, $body, 'token-oper1');
        same(200, $response->status, "$method $path: " . substr($response->body, 0, 200));
        return $response->json();
    };
    $organization = 'Gruppo Prova';
    $count = 2;
    $common = array('organizzazione' => $organization, 'codice-organizzazione' => '001', 'provincia' => 'CR');
    for ($i = 1; $i <= $count; $i++) {
        $api('POST', 'records/volontari-preaccreditati',
            $common + array('codice-fiscale' => "PRVPRV80A0{$i}H501X", 'cognome' => "Cognome$i", 'nome' => "Nome$i"));
        $api('POST', 'records/mezzi-preaccreditati', $common + array('targa' => "TEST00$i",
            'marca' => 'Marca', 'modello' => 'Modello', 'codice-inventario' => "INVM$i"));
        $api('POST', 'records/materiali-preaccreditati', $common + array('id-materiale' => "MAT00$i",
            'tipologia' => 'Tenda', 'codice-inventario' => "INVX$i"));
    }
    $code = null;
    foreach (sc_codes($app) as $row) {
        if ($row['organizzazione'] === $organization) {
            $code = $row['code'];
        }
    }
    check($code !== null, 'no code for the organization');

    $r = sc_browser($app, 'full-cycle.js', array('user' => $user, 'totem' => $totem, 'code' => $code,
        'organization' => $organization, 'count' => $count));
    same(array(), $r['problems'], 'errors in the browser');

    foreach (array('volontari', 'mezzi', 'materiali') as $sheet) {
        $records = $api('GET', "records/$sheet?size=5000")['records'];
        same($count, count($records), "$sheet in the camp");
        foreach ($records as $record) {
            same('USCITA DEFINITIVA', $record['servizio'], "$sheet: service after the check-out");
            check((string) $record['data-fine-attestato'] !== '', "$sheet: no end date");
        }
    }
    // each resource has two movements, into the camp from nowhere and out of it, and both name it
    // the same way: surname and name, plate, material code
    $expected = array();
    $names = array('VOLONTARIO' => array('Cognome1 Nome1', 'Cognome2 Nome2'),
        'MEZZO' => array('TEST001', 'TEST002'), 'MATERIALE' => array('MAT001', 'MAT002'));
    foreach ($names as $type => $resources) {
        foreach ($resources as $resource) {
            $expected[] = "$organization|$type|$resource||IN ATTESA DI SERVIZIO";
            $expected[] = "$organization|$type|$resource|IN ATTESA DI SERVIZIO|USCITA DEFINITIVA";
        }
    }
    $written = array();
    foreach ($api('GET', 'records/mov-risorse?size=5000')['records'] as $m) {
        $written[] = "{$m['gruppo']}|{$m['tipo-risorsa']}|{$m['risorsa']}|{$m['da']}|{$m['a']}";
        check(preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d/', (string) $m['data/ora']) === 1, 'a movement has no date and time');
    }
    sort($expected);
    sort($written);
    same($expected, $written, 'movements');
}

test('browser: an operator checks an organization in and out', function (TestApp $app) {
    sc_full_cycle($app, 'oper1', false);
});

test('browser: a totem account checks an organization in and out with its code', function (TestApp $app) {
    sc_add_totem_account($app);
    sc_full_cycle($app, 'totem1', true);
});

/* What "mov-risorse" says, one line for each movement. */
function sc_movements(callable $api): array
{
    $written = array();
    foreach ($api('GET', 'records/mov-risorse?size=5000')['records'] as $m) {
        $written[] = "{$m['gruppo']}|{$m['tipo-risorsa']}|{$m['risorsa']}|{$m['da']}|{$m['a']}";
        check(preg_match('/^\\d{4}-\\d\\d-\\d\\d \\d\\d:\\d\\d/', (string) $m['data/ora']) === 1, 'a movement has no date and time');
    }
    sort($written);
    return $written;
}

test('browser: resources and squads are moved on the board', function (TestApp $app) {
    $api = function (string $method, string $path, $body = null) use ($app) {
        $response = $app->visitor()->api($method, $path, $body, 'token-oper1');
        same(200, $response->status, "$method $path: " . substr($response->body, 0, 200));
        return $response->json();
    };
    $organization = 'Gruppo Prova';
    $common = array('organizzazione' => $organization, 'codice-organizzazione' => '001', 'provincia' => 'CR',
        'servizio' => 'IN ATTESA DI SERVIZIO', 'data-inizio-attestato' => date('Y-m-d'));
    foreach (array('CUCINA', 'LOGISTICA') as $service) {
        $api('POST', 'records/servizi', array('nome' => $service));
    }
    for ($i = 1; $i <= 2; $i++) {
        $api('POST', 'records/volontari',
            $common + array('codice-fiscale' => "PRVPRV80A0{$i}H501X", 'cognome' => "Cognome$i", 'nome' => "Nome$i"));
        $api('POST', 'records/materiali', $common + array('id-materiale' => "MAT00$i"));
    }
    $api('POST', 'records/mezzi', $common + array('targa' => 'TEST001'));
    $api('POST', 'records/mezzi', $common + array('codice-inventario' => 'INV2'));   // no plate
    $api('POST', 'records/squadre-dichiarate',
        array('nome' => 'Squadra Alfa', 'organizzazioni' => $organization, 'n-volontari' => 4));

    $r = sc_browser($app, 'resource-board.js', array());
    same(array(), $r['problems'], 'errors in the browser');

    // where each resource is now, and in which squad
    $where = array();
    foreach (array('volontari' => 'cognome', 'mezzi' => 'codice-inventario', 'materiali' => 'id-materiale') as $sheet => $field) {
        foreach ($api('GET', "records/$sheet?size=50")['records'] as $record) {
            $name = (string) ($record[$field] ?: ($record['targa'] ?? ''));
            $where[$name] = $record['servizio'] . '|' . $record['squadra'];
        }
    }
    ksort($where);
    same(array('Cognome1' => 'CUCINA|', 'Cognome2' => 'LOGISTICA|Squadra Beta', 'INV2' => 'CUCINA|',
        'MAT001' => 'LOGISTICA|Squadra Beta', 'MAT002' => 'LOGISTICA|Squadra Beta',
        'TEST001' => 'LOGISTICA|Squadra Beta'), $where, 'service and squad after the moves');

    same('CUCINA', $api('GET', 'records/squadre-dichiarate?size=50')['records'][0]['servizio'], 'declared squad');
    foreach ($api('GET', 'records/servizi?size=50')['records'] as $service) {
        if ($service['nome'] === 'CUCINA') {
            same('Squadra Alfa', $service['squadre-attivate'], 'squads of the service');
            same($organization, $service['organizzazioni-attivate'], 'organizations of the service');
        }
    }

    $expected = array(
        "$organization|VOLONTARIO|Cognome1 Nome1|IN ATTESA DI SERVIZIO|CUCINA",
        "$organization|MEZZO|INV2|IN ATTESA DI SERVIZIO|CUCINA",
        "$organization|SQUADRA DICHIARATA|Squadra Alfa|IN ATTESA DI SERVIZIO|CUCINA",
    );
    foreach (array(array('IN ATTESA DI SERVIZIO', 'LOGISTICA'), array("SQUADRA: \u{2014}", 'SQUADRA: Squadra Beta')) as $move) {
        list($from, $to) = $move;
        foreach (array(array('VOLONTARIO', 'Cognome2 Nome2'), array('MEZZO', 'TEST001'),
            array('MATERIALE', 'MAT001'), array('MATERIALE', 'MAT002')) as $resource) {
            $expected[] = "$organization|{$resource[0]}|{$resource[1]}|$from|$to";
        }
    }
    sort($expected);
    same($expected, sc_movements($api), 'movements');
});

test('browser: a vehicle and equipment are transferred to another organization', function (TestApp $app) {
    $api = function (string $method, string $path, $body = null) use ($app) {
        $response = $app->visitor()->api($method, $path, $body, 'token-oper1');
        same(200, $response->status, "$method $path: " . substr($response->body, 0, 200));
        return $response->json();
    };
    $api('POST', 'records/db-organizzazioni', array('codice' => '001', 'denominazione' => 'Gruppo Prova', 'provincia' => 'CR'));
    $api('POST', 'records/db-organizzazioni', array('codice' => '002', 'denominazione' => 'Gruppo Destinazione', 'provincia' => 'MN'));
    $owner = array('organizzazione' => 'Gruppo Prova', 'codice-organizzazione' => '001', 'provincia' => 'CR');
    $api('POST', 'records/db-mezzi', $owner + array('targa' => 'TEST001'));
    $api('POST', 'records/db-materiali', $owner + array('id-materiale' => 'MAT001'));

    $r = sc_browser($app, 'transfer.js', array('destination' => 'Gruppo Destinazione', 'reason' => 'Prestito per il campo'));
    same(array(), $r['problems'], 'errors in the browser');

    foreach (array('db-mezzi', 'db-materiali') as $sheet) {
        $record = $api('GET', "records/$sheet?size=50")['records'][0];
        same('Gruppo Destinazione|002|MN',
            "{$record['organizzazione']}|{$record['codice-organizzazione']}|{$record['provincia']}", "owner in $sheet");
    }
    // one line each: the refused attempt left none
    $register = array();
    foreach ($api('GET', 'records/trasferimenti-risorse?size=50')['records'] as $line) {
        $register[] = implode('|', array($line['tipo-risorsa'], $line['targa'] ?: $line['id-materiale'],
            $line['organizzazione-origine'], $line['codice-organizzazione-origine'], $line['provincia-origine'],
            $line['organizzazione-destinazione'], $line['codice-organizzazione-destinazione'],
            $line['provincia-destinazione'], $line['motivazione']));
    }
    sort($register);
    $move = 'Gruppo Prova|001|CR|Gruppo Destinazione|002|MN|Prestito per il campo';
    same(array("MATERIALE|MAT001|$move", "MEZZO|TEST001|$move"), $register, 'register of the transfers');
});

test('browser: the parameters of the event are changed in their page', function (TestApp $app) {
    $r = sc_browser($app, 'params.js', array('template' => 'mezzi_Pass'));
    same(array(), $r['problems'], 'errors in the browser');
    same(false, $r['enabledAtStart'], 'nothing to save yet');
    same(array('Dati intervento', 'Loghi', 'Modelli di stampa', 'Badge', 'GeoTracker'), $r['groups'], 'the titles');
    check($r['refused'] !== '', 'no reason beside the refused field');
    same(array('Città di prova', 'mezzi_Pass', ''), array($r['town'], $r['template'], $r['address']),
        'what was saved');
});
