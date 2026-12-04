<?php
/** Fresh PHP processes for the Database Queries monitor: the wp-content/db.php drop-in itself, uninstalling, and requests that end. */
$input = json_decode($argv[1], true);
$root = dirname(__DIR__, 3);

if ($input['mode'] === 'dropin') {
    // WordPress at the moment it loads wp-content/db.php: its database class may be there, plugins are not.
    define('ABSPATH', sys_get_temp_dir() . '/');
    foreach ($input['constants'] ?? array() as $name => $value) { define($name, $value); }
    if (empty($input['without_wpdb'])) { require $root . '/tests/php/Support/Wpdb.php'; }
    if (!empty($input['existing'])) { $GLOBALS['wpdb'] = new wpdb('their user', 'their password', 'their name', 'their host'); }
    require $root . '/inc/drop-ins/db.php';
    // Loading the file again changes nothing.
    require $root . '/inc/drop-ins/db.php';
    if (!isset($GLOBALS['wpdb'])) { echo json_encode(array('class' => null, 'collector' => class_exists('Sitepulse_DB', false))); exit; }

    $db = $GLOBALS['wpdb'];
    foreach (array('nested', 'sleeps', 'throws', 'caller', 'callers') as $property) { if (isset($input[$property])) { $db->$property = $input[$property]; } }
    // Too long for a command line: a call list of this many bytes.
    if (isset($input['long_caller'])) { $db->callers[$input['long_caller'][0]] = str_repeat('a', $input['long_caller'][1]); }
    $log = array();
    foreach ($input['steps'] ?? array() as $step) {
        if ($step[0] === 'start') { $db->sitepulse_start_query_capture(); }
        elseif ($step[0] === 'stop') { $db->sitepulse_stop_query_capture(); }
        elseif ($step[0] === 'capture') { $log[] = $db->sitepulse_get_query_capture(); }
        elseif ($step[0] === 'summary') { $capture = $db->sitepulse_get_query_capture(); $log[] = array('active' => $capture['active'], 'kept' => count($capture['queries']), 'total_queries' => $capture['total_queries'], 'dropped_queries' => $capture['dropped_queries'], 'truncated' => $capture['truncated']); }
        elseif ($step[0] === 'repeat') { for ($i = 0; $i < $step[2]; $i++) { $db->query($step[1] . $i); } }
        elseif ($step[0] === 'long_query') { $log[] = $db->query(str_repeat('x', $step[1])); }
        elseif ($step[0] === 'caller') { $log[] = $db->get_caller(); }
        else { try { $log[] = $db->query($step[1]); } catch (RuntimeException $error) { $log[] = 'threw: ' . $error->getMessage(); } }
    }
    // A duration of 0.0 stays a float.
    echo json_encode(array('class' => get_class($db), 'collector' => class_exists('Sitepulse_DB', false), 'credentials' => $db->credentials, 'num_queries' => $db->num_queries, 'log' => $log), JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

if ($input['mode'] === 'uninstall') {
    // WordPress deletes the plugin: only uninstall.php runs, the plugin itself is not loaded.
    define('SITEPULSE_TEST_WP_ROOT', sys_get_temp_dir() . '/sitepulse-sql-uninstall-' . getmypid() . '-' . bin2hex(random_bytes(6)));
    define('ABSPATH', SITEPULSE_TEST_WP_ROOT . '/');
    define('WP_CONTENT_DIR', SITEPULSE_TEST_WP_ROOT . '/wp-content');
    define('WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins');
    define('WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins');
    define('WP_UNINSTALL_PLUGIN', 'sitepulse/loader.php');
    mkdir(WP_CONTENT_DIR, 0777, true);
    require $root . '/tests/php/Support/WordPress.php';
    Sitepulse_Test_WP::reset();
    $file = WP_CONTENT_DIR . '/db.php';
    file_put_contents($file, $input['own'] ? file_get_contents($root . '/inc/drop-ins/db.php') : "<?php // Another plugin's database layer.\n");
    Sitepulse_Test_WP::$options = array('sitepulse_sql_monitor_enabled' => 1, 'sitepulse_pro_sql_queries' => array(array('url' => '/wp-admin/index.php')), 'unrelated' => 'keep');
    set_transient('sitepulse_sql_dropin_retry', 1);
    require $root . '/uninstall.php';
    clearstatcache();
    $left = file_exists($file);
    if ($left) { unlink($file); }
    rmdir(WP_CONTENT_DIR); rmdir(SITEPULSE_TEST_WP_ROOT);
    echo json_encode(array('file_left' => $left, 'options' => array_keys(Sitepulse_Test_WP::$options), 'transients' => array_keys(Sitepulse_Test_WP::$transients)));
    exit;
}

// A plugin folder without the collector file or with half of it, and WordPress checking the plugin in its sandbox: neither can change inside one process.
if ($input['mode'] === 'source_missing' || $input['mode'] === 'source_cut_short') { define('SITEPULSE_PATH', sys_get_temp_dir() . '/sitepulse-sql-no-plugin-' . getmypid() . '-' . bin2hex(random_bytes(6)) . '/'); }
if ($input['mode'] === 'sandbox') { define('WP_SANDBOX_SCRAPING', true); }
require $root . '/vendor/autoload.php';
require $root . '/tests/php/bootstrap.php';
require $root . '/tests/php/Support/LocalFilesystem.php';
require $root . '/tests/php/Support/SqlMonitor.php';
Sitepulse_Test_WP::$filesystem_factory = static function () { return new Sitepulse_Test_Local_Filesystem(); };
$file = WP_CONTENT_DIR . '/db.php';
if ($input['mode'] === 'source_missing') {
    echo json_encode(array('result' => Sitepulse_Sql_Monitor::enable(), 'enabled' => Sitepulse_Query_Collector::is_enabled(), 'file' => file_exists($file)));
} elseif ($input['mode'] === 'source_cut_short') {
    $source = SITEPULSE_PATH . 'inc/drop-ins/db.php';
    mkdir(dirname($source), 0777, true);
    file_put_contents($source, substr(file_get_contents($root . '/inc/drop-ins/db.php'), 0, 2000));
    $result = array('result' => Sitepulse_Sql_Monitor::enable(), 'enabled' => Sitepulse_Query_Collector::is_enabled(), 'file' => file_exists($file));
    unlink($source); rmdir(SITEPULSE_PATH . 'inc/drop-ins'); rmdir(SITEPULSE_PATH . 'inc'); rmdir(rtrim(SITEPULSE_PATH, '/'));
    echo json_encode($result);
} elseif ($input['mode'] === 'sandbox') {
    update_option('sitepulse_sql_monitor_enabled', 1);
    echo json_encode(array('result' => Sitepulse_Query_Collector::maybe_sync_dropin(), 'file' => file_exists($file)));
} elseif ($input['mode'] === 'redirect_exit') {
    // The real request ends after the redirect; nothing after it may run.
    Sitepulse_Test_WP::$redirect_throws = false;
    update_option('sitepulse_pro_sql_queries', array(array('url' => '/wp-admin/index.php')));
    $_REQUEST['_wpnonce'] = 'nonce-sitepulse_sql_monitor'; $_POST['sp_sql_do'] = 'clear';
    register_shutdown_function(static function () { echo json_encode(array('redirects' => Sitepulse_Test_WP::$redirects, 'recorded' => get_option('sitepulse_pro_sql_queries'))); });
    Sitepulse_Sql_Monitor::handle_action();
    echo 'unexpected continuation';
}
