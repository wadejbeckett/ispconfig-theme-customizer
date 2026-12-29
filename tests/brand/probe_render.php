<?php
/**
 * End-to-end: the stylesheet each design really emits, for a given [branding].
 *
 * The other probes load only the helper tail, so nothing there executes the
 * endpoint BODY — the part that decides which helper to call with what, and the
 * part an edit is most likely to break in a way php -l cannot see (a renamed
 * local, an argument dropped from a call, a branch that no longer runs).
 *
 * The body cannot simply be included: the first ~195 lines locate ISPConfig's
 * config.inc.php and read sys_ini over mysqli. So this slices the file into its
 * two pure halves — the helpers, and everything from "resolve + validate the
 * contract values" up to `echo $css;` — and runs the second with $branding,
 * $custom_logo and $company_name supplied directly. That is exactly the state
 * the DB block leaves behind on a real request, so what is rendered here is what
 * the panel serves.
 *
 * Run through tests/brand/run.php, which gives each design a process of its own.
 */

require_once __DIR__ . '/harness.php';

$design = isset($argv[1]) ? $argv[1] : 'clarity';
$path   = __DIR__ . '/../../themes/' . $design . '/brand.php';

/**
 * Render one design's sheet for a given contract.
 *
 * $scene is classic's ?scene= surface selector; clarity ignores it and emits
 * both surfaces in one sheet.
 */
function render($path, $branding, $custom_logo = '', $company_name = '', $scene = '') {
    $src = file_get_contents($path);

    $from = strpos($src, '/* ---- resolve + validate the contract values ---- */');
    $to   = strpos($src, 'echo $css;');
    if ($from === false || $to === false || $to <= $from) {
        fwrite(STDERR, "cannot slice the endpoint body out of $path\n");
        exit(2);
    }
    $body = substr($src, $from, $to - $from);

    // Run the body in a function scope with only the variables the DB block
    // would have left set, so a body that reaches for anything else fails here
    // rather than on a panel.
    $run = function () use ($body, $branding, $custom_logo, $company_name, $scene) {
        // phpcs:ignore -- see load_helpers() in harness.php: this is a slice of a
        // file committed to this repository, named by a constant path.
        eval($body);
        return isset($css) ? $css : '';
    };
    return $run();
}

load_helpers($path);

/**
 * Record PHP diagnostics rather than hoping they appear in the returned string.
 *
 * The first version of this probe asserted "no warning in the sheet" by
 * searching the returned CSS — which catches nothing: at display_errors=Off (the
 * CLI default here, and php.ini-production's) a warning goes to stderr and never
 * reaches $css at all. Injecting an undefined variable into the endpoint body
 * produced 87 PHP warnings and the probe stayed green.
 *
 * That matters more here than in most code. These endpoints emit text/css, so a
 * diagnostic printed into the response corrupts every rule after it — which is
 * the reason half the guards in both brand.php files exist.
 */
$GLOBALS['t_diag'] = array();
set_error_handler(function ($no, $str, $file, $line) {
    $GLOBALS['t_diag'][] = "$str ($file:$line)";
    return true;
});

//* Nothing set at all: the sheet must be a no-op so an unbranded panel keeps its
//* shipped tokens and its shipped logo.
$empty = render($path, array());
t_ok("$design: an empty contract emits no rules", strpos($empty, '{') === false, $empty);

//* Every emitted sheet has to be CSS a browser will not choke on. Counting
//* braces is crude and that is the point — it catches an unterminated block,
//* which is how a stray PHP warning in a text/css response corrupts every rule
//* after it.
function css_balanced($css) {
    return substr_count($css, '{') === substr_count($css, '}');
}

