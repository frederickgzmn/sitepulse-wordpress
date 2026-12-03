<?php
/**
 * Requests as WordPress and the troubleshooting helper file see them: a fresh process each, so the
 * helper file loads the class itself and nothing is printed before the session cookie is sent.
 */
$input = json_decode($argv[1], true);
$root = dirname(__DIR__, 3);
$helper = $root . '/inc/mu-plugin/sitepulse-troubleshoot.php';
if ($input['mode'] === 'guard') { require $helper; echo 'unexpected execution after access guard'; exit(1); }
require $root . '/vendor/autoload.php';
require $root . '/tests/php/bootstrap.php';
require $root . '/tests/php/Support/PluginTroubleshoot.php';
$stored = $input['active'] ?? array('sitepulse/loader.php', 'demo/main.php', 'forms/forms.php');
update_option('active_plugins', $stored);
$filter = array('Sitepulse_Plugin_Troubleshoot', 'filter_plugins');
/** SitePulse's folder among the site's plugins, as the helper file looks for it. */
$place_sitepulse = static function () use ($root) {
    mkdir(WP_PLUGIN_DIR . '/sitepulse/class', 0777, true);
    file_put_contents(WP_PLUGIN_DIR . '/sitepulse/class/plugin_troubleshoot.php', '<?php require_once ' . var_export($root . '/class/plugin_troubleshoot.php', true) . ';');
};

if ($input['mode'] === 'helper') {
    // One request reaching the helper file in the must-use plugins folder, before any plugin loads.
    if (isset($input['cookie'])) { $_COOKIE['sitepulse_troubleshoot'] = $input['cookie']; }
    if (array_key_exists('record', $input)) { update_option('sitepulse_troubleshoot_mu', $input['record']); }
    if (isset($input['off'])) { update_option('sitepulse_troubleshoot_sessions', array(hash('sha256', $input['cookie']) => array('user' => 1, 'plugins' => $input['off'], 'expires' => time() + 3600))); }
    if (!empty($input['multisite'])) { Sitepulse_Test_WP::$multisite = true; }
    if (!empty($input['sitepulse_folder'])) { $place_sitepulse(); }
    $_GET = $input['get'] ?? array();
    require $helper;
    echo json_encode(array(
        'class_loaded' => class_exists('Sitepulse_Plugin_Troubleshoot', false),
        'filtering' => has_filter('option_active_plugins', $filter),
        'plugins' => apply_filters('option_active_plugins', $stored),
        'leaked' => array_values(array_intersect(array('installed', 'plugin', 'active', 'class'), array_keys($GLOBALS))),
    ));
    exit;
}

if ($input['mode'] === 'flow') {
    // An administrator installs the helper file and starts troubleshooting; the browser's next request is filtered.
    $filesystem = new Sitepulse_Test_Troubleshoot_Filesystem();
    Sitepulse_Test_WP::$filesystem_factory = static function () use ($filesystem) { return $filesystem; };
    if (!empty($input['output_first'])) { echo ' '; flush(); }
    $install = Sitepulse_Plugin_Troubleshoot::run('install');
    $_POST = array('plugins' => $input['plugins']);
    $save = Sitepulse_Plugin_Troubleshoot::run('save');
    $first = array('token' => $_COOKIE['sitepulse_troubleshoot'] ?? '', 'sessions' => get_option('sitepulse_troubleshoot_sessions', array()), 'autoload' => Sitepulse_Test_WP::$autoload['sitepulse_troubleshoot_sessions'] ?? null);
    $place_sitepulse();
    require $helper;
    $loaded = apply_filters('option_active_plugins', $stored);
    $hidden = Sitepulse_Plugin_Troubleshoot::hidden_plugins();
    // From the Plugins screen: one more plugin off for this browser.
    $_REQUEST = array('plugin' => 'forms/forms.php');
    $toggle = Sitepulse_Plugin_Troubleshoot::run('toggle');
    echo json_encode(array(
        'install' => $install, 'installed_copy_matches' => is_file(Sitepulse_Plugin_Troubleshoot::helper_path()) && file_get_contents(Sitepulse_Plugin_Troubleshoot::helper_path()) === file_get_contents($helper),
        'save' => $save, 'first' => $first, 'filtering' => has_filter('option_active_plugins', $filter), 'loaded' => $loaded, 'hidden' => $hidden,
        'toggle' => $toggle, 'second_token' => $_COOKIE['sitepulse_troubleshoot'] ?? '', 'sessions' => get_option('sitepulse_troubleshoot_sessions', array()), 'off' => Sitepulse_Plugin_Troubleshoot::disabled_plugins(),
        'now' => time(),
    ));
    exit;
}

if ($input['mode'] === 'exit') {
    // The toolbar's way out: the request ends with the redirect.
    $token = str_repeat('a1B2', 10);
    $_COOKIE['sitepulse_troubleshoot'] = $token;
    update_option('sitepulse_troubleshoot_sessions', array(hash('sha256', $token) => array('user' => 1, 'plugins' => array('demo/main.php'), 'expires' => time() + 3600)));
    $_REQUEST = array('_wpnonce' => 'nonce-sitepulse_troubleshoot', 'do' => 'exit');
    Sitepulse_Test_WP::$redirect_throws = false;
    register_shutdown_function(static function () {
        echo json_encode(array('redirects' => Sitepulse_Test_WP::$redirects, 'sessions' => get_option('sitepulse_troubleshoot_sessions'), 'cookie' => isset($_COOKIE['sitepulse_troubleshoot'])));
    });
    Sitepulse_Plugin_Troubleshoot::handle();
    echo 'unexpected continuation';
}
