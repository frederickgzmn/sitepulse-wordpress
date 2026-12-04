<?php
declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined('WP_UNINSTALL_PLUGIN') ) {
    exit;
}

// Remove all plugin options
delete_option('sitepulse_version');
delete_option('sitepulse_fields');
delete_option('sitepulse_settings');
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
delete_option('sitepulse_remote_undone');
delete_option('sitepulse_remote_activity');
delete_option('sitepulse_remote_key');
delete_option('sitepulse_remote_connection');
delete_option('sitepulse_admin_access');
delete_option('sitepulse_top_api_history');
delete_option('sitepulse_top_hooks_history');
delete_option('sitepulse_sql_monitor_enabled');
delete_option('sitepulse_pro_sql_queries');
delete_option('sitepulse_pro_plugin_blocklist');

// Remove the troubleshooting helper file from the must-use plugins folder (only the one SitePulse wrote),
// with its record (sitepulse_troubleshoot_mu) and the sessions (sitepulse_troubleshoot_sessions)
require_once __DIR__ . '/class/plugin_troubleshoot.php';
Sitepulse_Plugin_Troubleshoot::remove_helper();

// Remove all user meta
delete_metadata( 'user', 0, 'sitepulse_trackers_disabled_notice_dismissed', '', true );
delete_metadata( 'user', 0, 'sitepulse_onboarding_notice_dismissed', '', true );
delete_metadata( 'user', 0, 'sitepulse_easy_mode', '', true );
delete_metadata( 'user', 0, 'sitepulse_easy_mode_theme', '', true );
delete_metadata( 'user', 0, 'sitepulse_dashboard_view', '', true );
delete_metadata( 'user', 0, 'sitepulse_getting_started_dismissed', '', true );
delete_metadata( 'user', 0, 'sitepulse_getting_started_visited', '', true );

// Remove transients
delete_transient('sitepulse_activation_redirect');
delete_transient('sitepulse_load_single_page_list');
delete_transient('sitepulse_single_page_list');
delete_transient('sitepulse_cron_healthy');
delete_transient('sitepulse_cron_fallback_frontend_check');
delete_transient('sitepulse_remote_update_lock');
delete_transient('sitepulse_remote_recovery_lock');
delete_transient('sitepulse_remote_late_check_in');
delete_transient('sitepulse_admin_access_lock');
delete_transient('sitepulse_ssl_health');
delete_transient('sitepulse_ssl_health_lock');
delete_transient('sitepulse_history_recorded');
delete_transient('sitepulse_sql_dropin_retry');

// Remove the query collector from wp-content/db.php, only when that file is SitePulse's own
require_once __DIR__ . '/class/query_collector.php';
Sitepulse_Query_Collector::remove_dropin();