$cases = array(
    'accent only'          => array('accent_hex' => '#0065AB'),
    'rail only, dark'      => array('rail_hex' => '#01243D'),
    'rail only, white'     => array('rail_hex' => '#FFFFFF'),
    'rail only, mid grey'  => array('rail_hex' => '#767676'),
    'rail + accent'        => array('rail_hex' => '#FFD700', 'accent_hex' => '#7F0000'),
    'login bg'             => array('login_bg' => '#101010'),
    'forced nav variant'   => array('rail_hex' => '#FFFFFF', 'logo_variant_nav' => 'on_dark'),
    'forced login variant' => array('logo_variant_login' => 'on_light'),
    'hide version'         => array('show_version' => '0'),
    'hide design picker'   => array('show_design_picker' => '0'),
    'no credits'           => array('show_ispconfig_credit' => '0', 'show_theme_credit' => '0'),
    'light rail only'      => array('rail_hex_light' => '#E7EBF0'),
    'both rails'           => array('rail_hex' => '#01243D', 'rail_hex_light' => '#E7EBF0'),
    'both rails, same'     => array('rail_hex' => '#01243D', 'rail_hex_light' => '#01243D'),
    'light rail + accent'  => array('rail_hex_light' => '#FFFFFF', 'accent_hex' => '#0065AB'),
);

$png  = 'data:image/png;base64,iVBORw0KGgo=';
$png2 = 'data:image/png;base64,iVBORw0KGgoAAA=';

foreach ($cases as $name => $branding) {
    foreach (array(
        'no logo'        => array('', array()),
        'one logo'       => array($png, array()),
        'both logos'     => array($png, array('logo_on_dark' => $png2)),
        'dark logo only' => array('', array('logo_on_dark' => $png2)),
    ) as $logoname => $logo) {
        $b = array_merge($branding, $logo[1]);
        foreach (array('', 'login') as $scene) {
            $GLOBALS['t_diag'] = array();
            $css = render($path, $b, $logo[0], 'Acme Hosting', $scene);
            $label = "$design: $name / $logoname" . ($scene !== '' ? " / $scene" : '');
            t_ok("$label renders balanced CSS", css_balanced($css));
            t_ok("$label raises no PHP diagnostic",
                $GLOBALS['t_diag'] === array(), implode(' | ', $GLOBALS['t_diag']));
            //* Only <br is searched in the OUTPUT: it is what an html_errors=On
            //* diagnostic looks like once it lands in the body. The words
            //* "warning" and "notice" are deliberately NOT searched — the panel's
            //* own name is interpolated into this sheet as a CSS wordmark, and
            //* "Notice Board Hosting" is a legitimate company_name.
            t_ok("$label emits no markup into the sheet", stripos($css, '<br') === false);
        }
    }
}

/* ---- a name without a logo -----------------------------------------------
 * The name has to hang on the slot, not on its <img>: a browser ignores text
 * content on an image that loads, which left the shipped mark in its place.
 */
$name = 'Söhne & "Co" \\ Host';
$text = 'content: "Söhne & \\"Co\\" \\\\ Host"';
$css  = render($path, array(), '', $name, 'login');
t_ok("$design: a name without a logo is text on the slot",
    preg_match('/::after\s*\{\s*' . preg_quote($text, '/') . '/', $css) === 1, $css);
t_ok("$design: ... and never on an image", preg_match('/\bimg[^,{]*\{[^}]*content: "/', $css) === 0, $css);
foreach ($design === 'clarity' ? array('#logo', '.nz-topbar-brand', '.nzl-brand') : array('.panel-heading') as $slot) {
    t_ok("$design: ... and the image in $slot is hidden",
        preg_match('/' . preg_quote($slot, '/') . ' img\b[^{]*\{ display: none; \}/', $css) === 1, $css);
}
t_ok("$design: a stored logo leaves the name out",
    strpos(render($path, array(), $png, $name, 'login'), 'Host"') === false);
t_ok("$design: ... also one ISPConfig stored without an image type",
    strpos(render($path, array(), 'data:image/;base64,iVBORw0KGgo=', $name, 'login'), 'Host"') === false);

/* ---- the rail ink actually reaches the sheet -----------------------------
 * Gated on the CAPABILITY, not the design name: a design either has a rail to
 * recolour or it does not, and keying off the name means a copy of the file
 * under another name silently runs none of the assertions below — which is
 * exactly how a mutation test comes back falsely clean.
 */
