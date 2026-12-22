<?php
require_once __DIR__ . '/Support/LocalFilesystem.php';
require_once __DIR__ . '/Support/Database.php';
require_once __DIR__ . '/Support/PresentationWordPress.php';
require_once __DIR__ . '/Support/TemplateData.php';

/**
 * Real templates/controllers render in fresh requests because they use require_once.
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class TemplateRenderingTest extends Sitepulse_Test_Case {
    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_filesystem'] = new Sitepulse_Test_Local_Filesystem();
        $GLOBALS['wpdb'] = new Sitepulse_Test_Database();
        $GLOBALS['timestart'] = null;
        Sitepulse_Test_WP::$screen = (object) array('id' => 'toplevel_page_wpsp_sitepulse');
        update_option('admin_email', 'admin@example.test');
        update_option('date_format', 'Y-m-d'); update_option('time_format', 'H:i');
        Sitepulse_Easy_Mode::init();
    }

    private function render(callable $render): string {
        ob_start();
        try { $render(); return ob_get_contents(); }
        finally { ob_end_clean(); }
    }

    public static function screens(): array {
        $rows = array();
        // Every screen, for someone who never chose a view and for someone who had chosen the retired Advanced view.
        foreach (array('no stored choice' => null, 'had the Advanced view' => '0') as $label => $stored) {
            foreach (array('home' => 'Dashboard', 'performance' => 'Performance', 'security' => 'Security', 'system' => 'Site Info', 'resource-load' => 'Plugin Activity', 'insights' => 'PageSpeed', 'api-monitor' => 'External Requests', 'settings' => 'Settings') as $view => $name) {
                $rows[$label . ', view ' . $view] = array($stored, array('page' => 'wpsp_sitepulse', 'sp_view' => $view), 'render_dashboard_section', $name);
            }
            foreach (array('render_resource_load' => array('wpsp_sitepulse_resource_load', 'Plugin Activity'), 'render_curl_api' => array('wpsp_sitepulse_curl_api', 'External Requests'),
                'render_page_sitepulse_settings' => array('wpsp_sitepulse_settings', 'Settings'), 'render_page_analysis' => array('wpsp_sitepulse_page_analysis', 'Page Analysis')) as $method => $page) {
                $rows[$label . ', menu page ' . $page[0]] = array($stored, array('page' => $page[0]), $method, $page[1]);
            }
        }
        return $rows;
    }

    /** @dataProvider screens */
    public function test_every_admin_screen_renders_the_dashboard_without_warnings($stored, $query, $method, $name): void {
        if (null !== $stored) { update_user_meta(1, 'sitepulse_easy_mode', $stored); }
        $_GET = $query;
        $html = $this->render(array(new Sitepulse_Backend(new Sitepulse_Plugin()), $method));
        $this->assertStringContainsString('SitePulse', $html);
        $this->assertNotEmpty(trim(strip_tags($html)));
        $this->assertStringContainsString('<div class="sp-easy-shell">', $html);
        $this->assertStringContainsString('&nbsp;/&nbsp;' . "\n\t\t\t" . '<strong>' . $name . '</strong>', $html, 'The top bar names the screen.');
        // Nothing of the retired Advanced view is left, and nothing offers to switch to it.
        foreach (array('sp-dashboard container-fluid', 'sitepulse_header', 'sp-toggle-view', 'sp-new-experience-cta', 'sp-sidebar-toggle-classic', 'Advanced View', 'Switch to Advanced') as $retired) {
            $this->assertStringNotContainsString($retired, $html);
        }
        // Only someone who had chosen that view is told that it was retired.
        $this->assertSame('0' === $stored ? 1 : 0, substr_count($html, 'class="sp-alert sp-alert-info sp-mb-16 sp-note sp-advanced-retired-note"'));
        $this->assertSame('0' === $stored ? 1 : 0, substr_count($html, 'The Advanced view has been retired'));
        $this->assertSame('0' === $stored ? 1 : 0, substr_count($html, 'class="sp-btn sp-btn-outline sp-btn-sm sp-note-dismiss" data-action="sitepulse_toggle_easy_mode">Got it</button>'));
    }

    public function test_onboarding_render_outputs_wizard_and_configuration_controls(): void {
        $html = $this->render(array(new Sitepulse_Onboarding(), 'render_onboarding_page'));
        $this->assertStringContainsString('sitepulse-onboarding', $html);
        $this->assertStringContainsString('class="onboarding-checkup"', $html);
        $this->assertStringContainsString('Performance Monitor', $html); $this->assertStringNotContainsString('LoadSentinel', $html);
        // Two steps: tracking, then the first check-up. There is no dashboard to choose.
        $this->assertSame(2, substr_count($html, '<li class="stepper-step')); $this->assertSame(2, preg_match_all('/<div class="onboarding-step( active)?" data-step="/', $html));
        $this->assertStringContainsString('<div class="onboarding-step active" data-step="1">', $html); $this->assertStringContainsString('<div class="onboarding-step" data-step="2">', $html);
        $this->assertStringContainsString('Two quick steps, and you will know what slows your site down.', $html);
        foreach (array('view-mode', 'data-view=', 'onboarding_view_mode', 'Advanced', 'data-step="3"') as $retired) { $this->assertStringNotContainsString($retired, $html); }
    }

    public static function focusedViews(): array { return array(array('render_resource_load'), array('render_curl_api')); }
    /** @dataProvider focusedViews */
    public function test_site_wide_lists_show_collected_records_and_point_to_page_analysis($method): void {
        $data = sitepulse_test_seed_template_options(); update_option('sitepulse_curl_api_events', $data['curl_events']);
        $_GET = array('page' => $method === 'render_curl_api' ? 'wpsp_sitepulse_curl_api' : 'wpsp_sitepulse_resource_load');
        $html = $this->render(array(new Sitepulse_Backend(new Sitepulse_Plugin()), $method));
        $this->assertStringContainsString('href="https://example.test/wp-admin/admin.php?page=wpsp_sitepulse_page_analysis"', $html);
        $this->assertStringContainsString('sample', strtolower($html)); $this->assertStringNotContainsString('Single Mode', $html);
        $this->assertSame(array($method === 'render_curl_api' ? 'api-monitor' : 'resource-load'), get_user_meta(1, 'sitepulse_getting_started_visited', true));
    }

    public static function settingsSubmissions(): array { return array('settings menu page, valid' => array('render_page_sitepulse_settings', true), 'settings menu page, invalid nonce' => array('render_page_sitepulse_settings', false), 'settings view, valid' => array('render_dashboard_section', true), 'settings view, invalid nonce' => array('render_dashboard_section', false)); }
    /** @dataProvider settingsSubmissions */
    public function test_settings_screen_saves_the_form_and_says_so($method, $valid): void {
        $_GET = 'render_dashboard_section' === $method ? array('page' => 'wpsp_sitepulse', 'sp_view' => 'settings') : array('page' => 'wpsp_sitepulse_settings');
        $_POST = array('submit' => 'Save', 'sitepulse_settings_nonce' => $valid ? wp_create_nonce('sitepulse_settings_action') : 'invalid', 'sitepulse_external_api_enabled' => 'on', 'sitepulse_email_blocking_mode' => 'both');
        $html = $this->render(array(new Sitepulse_Backend(new Sitepulse_Plugin()), $method));
        $this->assertSame($valid ? 1 : 0, substr_count($html, 'Settings saved successfully!'));
        // The select offers the modes the settings accept, and shows the one that is saved.
        $saved = $valid ? 'both' : 'sendmail_block';
        $this->assertSame($saved, Sitepulse_Settings::getInstance()->get_all_settings()['email_blocking_mode']);
        $this->assertSame(1, preg_match_all('/<option value="([a-z_]+)"[^>]*selected[^>]*>/', $html, $selected)); $this->assertSame(array($saved), $selected[1]);
        $this->assertSame(array('sendmail_block', 'smtp_block', 'both'), array_keys(Sitepulse_Settings::getInstance()->get_email_blocking_modes()));
        foreach (Sitepulse_Settings::getInstance()->get_email_blocking_modes() as $mode => $label) { $this->assertMatchesRegularExpression('/<option value="' . $mode . '"[^>]*>' . preg_quote($label, '/') . '<\/option>/', $html); }
        foreach (array('value="all"', 'value="non-admin"') as $unknown) { $this->assertStringNotContainsString($unknown, $html, 'A mode the settings do not accept is not offered.'); }
    }

    public function test_invalid_view_falls_back_to_home(): void {
        $html = $this->render(static function () { Sitepulse_Easy_Mode::render('nonexistent'); });
        $this->assertStringContainsString('sp-easy-shell', $html);
        $this->assertStringContainsString('<strong>Dashboard</strong>', $html);
    }

    public function test_settings_api_renders_the_registered_dashboard_for_someone_who_had_the_advanced_view(): void {
        update_user_meta(1, 'sitepulse_easy_mode', '0'); $_GET = array('page' => 'wpsp_sitepulse');
        $backend = new Sitepulse_Backend(new Sitepulse_Plugin());
        $backend->register_settings();
        $html = $this->render(array($backend, 'render_page_sitepulse'));
        $this->assertStringContainsString('sp-easy-shell', $html); $this->assertStringNotContainsString('sp-dashboard container-fluid', $html);
    }

    public function test_dashboard_says_why_a_diagnostic_failed_and_that_a_scan_is_queued(): void {
        // Both are stored options: they have to reach the view through the controller and the renderer's list of variables.
        update_option('sitepulse_ai_diagnostic_status', 'failed'); update_option('sitepulse_ai_diagnostic_error', 'Providers <b>failed</b>');
        update_option('sitepulse_vulnerability_scan_queued_at', '2026-10-04 12:00:00');
        $_GET = array('page' => 'wpsp_sitepulse');
        $html = $this->render(array(new Sitepulse_Backend(new Sitepulse_Plugin()), 'render_dashboard_section'));
        $this->assertStringContainsString('Diagnostic Failed', $html);
        $this->assertSame(1, substr_count($html, '<strong>Reason:</strong> Providers &lt;b&gt;failed&lt;/b&gt;'));
        $this->assertStringContainsString('Vulnerability scan in progress', $html); $this->assertStringNotContainsString('Not scanned yet', $html);
    }

    /** @dataProvider wizardReminders */
    public function test_a_skipped_wizard_is_offered_again_inside_the_dashboard($skipped, $dismissed, $shown): void {
        // SitePulse screens remove wp-admin notices, so the reminder is part of the dashboard.
        update_option('sitepulse_onboarding_dismissed', $skipped); if ($dismissed) { update_user_meta(1, 'sitepulse_onboarding_notice_dismissed', true); }
        $_GET = array('page' => 'wpsp_sitepulse', 'sp_view' => 'performance');
        $html = $this->render(array(new Sitepulse_Backend(new Sitepulse_Plugin()), 'render_dashboard_section'));
        $this->assertSame($shown ? 1 : 0, substr_count($html, 'class="sp-alert sp-alert-info sp-mb-16 sp-note sp-wizard-reminder"'));
        $this->assertSame($shown ? 1 : 0, substr_count($html, 'Want to get started with SitePulse? Run the <a href="https://example.test/wp-admin/admin.php?page=wpsp_sitepulse_onboarding">setup wizard</a> to configure the plugin.'));
        $this->assertSame($shown ? 1 : 0, substr_count($html, 'class="sp-btn sp-btn-outline sp-btn-sm sp-note-dismiss" data-rest="sitepulse/v1/onboarding_notice/dismiss">Dismiss</button>'));
    }
    public static function wizardReminders(): array { return array('skipped' => array(true, false, true), 'skipped, dismissed' => array(true, true, false), 'not skipped' => array(false, false, false)); }

    /** @dataProvider resetNotes */
    public function test_dashboard_says_which_switches_the_update_turned_off_until_the_note_is_dismissed($stored, $title): void {
        if (null !== $stored) { update_option('sitepulse_blocking_reset', $stored); }
        $_GET = array('page' => 'wpsp_sitepulse', 'sp_view' => 'security');
        $html = $this->render(array(new Sitepulse_Backend(new Sitepulse_Plugin()), 'render_dashboard_section'));
        $this->assertSame(null === $title ? 0 : 1, substr_count($html, 'class="sp-alert sp-alert-warning sp-mb-16 sp-note sp-blocking-reset-note"'));
        if (null === $title) { $this->assertStringNotContainsString('never applied them', $html); return; }
        $this->assertMatchesRegularExpression('/<strong>\s*' . preg_quote($title, '/') . '\s*<\/strong>/', $html);
        $this->assertStringContainsString('never applied them, so this site kept sending email and running its scheduled tasks.', $html);
        $this->assertStringContainsString('href="https://example.test/wp-admin/admin.php?page=wpsp_sitepulse&amp;sp_view=settings">Settings</a>', $html);
        $this->assertStringContainsString('class="sp-btn sp-btn-outline sp-btn-sm sp-note-dismiss" data-rest="sitepulse/v1/blocking_note/dismiss">Got it</button>', $html);
    }
    public static function resetNotes(): array {
        return array('email' => array(array('email'), 'Email Blocking was switched off'), 'cron' => array(array('cron'), 'Pause Background Tasks was switched off'),
            'both' => array(array('cron', 'email'), 'Email Blocking was switched off, Pause Background Tasks was switched off'),
            'nothing was on' => array(null, null), 'dismissed' => array(array(), null), 'a value that is not a list of switches' => array('email<script>', null));
    }

    public static function pageSpeedStrategies(): array { return array(array('desktop', .8), array('mobile', 75)); }
    /** @dataProvider pageSpeedStrategies */
    public function test_dashboard_reads_stored_pagespeed_strategy_and_score($strategy, $score): void {
        $_GET = array('page' => 'wpsp_sitepulse', 'sp_view' => 'insights');
        update_option('sitepulse_pagespeed_report', array('has_data' => true, $strategy => array('scores' => array('performance' => $score))));
        $html = $this->render(array(new Sitepulse_Backend(new Sitepulse_Plugin()), 'render_dashboard_section'));
        $this->assertStringContainsString('data-score="' . ($score <= 1 ? round($score * 100) : $score) . '"', $html);
    }
}
