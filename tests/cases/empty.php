<?php
PHP_SAPI === 'cli' || exit;

// A cell left empty is NULL: the checks on the data and the reports count those rows too.

/* A row of a sheet, from the names of its fields; what is not given stays NULL. */
function sc_row(TestApp $app, string $title, array $values): void
{
    static $id = 200000;
    $sheet = sc_sheet($app, $title);
    $columns = array();
    foreach ($sheet['columns'] as $name => $column) {
        $columns[mb_strtoupper($name, 'UTF-8')] = $column;
    }
    $row = array('id' => $id++);
    foreach ($values as $name => $value) {
        check(isset($columns[mb_strtoupper($name, 'UTF-8')]), "no field '$name' in $title");
        $row[$columns[mb_strtoupper($name, 'UTF-8')]] = "'" . SQLite3::escapeString($value) . "'";
    }
    $app->sql("INSERT INTO {$sheet['table']} (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', $row) . ')');
}

function sc_empty_rows(TestApp $app): void
{
    $left = array('servizio' => 'USCITA DEFINITIVA', 'DATA/ORA USCITA DEFINITIVA' => '2026-01-01 10:00:00');
    // on service, as far as anyone knows: no service written
    sc_row($app, 'VOLONTARI', array('cognome' => 'Primo', 'nome' => 'Anna', 'organizzazione' => 'ORG SENZA SERVIZIO'));
    sc_row($app, 'VOLONTARI', array('cognome' => 'SENZANOME', 'organizzazione' => 'ORG A') + $left);
    sc_row($app, 'VOLONTARI', array('cognome' => 'Terzo', 'nome' => 'Luca'));   // no organisation
    sc_row($app, 'MEZZI', array('targa' => 'AA111AA', 'organizzazione' => 'ORG A') + $left);
    sc_row($app, 'MEZZI', array('targa' => 'BB222BB', 'organizzazione' => 'ORG SENZA VOLONTARI'));
    // movements that do not name the resource
    foreach (array('VOLONTARIO', 'MEZZO') as $type) {
        sc_row($app, 'MOV. RISORSE', array('tipo risorsa' => $type, 'a' => 'USCITA DEFINITIVA'));
    }
    sc_row($app, 'COM. DIGITALI', array('Data/ora' => '2026-01-01 11:00:00', 'chiamante' => 'Squadra 1',
        'messaggio' => 'Argine in controllo', 'Canale origine' => 'Radio'));
}

test('empty cells: the checks on the data see the rows that have them', function (TestApp $app) {
    sc_empty_rows($app);
    $admin = $app->login('admin1');
    // the three checks that look a resource up in another sheet, each with a row it must list
    $expected = array(
        'volontari' => array('SENZANOME', 'a volunteer without a name who left'),
        'mezzi.targa' => array('AA111AA', 'a vehicle that left'),
        'mezzi.organizzazione' => array('BB222BB', 'a vehicle of an organisation without volunteers'),
    );
    $correction = '';
    $found = 0;
    foreach (simplexml_load_file(SC_PLUGIN . '/conf/integrity.xml')->xpath('//check') as $check) {
        $query = (string) $check->query;
        if (!str_contains($query, ' NOT IN ')) {
            continue;
        }
        $key = (string) $check->object === 'volontari' ? 'volontari'
            : (str_contains($query, "mezzi.organizzazione},'') NOT IN") ? 'mezzi.organizzazione' : 'mezzi.targa');
        list($shown, $what) = $expected[$key];
        list($response, $problem) = sc_open($admin, 'index.php?' . http_build_query(
            array('dashboard' => 'ic1', 'camila_custom' => (string) $check->id, 'error' => 'x')));
        same('', $problem, "check {$check->id}");
        check(str_contains($response->body, $shown), "not listed: $what");
        $found++;
        if ($key === 'volontari'
            && preg_match('/href=["\']([^"\']*fix=movimentazione-risorse-volontari[^"\']*)/', $response->body, $link)) {
            $correction = html_entity_decode($link[1]);
        }
    }
    same(3, $found, 'checks with NOT IN in conf/integrity.xml: the test is out of date');
    // the correction the page offers writes the movement of that volunteer
    check($correction !== '', 'no link to correct the movements');
    list(, $problem) = sc_open($admin, $correction);
    same('', $problem, 'the correction');
    $moves = sc_sheet($app, 'MOV. RISORSE');
    $names = array_change_key_case($moves['columns'], CASE_UPPER);
    same(1, (int) $app->value("SELECT COUNT(*) FROM {$moves['table']} WHERE {$names['RISORSA']} LIKE 'SENZANOME%'"), 'movements written');
});

test('empty cells: the reports count the rows that have them', function (TestApp $app) {
    sc_empty_rows($app);
    $admin = $app->login('admin1');
    $page = function (string $report) use ($admin): string {
        list($response, $problem) = sc_open($admin, 'index.php?' . http_build_query(array('dashboard' => 'm1', 'report' => $report)));
        same('', $problem, $report);
        return html_entity_decode(strip_tags($response->body), ENT_QUOTES);
    };
    check(str_contains($page('01_Situazione attuale'), 'ORG SENZA SERVIZIO'), 'a volunteer without a service is not counted');
    check(str_contains($page('02_Finale'), 'Da Squadra 1 a : Argine in controllo'), 'a message without a receiver has lost its text');
});
