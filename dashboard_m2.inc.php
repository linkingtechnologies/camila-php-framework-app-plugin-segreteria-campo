<?php
// Configuration (administrators only): the settings of the event, then the pages of the
// worktable plugin. Those come from its own sections (wt_sections(), in its nav.inc.php), so
// that name, icon and address are the ones it gives and a page added there shows up here.

// section of worktable => icon of its title; its help is left out, this plugin has its own
$wtSections = array('data' => 'database-2', 'integrations' => 'plug', 'system' => 'hdd');

$openRow = function () {
    $GLOBALS['_CAMILA']['page']->add_raw(new HAW_raw(HAW_HTML, '<div class="row columns is-multiline">'));
};
$closeRow = function () {
    $GLOBALS['_CAMILA']['page']->add_raw(new HAW_raw(HAW_HTML, '</div><br/>'));
};
$button = function (string $url, string $label, string $icon) use ($camilaUI) {
    $GLOBALS['_CAMILA']['page']->add_raw(new HAW_raw(HAW_HTML, '<div class="col-xs-12 col-md-4 column is-12-mobile is-4-desktop">'));
    $camilaUI->insertButton($url, $label, $icon);
    $GLOBALS['_CAMILA']['page']->add_raw(new HAW_raw(HAW_HTML, '</div>'));
};

// primo box della pagina: attaccato alla tab bar (vedi .spa-title-box in dashboard.css)
$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, '<div class="box spa-title-box">'));
$camilaUI->insertTitle('Evento', 'cog');

$openRow();
$button('?dashboard=05', 'Informazioni intervento', 'calendar');
$button('?dashboard=06', 'Carica loghi', 'upload');
$closeRow();

$wtNav = __DIR__ . '/../worktable/nav.inc.php';
if (is_file($wtNav)) {
    require_once $wtNav;
    $sections = wt_sections();
    foreach ($wtSections as $section => $icon) {
        if (empty($sections[$section])) {
            continue;
        }
        $camilaUI->insertTitle(camila_get_translation('menu.worktable.' . $section), $icon);
        $openRow();
        foreach ($sections[$section] as $page) {
            $button($page['url'], $page['label'], $page['icon']);
        }
        $closeRow();
    }
}

$camilaUI->closeBox();
?>
