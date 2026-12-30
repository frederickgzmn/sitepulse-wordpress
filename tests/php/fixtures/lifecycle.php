<?php
$input = json_decode($argv[1], true);
$root = dirname(__DIR__, 3);
if ($input['mode'] === 'direct_access') { require $root . '/loader.php'; echo 'unexpected direct access'; exit(1); }
// A fresh PHP process lets the real loader own its constants and global handlers.
define('SITEPULSE_TEST_WP_ROOT', sys_get_temp_dir() . '/sitepulse-lifecycle-' . getmypid());
define('ABSPATH', SITEPULSE_TEST_WP_ROOT . '/');
define('WP_CONTENT_DIR', SITEPULSE_TEST_WP_ROOT . '/wp-content');
define('WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins');
define('WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins');
define('WPINC', 'wp-includes');
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('MINUTE_IN_SECONDS', 60);
define('WP_DEBUG', false);
require dirname(__DIR__) . '/Support/WordPress.php';
function plugin_dir_path($file) { return dirname($file) . '/'; }
function plugin_dir_url($file) { return 'https://example.test/wp-content/plugins/sitepulse/'; }
function register_activation_hook($file, $callback) { add_action('activate_' . plugin_basename($file), $callback); }
function register_deactivation_hook($file, $callback) { add_action('deactivate_' . plugin_basename($file), $callback); }

