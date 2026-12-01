#!/usr/bin/env bash
# The MCP setup page must name the real reason Application Passwords are off.
#
# Reported 30 November 2026 by a store owner on HTTPS behind Wordfence: the page said "Production
# sites need HTTPS" while Wordfence's default ("Disable WordPress application passwords", on from
# install) was what switched them off, so he could not get past MCP setup.
#
# Drives the real SSP_MCP_Setup::render_page() on a real site with the real Wordfence plugin active.
# The settings copy under test is elected the way every plugin's copy is (newest registered
# candidate), registered through WordPress's pre-initialised muplugins_loaded hook, so nothing is
# written to the site. Usage:
#   bash .tests/test-mcp-setup-app-password-blocker.sh [settings copy] [site path]
# Default copy: this checkout. Default site: the ssap-addon-cache-optimisation "mcp" parallel-dev site,
# which must be local (so HTTPS is not the reason) and have Wordfence installed (inactive is fine).
set -uo pipefail
COPY="$(cd "${1:-$(dirname "$0")/..}" && pwd)"
SITE="${2:-/var/www/sites/ssap-addon-cache-optimisation/mcp}"
case "$SITE" in /var/www/sites/*) ;; *) echo "REFUSING site $SITE (outside /var/www/sites)" >&2; exit 2 ;; esac
# The loader only accepts copies beneath a plugin folder, so the copy under test is placed in an
# inert folder (no plugin header, never activated) that only this test's process registers. It is
# replaced on the way in and left behind afterwards for inspection.
HOST="$SITE/wp-content/plugins/zz-ssp-settings-under-test"
rm -rf "$HOST"; mkdir -p "$HOST"; cp -r "$COPY" "$HOST/super-speedy-settings"
REQ="$(mktemp)"; trap 'rm -f "$REQ"' EXIT
cat > "$REQ" <<PHP
<?php
\$GLOBALS['wp_filter']['muplugins_loaded'][10]['ssp_settings_under_test'] = array('function' => function () { require '$HOST/super-speedy-settings/super-speedy-settings.php'; }, 'accepted_args' => 0);
// Wordfence is active for this process only, so the shared site's other MCP tests keep Application Passwords.
\$GLOBALS['wp_filter']['option_active_plugins'][10]['ssp_wordfence_for_this_test'] = array('function' => function (\$plugins) { \$plugins = (array) \$plugins; \$plugins[] = 'wordfence/wordfence.php'; return array_values(array_unique(\$plugins)); }, 'accepted_args' => 1);
PHP
cd "$SITE" || exit 2
echo "Site: $(wp option get home) | settings copy: $COPY"
fails=0
render() {  # $1 = wordfence on|off for this process only
    wp --require="$REQ" eval '
        if ("off" === getenv("WF")) { remove_all_filters("wp_is_application_passwords_available"); }
        $admins = get_users(array("role" => "administrator", "number" => 1));
        wp_set_current_user($admins[0]->ID);
        ob_start(); SSP_MCP_Setup::render_page(); $html = ob_get_clean();
        preg_match_all("/notice-error inline\">([^<]*)/", $html, $m);
        echo "loaded=", (new ReflectionClass("SSP_MCP_Setup"))->getFileName(), " version=", SuperSpeedySettingsCore::SETTINGS_VERSION, " env=", wp_get_environment_type(), " wordfence=", class_exists("wfConfig") ? "active" : "absent", " available=", wp_is_application_passwords_available() ? "yes" : "no", "\n";
        foreach ($m[1] as $notice) { echo "NOTICE: ", html_entity_decode($notice), "\n"; }
    ' 2>/dev/null
}
expect() { if [[ "$1" == 0 ]]; then echo "PASS: $2"; else echo "FAIL: $2"; fails=$((fails + 1)); fi; }

# Wordfence must be installed and have been activated once (its tables); the test loads it itself.
[[ -n "$(wp plugin get wordfence --field=version 2>/dev/null)" ]] || { echo "UNRESOLVED: install Wordfence on $SITE (wp plugin install wordfence --activate, then deactivate)" >&2; exit 2; }
out="$(WF=on render)"; echo "$out"
grep -q "loaded=$HOST/" <<<"$out" || { echo "UNRESOLVED: the copy under test was not the one loaded" >&2; exit 2; }
grep -q "available=no" <<<"$out"; expect $? "Wordfence's default switches Application Passwords off on this local site"
grep -q "NOTICE: Wordfence has switched Application Passwords off" <<<"$out"; expect $? "the page names Wordfence and its setting"
! grep -q "NOTICE:.*need HTTPS" <<<"$out"; expect $? "the page does not blame HTTPS on a site that meets it"
out="$(WF=off render)"; echo "$out"
grep -q "available=yes" <<<"$out" && ! grep -q "NOTICE:" <<<"$out"; expect $? "control: with Wordfence's filter removed there is no notice"
[[ $fails == 0 ]] && echo "All MCP setup blocker checks passed" || { echo "$fails check(s) failed" >&2; exit 1; }
