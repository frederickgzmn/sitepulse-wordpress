<?php
require_once __DIR__ . '/Support/SubprocessCoverage.php';

final class LifecycleTest extends Sitepulse_Test_Case {
    private function runLifecycle(array $input): array {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/lifecycle.php', $input);
        $output = $result['output'];
        $error = $result['error'];
        $this->assertSame(0, $result['status'], $error . $output);
        $this->assertSame('', $error);
        $this->assertJson($output);
        return json_decode($output, true);
    }

    public function test_real_loader_reorders_plugins_without_mutating_option_in_filter(): void {
        $original = array('first/first.php', 'sitepulse/loader.php', 'third/third.php');
        $result = $this->runLifecycle(array('mode' => 'order', 'plugins' => $original));
        $this->assertSame('first/first.php', $result['conflict']);
        $this->assertSame($original, $result['before']);
        $this->assertSame(array('sitepulse/loader.php', 'first/first.php', 'third/third.php'), $result['reordered']);
        $this->assertSame($result['reordered'], $result['after']);
        $this->assertTrue($result['is_first']);
    }

    public function test_loader_does_not_insert_an_inactive_plugin(): void {
        $result = $this->runLifecycle(array('mode' => 'order', 'plugins' => array('other/other.php')));
        $this->assertNull($result['conflict']);
        $this->assertSame(array('other/other.php'), $result['after']);
        $this->assertFalse($result['is_first']);
    }

    public function test_pro_plugin_prevents_free_loader_initialization_and_displays_notice(): void {
        $result = $this->runLifecycle(array('mode' => 'pro'));
        $this->assertFalse($result['loader_initialized']);
        $this->assertStringContainsString('The SitePulse Pro plugin is discontinued, and SitePulse stays off while it is active.', $result['notice']);
        $this->assertStringContainsString('deactivate and delete SitePulse Pro to go on with SitePulse.', $result['notice']);
        $this->assertStringContainsString('<a href="https://example.test/wp-admin/plugins.php">Open Plugins</a>', $result['notice']);
    }

    public function test_activation_enables_trackers_and_deactivation_removes_cron_tasks(): void {
        $result = $this->runLifecycle(array('mode' => 'activation'));
        $this->assertTrue($result['activated']['profiler']);
        $this->assertTrue($result['activated']['curl']);
        $this->assertTrue($result['activated']['plugins']);
        $this->assertTrue($result['activated']['redirect']);
        $this->assertNotEmpty($result['activated']['scheduled']);
        $this->assertSame(array(), $result['remaining']);
        $this->assertSame(array(), $result['leftovers'], 'Activation clears a pause and the retired single-page tracking state.');
    }

    public function test_updates_clean_up_retired_tracking_data_once(): void {
        $result = $this->runLifecycle(array('mode' => 'upgrade'));
        $this->assertSame(10, $result['hooked']);
        $this->assertSame(array('page' => false, 'list' => false, 'version' => 3, 'curl' => false), $result['first'], 'A tracker saved as "disabled" is repaired to off.');
        $this->assertSame(array(
            1 => array('sitepulse_easy_mode_theme' => 'light'),
            2 => array('sitepulse_easy_mode' => '0'),
            3 => array('sitepulse_easy_mode' => '', 'unrelated' => 'keep'),
        ), $result['user_meta'], 'The retired view choices are removed, except a choice of the Advanced view: it shows that user the note about its retirement.');
        $this->assertSame(7, $result['second_run_kept'], 'The migration runs only once per schema version.');
        $this->assertTrue($this->runLifecycle(array('mode' => 'upgrade', 'curl' => true))['first']['curl'], 'An enabled tracker stays enabled.');
    }

    public function test_settings_are_part_of_every_request_and_applied_before_wordpress_starts_wp_cron(): void {
        $result = $this->runLifecycle(array('mode' => 'upgrade', 'schema' => 3, 'settings' => array('email_blocking_enabled' => true, 'cron_disabled' => true)));
        $this->assertSame(5, $result['bootstrap'], 'The loader creates the settings, which apply themselves on init ahead of wp_cron (priority 10).');
        $this->assertSame(array('mail' => true, 'cron_paused' => true), $result['before_update'], 'Switched on by a version that applies them: mail is blocked and no page load starts WP-Cron.');
        $this->assertTrue($result['stored']['email_blocking_enabled']); $this->assertTrue($result['stored']['cron_disabled']); $this->assertNull($result['note'], 'Nothing is switched off on a site that is up to date.');
    }