Sitepulse_Test_WP::reset();
$input = json_decode($argv[1], true);
$root = dirname(__DIR__, 3);
if ($input['mode'] === 'uninstall_guard') { require $root . '/uninstall.php'; echo 'unexpected uninstall'; exit(1); }
if ($input['mode'] === 'uninstall') {
    define('WP_UNINSTALL_PLUGIN', 'sitepulse/loader.php');
    Sitepulse_Test_WP::$options = $input['options'] + array('sitepulse_blocking_reset' => array('email'));
    Sitepulse_Test_WP::$user_meta = array(1 => array('sitepulse_trackers_disabled_notice_dismissed' => true, 'sitepulse_onboarding_notice_dismissed' => true, 'unrelated' => 'keep',
        'sitepulse_easy_mode' => '0', 'sitepulse_easy_mode_theme' => 'light', 'sitepulse_dashboard_view' => 'basic', 'sitepulse_getting_started_dismissed' => 1, 'sitepulse_getting_started_visited' => array('api-monitor')));
    set_transient('sitepulse_activation_redirect', true, 30);
    set_transient('sitepulse_load_single_page_list', array('legacy')); set_transient('sitepulse_single_page_list', array('legacy'));
    set_transient('sitepulse_cron_healthy', 1); set_transient('sitepulse_cron_fallback_frontend_check', 1); set_transient('sitepulse_remote_update_lock', 1); set_transient('sitepulse_remote_install_lock', 1); set_transient('sitepulse_remote_recovery_lock', 1); set_transient('sitepulse_remote_late_check_in', 1); set_transient('sitepulse_admin_access_lock', 1); set_transient('sitepulse_plugin_activated', 'other/other.php');
    if (isset($input['network'])) {
        // A multisite network: what the uninstall starts on is site 1, the other sites hold the given options and a lock.
        Sitepulse_Test_WP::$multisite = true;
        $GLOBALS['sitepulse_test_large_network'] = ! empty($input['large']);
        $GLOBALS['sitepulse_test_blog'] = 1; $GLOBALS['sitepulse_test_blog_stack'] = array();
        $GLOBALS['sitepulse_test_blogs'] = array(1 => array());
        foreach ($input['network'] as $id => $options) { $GLOBALS['sitepulse_test_blogs'][(int) $id] = array('options' => $options, 'transients' => array('sitepulse_remote_install_lock' => 1, 'other_plugin_lock' => 1)); }
        function sitepulse_test_load_blog($id) {
            $GLOBALS['sitepulse_test_blogs'][$GLOBALS['sitepulse_test_blog']] = array('options' => Sitepulse_Test_WP::$options, 'transients' => Sitepulse_Test_WP::$transients);
            Sitepulse_Test_WP::$options = $GLOBALS['sitepulse_test_blogs'][$id]['options']; Sitepulse_Test_WP::$transients = $GLOBALS['sitepulse_test_blogs'][$id]['transients'];
            $GLOBALS['sitepulse_test_blog'] = $id;
        }
        function get_sites($args = array()) { $GLOBALS['sitepulse_test_get_sites'] = $args; return array_keys($GLOBALS['sitepulse_test_blogs']); }
        function switch_to_blog($id) { $GLOBALS['sitepulse_test_blog_stack'][] = $GLOBALS['sitepulse_test_blog']; sitepulse_test_load_blog($id); return true; }
        function restore_current_blog() { sitepulse_test_load_blog(array_pop($GLOBALS['sitepulse_test_blog_stack'])); return true; }
        function wp_is_large_network() { return $GLOBALS['sitepulse_test_large_network']; }
    }
    require $root . '/uninstall.php';
    $result = array('options' => Sitepulse_Test_WP::$options, 'user_meta' => Sitepulse_Test_WP::$user_meta, 'redirect' => get_transient('sitepulse_activation_redirect'), 'transients' => array_keys(Sitepulse_Test_WP::$transients));
    if (isset($input['network'])) {
        $result += array('ended_on' => $GLOBALS['sitepulse_test_blog'], 'asked_for' => $GLOBALS['sitepulse_test_get_sites'] ?? null, 'others' => array());
        foreach ($GLOBALS['sitepulse_test_blogs'] as $id => $blog) { if (1 !== $id) { $result['others'][$id] = array('options' => $blog['options'], 'transients' => array_keys($blog['transients'])); } }
    }
    echo json_encode($result);
    exit;
}
Sitepulse_Test_WP::$options['active_plugins'] = $input['plugins'] ?? array('sitepulse/loader.php');
if ($input['mode'] === 'pro') { define('SITEPULSE_PRO_IS_ACTIVE', true); }
if ($input['mode'] === 'autosave') { define('DOING_AUTOSAVE', true); }
if ($input['mode'] === 'analysis_bootstrap') {
    // The analyzed page load: the token arrives in the query string before the loader runs.
    Sitepulse_Test_WP::$options['sitepulse_profiler_enabled'] = false; Sitepulse_Test_WP::$options['sitepulse_curl_api_enabled'] = false;
    set_transient('sitepulse_pa_token_abcdefghijklmnopqrstuvwxyz012345', 'analysis1'); $_GET['sitepulse_analyze'] = 'abcdefghijklmnopqrstuvwxyz012345';
}
require $root . '/loader.php';
if ($input['mode'] === 'pro') {
    ob_start(); do_action('admin_notices'); $notice = ob_get_clean();
    echo json_encode(array('loader_initialized' => isset($sitepulse_loader), 'notice' => $notice));
    exit;
}
// The real plugin installs process-wide handlers; restore them before test operations.
restore_error_handler();
restore_exception_handler();
if ($input['mode'] === 'order') {
    remove_filter('pre_option_active_plugins', 'sitepulse_reorder_active_plugins_for_conflict');
    $conflict = sitepulse_detect_first_position_conflict();
    $reordered = sitepulse_reorder_active_plugins_for_conflict($input['plugins']);
    $before = Sitepulse_Test_WP::$options['active_plugins'];
    sitepulse_move_to_first_position();
    echo json_encode(array('conflict' => $conflict, 'reordered' => $reordered, 'before' => $before, 'after' => get_option('active_plugins'), 'is_first' => sitepulse_is_first_plugin()));
} elseif ($input['mode'] === 'analysis_bootstrap') {
    echo json_encode(array('analysis' => Sitepulse_Page_Tracker::is_analysis_request(), 'profiler' => Sitepulse_Profiler::$enabled, 'sample_hook' => has_action('shutdown', array('Sitepulse_Page_Tracker', 'store_sample')), 'persist_hook' => has_action('shutdown', array('Sitepulse_Profiler', 'persist')), 'toggle' => has_action('admin_post_sitepulse_toggle_monitoring')));
} elseif ($input['mode'] === 'upgrade') {
    update_option('sitepulse_current_tracked_pageid', 42); set_transient('sitepulse_single_page_list', array('x'));
    update_option(SITEPULSE_CURL_API_ENABLED, $input['curl'] ?? 'disabled');
    // Choices of the retired Advanced view: Simple, Advanced, and Advanced as earlier versions stored it.
    Sitepulse_Test_WP::$user_meta = array(
        1 => array('sitepulse_easy_mode' => '1', 'sitepulse_dashboard_view' => 'basic', 'sitepulse_easy_mode_theme' => 'light'),
        2 => array('sitepulse_easy_mode' => '0', 'sitepulse_dashboard_view' => 'developer'),
        3 => array('sitepulse_easy_mode' => '', 'unrelated' => 'keep'),
    );
    // What the site stored before the update: its data version and its settings.
    if (isset($input['schema'])) { update_option('sitepulse_schema_version', $input['schema']); }
    if (isset($input['settings'])) { update_option('sitepulse_settings', $input['settings']); }
    $applied = static function () { return array('mail' => false === apply_filters('pre_wp_mail', null, array()), 'cron_paused' => false === has_action('init', 'wp_cron')); };
    add_action('init', 'wp_cron'); function wp_cron() {}
    $bootstrap = has_action('init', array(Sitepulse_Settings::getInstance(), 'maybe_apply_settings'));
    do_action('init'); $before_update = $applied();
    $hooked = has_action('admin_init', array($sitepulse_loader, 'maybe_upgrade'));
    $sitepulse_loader->maybe_upgrade();
    $first = array('page' => get_option('sitepulse_current_tracked_pageid'), 'list' => get_transient('sitepulse_single_page_list'), 'version' => get_option('sitepulse_schema_version'), 'curl' => get_option(SITEPULSE_CURL_API_ENABLED));
    $user_meta = Sitepulse_Test_WP::$user_meta;
    update_option('sitepulse_current_tracked_pageid', 7);
    $sitepulse_loader->maybe_upgrade();
    // A later activation of the plugin runs the same routine.
    $stored = get_option('sitepulse_settings', array()); $note = get_option('sitepulse_blocking_reset', null); $after_update = $applied();
    if (!empty($input['reactivate'])) { Sitepulse_Settings::getInstance()->update_settings($input['reactivate']); $sitepulse_loader->activate(); }
    echo json_encode(array('hooked' => $hooked, 'first' => $first, 'user_meta' => $user_meta, 'second_run_kept' => get_option('sitepulse_current_tracked_pageid'),
        'bootstrap' => $bootstrap, 'before_update' => $before_update, 'after_update' => $after_update, 'stored' => $stored, 'note' => $note,
        'after_reactivation' => array_intersect_key(get_option('sitepulse_settings', array()), array('email_blocking_enabled' => 1, 'cron_disabled' => 1)), 'note_after_reactivation' => get_option('sitepulse_blocking_reset', null)));
} elseif ($input['mode'] === 'activation') {
    foreach (array('sitepulse_report_mode_active', 'sitepulse_pageloadhttp_curlstatus', 'sitepulse_pageloadhttp_loadstatus', 'sitepulse_current_tracked_pageid', 'sitepulse_monitoring_paused') as $legacy) { update_option($legacy, 1); }
    set_transient('sitepulse_load_single_page_list', array('x')); set_transient('sitepulse_single_page_list', array('x'));
    $sitepulse_loader->activate();
    $leftovers = array_values(array_intersect(array('sitepulse_report_mode_active', 'sitepulse_pageloadhttp_curlstatus', 'sitepulse_pageloadhttp_loadstatus', 'sitepulse_current_tracked_pageid', 'sitepulse_monitoring_paused'), array_keys(Sitepulse_Test_WP::$options)));
    $leftovers = array_merge($leftovers, array_values(array_intersect(array('sitepulse_load_single_page_list', 'sitepulse_single_page_list'), array_keys(Sitepulse_Test_WP::$transients))));
    $activated = array('profiler' => get_option(SITEPULSE_PROFILER_ENABLED), 'curl' => get_option(SITEPULSE_CURL_API_ENABLED), 'plugins' => get_option('sitepulse_plugins_profiler_enabled'), 'redirect' => get_transient('sitepulse_activation_redirect'), 'scheduled' => array_column(Sitepulse_Test_WP::$scheduled, 'hook'));
    wp_schedule_event(time() + 30, 'hourly', 'sitepulse_fallback_cron_check');
    wp_schedule_event(time() + 30, 'hourly', 'sitepulse_cron_fallback_immediate');
    wp_schedule_event(time() + 30, 'hourly', 'sitepulse_check_ai_diagnostic_status');
    wp_schedule_single_event(time() + 300, 'sitepulse_remote_check_in');
    wp_schedule_single_event(time() + 60, 'sitepulse_remote_update_job');
    wp_schedule_single_event(time() + 60, 'sitepulse_remote_recovery_job');
    wp_schedule_event(time(), 'hourly', 'sitepulse_admin_access_check');
    $sitepulse_loader->deactivate();
    echo json_encode(array('activated' => $activated, 'remaining' => array_column(Sitepulse_Test_WP::$scheduled, 'hook'), 'leftovers' => $leftovers));
} elseif ($input['mode'] === 'notice') {
    update_option(SITEPULSE_PROFILER_ENABLED, $input['enabled']);
    update_option(SITEPULSE_CURL_API_ENABLED, $input['curl_enabled'] ?? $input['enabled']);
    if ($input['dismissed']) { update_user_meta(1, 'sitepulse_trackers_disabled_notice_dismissed', true); }
    if (!empty($input['paused'])) { update_option('sitepulse_monitoring_paused', time()); }
    ob_start(); $sitepulse_loader->admin_notice_trackers_disabled(); $notice = ob_get_clean();
    echo json_encode(array('notice' => $notice));
} elseif ($input['mode'] === 'autosave') {
    echo json_encode(array('before_init' => did_action('sitepulse_before_init'), 'activation' => has_action('activate_sitepulse/loader.php')));
} elseif ($input['mode'] === 'invalid_option') {
    remove_filter('pre_option_active_plugins', 'sitepulse_reorder_active_plugins_for_conflict');
    Sitepulse_Test_WP::$options['active_plugins'] = 'corrupt';
    echo json_encode(array('result' => sitepulse_reorder_active_plugins_for_conflict(false), 'stored' => Sitepulse_Test_WP::$options['active_plugins']));
} elseif ($input['mode'] === 'admin_access') {
    echo json_encode(array('option' => SITEPULSE_ADMIN_ACCESS_OPTION, 'cron' => has_action('sitepulse_admin_access_check', array('Sitepulse_Admin_Access', 'check')), 'schedule' => has_action('init', array('Sitepulse_Admin_Access', 'ensure_schedule')), 'button' => has_action('wp_ajax_sitepulse_admin_access_check', array('Sitepulse_Admin_Access', 'ajax_check'))));
} elseif ($input['mode'] === 'translation') {
    $sitepulse_loader->load_plugin_textdomain();
    echo json_encode(array('domains' => Sitepulse_Test_WP::$textdomains, 'expected' => rtrim(SITEPULSE_TEXT_DOMAIN_PATH, '/') . '/sitepulse-en_US.mo'));
}