if (function_exists('brand_rail_vars')) {
    //* Both call sites: rail alone, and rail alongside an accent ramp. The
    //* accent branch is the one that nearly went unfixed — it builds its own
    //* :root block and used to call brand_rail_vars() without the accent.
    foreach (array(
        'rail alone' => array('rail_hex' => '#FFFFFF'),
        'rail + accent' => array('rail_hex' => '#FFFFFF', 'accent_hex' => '#0065AB'),
    ) as $name => $b) {
        $css = render($path, $b);
        foreach (array('--nz-rail-text', '--nz-rail-heading', '--nz-rail-accent') as $tok) {
            t_ok("clarity: $name emits $tok", strpos($css, $tok . ':') !== false);
        }
    }

    //* A white rail must not leave white ink anywhere in the rail family — the
    //* whole bug in one assertion.
    $css = render($path, array('rail_hex' => '#FFFFFF'));
    if (preg_match('/--nz-rail-text:\s*([^;]+);/', $css, $m)) {
        $c = h_contrast(h_flatten(trim($m[1]), '#FFFFFF'), '#FFFFFF');
        t_ok(sprintf('clarity: a white rail gets ink that reads (%.2f:1)', $c), $c >= 4.5, trim($m[1]));
    } else {
        t_ok('clarity: a white rail emits --nz-rail-text', false);
    }

    //* rail_hex_light is clarity's light-mode rail. Unset, the light scope
    //* inherits whatever :root said, which is the documented fallback and is why
    //* nothing is emitted for it.
    $none = render($path, array('rail_hex' => '#01243D'));
    t_ok('clarity: an unset light rail emits no light-scope rail block',
        strpos($none, "[data-nz-theme='light'] {\n  --nz-rail:") === false, $none);

    $both = render($path, array('rail_hex' => '#01243D', 'rail_hex_light' => '#E7EBF0'));
    t_ok('clarity: a light rail is emitted into the light scope',
        strpos($both, "[data-nz-theme='light'] {\n  --nz-rail: #E7EBF0;") !== false, $both);
    t_ok('clarity: the dark scope keeps the dark rail',
        strpos($both, "  --nz-rail: #01243D;\n") !== false, $both);
    if (preg_match_all('/--nz-rail-text:\s*([^;]+);/', $both, $m)) {
        //* Two rails of opposite brightness must produce two DIFFERENT inks, or
        //* the light scope is repainting the background and leaving the text
        //* behind — the exact bug the rail ink family exists to fix.
        t_ok('clarity: the two rails get different inks', count(array_unique($m[1])) === 2,
            implode(' | ', $m[1]));
        //* And the light one must read on the light rail.
        $light_ink = h_flatten(trim($m[1][count($m[1]) - 1]), '#E7EBF0');
        $c = h_contrast($light_ink, '#E7EBF0');
        t_ok(sprintf('clarity: the light-mode rail ink reads at %.2f:1', $c), $c >= 4.5, $light_ink);
    }

    //* The nav MARK follows, or the operator gets the white wordmark on the
    //* light rail in light mode — a logo that disappears in one colour mode
    //* with nothing on the page to explain it.
    $marks = render($path, array('rail_hex' => '#01243D', 'rail_hex_light' => '#FFFFFF',
        'logo_on_dark' => $png2), $png);
    t_ok('clarity: opposite rails give the nav mark a light-mode rule',
        strpos($marks, "[data-nz-theme='light'] #logo img") !== false, $marks);
    $same = render($path, array('rail_hex' => '#01243D', 'rail_hex_light' => '#0B1B2A',
        'logo_on_dark' => $png2), $png);
    t_ok('clarity: two dark rails need no light-mode mark rule',
        strpos($same, "[data-nz-theme='light'] #logo img") === false, $same);

    //* The name on the login page: a stored login background is there in both
    //* colour modes, so one ink must do for both.
    foreach (array('#0A1420' => '#fff', '#999999' => '#17252B', '#F1F6F8' => '#17252B') as $bg => $ink) {
        $css = render($path, array('login_bg' => $bg), '', 'Acme');
        t_ok("clarity: the login name reads on $bg in both modes",
            preg_match('/\.nzl-brand::after \{[^}]*color: ' . $ink . ';/', $css) === 1
                && strpos($css, "[data-nz-theme='light'] .nzl-brand::after") === false, $css);
    }
    t_ok('clarity: without a login background the name follows the mode',
        strpos(render($path, array(), '', 'Acme'), "[data-nz-theme='light'] .nzl-brand::after { color: #17252B; }") !== false);

    //* The shipped navy still emits exactly the tokens.css values.
    $navy = render($path, array('rail_hex' => '#01243D'));
    t_ok('clarity: navy still emits the shipped text ink',
        strpos($navy, '--nz-rail-text: rgba(255, 255, 255, 0.88);') !== false);

    //* The light-mode login filter — the extracted decision, seen through the
    //* sheet rather than through the helper.
    $both = render($path, array('logo_on_dark' => $png2), $png);
    t_ok('clarity: two stored variants let the light login mark keep its colours',
        strpos($both, 'filter: none;') !== false);
    $one = render($path, array(), $png);
    t_ok('clarity: one stored variant keeps the rescue halo',
        strpos($one, 'drop-shadow') !== false && strpos($one, 'filter: none;') === false);
}