    /** @dataProvider switchesLeftOn */
    public function test_update_switches_off_what_earlier_versions_stored_but_never_applied($settings, $note): void {
        $result = $this->runLifecycle(array('mode' => 'upgrade', 'schema' => 2, 'settings' => $settings, 'reactivate' => array('email_blocking_enabled' => true)));
        $this->assertSame(array('mail' => false, 'cron_paused' => false), $result['before_update'], 'Until the update has run, the site sends mail and runs its tasks as it always did.');
        $this->assertEmpty($result['stored']['email_blocking_enabled'] ?? false); $this->assertEmpty($result['stored']['cron_disabled'] ?? false);
        $this->assertSame($note, $result['note']); $this->assertSame(3, $result['first']['version']);
        $this->assertSame(array('mail' => false, 'cron_paused' => false), $result['after_update']);
        // Switched on again by the administrator, it survives a later activation of the plugin.
        $this->assertSame(array('email_blocking_enabled' => true, 'cron_disabled' => false), $result['after_reactivation']); $this->assertSame($note, $result['note_after_reactivation']);
    }
    public static function switchesLeftOn(): array {
        return array('both on' => array(array('email_blocking_enabled' => true, 'cron_disabled' => true), array('email', 'cron')), 'email on' => array(array('email_blocking_enabled' => 1), array('email')),
            'cron on' => array(array('cron_disabled' => true, 'external_api_enabled' => false), array('cron')), 'both off' => array(array('email_blocking_enabled' => false), null), 'no settings stored' => array(null, null));
    }

    public function test_page_analysis_request_is_detected_before_the_profilers_start(): void {
        $result = $this->runLifecycle(array('mode' => 'analysis_bootstrap'));
        $this->assertSame(array('analysis' => true, 'profiler' => true, 'sample_hook' => PHP_INT_MAX, 'persist_hook' => 10, 'toggle' => true), $result);
    }

    public function test_the_loader_starts_the_wp_admin_check(): void {
        $this->assertSame(array('option' => 'sitepulse_admin_access', 'cron' => 10, 'schedule' => 10, 'button' => 10), $this->runLifecycle(array('mode' => 'admin_access')));
    }

    public function test_paused_monitoring_notice_offers_one_click_resume(): void {
        $result = $this->runLifecycle(array('mode' => 'notice', 'enabled' => false, 'dismissed' => false, 'paused' => true));
        $this->assertStringContainsString('notice-info', $result['notice']); $this->assertStringContainsString('Your settings and history are kept.', $result['notice']);
        $this->assertStringContainsString('admin-post.php?action=sitepulse_toggle_monitoring&amp;_wp_http_referer=%2F&amp;_wpnonce=nonce-sitepulse_toggle_monitoring">Resume monitoring</a>', $result['notice']);
    }

    public function test_disabled_notice_is_hidden_after_dismissal_or_enabling_trackers(): void {
        $visible = $this->runLifecycle(array('mode' => 'notice', 'enabled' => false, 'dismissed' => false));
        $this->assertStringContainsString('monitoring is paused', $visible['notice']);
        $this->assertSame('', $this->runLifecycle(array('mode' => 'notice', 'enabled' => false, 'dismissed' => true))['notice']);
        $this->assertSame('', $this->runLifecycle(array('mode' => 'notice', 'enabled' => true, 'dismissed' => false))['notice']);
    }

