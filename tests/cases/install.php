<?php
PHP_SAPI === 'cli' || exit;

test('install: every sheet definition becomes a sheet', function (TestApp $app) {
    $defined = count(glob(SC_PLUGIN . '/tables/xls/it/*.xlsx'));
    // id 1 is the sheet of the framework's test application
    same($defined, (int) $app->value('SELECT COUNT(*) FROM ' . $app->table('camila_worktables') . ' WHERE id > 1'),
        'sheets installed');
}, array('quick' => true));

test('install: every example workbook is imported into its sheet', function (TestApp $app) {
    foreach (glob(SC_PLUGIN . '/examples/it/*.xlsx') as $file) {
        $result = sc_import($app, $file);
        $name = basename($file);
        same(0, $result['failed'], "$name: rows refused");
        check($result['imported'] > 0, "$name: nothing imported");
        same($result['imported'], (int) $app->value("SELECT COUNT(*) FROM {$result['table']}"), "$name: rows in the sheet");
    }
});
