<?php
/**
 * The shared options, which hold licence keys, stay out of the autoloaded options, without a query for it on every request.
 * Real HTTP. Run on a local parallel-dev site whose plugin holds a real copy of these files (a linked folder is not loaded):
 *   wp --path=<site> eval-file .tests/test-options-not-autoloaded.php
 * Puts a query recorder in the site's mu-plugins and leaves it there.
 */
if (false === strpos(ABSPATH, '/www/sites/')) { echo "REFUSING site " . ABSPATH . "\n"; exit(2); }
$core = 'super-speedy-settings-core.php';
$copies = array_filter(glob(WP_PLUGIN_DIR . "/*/super-speedy-settings/$core"), function ($file) use ($core) { return md5_file($file) === md5_file(dirname(__DIR__) . "/$core"); });
if (!$copies) { echo "REFUSING: no plugin on this site carries this copy of the library\n"; exit(2); }
echo 'Site: ', home_url(), "\n";
$fails = 0;
$check = function ($ok, $label, $detail = '') use (&$fails) { if (!$ok) { $fails++; } echo ($ok ? 'PASS: ' : 'FAIL: ') . $label . ($ok || '' === $detail ? '' : " - $detail") . "\n"; };

wp_mkdir_p(WPMU_PLUGIN_DIR);
file_put_contents(WPMU_PLUGIN_DIR . '/zz-ssp-autoload-queries.php', <<<'M'
<?php
add_filter('query', function ($sql) { if (false !== strpos($sql, 'superspeedy_options') && false !== strpos($sql, 'autoload')) { $GLOBALS['ssp_autoload_queries'][] = $sql; } return $sql; });
add_action('shutdown', function () { echo '<!-- autoload queries: ' . wp_json_encode($GLOBALS['ssp_autoload_queries'] ?? array()) . ' -->'; });
M
);
$visit = function () {
    $body = wp_remote_retrieve_body(wp_remote_get(add_query_arg('n', wp_rand(), home_url('/')), array('timeout' => 60)));
    return preg_match('/<!-- autoload queries: (.*?) -->/s', $body, $m) ? json_decode($m[1], true) : null;
};
$autoload = function () { global $wpdb; return $wpdb->get_var("SELECT autoload FROM {$wpdb->options} WHERE option_name = 'superspeedy_options'"); };
$is_off = function () use ($autoload) { return in_array($autoload(), array('off', 'no'), true); };

if (false === get_option('superspeedy_options')) { update_option('superspeedy_options', array('fixture' => 1)); }
$visit();
$check($is_off(), 'the options are not autoloaded', (string) $autoload());
$queries = $visit();
$check(array() === $queries, 'an ordinary request makes no query about it', wp_json_encode($queries));

global $wpdb;
foreach (array('on', 'auto', 'yes') as $value) {
    $wpdb->update($wpdb->options, array('autoload' => $value), array('option_name' => 'superspeedy_options'));
    wp_cache_delete('alloptions', 'options');
    $visit();
    $check($is_off(), "an option that became autoloaded ('$value') is corrected by the next request", (string) $autoload());
}
$check(array() === $visit(), 'and the request after that makes no query again');

$options = (array) get_option('superspeedy_options');
$wpdb->update($wpdb->options, array('autoload' => 'on'), array('option_name' => 'superspeedy_options'));
wp_cache_delete('alloptions', 'options');
update_option('superspeedy_options', array_merge($options, array('fixture' => wp_rand())));
$check($is_off(), 'saving the options leaves them out of autoload', (string) $autoload());
delete_option('superspeedy_options');
update_option('superspeedy_options', $options);
$visit();
$check($is_off(), 'and so does adding them for the first time, from the next request', (string) $autoload());
echo $fails ? "$fails FAILED\n" : "All passed\n";
exit($fails ? 1 : 0);
