<?php
test('tmp movements', function (TestApp $app) {
    sc_full_cycle($app, 'oper1', false);
    $s = sc_sheet($app, 'mov risorse');
    foreach ($app->sql("SELECT * FROM {$s['table']} ORDER BY id") as $row) {
        $out = array();
        foreach ($s['columns'] as $name => $col) {
            $out[] = "$name=" . $row[$col];
        }
        echo implode(' | ', $out), ' | by=', $row['created_by_surname'], "\n";
    }
});