/* ---- a one-surface-per-request design honours the operator --------------- */
if (!function_exists('brand_rail_vars')) {
    //* The bug this whole exercise started from: a forced on_dark, chosen to
    //* rescue a recoloured clarity rail, paints the light-artwork slot's
    //* alternative onto stock's light header. classic must still DO what it is
    //* told — the escape hatch is absolute by design — so what is asserted here
    //* is that the instruction is obeyed, which is what makes showing the
    //* operator its consequence (customizer_logo_surfaces_all) the real fix.
    $css = render($path, array('logo_variant_nav' => 'on_dark', 'logo_on_dark' => $png2), $png, '', '');
    t_ok('classic: a forced nav variant reaches the header rule',
        strpos($css, $png2) !== false, substr($css, 0, 200));

    $css = render($path, array('logo_variant_login' => 'on_dark', 'logo_on_dark' => $png2), $png, '', 'login');
    t_ok('classic: a forced login variant reaches the login rule',
        strpos($css, $png2) !== false, substr($css, 0, 200));

    //* Automatic on classic stays on the light-background mark, which is the one
    //* core itself is already painting, so nothing is emitted for it.
    $css = render($path, array(), $png, '', '');
    t_ok('classic: automatic leaves core\'s own logo alone', strpos($css, 'background-image') === false);
}

/* ---- the design-picker rule is one string, not two -----------------------
 * Both designs hide the SAME core control on the SAME core page, so the rule
 * they emit has to be byte-identical: a selector that drifts on one design is a
 * panel where the operator's switch works in clarity and silently does nothing
 * in classic. This probe runs once per design in a process of its own (see
 * run.php), so parity is asserted the only way it can be from inside one
 * process — both designs are measured against the one literal below, which is
 * therefore the single place the selector is written down in the tests.
 *
 * The scoping matters as much as the hiding. `#app_theme` alone also matches
 * tools/tpl_default.php's own Design control ("Default Theme settings", whose
 * form/tpl_default.tform.php declares an app_theme SELECT), and hiding the
 * operator's default-setting control was never what the switch promised. The
 * anchor is user_settings.htm's own Save button.
 */
$design_rule = "#pageContent:has([data-form-action='tools/user_settings.php'])"
             . " .form-group:has(#app_theme) { display: none; }";

$css = render($path, array('show_design_picker' => '0'));
t_ok("$design: hiding the design picker emits the agreed selector",
    strpos($css, $design_rule) !== false, $css);
t_ok("$design: the rule is scoped to the User Settings page",
    strpos($css, '.form-group:has(#app_theme)') === false
        || strpos($css, "[data-form-action='tools/user_settings.php']") !== false, $css);

//* Left alone, nothing is emitted — an operator who never touched the switch
//* must not lose the picker.
$css = render($path, array());
t_ok("$design: an unset design-picker switch hides nothing",
    strpos($css, '#app_theme') === false, $css);

t_done();
