<?php
/**
 * ispconfig-customizer — standalone white-label branding for ISPConfig.
 * https://github.com/wadejbeckett/ispconfig-theme-customizer
 * Copyright (c) 2026 Wade Beckett.
 * SPDX-License-Identifier: GPL-3.0-or-later
 * See LICENSE and NOTICE in the project root.
 *
 * Built for ISPConfig (ispconfig.org, BSD-3-Clause). Not affiliated with or
 * endorsed by the ISPConfig project.
 *
 * The single global row sys_ini (sysini_id = 1) is the store. The controller
 * (customizer_edit.php) reads/writes two INI sections inside sys_ini.config:
 *   [branding]  logo_url, logo_url_on_dark, logo_variant_nav,
 *               logo_variant_login, favicon_url, accent_hex, rail_hex,
 *               rail_hex_light, login_bg, show_ispconfig_credit,
 *               show_theme_credit, show_version, show_design_picker
 *   [misc]      company_name, custom_login_text, custom_login_link, and the
 *               three dashboard_atom_url_* keys via the news-feed toggle
 *               (all existing core keys)
 *
 * The three UPLOADED images are not form fields — logo_upload.php writes them
 * directly: the light-background logo into the sys_ini.custom_logo column, the
 * dark-background one into [branding] logo_on_dark, the favicon into [branding]
 * favicon. None may be listed in customizer_edit.php's $branding_keys: that list
 * is blanket-overwritten from the POST on every save, so an image named there
 * would be erased by the next click of Save.
 *
 * Why there are two logo variants, where each one goes, and why the favicon has
 * only one, is documented once in lib/preview.inc.php — the file all three
 * endpoints share.
 */

//* Both empty ON PURPOSE: tform_base builds form_hint from title + description
//* and the stock tabbed_form wrapper renders that INSIDE a <h1> above the tab
//* strip (the description at heading size was the "text size is weird" bug).
//* With an empty form_hint the wrapper header is suppressed and the page header
//* in templates/customizer_edit.htm is the single source of title + description.
$form["title"]        = "";
$form["description"]  = "";
$form["name"]         = "customizer";
$form["action"]       = "customizer_edit.php";
$form["db_table"]     = "sys_ini";
$form["db_table_idx"] = "sysini_id";
$form["db_history"]   = "no";
$form["tab_default"]  = "branding";
//* after a save the framework redirects here; msg=saved makes the page show a
//* confirmation banner (there is no list view for this singleton form)
$form["list_default"] = "customizer_edit.php?id=1&msg=saved";
$form["auth"]         = 'yes';

$form["auth_preset"]["userid"]     = 0;
$form["auth_preset"]["groupid"]    = 0;
$form["auth_preset"]["perm_user"]  = 'riud';
$form["auth_preset"]["perm_group"] = 'riud';
$form["auth_preset"]["perm_other"] = '';

