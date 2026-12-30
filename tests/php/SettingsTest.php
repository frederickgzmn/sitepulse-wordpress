<?php
final class SettingsTest extends Sitepulse_Test_Case {
    protected function setUp(): void {
        parent::setUp();
        // A site whose stored data is up to date; WordPress has hooked its start of WP-Cron.
        update_option('sitepulse_schema_version', 3); add_action('init', 'wp_cron');
    }
    /** Whether page loads start WP-Cron. */
    private function startsCron(): bool { return false !== has_action('init', 'wp_cron'); }
    /** WordPress's mailer as wp_mail() hands it to phpmailer_init, with one recipient. */
    private function mailer() {
        return new class { public $to = array('somebody@example.test'); public function clearAllRecipients() { $this->to = array(); } };
    }
    /** What WordPress does with a mail: [answer of pre_wp_mail (null = send it), the mail as plugins that replace wp_mail() get it, recipients left for the mailer]. */
    private function mail(): array {
        $mail = array('to' => 'somebody@example.test', 'subject' => 'hello'); $mailer = $this->mailer();
        do_action('phpmailer_init', $mailer);
        return array(apply_filters('pre_wp_mail', null, $mail), apply_filters('wp_mail', $mail), $mailer->to);
    }
    private const SENT = array(null, array('to' => 'somebody@example.test', 'subject' => 'hello'), array('somebody@example.test'));
    private const BLOCKED = array(false, array('to' => 'somebody@example.test', 'subject' => 'hello'), array());
    public function test_defaults_preserve_email_and_cron_and_allow_external_api(): void {
        $settings = new Sitepulse_Settings();
        $this->assertFalse($settings->is_email_blocking_enabled()); $this->assertFalse($settings->is_cron_disabled()); $this->assertTrue($settings->is_external_api_enabled());
        $settings->maybe_apply_settings();
        $this->assertSame(self::SENT, $this->mail());
        $this->assertTrue($this->startsCron());
    }
    public function test_switches_are_applied_as_soon_as_the_settings_exist_even_after_init(): void {
        update_option('sitepulse_settings', array('email_blocking_enabled' => true, 'cron_disabled' => true));
        // Before init: applied when init runs, ahead of WordPress's own start of WP-Cron.
        $early = new Sitepulse_Settings();
        $this->assertSame(5, has_action('init', array($early, 'maybe_apply_settings'))); $this->assertSame(self::SENT, $this->mail());
        do_action('init');
        $this->assertSame(self::BLOCKED, $this->mail()); $this->assertFalse($this->startsCron());
        // After init: applied at once.
        $early->update_settings(array('email_blocking_enabled' => false, 'cron_disabled' => false)); $this->assertSame(self::SENT, $this->mail()); $this->assertTrue($this->startsCron());
        update_option('sitepulse_settings', array('email_blocking_enabled' => true, 'cron_disabled' => true));
        $late = new Sitepulse_Settings();
        $this->assertFalse(has_action('init', array($late, 'maybe_apply_settings'))); $this->assertSame(self::BLOCKED, $this->mail()); $this->assertFalse($this->startsCron());
    }
    public function test_switches_stored_by_a_version_that_never_applied_them_wait_for_the_update(): void {
        // Before 1.5.3 the switches were saved and shown as on, and did nothing.
        update_option('sitepulse_schema_version', 2);
        update_option('sitepulse_settings', array('email_blocking_enabled' => true, 'email_blocking_mode' => 'both', 'cron_disabled' => true, 'external_api_enabled' => false));
        $settings = new Sitepulse_Settings(); $settings->maybe_apply_settings();
        $this->assertSame(self::SENT, $this->mail(), 'Mail keeps flowing until the update has run.'); $this->assertTrue($this->startsCron());
        $this->assertSame(array(), Sitepulse_Settings::reset_note());

        // The update switches off what was on, and remembers it for the note.
        $this->assertSame(array('email', 'cron'), $settings->switch_off_never_applied());
        $stored = get_option('sitepulse_settings');
        $this->assertFalse($stored['email_blocking_enabled']); $this->assertFalse($stored['cron_disabled']);
        $this->assertSame('both', $stored['email_blocking_mode'], 'The chosen mode is kept for when it is switched on again.'); $this->assertFalse($stored['external_api_enabled']);
        $this->assertSame(array('email', 'cron'), Sitepulse_Settings::reset_note());
        update_option('sitepulse_schema_version', 3);
        $updated = new Sitepulse_Settings(); $updated->maybe_apply_settings(); $this->assertSame(self::SENT, $this->mail()); $this->assertTrue($this->startsCron());

        // Switched on again by the administrator, it works.
        $updated->update_settings(array('email_blocking_enabled' => true)); $this->assertSame(self::BLOCKED, $this->mail());
    }
    /** @dataProvider neverApplied */
    public function test_only_the_switches_that_were_on_are_named_in_the_note($email, $cron, $expected): void {
        update_option('sitepulse_settings', array('email_blocking_enabled' => $email, 'cron_disabled' => $cron));
        $this->assertSame($expected, (new Sitepulse_Settings())->switch_off_never_applied());
        $this->assertSame($expected, Sitepulse_Settings::reset_note()); $this->assertSame((bool) $expected, array_key_exists('sitepulse_blocking_reset', Sitepulse_Test_WP::$options));
    }
    public static function neverApplied(): array { return array('email' => array(true, false, array('email')), 'cron' => array(false, true, array('cron')), 'neither' => array(false, false, array())); }
    /** @dataProvider emailModes */
    public function test_email_mode_selectively_installs_and_removes_blocking_hooks($mode, $blocks_mail, $blocks_smtp): void {
        $settings = new Sitepulse_Settings();
        $settings->set_email_blocking_mode($mode); $settings->set_email_blocking_enabled(true); $settings->maybe_apply_settings();
        // WordPress stops a mail only through pre_wp_mail; the wp_mail filter always keeps the mail it was given.
        $this->assertSame($blocks_mail ? self::BLOCKED : self::SENT, $this->mail());
        $this->assertSame($blocks_smtp ? false : 'smtp', apply_filters('wp_mail_smtp_get_mailer', 'smtp'));
        $this->assertSame($blocks_smtp ? array() : array('host' => 'smtp.test'), apply_filters('wp_mail_smtp_providers_smtp_get_options', array('host' => 'smtp.test')));
        $settings->set_email_blocking_enabled(false);
        $this->assertSame(self::SENT, $this->mail()); $this->assertSame('smtp', apply_filters('wp_mail_smtp_get_mailer', 'smtp'));
    }
    public static function emailModes(): array { return array(array('sendmail_block', true, false), array('smtp_block', false, true), array('both', true, true)); }
    public function test_blocked_mail_leaves_the_mailer_of_an_older_wordpress_without_recipients(): void {
        // WordPress before 5.7 has no pre_wp_mail: its mailer refuses a mail without recipients.
        $settings = new Sitepulse_Settings(); $mailer = $this->mailer();
        $settings->clear_mail_recipients($mailer); $this->assertSame(array(), $mailer->to);
        // Something that is not a mailer is left alone.
        $settings->clear_mail_recipients(null); $other = new stdClass(); $other->to = array('kept@example.test');
        $settings->clear_mail_recipients($other); $this->assertSame(array('kept@example.test'), $other->to);
    }
    public function test_switching_mode_removes_previous_hooks_and_invalid_mode_preserves_settings(): void {
        $settings = new Sitepulse_Settings(); $settings->set_email_blocking_enabled(true); $settings->maybe_apply_settings();
        $this->assertSame(self::BLOCKED, $this->mail());
        $settings->set_email_blocking_mode('smtp_block');
        $this->assertSame(self::SENT, $this->mail()); $this->assertFalse(apply_filters('wp_mail_smtp_get_mailer', 'smtp'));
        $this->assertFalse($settings->set_email_blocking_mode('invalid')); $this->assertSame('smtp_block', $settings->get_email_blocking_mode());
    }
    public function test_cron_pause_keeps_page_loads_from_starting_wp_cron_and_resuming_restores_it(): void {
        $settings = new Sitepulse_Settings(); $settings->maybe_apply_settings(); $settings->set_cron_disabled(true);
        $this->assertFalse($this->startsCron());
        // The request WordPress sends to wp-cron.php is left as it is: a server cron job still runs the tasks.
        $this->assertSame(array('url' => 'cron'), apply_filters('cron_request', array('url' => 'cron')));
        $settings->set_cron_disabled(true); $this->assertFalse($this->startsCron(), 'Pausing twice changes nothing.');
        $settings->set_cron_disabled(false); $this->assertTrue($this->startsCron());
    }
    public function test_resuming_does_not_hook_wp_cron_where_wordpress_had_not(): void {
        // WordPress does not hook wp_cron while it is running the scheduled tasks themselves.
        remove_action('init', 'wp_cron');
        $settings = new Sitepulse_Settings(); $settings->maybe_apply_settings(); $settings->set_cron_disabled(true); $settings->set_cron_disabled(false);
        $this->assertFalse($this->startsCron());
    }
    public function test_batch_update_sanitizes_and_ignores_unknown_keys_without_discarding_other_settings(): void {
        update_option('sitepulse_settings', array('custom_extension' => 'preserved'));
        $settings = new Sitepulse_Settings();
        $this->assertTrue($settings->update_settings(array('email_blocking_enabled' => 1, 'email_blocking_mode' => 'both', 'external_api_enabled' => 0, 'recovery_mode_email_addresses' => '<b>admin@example.test</b>', 'unknown' => 'ignored')));
        $stored = get_option('sitepulse_settings');
        $this->assertTrue($stored['email_blocking_enabled']); $this->assertFalse($stored['external_api_enabled']);
        $this->assertSame('admin@example.test', $stored['recovery_mode_email_addresses']); $this->assertSame('preserved', $stored['custom_extension']); $this->assertArrayNotHasKey('unknown', $stored);
        $this->assertFalse($settings->update_settings(array('unknown' => true, 'email_blocking_mode' => 'bad')));
    }
    public function test_reset_deactivate_and_uninstall_release_hooks_and_handle_persisted_settings(): void {
        $settings = new Sitepulse_Settings(); $settings->update_settings(array('email_blocking_enabled' => true, 'cron_disabled' => true)); $settings->maybe_apply_settings();
        $settings->cleanup_on_deactivate();
        $this->assertFalse($settings->is_email_blocking_enabled()); $this->assertFalse($settings->is_cron_disabled()); $this->assertSame(self::SENT, $this->mail());
        $settings->set_external_api_enabled(false); $settings->reset_all_settings(); $this->assertTrue($settings->is_external_api_enabled());
        $settings->cleanup_on_uninstall(); $this->assertArrayNotHasKey('sitepulse_settings', Sitepulse_Test_WP::$options);
    }
    /** @dataProvider overdueCases */
    public function test_cron_failure_reports_the_oldest_overdue_event($age, $failing, $fragment): void {
        Sitepulse_Test_WP::$cron = array(time() - $age => array('job' => array()));
        $info = (new Sitepulse_Settings())->get_cron_failure_info();
        $this->assertSame($failing, $info['failing']);
        if ($failing) { $this->assertSame('wp_cron', $info['source']); $this->assertStringContainsString($fragment, $info['description']); }
    }
    public static function overdueCases(): array { return array(array(-300, false, ''), array(300, false, ''), array(900, true, '15 minutes'), array(7200, true, '2 hours'), array(172800, true, '2 days')); }
    public function test_intentionally_disabled_cron_is_not_reported_as_failed(): void {
        Sitepulse_Test_WP::$cron = array(time() - 90000 => array('job' => array())); $settings = new Sitepulse_Settings(); $settings->set_cron_disabled(true);
        $this->assertSame(array('failing' => false), $settings->get_cron_failure_info());
    }
}
