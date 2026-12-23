<?php
// What the test files of this plugin share. The runner is the framework's (tests/README.md).

PHP_SAPI === 'cli' || exit;

const SC_PLUGIN = __DIR__ . '/../..';
const SC_API = 'cf_api.php/segreteria-campo';

/* A sheet by its short title: id, table and column of each field. */
function sc_sheet(TestApp $app, string $title): array
{
    // the framework does not tell capitals apart in the names of sheets
    $quoted = SQLite3::escapeString(strtoupper($title));
    $rows = $app->sql('SELECT id, tablename FROM ' . $app->table('camila_worktables') . " WHERE upper(short_title)='$quoted'");
    check(count($rows) === 1, "no sheet named '$title'");
    $columns = array();
    foreach ($app->sql('SELECT name, col_name FROM ' . $app->table('camila_worktables_cols')
        . " WHERE wt_id={$rows[0]['id']} AND is_deleted<>'y'") as $column) {
        $columns[$column['name']] = $column['col_name'];
    }
    return array('id' => (int) $rows[0]['id'], 'table' => $rows[0]['tablename'], 'columns' => $columns);
}

/* Imports one of the example workbooks, named "SHEET_description.xlsx", as the wizard does. */
function sc_import(TestApp $app, string $file): array
{
    $script = "{$app->dir}/import-example.php";
    file_put_contents($script, <<<'CODE'
<?php
require __DIR__ . '/../../tests/lib/bootstrap.php';
$_CAMILA['worktable_configurator_force_lang'] = 'it';
$configurator = new configurator();
$configurator->db = $_CAMILA['db'];
echo "\nRESULT ", json_encode($configurator->importXlsData($argv[1], $argv[2], basename($argv[2]))), "\n";
CODE);
    $sheet = sc_sheet($app, explode('_', basename($file))[0]);
    list($code, $output) = $app->php($script, array((string) $sheet['id'], $file));
    check($code === 0 && preg_match('/^RESULT (.*)$/m', $output, $match) === 1,
        'the import of ' . basename($file) . " did not run:\n" . substr($output, -600));
    return json_decode($match[1], true) + array('table' => $sheet['table']);
}

/* A call of the radio dispatcher, with its own password. */
function sc_radio(TestApp $app, string $method, string $path, $body = null, string $password = 'radio-test'): TestResponse
{
    file_put_contents("{$app->dir}/var/segreteria-campo-radio.json",
        json_encode(array('username' => 'radio', 'password' => 'radio-test')));
    return $app->visitor()->request($method, SC_API . "/$path", $body === null ? null : json_encode($body),
        array('Content-Type: application/json', 'Authorization: Basic ' . base64_encode("radio:$password")));
}

/* The dashboards of the plugin, from their files. */
function sc_dashboards(): array
{
    $names = array();
    foreach (glob(SC_PLUGIN . '/dashboard_*.inc.php') as $file) {
        $names[] = substr(basename($file, '.inc.php'), strlen('dashboard_'));
    }
    return $names;
}

/* A dashboard as a logged-in user gets it: array(response or null, what is wrong or ''). */
function sc_open(TestVisitor $visitor, string $path): array
{
    try {
        $response = $visitor->get($path);
    } catch (RuntimeException $error) {   // a PHP fatal error in the page
        $lines = preg_split('/\R/', $error->getMessage());
        return array(null, trim($lines[1] ?? $lines[0]) . ' ' . trim($lines[2] ?? ''));
    }
    return array($response, sc_page_problem($response));
}

/* What is wrong with a page a logged-in user asked for, or ''. */
function sc_page_problem(TestResponse $response): string
{
    if ($response->status !== 200) {
        return "status {$response->status}";
    }
    if ($response->isLoginForm()) {
        return 'asks to log in';
    }
    if (str_contains($response->body, 'Dashboard not found')) {
        return 'Dashboard not found';
    }
    if (preg_match('#<b>(Warning|Notice|Deprecated|Fatal error)</b>:(.{0,200})#s', $response->body, $match)) {
        return $match[1] . ': ' . trim(strip_tags($match[2]));
    }
    return '';
}

/* A kiosk account, "totem1": the name starts with "totem" and the group is not the operators'. */
function sc_add_totem_account(TestApp $app): void
{
    $users = $app->table('camila_users');
    $columns = array_column($app->sql("PRAGMA table_info($users)"), 'name');
    $copy = array_map(function ($column) {
        $values = array('id' => '900', 'username' => "'totem1'", 'grp' => "'totem'", 'token' => "'token-totem1'");
        return $values[$column] ?? $column;
    }, $columns);
    $app->sql("INSERT INTO $users (" . implode(',', $columns) . ') SELECT ' . implode(',', $copy)
        . " FROM $users WHERE username='oper1'");
}
