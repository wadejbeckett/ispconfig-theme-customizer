#!/usr/bin/env bash
#
# install.sh and uninstall.sh against a throwaway panel tree: which files they
# put in place, which they leave alone on ISPConfig 3.4, and where they look for
# $conf['theme']. No database and no installed panel needed.
#
set -euo pipefail
export LC_ALL=C

REPO="$(cd "$(dirname "$0")/../.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
FAILED=0
check() { if eval "$2"; then echo "ok   $1"; else echo "FAIL $1"; FAILED=1; fi; }

# $1 = ISPConfig version. Leaves a fresh tree in $P with just enough of a panel.
panel() {
  P="$TMP/panel"; T="$P/interface/web/themes"
  rm -rf "$P"
  mkdir -p "$P"/{interface,server}/lib "$T/default/templates"
  printf '%s\n' '<?php' "define('ISPC_APP_VERSION', '$1');" "\$conf['theme'] = 'default';" \
    | tee "$P/interface/lib/config.inc.php" > "$P/server/lib/config.inc.php"
  local shell up
  for shell in main main_login; do
    up=''; [ "$shell" = main ] || up='../'
    printf '%s\n' '<html><head>' "<link rel='icon' href='/themes/default/assets/favicon/a.png'>" \
      "<link rel='stylesheet' href='${up}themes/<tmpl_var name='current_theme'>/assets/stylesheets/a.css' />" \
      '</head><body>' "powered by <a href='<tmpl_var name='app_link'>'>ISPConfig</a>" '</body></html>' \
      > "$T/default/templates/$shell.tpl.htm"
  done
}
install_it()   { bash "$REPO/install.sh" --copy --no-assign "$@" "$P" > "$TMP/out" 2>&1; }
uninstall_it() { bash "$REPO/uninstall.sh" --keep-assignment "$@" "$P" > "$TMP/out" 2>&1; }
says() { grep -qF -- "$1" "$TMP/out"; }

panel 3.3.3p2
install_it --design=all
check '3.3: both designs are installed and stamped' \
  '[ "$(cat "$T/clarity/ispconfig_version" "$T/classic/ISPC_VERSION")" = 3.3.3p23.3.3p2 ]'
check '3.3: the login screen step names the local file and gives the two lines' \
  'says "$P/interface/lib/config.inc.local.php" && says "       <?php" && says "       \$conf['\''theme'\''] = '\''clarity'\'';"'

printf '%b\n' '<?php' "\$conf['theme']\t=\t'clarity';" > "$P/interface/lib/config.inc.local.php"   # tabs: typed by hand
install_it
check '3.3: a design set in the local file is recognised' "says \"already on 'clarity'\""

uninstall_it
check '3.3: uninstall removes both designs and the module' \
  '[ "$(ls "$T")" = default ] && [ ! -e "$P/interface/web/customizer" ]'
check '3.3: ...and names the local file that still points at one' \
  'says "$P/interface/lib/config.inc.local.php:\$conf['\''theme'\'']"'
check '3.3: ...but not the files that do not' '! says "$P/server/lib/config.inc.php"'

# What an update to 3.4 leaves of a --copy install: ISPConfig's own classic
# unpacked over ours, and clarity and the module untouched.
panel 3.3.3p2
install_it --design=all
sed -i "s/3\.3\.3p2/3.4.1/" "$P"/*/lib/config.inc.php
for t in main main_login topnav; do echo core > "$T/classic/templates/$t.tpl.htm"; done
before="$(find "$P" -type f -exec sha256sum {} + | sort)"
check '3.4: install stops' '! install_it --design=all'
check '3.4: ...having changed nothing' '[ "$(find "$P" -type f -exec sha256sum {} + | sort)" = "$before" ]'
uninstall_it
check "3.4: uninstall removes ours and leaves ISPConfig's own classic as shipped" \
  '[ "$(cd "$T" && find classic -type f | sort | tr "\n" " ")" = "classic/templates/main.tpl.htm classic/templates/main_login.tpl.htm classic/templates/topnav.tpl.htm " ] \
   && [ ! -e "$T/clarity" ] && [ ! -e "$P/interface/web/customizer" ]'

[ "$FAILED" -eq 0 ] || { cat "$TMP/out"; exit 1; }
echo "install suite passed"
