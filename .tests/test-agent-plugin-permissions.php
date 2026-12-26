<?php
/**
 * The agent connection may install and activate this range and nothing else, also when "Allow installation" is ticked.
 * Real HTTP with a real Application Password. Run on a local parallel-dev site whose plugin carries this copy:
 *   wp --path=<site> eval-file .tests/test-agent-plugin-permissions.php
 * Clears its own fixtures on the way in and leaves them in place.
 */
if (false === strpos(ABSPATH, '/www/sites/')) { echo "REFUSING site " . ABSPATH . "\n"; exit(2); }
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = dirname((new ReflectionClass('SSP_MCP'))->getFileName());
require_once $dir . '/class-ssp-mcp-setup.php';
echo "Site: ", home_url(), " | settings copy: $dir\n";
$fails = 0;
$check = function ($ok, $label, $detail = '') use (&$fails) { if (!$ok) { $fails++; } echo ($ok ? 'PASS: ' : 'FAIL: ') . $label . ($ok || '' === $detail ? '' : " - $detail") . "\n"; };

$other = 'ssp-fixture-other/ssp-fixture-other.php';
wp_mkdir_p(WP_PLUGIN_DIR . '/ssp-fixture-other');
file_put_contents(WP_PLUGIN_DIR . '/' . $other, "<?php\n/* Plugin Name: SSP Fixture Other */\n");
// The free plugin of the range, which needs no licence. A header is enough to be activated.
$range = array('super-speedy-performance-analysis', 'super-speedy-performance-analysis/super-speedy-performance-analysis.php');
$path = WP_PLUGIN_DIR . '/' . $range[1];
if (file_exists($path) && false === strpos(file_get_contents($path), 'SSP Fixture Range')) { echo "REFUSING: this site has the real Performance Analysis\n"; exit(2); }
wp_mkdir_p(dirname($path));
file_put_contents($path, "<?php\n/* Plugin Name: SSP Fixture Range */\n");
wp_clean_plugins_cache(false);
wp_set_current_user(1);
SSP_MCP_Setup::register_agent_role();
$agent = get_user_by('login', 'ssp-fixture-agent');
if (!$agent) { $agent = get_user_by('id', wp_insert_user(array('user_login' => 'ssp-fixture-agent', 'user_email' => 'ssp-fixture-agent@example.com', 'user_pass' => wp_generate_password(), 'role' => SSP_MCP_Setup::AGENT_ROLE))); }
update_option(SSP_MCP_Setup::AGENT_USER_OPTION, $agent->ID, false);
WP_Application_Passwords::delete_all_application_passwords($agent->ID);
$password = WP_Application_Passwords::create_new_application_password($agent->ID, array('name' => 'fixture'))[0];
$sync = new ReflectionMethod('SSP_MCP_Setup', 'sync_agent_capabilities');
if (PHP_VERSION_ID < 80100) { $sync->setAccessible(true); }

$send = function ($method, $path, $body) use ($password) {
    $r = wp_remote_request(rest_url($path), array('method' => $method, 'timeout' => 60, 'body' => $body, 'headers' => array('Authorization' => 'Basic ' . base64_encode('ssp-fixture-agent:' . $password))));
    $data = is_wp_error($r) ? array('code' => $r->get_error_message()) : json_decode(wp_remote_retrieve_body($r), true);
    return array(is_wp_error($r) ? 0 : wp_remote_retrieve_response_code($r), isset($data['code']) ? $data['code'] : '');
};
$active = function ($file) { wp_cache_delete('active_plugins', 'options'); wp_cache_delete('alloptions', 'options'); return is_plugin_active($file); };
$core_is_closed = function ($when) use ($send, $check, $active, $other) {
    activate_plugin($other, '', false, true);
    $r = $send('PUT', 'wp/v2/plugins/ssp-fixture-other/ssp-fixture-other', array('status' => 'inactive'));
    $check(403 === $r[0] && $active($other), "$when, the connection cannot switch off another plugin", $r[0] . ' ' . $r[1]);
    // A slug wordpress.org does not have, so nothing could be downloaded even where this is allowed.
    $r = $send('POST', 'wp/v2/plugins', array('slug' => 'ssp-fixture-no-such-plugin-0'));
    $check(403 === $r[0], "$when, the connection cannot install any plugin through WordPress", $r[0] . ' ' . $r[1]);
};
$me = $send('GET', 'wp/v2/users/me', array());
$check(200 === $me[0], 'the connection signs in', $me[0] . ' ' . $me[1]);

foreach (array(false, true) as $allow) {
    $sync->invoke(null, $agent, false, $allow);
    $core_is_closed($allow ? 'With installation allowed' : 'With installation not allowed');
}

$as_agent = function () use ($agent) { clean_user_cache($agent->ID); wp_set_current_user(0); wp_set_current_user($agent->ID); };
$as_agent();
deactivate_plugins($range[1], true);
$result = SSP_MCP::exec_install_plugin(array('slug' => $range[0], 'confirm' => true));
$check(!is_wp_error($result) && !empty($result['activated']) && is_plugin_active($range[1]), "with installation allowed, the connection still activates {$range[0]}", is_wp_error($result) ? $result->get_error_code() : wp_json_encode($result));
$check(!current_user_can('activate_plugins') && !current_user_can('install_plugins'), 'the core permissions end with that call');
$result = SSP_MCP::exec_install_plugin(array('slug' => 'ssp-fixture-other', 'confirm' => true));
$check(is_wp_error($result) && 'ssp_unknown_plugin' === $result->get_error_code() && !current_user_can('install_plugins'), 'a plugin outside the range is refused, and the core permissions end with that call too');
$block = function ($caps, $cap) { return in_array($cap, array('install_plugins', 'activate_plugins'), true) ? array('do_not_allow') : $caps; };
add_filter('map_meta_cap', $block, 10, 2); // What DISALLOW_FILE_MODS and a multisite network do.
$result = SSP_MCP::exec_install_plugin(array('slug' => $range[0], 'confirm' => true));
$check(is_wp_error($result) && 'ssp_install_forbidden' === $result->get_error_code(), 'a site that forbids plugin changes still refuses');
remove_filter('map_meta_cap', $block, 10);
$sync->invoke(null, $agent, false, false);
$as_agent();
$result = SSP_MCP::exec_install_plugin(array('slug' => $range[0], 'confirm' => true));
$check(is_wp_error($result) && 'ssp_install_forbidden' === $result->get_error_code(), 'with installation not allowed, the connection activates nothing');

// An agent user made by an older version holds the core permissions. The next request takes them back, MCP on or off.
wp_set_current_user(1);
$options = get_option('superspeedy_options');
foreach (array('1', '0') as $mcp) {
    update_option('superspeedy_options', array('superspeedy_field_mcp_enabled' => $mcp) + (array) $options);
    foreach (array('ssp_install_plugins', 'install_plugins', 'activate_plugins') as $cap) { $agent->add_cap($cap); }
    delete_option('ssp_mcp_agent_caps_withdrawn');
    wp_remote_get(home_url('/'), array('timeout' => 60));
    $core_is_closed('After an update with MCP ' . ($mcp ? 'on' : 'off'));
    clean_user_cache($agent->ID);
    $check(user_can($agent->ID, 'ssp_install_plugins'), 'the agent user keeps the library\'s own install permission');
}
update_option('superspeedy_options', $options);
echo $fails ? "$fails check(s) failed\n" : "All agent permission checks passed\n";
exit($fails ? 1 : 0);
