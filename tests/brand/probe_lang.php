<?php
/**
 * themes/clarity/lang.inc.php: the panel language as a browser language tag.
 * It runs before the login too, so it must cope with no session, and whatever
 * it prints lands inside an HTML attribute.
 */
require_once __DIR__ . '/harness.php';

function lang_tag($session, $conf) {
    $_SESSION = $session === null ? array() : array('s' => array('language' => $session));
    $GLOBALS['conf'] = $conf === null ? array() : array('language' => $conf);
    ob_start();
    include __DIR__ . '/../../themes/clarity/lang.inc.php';
    return ob_get_clean();
}

t_eq('a user\'s language', lang_tag('de', 'en'), 'de');
t_eq('before the login: the panel\'s', lang_tag(null, 'fr'), 'fr');
t_eq('nothing set', lang_tag(null, null), 'en');
foreach (array('br' => 'pt-BR', 'cn' => 'zh-CN', 'cz' => 'cs', 'dk' => 'da', 'jp' => 'ja', 'se' => 'sv') as $code => $tag) {
    t_eq("ISPConfig's $code", lang_tag($code, 'en'), $tag);
}
foreach (array("de'", 'de"', "de\n", 'deu', 'DE', '..') as $odd) {
    t_eq('not a language code: ' . json_encode($odd), lang_tag($odd, 'fr'), 'en');
}
foreach (array('main', 'main_login') as $shell) {
    $head = file_get_contents(__DIR__ . "/../../themes/clarity/templates/$shell.tpl.htm", false, null, 0, 200);
    t_ok("$shell.tpl.htm takes its language from it",
        preg_match("#<html lang='<tmpl_phpinclude file=\"(\.\./)?themes/clarity/lang\.inc\.php\">'>#", $head) === 1, $head);
}
t_done();
