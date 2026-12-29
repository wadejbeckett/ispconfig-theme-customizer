<?php
/**
 * Clarity Theme for ISPConfig — the panel language as a browser language tag.
 * Copyright (c) 2026 Wade Beckett.
 * SPDX-License-Identifier: GPL-3.0-or-later
 * See LICENSE and NOTICE in the project root.
 *
 * Included by both shell templates for <html lang>. ISPConfig 3.3 hands a
 * template no language (3.4 does, as html_lang), and six of its own codes are
 * not language tags.
 */
$nz_lang = !empty($_SESSION['s']['language']) ? $_SESSION['s']['language']
         : (isset($GLOBALS['conf']['language']) ? $GLOBALS['conf']['language'] : 'en');
$nz_tags = array('br' => 'pt-BR', 'cn' => 'zh-CN', 'cz' => 'cs', 'dk' => 'da', 'jp' => 'ja', 'se' => 'sv');
echo isset($nz_tags[$nz_lang]) ? $nz_tags[$nz_lang] : (preg_match('/^[a-z]{2}$/D', $nz_lang) ? $nz_lang : 'en');