$form["tabs"]['branding'] = array(
    'title'    => "customizer_title",
    'width'    => 100,
    'template' => "templates/customizer_edit.htm",
    'fields'   => array(

        'company_name' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'STRIPTAGS'),
                1 => array('event' => 'SAVE', 'type' => 'STRIPNL'),
            ),
            'default' => '',
            'value'   => ''
        ),

        'logo_url' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            //* TRIM only — deliberately NOT the STRIPTAGS+STRIPNL pair the free-text
            //* fields use. tform_base::encode() runs filters BEFORE validators, so a
            //* STRIPNL here would splice an embedded newline out of the middle of the
            //* value ("/img/a\nb" -> "/img/ab") and hand the validator something that
            //* passes, silently storing a path the admin never typed. The regex below
            //* rejects an embedded newline outright and that is the behaviour we want.
            //* Surrounding whitespace is different: a browser does not strip a trailing
            //* space from a text input, so a pasted "/img/logo.png " would fail the
            //* anchored regex with an opaque error on a field that looks correct — and
            //* a trailing "\n" is worse still, because PCRE "$" also matches just before
            //* a final newline, so it validates and only breaks later (db->quote() turns
            //* the LF into a literal backslash-n, then the stripslashes() in getconf /
            //* the theme's brand.php collapses that to a bare "n" -> "/img/logo.pngn",
            //* a 404 with no error ever shown). trim() at SAVE removes both cases before
            //* either can happen.
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'TRIM'),
            ),
            //* consumed inside a CSS url("...") by brand-aware themes: forbid
            //* every character that could break out of that context. Only a
            //* root-relative path or an https URL (no http: an https panel
            //* would hit mixed-content blocking anyway). The (?!\/) lookahead
            //* rejects protocol-relative "//host/..." — browsers treat that as
            //* a REMOTE url, defeating the local-path privacy contract.
            //* The /D modifier makes "$" mean true end-of-subject instead of
            //* "end, or before a final newline"; belt-and-braces with the TRIM
            //* above so the anchor stays absolute even if this field is ever
            //* validated on a path that does not run the filters. (tform_base
            //* appends "s" to every REGEX validator, giving "/…/Ds" — both are
            //* valid PCRE modifiers and order between them is irrelevant.)
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(https:\/\/[^\s"\'<>()\\\\]+|\/(?!\/)[^\s"\'<>()\\\\]+)?$/D', 'errmsg' => 'logo_url_error_regex'),
            ),
            'default' => '',
            'value'   => ''
        ),

        //* The dark-background variant of the field above: same mechanism (a
        //* logo by reference rather than by upload), same output context (a CSS
        //* url("…") in a theme's brand.php), and therefore DELIBERATELY the same
        //* filter and the same anchored validator, character for character. Only
        //* the errmsg differs, so the operator is told which of the two fields
        //* they got wrong. Every rationale above applies here unchanged — the
        //* TRIM-not-STRIPNL choice, and the /D on the pattern. If one of these
        //* two regexes is ever edited, the other and the four reader-side copies
        //* (clarity/classic brand.php, lib/preview.inc.php) must move with it.
        //*
        //* This second reference slot is not symmetry for its own sake. The
        //* uploaded dark logo is the one value in this module that has nowhere
        //* to live but the sys_ini.config blob, where it is re-read on page
        //* loads and journalled by the next form save; a reference costs a path
        //* string instead, so it is the escape hatch from that cost. Without it
        //* an operator who prefers references would have a reference slot for
        //* one variant and an upload slot for the other, and the precedence rule
        //* would stop being one sentence.
        'logo_url_on_dark' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'TRIM'),
            ),
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(https:\/\/[^\s"\'<>()\\\\]+|\/(?!\/)[^\s"\'<>()\\\\]+)?$/D', 'errmsg' => 'logo_url_on_dark_error_regex'),
            ),
            'default' => '',
            'value'   => ''
        ),

        //* WHICH of the two marks above a surface uses. Scoped by SURFACE, not by
        //* design, so a third design inherits the behaviour without a third field.
        //*
        //* These exist because the answer used to be hardcoded per design —
        //* clarity's brand.php preferred the dark-background mark on the strength
        //* of its navy rail, classic's preferred the light-background one — and
        //* rail_hex / login_bg let the operator falsify exactly that assumption. A
        //* white rail_hex on clarity painted the white mark onto a white rail. '' is
        //* the default and means automatic: the reader derives the answer from the
        //* colour actually in force. The two explicit values are the escape hatch
        //* for the cases the reader cannot see (an image whose own background is
        //* baked in, a design surface no stored hex describes).
        //*
        //* The three option labels are lng KEYS, not English text, and they localise
        //* by a mechanism that is not the usual lng() call: tform_base.inc.php:505
        //* substitutes the wordbook entry when the label string is itself a wordbook
        //* key ($this->wordbook = the interface-global lng merged with this module's
        //* lib/lang/<lang>_customizer.lng, built at tform_base.inc.php:127-156).
        //* Core's own precedent has the identical shape down to the empty-string key
        //* for the default option — admin/form/system_config.tform.php:256-261 with
        //* admin/lib/lang/en_system_config.lng:83-85. Two consequences: the resolved
        //* label is emitted UNESCAPED (htmlentities at :506 runs only in the else
        //* branch, i.e. only for a label that is NOT a wordbook key), so no
        //* translation of these three may contain markup; and no translation may set
        //* one to an EMPTY string — .github/scripts/lang_check.php asserts key parity
        //* only, never non-emptiness, and select2 3.5.2 (armed on every select in
        //* #pageContent by ispconfig.js:100 whenever [misc] use_combobox = 'y', a
        //* hook clarity carries too at themes/clarity/templates/main.tpl.htm:181)
        //* treats a first option with an empty value AND an empty label as its
        //* placeholder — the "Automatic" choice would vanish from the dropdown and
        //* be replaced by a clear-"x".
        //*
        //* '' is listed FIRST deliberately. tform_base.inc.php:504 marks an option
        //* SELECTED by comparing the array KEY against the stored value, so a value
        //* that matches no key (a hand-edited blob, a downgrade) selects nothing and
        //* the browser falls back to showing the first option — with Automatic first,
        //* garbage reads as the default and one Save heals it.
        //*
        //* No 'filters'. encode() runs TWICE per save in this module (once via
        //* tform_actions.inc.php:117 -> getSQL -> _getSQL, once from
        //* customizer_edit.php's own onUpdateSave), so any SAVE filter is applied
        //* twice; there is nothing to trim here anyway, a <select> can only post one
        //* of its own option values.
        //*
        //* The validator is load-bearing rather than cosmetic: without it any string
        //* reaches [branding] logo_variant_*, which themes/*/brand.php reads PRE-AUTH.
        //* The readers compare with === against the two literals and never
        //* interpolate the value into CSS text, so a bad value cannot reach a CSS
        //* context — but the anchored pattern is what keeps that a design rather than
        //* a coincidence. /D is written into the literal because tform_base.inc.php:1011
        //* appends only "s"; without /D, PCRE "$" also matches just before a trailing
        //* newline, so "on_dark\n" would validate and be stored. (Both modifiers are
        //* valid together and their order is irrelevant.)
        'logo_variant_nav' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'SELECT',
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(on_light|on_dark)?$/D', 'errmsg' => 'logo_variant_nav_error_regex'),
            ),
            'default' => '',
            'value'   => array(
                ''         => 'logo_variant_auto_txt',
                'on_light' => 'logo_variant_on_light_txt',
                'on_dark'  => 'logo_variant_on_dark_txt',
            )
        ),

        //* The login-screen twin of the field above. Same three values, same
        //* validator character for character, only the errmsg differs so the
        //* operator is told which of the two they got wrong. The pair is deliberately
        //* symmetrical: the surfaces differ in which stored colour describes them
        //* (rail_hex vs login_bg, and on classic neither does), and that is knowledge
        //* the READERS hold, not this form.
        'logo_variant_login' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'SELECT',
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(on_light|on_dark)?$/D', 'errmsg' => 'logo_variant_login_error_regex'),
            ),
            'default' => '',
            'value'   => array(
                ''         => 'logo_variant_auto_txt',
                'on_light' => 'logo_variant_on_light_txt',
                'on_dark'  => 'logo_variant_on_dark_txt',
            )
        ),

        //* The favicon by reference. Same mechanism as the two logo paths above
        //* and therefore, deliberately, the same filter and the same anchored
        //* validator character for character — one reference format for the whole
        //* extension, so an operator learns the rule once. Only the errmsg
        //* differs, so they are told which field they got wrong.
        //*
        //* The output context is different (this value becomes a Location: header
        //* in themes/<design>/favicon.php, not a CSS url()), and it is safe there
        //* for the same reason it is safe in CSS: the pattern admits no
        //* whitespace at all, so it cannot carry the CR or LF a header-splitting
        //* value would need. The /D is what makes that true — without it PCRE's
        //* "$" also matches before a final newline, and a trailing LF is exactly
        //* the byte that would turn one header into two. Six copies of this
        //* pattern now exist (two here, two brand.php readers, favicon.php,
        //* lib/preview.inc.php); they move together or not at all.
        'favicon_url' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'TRIM'),
            ),
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(https:\/\/[^\s"\'<>()\\\\]+|\/(?!\/)[^\s"\'<>()\\\\]+)?$/D', 'errmsg' => 'favicon_url_error_regex'),
            ),
            'default' => '',
            'value'   => ''
        ),

        //* The four colours share one filter and one anchored pattern, for the
        //* reasons logo_url spells out above and which apply here unchanged.
        //* TRIM because a browser does not strip a trailing space from a text
        //* input and a pasted "#0065AB " would otherwise fail an anchored
        //* pattern with an opaque error on a field that looks correct; /D
        //* because tform_base.inc.php:1011 appends only "s", and without /D
        //* PCRE's "$" also matches just before a final newline — so "#0065AB\n"
        //* would validate, db->quote() would store a literal backslash-n, and
        //* the readers' stripslashes() would collapse it to "#0065ABn": a hex
        //* that fails every reader's regex, with no error ever shown. encode()
        //* runs twice per save in this module; trim() is idempotent, which is
        //* why the same filter is safe here as on logo_url.
        'accent_hex' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'TRIM'),
            ),
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(#[0-9A-Fa-f]{6})?$/D', 'errmsg' => 'accent_hex_error_regex'),
            ),
            'default' => '',
            'value'   => ''
        ),

        'rail_hex' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'TRIM'),
            ),
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(#[0-9A-Fa-f]{6})?$/D', 'errmsg' => 'rail_hex_error_regex'),
            ),
            'default' => '',
            'value'   => ''
        ),

        //* The light-mode twin of rail_hex, and the ONE key this redesign adds.
        //*
        //* A design with a light colour mode paints its rail from this value
        //* there and falls back to rail_hex when it is empty — clarity does
        //* exactly that. A design with no light scope (classic; phosphor when it
        //* lands) READS the key and documents the no-op, which is what keeps
        //* CI's contract list a list of keys every design has answered for
        //* rather than a list some designs quietly ignore.
        //*
        //* Same filter and the same anchored pattern as the other three colours,
        //* character for character; only the errmsg differs, so the operator is
        //* told which field they got wrong.
        'rail_hex_light' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'TRIM'),
            ),
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(#[0-9A-Fa-f]{6})?$/D', 'errmsg' => 'rail_hex_light_error_regex'),
            ),
            'default' => '',
            'value'   => ''
        ),

        'login_bg' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'TRIM'),
            ),
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(#[0-9A-Fa-f]{6})?$/D', 'errmsg' => 'login_bg_error_regex'),
            ),
            'default' => '',
            'value'   => ''
        ),

        'custom_login_text' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'STRIPTAGS'),
                1 => array('event' => 'SAVE', 'type' => 'STRIPNL'),
            ),
            'default' => '',
            'value'   => ''
        ),

        'custom_login_link' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'TEXT',
            'filters'  => array(
                0 => array('event' => 'SAVE', 'type' => 'STRIPTAGS'),
                1 => array('event' => 'SAVE', 'type' => 'STRIPNL'),
            ),
            //* core login/index.php renders this unescaped inside <a href="...">, so the
            //* value must not contain a quote/space/angle-bracket that could break out of
            //* the attribute. Anchored, and no attribute-breaking chars allowed.
            'validators' => array(
                0 => array('type' => 'REGEX', 'regex' => '/^(https?:\/\/[^\s"\'<>]+)?$/D', 'errmsg' => 'login_link_error_regex'),
            ),
            'default' => '',
            'value'   => ''
        ),

        'show_ispconfig_credit' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'CHECKBOX',
            'default'  => '1',
            'value'    => array(0 => '0', 1 => '1')
        ),

        //* not stored under this name: maps onto the three stock [misc]
        //* dashboard_atom_url_* keys in onUpdateSave (off = blank all three,
        //* on = restore the default feed only where a key is empty)
        'show_news_feed' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'CHECKBOX',
            'default'  => '1',
            'value'    => array(0 => '0', 1 => '1')
        ),

        //* Not a [branding] key. This one is written straight into core's
        //* sys_config['interface']['hide_donation_dashlet'] row, which is what
        //* ISPConfig itself consults before it builds the dashlet — so switching
        //* it off means the dashlet is never rendered rather than hidden after
        //* the fact. customizer_edit.php derives the shown state on display and
        //* writes the row on save; see lib/dashlets.inc.php.
        'show_donation_dashlet' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'CHECKBOX',
            'default'  => '1',
            'value'    => array(0 => '0', 1 => '1')
        ),

        'show_theme_credit' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'CHECKBOX',
            'default'  => '1',
            'value'    => array(0 => '0', 1 => '1')
        ),

        'show_version' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'CHECKBOX',
            'default'  => '1',
            'value'    => array(0 => '0', 1 => '1')
        ),

        'show_design_picker' => array(
            'datatype' => 'VARCHAR',
            'formtype' => 'CHECKBOX',
            'default'  => '1',
            'value'    => array(0 => '0', 1 => '1')
        ),

    )
);
