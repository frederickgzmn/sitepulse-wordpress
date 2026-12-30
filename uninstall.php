<?php
declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined('WP_UNINSTALL_PLUGIN') ) {
    exit;
}

// What SitePulse stored for one site. Each site of a multisite network has its own options and
// transients, so this runs for every site of the network.
$sitepulse_remove_site_data = static function () {
    // Remove all plugin options
    delete_option('sitepulse_version');
    delete_option('sitepulse_fields');
    delete_option('sitepulse_settings');
    delete_option('sitepulse_blocking_reset');
    delete_option('sitepulse_profiler_enabled');
    delete_option('sitepulse_profiler_stats');
    delete_option('sitepulse_profiler_current_time');
    delete_option('sitepulse_curl_api_enabled');
    delete_option('sitepulse_curl_api_events');
    delete_option('sitepulse_onboarding_completed');
    delete_option('sitepulse_onboarding_dismissed');
    delete_option('sitepulse_onboarding_current_step');
    delete_option('sitepulse_plugins_profiler_enabled');
    delete_option('sitepulse_dark_mode_active');
    delete_option('sitepulse_report_mode_active');
    delete_option('sitepulse_pageloadhttp_curlstatus');
    delete_option('sitepulse_pageloadhttp_loadstatus');
    delete_option('sitepulse_current_tracked_pageid');
    delete_option('sitepulse_page_analyses');
    delete_option('sitepulse_monitoring_paused');
    delete_option('sitepulse_schema_version');
    delete_option('sitepulse_error_log');
    delete_option('sitepulse_plugin_profiler_stats');
    delete_option('sitepulse_plugin_profiler_current_time');
    delete_option('sitepulse_plugin_profiler_total_time');
    delete_option('sitepulse_remote_state');
    delete_option('sitepulse_remote_events');
    delete_option('sitepulse_remote_log');
    delete_option('sitepulse_remote_update_job');
    delete_option('sitepulse_remote_recovery_job');
    delete_option('sitepulse_remote_install_job');
    delete_option('sitepulse_remote_undone');
    delete_option('sitepulse_remote_activity');
    delete_option('sitepulse_remote_key');
    delete_option('sitepulse_registration_proof');
    delete_option('sitepulse_remote_connection');
    delete_option('sitepulse_admin_access');

    // Remove transients
    delete_transient('sitepulse_activation_redirect');
    delete_transient('sitepulse_load_single_page_list');
    delete_transient('sitepulse_single_page_list');
    delete_transient('sitepulse_cron_healthy');
    delete_transient('sitepulse_cron_fallback_frontend_check');
    delete_transient('sitepulse_remote_update_lock');
    delete_transient('sitepulse_remote_recovery_lock');
    delete_transient('sitepulse_remote_install_lock');
    delete_transient('sitepulse_remote_late_check_in');
    delete_transient('sitepulse_admin_access_lock');
    delete_transient('sitepulse_plugin_activated');
};

if ( is_multisite() && ! wp_is_large_network() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $sitepulse_site_id ) {
        switch_to_blog( (int) $sitepulse_site_id );
        $sitepulse_remove_site_data();
        restore_current_blog();
    }
} else {
    // A single site, or a network too large to go through in one request (WordPress: over 10,000
    // sites): the site the uninstall runs on.
    $sitepulse_remove_site_data();
}

// Remove all user meta (the sites of a network share their users)
delete_metadata( 'user', 0, 'sitepulse_trackers_disabled_notice_dismissed', '', true );
delete_metadata( 'user', 0, 'sitepulse_onboarding_notice_dismissed', '', true );
delete_metadata( 'user', 0, 'sitepulse_easy_mode', '', true );
delete_metadata( 'user', 0, 'sitepulse_easy_mode_theme', '', true );
delete_metadata( 'user', 0, 'sitepulse_dashboard_view', '', true );
delete_metadata( 'user', 0, 'sitepulse_getting_started_dismissed', '', true );
delete_metadata( 'user', 0, 'sitepulse_getting_started_visited', '', true );