    public function test_uninstall_removes_settings_and_dismissals_but_preserves_other_plugins(): void {
        $result = $this->runLifecycle(array('mode' => 'uninstall', 'options' => array('sitepulse_settings' => array('cron_disabled' => true), 'sitepulse_profiler_stats' => array('data'), 'sitepulse_curl_api_events' => array('data'), 'sitepulse_onboarding_completed' => true, 'sitepulse_page_analyses' => array(array('id' => 'a')), 'sitepulse_monitoring_paused' => 1, 'sitepulse_schema_version' => 2, 'sitepulse_error_log' => array('entry'), 'sitepulse_plugin_profiler_stats' => array('data'), 'sitepulse_plugin_profiler_current_time' => 'now', 'sitepulse_plugin_profiler_total_time' => 12, 'sitepulse_remote_state' => array('active' => true), 'sitepulse_remote_events' => array(array('id' => 'x')), 'sitepulse_remote_log' => array(array('time' => 1, 'message' => 'm')), 'sitepulse_remote_update_job' => array('command' => 'x'), 'sitepulse_remote_recovery_job' => array('command' => 'y'), 'sitepulse_remote_install_job' => array('command' => 'z'), 'sitepulse_remote_undone' => array('plugin:seo/seo.php' => array('version' => '1.1')), 'sitepulse_remote_activity' => array('watches' => array()), 'sitepulse_remote_key' => 'rk_x', 'sitepulse_registration_proof' => array('token' => 'x', 'expires' => 1), 'sitepulse_remote_connection' => array('key' => 'spc_x'), 'sitepulse_admin_access' => array('last' => array('reachable' => true)), 'unrelated' => 'keep')));
        $this->assertSame(array('unrelated' => 'keep'), $result['options']);
        $this->assertSame(array('unrelated' => 'keep'), $result['user_meta'][1]);
        $this->assertFalse($result['redirect']); $this->assertSame(array(), $result['transients']);
    }
    public function test_uninstall_on_a_network_removes_the_data_of_every_site(): void {
        $site = array('sitepulse_settings' => array('cron_disabled' => true), 'sitepulse_profiler_stats' => array('data'), 'sitepulse_remote_install_job' => array('command' => 'z'), 'sitepulse_schema_version' => 3, 'unrelated' => 'keep');
        $result = $this->runLifecycle(array('mode' => 'uninstall', 'options' => $site, 'network' => array(2 => $site, 3 => array('sitepulse_error_log' => array('entry'), 'unrelated' => 'keep'))));

        // The site the uninstall runs on, as on a single site.
        $this->assertSame(array('unrelated' => 'keep'), $result['options']);
        $this->assertSame(array(), $result['transients']);
        $this->assertSame(array('unrelated' => 'keep'), $result['user_meta'][1]);
        // Every other site of the network, and nothing of another plugin.
        $this->assertSame(array('unrelated' => 'keep'), $result['others'][2]['options']);
        $this->assertSame(array('other_plugin_lock'), $result['others'][2]['transients']);
        $this->assertSame(array('unrelated' => 'keep'), $result['others'][3]['options']);
        $this->assertSame(array('other_plugin_lock'), $result['others'][3]['transients']);
        // All sites are asked for, not WordPress's first hundred, and it ends on the site it started on.
        $this->assertSame(array('fields' => 'ids', 'number' => 0), $result['asked_for']);
        $this->assertSame(1, $result['ended_on']);
    }
    public function test_uninstall_on_a_network_too_large_for_one_request_cleans_the_site_it_runs_on(): void {
        $site = array('sitepulse_settings' => array('cron_disabled' => true), 'unrelated' => 'keep');
        $result = $this->runLifecycle(array('mode' => 'uninstall', 'options' => $site, 'network' => array(2 => $site), 'large' => true));

        $this->assertSame(array('unrelated' => 'keep'), $result['options']);
        $this->assertSame($site, $result['others'][2]['options']);
        $this->assertNull($result['asked_for']);
    }
    public function test_loader_direct_access_guard_terminates_without_initializing_wordpress(): void {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/lifecycle.php', array('mode' => 'direct_access'));
        $this->assertSame(0, $result['status']); $this->assertSame('', $result['output']);
    }
    public function test_autosave_skips_loader_initialization(): void {
        $result = $this->runLifecycle(array('mode' => 'autosave'));
        $this->assertSame(0, $result['before_init']); $this->assertFalse($result['activation']);
    }
    public function test_first_plugin_order_is_unchanged_and_invalid_option_does_not_override_core(): void {
        $result = $this->runLifecycle(array('mode' => 'order', 'plugins' => array('sitepulse/loader.php', 'other/main.php')));
        $this->assertTrue($result['is_first']); $this->assertSame($result['before'], $result['after']);
        $result = $this->runLifecycle(array('mode' => 'invalid_option'));
        $this->assertFalse($result['result']); $this->assertSame('corrupt', $result['stored']);
    }
    /** @dataProvider oneDisabledTracker */
    public function test_disabled_tracker_notice_identifies_the_disabled_feature($profiler, $curl, $message): void {
        $result = $this->runLifecycle(array('mode' => 'notice', 'enabled' => $profiler, 'curl_enabled' => $curl, 'dismissed' => false));
        $this->assertStringContainsString($message, $result['notice']);
    }
    public static function oneDisabledTracker(): array { return array(array(false, true, 'Performance Monitor is disabled'), array(true, false, 'External Requests tracker is disabled')); }
    public function test_translations_load_from_plugin_language_directory_on_disk(): void {
        $result = $this->runLifecycle(array('mode' => 'translation'));
        $this->assertSame('sitepulse', $result['domains'][0][0]);
        $this->assertSame($result['expected'], $result['domains'][0][1]);
        $this->assertStringNotContainsString('https://', $result['domains'][0][1]);
    }
    public function test_uninstall_requires_wordpress_explicit_uninstall_flag(): void {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/lifecycle.php', array('mode' => 'uninstall_guard'));
        $this->assertSame(0, $result['status']); $this->assertSame('', $result['output']);
    }
}
