<?php
PHP_SAPI === 'cli' || exit;

// Pages as the server sends them: the JavaScript in them is not run.

test('pages: an anonymous visitor only gets the login form', function (TestApp $app) {
    foreach (array('index.php', 'index.php?dashboard=m0', 'index.php?dashboard=m2', 'cf_worktable2.php') as $page) {
        check($app->visitor()->get($page)->isLoginForm(), "$page is open to anyone");
    }
}, array('quick' => true));

test('pages: every dashboard opens for the administrator', function (TestApp $app) {
    $admin = $app->login('admin1');
    $broken = array();
    foreach (sc_dashboards() as $name) {
        list(, $problem) = sc_open($admin, "index.php?dashboard=$name");
        if ($problem !== '') {
            $broken[] = "$name: $problem";
        }
    }
    same(array(), $broken, 'dashboards with a problem');
}, array('quick' => true));

test('pages: the configuration page leads to the pages of the worktable sections', function (TestApp $app) {
    $admin = $app->login('admin1');
    $body = $admin->get('index.php?dashboard=m2')->body;
    $pages = array('worktable-explorer', 'import-wizard', 'backup', 'endpoints', 'mcp-checker', 'tools',
        'server-info', 'config');
    $broken = array();
    foreach ($pages as $page) {
        if (!str_contains($body, "?dashboard=worktable--$page\"")) {
            $broken[] = "$page: no button";
            continue;
        }
        list(, $problem) = sc_open($admin, "index.php?dashboard=worktable--$page");
        if ($problem !== '') {
            $broken[] = "$page: $problem";
        }
    }
    same(array(), $broken, 'worktable pages reached from the configuration page');
    check(!str_contains($body, 'worktable--help'), 'the help of worktable is there too');
}, array('quick' => true));

test('pages: every script and style a dashboard names exists', function (TestApp $app) {
    $admin = $app->login('admin1');
    $files = array();
    foreach (sc_dashboards() as $name) {
        list($response) = sc_open($admin, "index.php?dashboard=$name");
        $body = $response->body ?? '';   // a broken page is reported by the test above
        preg_match_all('#["\'](?:\./)?(plugins/segreteria-campo/[^"\'?]+\.(?:js|css))[?"\']#', $body, $matches);
        foreach ($matches[1] as $file) {
            $files[$file] = $name;
        }
    }
    check(count($files) > 0, 'no script found in any dashboard: the pattern of this test is out of date');
    $missing = array();
    foreach ($files as $file => $name) {
        if ($admin->get($file)->status !== 200) {
            $missing[] = "$file (dashboard $name)";
        }
    }
    same(array(), $missing, 'files named by a page and not there');
});

test('pages: every sheet opens', function (TestApp $app) {
    $admin = $app->login('admin1');
    $broken = array();
    foreach ($app->sql('SELECT id, short_title FROM ' . $app->table('camila_worktables') . ' WHERE id > 1') as $sheet) {
        list(, $problem) = sc_open($admin, "cf_worktable{$sheet['id']}.php");
        if ($problem !== '') {
            $broken[] = "{$sheet['short_title']}: $problem";
        }
    }
    same(array(), $broken, 'sheets with a problem');
});

test('pages: an ordinary user does not get the administrator tabs', function (TestApp $app) {
    $user = $app->login('oper1');
    $menu = simplexml_load_file(SC_PLUGIN . '/conf/menu.xml');
    $checked = 0;
    foreach ($menu->xpath('//*[admin="true"]') as $tab) {
        $page = 'index.php' . (string) $tab->url;
        check(str_contains($user->get($page)->body, 'Dashboard not found'), "$page is open to an ordinary user");
        $checked++;
    }
    check($checked > 0, 'conf/menu.xml has no administrator tab: the test checked nothing');
}, array('quick' => true));

test('pages: the activity log shows the radio messages', function (TestApp $app) {
    $message = array('id' => '1', 'timestamp' => 1800000000, 'from' => 'Squadra 1', 'to' => 'Sala Radio', 'text' => 'Argine in controllo');
    same(1, sc_radio($app, 'PUT', 'radio/messages', array('messagesPayload' => array($message)))->json()['inserted_count'] ?? null,
        'the message was not recorded');
    $admin = $app->login('admin1');
    foreach (array('', '&t=partial', '&t=all') as $view) {
        list($response, $problem) = sc_open($admin, "index.php?dashboard=m6$view");
        same('', $problem, "m6$view");
        check(str_contains($response->body, 'Argine in controllo'), "m6$view does not show the message");
    }
});

test('pages: "Applica modello" makes a PDF with every template a sheet offers', function (TestApp $app) {
    foreach (glob(SC_PLUGIN . '/examples/it/*.xlsx') as $file) {
        sc_import($app, $file);
    }
    $admin = $app->login('admin1');
    // the examples have no notice; its template needs both sizes filled in
    $admin->api('POST', 'records/avvisi', array('oggetto' => 'Prova', 'testo' => 'Testo', 'carattere' => 'helvetica',
        'dimensione-titolo' => '20', 'dimensione-testo' => '14'));
    // characters XML reserves, in a parameter the templates print
    same(200, $admin->api('PUT', 'params/evento', array('value' => "Città & <prova> d'Adda"))->status, 'evento');
    $broken = array();
    $applied = 0;
    foreach ($app->sql('SELECT id, short_title FROM ' . $app->table('camila_worktables') . ' WHERE id > 1') as $sheet) {
        // the templates listed on the "Applica modello" page, sent as its form does
        $page = "cf_worktable{$sheet['id']}.php?camila_xml2pdf";
        preg_match_all('/<option[^>]*value=["\']([^"\']*?\.xml)["\']/i', $admin->get($page)->body, $options);
        foreach ($options[1] as $option) {
            $template = html_entity_decode($option, ENT_QUOTES);
            try {
                $response = $admin->post($page, array('camila_xml2pdf' => $template));
                $problem = str_starts_with($response->body, '%PDF') ? ''
                    : "status {$response->status} " . substr(trim(strip_tags($response->body)), 0, 150);
            } catch (RuntimeException $e) {
                $problem = substr($e->getMessage(), -300);
            }
            if ($problem !== '') {
                $broken[] = "$template: $problem";
            }
            $applied++;
        }
    }
    check($applied >= 50, "only $applied templates are offered");
    same(array(), $broken, 'templates that do not become a PDF');
});
