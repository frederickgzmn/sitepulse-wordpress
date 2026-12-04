<?php
/** Fresh PHP processes for the plugin blocklist: a site where the SitePulse Pro plugin runs, and a request that ends after saving. */
$input = json_decode($argv[1], true);
$root = dirname(__DIR__, 3);
// The loader decides this once per request, before any class starts.
if ($input['mode'] === 'pro_active') { define('SITEPULSE_PRO_IS_ACTIVE', true); }
require $root . '/vendor/autoload.php';
require $root . '/tests/php/bootstrap.php';

if ($input['mode'] === 'pro_active') {
    Sitepulse_Plugin_Blocklist::init();
    echo json_encode(array('hooks' => array_keys($GLOBALS['wp_filter'])));
} elseif ($input['mode'] === 'redirect_exit') {
    // The real request ends after the redirect; nothing after it may run.
    Sitepulse_Test_WP::$redirect_throws = false;
    $_REQUEST['_wpnonce'] = 'nonce-sitepulse_plugin_blocklist';
    $_POST = array('sitepulse_blocklist_terms' => 'File Manager', 'sitepulse_blocklist_exact' => '', 'sitepulse_blocklist_message' => '');
    register_shutdown_function(static function () { echo json_encode(array('redirects' => Sitepulse_Test_WP::$redirects, 'stored' => get_option('sitepulse_pro_plugin_blocklist'))); });
    Sitepulse_Plugin_Blocklist::handle_save();
    echo 'unexpected continuation';
}
