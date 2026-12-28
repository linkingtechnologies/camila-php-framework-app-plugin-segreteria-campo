<?php
// The parameters of the plugin (conf/params.xml), edited by the generic page of the
// worktable plugin, which shows what GET /params gives.

// first box of the page: attached to the tab bar (see .spa-title-box in dashboard.css)
$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, '<div class="box spa-title-box">'));
$camilaUI->insertTitle('Dati intervento', 'calendar');
$camilaUI->closeBox();

$camilaUI->mountMiniApp('worktable', '/app-params.js', '/app.css',
	['i18n' => 'params.', 'config' => ['paramsPlugin' => basename(__DIR__)]]);
