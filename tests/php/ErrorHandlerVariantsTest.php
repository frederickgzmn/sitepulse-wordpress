<?php
require_once __DIR__ . '/Support/SubprocessCoverage.php';
final class ErrorHandlerVariantsTest extends Sitepulse_Test_Case {
    private function variant($mode): array { return sitepulse_test_subprocess($this, __DIR__ . '/fixtures/error-handler-variants.php', array('mode' => $mode)); }
    public function test_error_handler_does_not_execute_without_wordpress(): void { $result = $this->variant('guard'); $this->assertSame(0, $result['status']); $this->assertSame('', $result['output']); }
    public function test_init_preserves_previous_handlers_and_is_idempotent(): void {
        $result = $this->variant('previous_handlers'); $this->assertSame(0, $result['status'], $result['error']); $data = json_decode($result['output'], true); $this->assertIsArray($data, $result['output']);
        $this->assertCount(1, $data['errors']); $this->assertSame('Chained warning', $data['errors'][0]['message']); $this->assertSame(array('Chained exception'), $data['exceptions']); $this->assertCount(1, $data['mail']); $this->assertSame(array('wp_fatal_error_handler_enabled' => false, 'wp_fatal_error_handler_email' => false, 'wp_mail' => false), $data['hooks'], 'WordPress keeps its own fatal error page and recovery mail.');
    }
    public function test_fatal_shutdown_logs_actual_engine_error_and_notifies_recovery_address(): void {
        $result = $this->variant('fatal_shutdown'); $this->assertSame(255, $result['status'], $result['error']); $data = json_decode($result['output'], true); $this->assertIsArray($data, $result['output']);
        $this->assertSame(1, $data['log']['total_count']); $this->assertTrue($data['log']['errors'][0]['is_fatal']); $this->assertStringContainsString('Cannot redeclare', $data['log']['errors'][0]['message']);
        $this->assertSame('recovery@example.test', $data['mail'][0]['to']);
        Sitepulse_Error_Handler::set_recovery_email('recovery@example.test');
        $this->assertStringContainsString('Fatal Error', $data['mail'][0]['subject']);
    }
    public function test_exceptions_reach_wordpress_fatal_error_check_and_are_logged_once(): void {
        $result = $this->variant('scraping_exception'); $this->assertSame(255, $result['status'], $result['error']); $data = json_decode($result['output'], true); $this->assertIsArray($data, $result['output']);
        $this->assertSame(E_ERROR, $data['last']['type'], 'WordPress reads the error PHP reports at shutdown.'); $this->assertStringContainsString('Uncaught Error: Call to undefined function sitepulse_removed_function()', $data['last']['message']);
        $this->assertSame(1, $data['log']['total_count']); $this->assertSame('Fatal Error', $data['log']['errors'][0]['type']); $this->assertTrue($data['log']['errors'][0]['is_fatal']); $this->assertCount(1, $data['mail']);
    }
    public function test_uncaught_exception_stays_a_fatal_error_for_wordpress_and_is_logged_once_with_its_trace(): void {
        $result = $this->variant('uncaught_exception'); $this->assertSame(255, $result['status'], $result['error']); $data = json_decode($result['output'], true); $this->assertIsArray($data, $result['output']);
        $this->assertSame(E_ERROR, $data['last']['type'], 'Without a fatal error at shutdown WordPress shows a blank page instead of its critical error page.'); $this->assertStringContainsString('Uncaught Error: Call to undefined function sitepulse_removed_function()', $data['last']['message']);
        $this->assertSame(1, $data['log']['total_count']); $this->assertCount(1, $data['log']['errors']); $this->assertSame('Uncaught Exception', $data['log']['errors'][0]['type']); $this->assertTrue($data['log']['errors'][0]['is_fatal']);
        $this->assertCount(1, $data['mail']); $this->assertStringContainsString('PHP Exception', $data['mail'][0]['subject']);
    }
    public function test_syntax_error_in_an_included_file_reaches_wordpress_at_that_file_and_is_logged_once(): void {
        $result = $this->variant('uncaught_parse_error'); $this->assertSame(255, $result['status'], $result['error']); $data = json_decode($result['output'], true); $this->assertIsArray($data, $result['output']);
        $this->assertIsArray($data['last'], 'PHP 7 reported nothing it could show when the syntax error was thrown again as it was.');
        $this->assertContains($data['last']['type'], array(E_ERROR, E_PARSE)); $this->assertStringContainsString('syntax error', $data['last']['message']);
        $this->assertSame($data['file'], $data['last']['file'], 'WordPress pauses the plugin or theme that owns this file in recovery mode.');
        $this->assertSame(1, $data['log']['total_count']); $this->assertSame('Uncaught Exception', $data['log']['errors'][0]['type']); $this->assertCount(1, $data['mail']);
    }
    public function test_syntax_error_on_a_page_wordpress_checks_is_reported_at_its_file_on_php_7_too(): void {
        $result = $this->variant('scraping_parse_error'); $this->assertSame(255, $result['status'], $result['error']); $data = json_decode($result['output'], true); $this->assertIsArray($data, $result['output']);
        $this->assertStringContainsString('syntax error', $data['last']['message'], 'PHP 7 reported "Exception thrown without a stack frame" when the syntax error was thrown again as it was.');
        $this->assertSame($data['file'], $data['last']['file']); $this->assertSame(1, $data['log']['total_count']);
    }
    public function test_exception_an_earlier_handler_gives_back_to_php_is_logged_once(): void {
        $result = $this->variant('earlier_handler_rethrows'); $this->assertSame(255, $result['status'], $result['error']); $data = json_decode($result['output'], true); $this->assertIsArray($data, $result['output']);
        $this->assertStringContainsString('Uncaught RuntimeException: Given back', $data['last']['message']);
        $this->assertSame(1, $data['log']['total_count']); $this->assertSame('Uncaught Exception', $data['log']['errors'][0]['type']); $this->assertCount(1, $data['mail']);
    }
    /** A request that ends while WordPress loads the plugins, before it has defined wp_mail(). */
    private function beforeWpMail($error, array $input = array()): array {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/error-handler-variants.php', array('mode' => 'before_wp_mail', 'error' => $error, 'exclude_functions' => array('wp_mail')) + $input);
        $data = json_decode($result['output'], true); $this->assertIsArray($data, $result['output'] . $result['error']);
        return $data + array('status' => $result['status']);
    }
    /** @dataProvider loadTimeFatals */
    public function test_fatal_error_while_plugins_load_is_mailed_when_the_request_is_over($error, $subject, $type): void {
        $data = $this->beforeWpMail($error); $this->assertSame(255, $data['status']);
        $this->assertCount(1, $data['mail'], 'WordPress defines wp_mail() after the plugins: the email used to be dropped.');
        $this->assertSame('recovery@example.test', $data['mail'][0]['to']); $this->assertStringContainsString($subject, $data['mail'][0]['subject']);
        $this->assertSame(1, $data['log']['total_count'], 'Logged once.'); $this->assertSame($type, $data['log']['errors'][0]['type']);
        $this->assertSame($data['now'], $data['notified_at'], 'The hourly limit counts from this email.'); $this->assertFalse($data['paused']);
        $this->assertContains($data['last']['type'], array(E_ERROR, E_COMPILE_ERROR), 'The request still ends with the fatal error WordPress reads.');
    }
    public static function loadTimeFatals(): array { return array('a fatal error PHP reports at shutdown' => array('compile', 'Fatal Error', 'Compile Error'), 'an uncaught exception' => array('exception', 'PHP Exception', 'Uncaught Exception')); }
    /** @dataProvider heldBackNotifications */
    public function test_fatal_error_while_plugins_load_sends_nothing_when_it_must_not(array $input, $loads_wp_mail, $why, $error = 'compile'): void {
        $data = $this->beforeWpMail($error, $input); $this->assertSame(255, $data['status']);
        $this->assertSame(array(), $data['mail'], $why); $this->assertSame($loads_wp_mail, $data['wp_mail_loaded'], $why);
        $this->assertSame(1, $data['log']['total_count'], 'The error is in the log either way.'); $this->assertTrue($data['log']['errors'][0]['is_fatal']);
        $this->assertSame(1, count($data['log']['errors']), 'Nothing that happened while the email was prepared is logged as a new error.');
    }
    public static function heldBackNotifications(): array {
        return array(
            'Pause Outgoing Emails is on' => array(array('paused' => true), true, 'Its hooks go in on init, which the request never reached: they are put in place before the email.'),
            'an email went out less than an hour ago' => array(array('cooldown' => true), false, 'Within the hourly limit nothing is loaded at all.'),
            'a page WordPress loads to test code' => array(array('scraping' => true), false, 'WordPress reports this error to the person who edits the code.'),
            'PHP reached the memory limit' => array(array('message' => 'Allowed memory size of 268435456 bytes exhausted (tried to allocate 20480 bytes)'), false, 'Loading more code could fail the same way.', 'last_error'),
            'the server ran out of memory' => array(array('message' => 'Out of memory (allocated 2097152) (tried to allocate 20480 bytes)'), false, 'Loading more code could fail the same way.', 'last_error'),
            'PHP reached the time limit' => array(array('message' => 'Maximum execution time of 30 seconds exceeded'), false, 'Loading more code could fail the same way.', 'last_error'),
            'the settings class did not load' => array(array('exclude_classes' => array('Sitepulse_Settings')), false, 'Without it SitePulse cannot tell whether outgoing email is paused.'),
            'pluggable.php cannot be read' => array(array('no_pluggable' => true), false, 'There is no wp_mail() to call.'),
            'sending throws on the half-loaded site' => array(array('mail_throws' => true), true, 'The exception stays inside the shutdown function.'),
        );
    }
    public function test_pause_outgoing_emails_is_in_place_before_a_late_notification(): void {
        $data = $this->beforeWpMail('compile', array('paused' => true)); $this->assertNotFalse($data['paused']); $this->assertSame(array(), $data['mail']);
    }
    public function test_only_the_first_fatal_error_of_a_request_waits_for_its_end(): void {
        $data = $this->beforeWpMail('two_errors'); $this->assertSame(255, $data['status']);
        $this->assertCount(1, $data['mail']); $this->assertStringContainsString('First error of the request', $data['mail'][0]['message']); $this->assertSame(2, $data['log']['total_count']);
    }
    public function test_waiting_notification_uses_the_wp_mail_wordpress_loaded_meanwhile(): void {
        $data = $this->beforeWpMail('wordpress_loaded_wp_mail'); $this->assertSame(0, $data['status']);
        $this->assertCount(1, $data['mail']); $this->assertStringContainsString('Reported before wp_mail() existed', $data['mail'][0]['message']);
    }
    public function test_shutdown_without_error_does_not_log_or_notify(): void {
        $result = $this->variant('shutdown_without_error'); $this->assertSame(0, $result['status']); $data = json_decode($result['output'], true); $this->assertFalse($data['log']); $this->assertSame(array(), $data['mail']);
    }
}
