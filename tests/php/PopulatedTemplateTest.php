<?php
require_once __DIR__ . '/Support/TemplateData.php';
require_once __DIR__ . '/Support/Database.php';
/** @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class PopulatedTemplateTest extends Sitepulse_Test_Case {
    private function render($file, array $data): string {
        extract($data, EXTR_SKIP); ob_start();
        try { require SITEPULSE_PATH . 'templates/' . $file . '.php'; return ob_get_contents(); }
        finally { ob_end_clean(); }
    }
    public static function activityViews(): array {
        return array(array('easy/views/resource-load', 'sample-0'), array('easy/views/api-monitor', 'api.example.test'), array('easy/views/performance', 'Fixture Plugin 10'));
    }
    /** @dataProvider activityViews */
    public function test_populated_activity_views_show_samples_and_measurements($view, $expected): void {
        $data = sitepulse_test_seed_template_options();
        $html = $this->render($view, $data);
        $this->assertStringContainsString($expected, $html);
        $this->assertStringContainsString('ms', $html);
        if ($view === 'easy/views/api-monitor') { $this->assertStringNotContainsString('token=secret', $html); }
        if ($view === 'easy/views/performance') { $this->assertStringNotContainsString('Fixture Plugin 11', $html); }
    }
    public function test_resource_view_accepts_old_records_without_activity_identity(): void {
        $data = sitepulse_test_seed_template_options(); unset($data['stats'][0]['key']);
        $html = $this->render('easy/views/resource-load', $data);
        $this->assertStringContainsString('Unknown', $html);
        $this->assertStringContainsString('Inactive since', $html);
    }
    public function test_active_record_and_sidebar_error_badge_reflect_current_state(): void {
        $data = sitepulse_test_seed_template_options();
        $this->setStaticProperty(Sitepulse_Profiler::class, 'stats', array_column($data['stats'], null, 'key'));
        $html = $this->render('easy/views/resource-load', $data);
        $this->assertStringContainsString('sp-badge-success', $html);
        $this->assertMatchesRegularExpression('/sp-badge-success[^>]*>\s*Active/', $html);
        update_option('sitepulse_error_log', array('errors' => array(array('message' => 'Fixture error', 'timestamp' => time(), 'date' => gmdate('Y-m-d H:i:s'))), 'total_count' => 1));
        $html = $this->render('easy/partials/sidebar', $data);
        $this->assertStringContainsString('sp-nav-badge">1', $html);
        $this->assertStringContainsString('only-logo.png', $html);
    }
    public function test_security_view_renders_severities_remediation_and_escaped_stack_frames(): void {
        $data = sitepulse_test_seed_template_options();
        $data['fatal_count'] = 1;
        $data['vulnerabilities'] = array(
            array('title' => 'Unsafe <script>', 'severity' => 'critical', 'plugin_name' => 'Fixture', 'cve' => 'CVE-TEST', 'cvss_score' => '9.9', 'description' => str_repeat('description ', 20), 'patched' => true, 'patched_versions' => array('2.0'), 'references' => array('https://example.test/advisory')),
            array('title' => 'Upgrade needed', 'severity' => 'medium', 'remediation' => str_repeat('Update now ', 20)), array('title' => 'Low warning', 'severity' => 'low'), array('title' => 'High warning', 'severity' => 'high'));
        $data['last_vulnerability_check'] = '2026-01-01';
        $error = array('type' => 'Fatal Error', 'is_fatal' => true, 'message' => '<script>failure</script>', 'file' => WP_PLUGIN_DIR . '/fixture/main.php', 'line' => 12, 'date' => gmdate('Y-m-d H:i:s'), 'timestamp' => time(), 'call_stack' => array(array('class' => 'Fixture', 'type' => '::', 'function' => 'run', 'file' => WP_PLUGIN_DIR . '/fixture/main.php', 'line' => 9), array('function' => 'include')));
        update_option('sitepulse_error_log', array('errors' => array($error), 'total_count' => 1, 'last_error_date' => $error['date']));
        $html = $this->render('easy/views/security', $data);
        $this->assertStringContainsString('CVE-TEST', $html);
        $this->assertStringContainsString('2.0', $html);
        $this->assertStringContainsString('Fixture::', $html);
        $this->assertStringNotContainsString('<script>failure', $html);
    }
    public static function diskStates(): array { return array(array(null, "hasn&#039;t run"), array(false, 'FAIL'), array(true, 'Average Write Speed')); }
    /** @dataProvider diskStates */
    public function test_system_view_displays_storage_outcomes_and_branding($success, $expected): void {
        $data = sitepulse_test_seed_template_options();
        $GLOBALS['wpdb'] = new Sitepulse_Test_Database();
        if ($success === null) { unset($data['disk_write']); }
        else { $data['disk_write']['success'] = $success; $data['disk_write']['error'] = 'Read-only disk'; }
        Sitepulse_Whitelabel_Service::store_whitelabel_data(array('enabled' => true, 'plugin_name' => 'Agency Monitor'));
        $html = $this->render('easy/views/system', $data);
        $this->assertStringContainsString($expected, $html);
        $this->assertStringContainsString('Agency Monitor', $html);
        $this->assertStringContainsString('Fixture 6', $html);
    }
    public function test_performance_small_duration_uses_milliseconds(): void {
        $data = sitepulse_test_template_data(); $data['total_load_time'] = 250;
        $this->assertStringContainsString('250ms', $this->render('easy/views/performance', $data));
    }
    public static function cronStates(): array {
        return array('failing, with the reason' => array(true, 'wp cron failed for 3 hours', 'wp cron failed for 3 hours'),
            'failing, without a reason' => array(true, '', 'Automatic background tasks may not be running properly.'), 'working' => array(false, '', null));
    }
    /** @dataProvider cronStates */
    public function test_settings_warn_about_background_tasks_only_while_they_fail($failing, $description, $shown): void {
        $data = sitepulse_test_seed_template_options();
        $data['sitepulse_settings'] = Sitepulse_Settings::getInstance();
        $data['current_settings'] = $data['sitepulse_settings']->get_all_settings();
        $data['status_info'] = array('cron_failing' => $failing, 'cron_failure_description' => $description) + $data['sitepulse_settings']->get_status_info();
        $this->assertSame('Enabled', $data['status_info']['cron_status'], 'The status label of a WP-Cron that is on.');
        $html = $this->render('easy/views/settings', $data);
        $this->assertSame($failing ? 1 : 0, substr_count($html, '<span class="sp-badge sp-badge-danger">Issue</span>'));
        $this->assertSame($failing ? 1 : 0, substr_count($html, 'Background Task Issue Found'));
        if ($failing) { $this->assertStringContainsString('<span class="sp-text-xs" style="display:block;">' . $shown . '</span>', $html); }
    }

    public function test_settings_offer_the_email_modes_the_settings_accept_and_no_view_switch(): void {
        $data = sitepulse_test_seed_template_options();
        Sitepulse_Settings::getInstance()->update_settings(array('email_blocking_mode' => 'smtp_block'));
        $data['sitepulse_settings'] = Sitepulse_Settings::getInstance();
        $data['current_settings'] = $data['sitepulse_settings']->get_all_settings();
        $data['status_info'] = $data['sitepulse_settings']->get_status_info();
        $html = $this->render('easy/views/settings', $data);
        $this->assertStringContainsString('<label for="sp-easy-email-mode" class="sp-text-xs sp-fw-500 sp-mb-4" style="display:block;">Email Blocking Mode</label>', $html);
        $this->assertStringContainsString('<option value="sendmail_block" >Block WordPress wp_mail function (sendmail)</option>', $html);
        $this->assertStringContainsString('<option value="smtp_block"  selected="selected">Block SMTP plugins only</option>', $html);
        $this->assertStringContainsString('<option value="both" >Block both sendmail and SMTP</option>', $html);
        $this->assertSame(3, substr_count($html, '<option '));
        foreach (array('Interface Mode', 'Switch to Advanced', 'sp-sidebar-toggle-classic', 'simplified view') as $retired) { $this->assertStringNotContainsString($retired, $html); }
        $this->assertStringContainsString('sp-wizard-restart-btn', $html, 'The setup wizard can still be restarted.');
    }

    public function test_settings_render_without_the_settings_passed_in(): void {
        // The view reads the settings itself when they are not passed in.
        $html = $this->render('easy/views/settings', array());
        $this->assertSame(3, substr_count($html, '<option ')); $this->assertStringContainsString('<option value="sendmail_block"  selected="selected">', $html);
        $this->assertStringNotContainsString('Background Task Issue Found', $html);
    }
    public function test_plugin_activity_holds_every_row_and_shows_the_first_fifty(): void {
        $data = sitepulse_test_seed_template_options(); $row = $data['stats'][0]; $data['stats'] = array();
        // 53 callbacks, the slowest first once sorted.
        for ($i = 1; $i <= 53; $i++) { $data['stats'][] = array('key' => 'row-' . $i, 'source' => 'row-' . $i . '-plugin', 'load_ms' => 1000 - $i, 'avg_ms' => 10) + $row; }
        $html = $this->render('easy/views/resource-load', $data);
        $this->assertSame(53, preg_match_all('/<tr( hidden)?>\s*<td class="sp-text-xs sp-fw-500">row-(\d+)-plugin<\/td>/', $html, $rows));
        $this->assertSame(range(1, 53), array_map('intval', $rows[2]), 'Slowest first.');
        $this->assertSame(array_merge(array_fill(0, 50, ''), array_fill(0, 3, ' hidden')), $rows[1], 'The rows after the first fifty wait for "Show all".');
        $this->assertSame(1, substr_count($html, 'class="sp-btn sp-btn-outline sp-btn-sm sp-show-all-rows"')); $this->assertStringContainsString('Show all 53', $html);

        $data['stats'] = array_slice($data['stats'], 0, 50);
        $html = $this->render('easy/views/resource-load', $data);
        $this->assertSame(50, substr_count($html, '<tr>') - 1, 'Fifty rows and the header.'); $this->assertStringNotContainsString('hidden', $html); $this->assertStringNotContainsString('sp-show-all-rows', $html);
    }

    public function test_external_requests_name_the_calling_file_and_the_time_of_each_request(): void {
        $data = sitepulse_test_seed_template_options();
        update_option('timezone_string', 'UTC');
        $data['curl_events'] = array(
            array('ts' => gmmktime(15, 30, 0, 10, 4, 2026), 'elapsed' => 0.75, 'url' => 'https://rates.test/v2', 'origin' => 'Plugin: Rates', 'file' => 'wp-content/plugins/rates/<api>.php', 'line' => 41, 'code' => 200),
            // A record of an earlier version, or one whose origin was not found.
            array('elapsed' => 0.2, 'url' => 'https://old.test/', 'origin' => 'Unknown', 'file' => '(unknown)', 'line' => 0, 'code' => 0),
            array('elapsed' => 0.1, 'url' => 'https://bare.test/'),
        );
        $html = $this->render('easy/views/api-monitor', $data);
        $this->assertStringContainsString('<th>File</th>', $html); $this->assertStringContainsString('<th>Date</th>', $html);
        $this->assertStringContainsString('title="wp-content/plugins/rates/&lt;api&gt;.php:41">wp-content/plugins/rates/&lt;api&gt;.php:41</td>', $html);
        $this->assertStringContainsString('<td class="sp-text-xs sp-text-muted" style="white-space:nowrap;">Oct 4, 3:30 PM</td>', $html);
        $this->assertStringContainsString('title="(unknown)">(unknown)</td>', $html, 'No line number without a line.');
        $this->assertStringContainsString('title="">—</td>', $html, 'A record without a file.');
        $this->assertSame(2, substr_count($html, '<td class="sp-text-xs sp-text-muted" style="white-space:nowrap;">—</td>'), 'Records without a time.');
    }

    public function test_site_information_shows_the_branding_details_a_license_brought(): void {
        $data = sitepulse_test_seed_template_options(); $GLOBALS['wpdb'] = new Sitepulse_Test_Database();
        update_option('sitepulse_whitelabel', array('enabled' => true, 'plugin_name' => 'Agency Monitor', 'company_name' => 'Example <Agency>', 'logo_url' => 'https://example.test/logo.png', 'updated_at' => '2026-01-01 10:30:00'));
        $html = $this->render('easy/views/system', $data);
        $this->assertStringContainsString('<span class="sp-text-sm sp-fw-500">Company Name</span>', $html); $this->assertStringContainsString('<span class="sp-text-sm">Example &lt;Agency&gt;</span>', $html);
        $this->assertStringContainsString('<img src="https://example.test/logo.png" alt="Custom Logo" style="max-width:100px;max-height:50px;border-radius:4px;">', $html);
        $this->assertStringContainsString('<span class="sp-text-sm sp-fw-500">Last Updated</span>', $html); $this->assertStringContainsString('<span class="sp-text-sm">2026-01-01 10:30</span>', $html);

        // Branding with a name only, and a date that cannot be read.
        update_option('sitepulse_whitelabel', array('enabled' => true, 'plugin_name' => 'Agency Monitor', 'updated_at' => 'not a date'));
        $html = $this->render('easy/views/system', $data);
        $this->assertStringContainsString('Agency Monitor', $html);
        foreach (array('Company Name', 'Custom Logo', 'Last Updated') as $absent) { $this->assertStringNotContainsString($absent, $html); }

        update_option('sitepulse_whitelabel', array('enabled' => false, 'company_name' => 'Example Agency'));
        $html = $this->render('easy/views/system', $data);
        $this->assertStringContainsString('Custom branding is not enabled.', $html); $this->assertStringNotContainsString('Example Agency', $html);
    }
}
