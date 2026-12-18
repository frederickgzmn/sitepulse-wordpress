<?php
require_once __DIR__ . '/Support/RecentActivity.php';

/** Exercises the real API service; only WordPress HTTP and storage are doubled. */
final class ApiServiceTest extends Sitepulse_Test_Case {
    protected function setUp(): void {
        parent::setUp();
        $_SERVER['SERVER_ADDR'] = '192.0.2.25';
    }

    private function queue(array $body, int $status = 200): void {
        Sitepulse_Test_WP::$http_queue[] = array(
            'headers' => array('content-type' => 'application/json'),
            'body' => json_encode($body),
            'response' => array('code' => $status, 'message' => 'Fixture response'),
            'cookies' => array(), 'filename' => null,
        );
    }

    private function payload(int $index = 0): array {
        return json_decode(Sitepulse_Test_WP::$http_requests[$index]['args']['body'], true);
    }

    private function registered(): void {
        update_option('sitepulse_last_api_request', 1700000000);
        update_option('sitepulse_license_key', 'existing-license');
    }

    private function pending(): void {
        $this->registered();
        update_option('sitepulse_ai_diagnostic_status', 'pending');
        update_option('sitepulse_ai_diagnostic_report_id', 'report-42');
        update_option('sitepulse_ai_diagnostic_requested_at', '2026-10-01 10:15:00');
    }

    public function test_site_report_sends_identity_metrics_and_only_ten_recent_http_events(): void {
        update_option(SITEPULSE_PROFILER_KEY, array('init' => sitepulse_test_recent_stat(array('key' => 'init'), 250.0), 'last-week' => sitepulse_test_recent_stat(array('key' => 'last-week'), 3000.0, 1, 7 * DAY_IN_SECONDS)));
        $events = array(sitepulse_test_http_event(array('url' => 'https://old.test/'), 2 * DAY_IN_SECONDS));
        foreach (range(1, 14) as $i) { $events[] = sitepulse_test_http_event(array('url' => 'https://api.test/' . $i)); }
        update_option(SITEPULSE_CURL_API_KEY, $events);
        update_option('sitepulse_license_key', 'existing-license');
        $this->queue(array('license_key' => 'existing-license'));

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertTrue($result['success']);
        $request = Sitepulse_Test_WP::$http_requests[0];
        $this->assertSame('https://api.sitepulse.me/api/website/website-request', $request['url']);
        $this->assertSame('application/json', $request['args']['headers']['Content-Type']);
        $this->assertTrue($request['args']['sslverify']);
        $this->assertSame(30, $request['args']['timeout']);
        $payload = $this->payload();
        // Only activity of the last 24 hours is reported, with figures that cover that time.
        $this->assertSame(array('init'), array_column($payload['resources'], 'key'));
        // The dashboard's charts read a JSON array: the stored hash keys would make it an object.
        $this->assertStringContainsString('"resources":[{', Sitepulse_Test_WP::$http_requests[0]['args']['body']);
        $this->assertEquals(250.0, $payload['resources'][0]['load_ms']);
        $this->assertArrayNotHasKey('window_ms', $payload['resources'][0]);
        $this->assertSame(array_map(static function ($i) { return 'https://api.test/' . $i; }, range(5, 14)), array_column($payload['api_requests'], 'url'));
        $this->assertSame('existing-license', $payload['license_key']);
        $this->assertSame('192.0.2.25', $payload['ip_address']);
        $this->assertSame(home_url(), $payload['domain']);
        $this->assertArrayHasKey('theme', $payload['website_info']);
        $this->assertArrayHasKey('wp_version', $payload['website_info']);
        $this->assertSame(current_time('timestamp'), get_option('sitepulse_last_api_request'));
    }

    public function test_corrupt_metrics_become_empty_collections_and_unlicensed_payload_omits_license(): void {
        update_option(SITEPULSE_PROFILER_KEY, 'corrupt');
        update_option(SITEPULSE_CURL_API_KEY, false);
        $this->queue(array());
        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);
        $this->assertSame(array(), $this->payload()['resources']);
        $this->assertSame(array(), $this->payload()['api_requests']);
        $this->assertArrayNotHasKey('license_key', $this->payload());
    }

    /** @dataProvider licenseResponses */
    public function test_license_response_formats_replace_stored_key(array $body, string $expected): void {
        update_option('sitepulse_license_key', 'old-key');
        $this->queue($body);
        $result = Sitepulse_Api_Service::send_website_data();
        $this->assertTrue($result['success']);
        $this->assertSame($expected, get_option('sitepulse_license_key'));
        $this->assertSame($expected, $result['license_key']);
    }

    public static function licenseResponses(): array {
        return array(
            'new object takes precedence' => array(array('new_license' => array('license_key' => '<b>new-key</b>'), 'license_key' => 'stale'), 'new-key'),
            'direct key' => array(array('license_key' => 'direct-key'), 'direct-key'),
            'legacy new license string' => array(array('new_license' => 'legacy-new'), 'legacy-new'),
            'legacy license string' => array(array('license' => 'legacy-key'), 'legacy-key'),
        );
    }

    public function test_success_persists_license_metadata_and_decodable_reports(): void {
        $this->queue(array(
            'new_license' => array('license_key' => 'new-key', 'type' => '<b>free</b>', 'status' => 'active', 'generated_at' => '2026-10-01'),
            'pagespeed_report' => array('score' => 88),
            'ai_diagnostic_report' => array('summary' => 'Reduce requests'),
        ));
        Sitepulse_Api_Service::send_website_data();
        $this->assertSame('free', get_option('sitepulse_license_type'));
        $this->assertSame('active', get_option('sitepulse_license_status'));
        $this->assertSame('2026-10-01', get_option('sitepulse_license_generated_at'));
        $this->assertSame(array('score' => 88), Sitepulse_Api_Service::get_pagespeed_report());
        $this->assertSame(array('summary' => 'Reduce requests'), Sitepulse_Api_Service::get_ai_diagnostic_report());
        $this->assertSame('{"score":88}', Sitepulse_Api_Service::get_pagespeed_report(false));
    }

    /** @dataProvider reportValues */
    public function test_report_readers_preserve_legacy_text_and_decode_json($stored, $expected): void {
        update_option('sitepulse_pagespeed_report', $stored);
        update_option('sitepulse_ai_diagnostic_report', $stored);
        $this->assertSame($expected, Sitepulse_Api_Service::get_pagespeed_report());
        $this->assertSame($expected, Sitepulse_Api_Service::get_ai_diagnostic_report());
    }

    public static function reportValues(): array {
        return array('plain text' => array('Legacy report', 'Legacy report'), 'array' => array(array('score' => 9), array('score' => 9)), 'json' => array('{"score":9}', array('score' => 9)));
    }

    /** @dataProvider transportErrors */
    public function test_site_report_transport_errors_do_not_replace_existing_license(string $message, string $fragment): void {
        update_option('sitepulse_license_key', 'keep-me');
        Sitepulse_Test_WP::$http_queue[] = new WP_Error('http_request_failed', $message);
        $result = Sitepulse_Api_Service::send_website_data();
        $this->assertFalse($result['success']);
        $this->assertStringContainsString($fragment, $result['message']);
        $this->assertSame('keep-me', get_option('sitepulse_license_key'));
    }

    public static function transportErrors(): array {
        return array('timeout' => array('Operation timed out', 'timed out'), 'dns' => array('Could not resolve host', 'connect'), 'tls' => array('SSL certificate expired', 'SSL'), 'other' => array('Connection reset', 'Connection reset'));
    }

    public function test_site_report_rejects_server_errors_and_invalid_json_without_overwriting_reports(): void {
        update_option('sitepulse_pagespeed_report', 'keep-report');
        $this->queue(array('pagespeed_report' => 'bad-report'), 503);
        $this->assertFalse(Sitepulse_Api_Service::send_website_data()['success']);
        $this->queue(array());
        Sitepulse_Test_WP::$http_queue[0]['body'] = '<html>Proxy error</html>';
        $this->assertFalse(Sitepulse_Api_Service::send_website_data()['success']);
        $this->assertSame('keep-report', get_option('sitepulse_pagespeed_report'));
    }

    /** @dataProvider largePayloads */
    public function test_large_reports_receive_bounded_longer_timeouts(int $bytes, int $timeout): void {
        update_option(SITEPULSE_PROFILER_KEY, array('init' => sitepulse_test_recent_stat(array('sig' => str_repeat('x', $bytes)))));
        $this->queue(array());
        Sitepulse_Api_Service::send_website_data();
        $this->assertSame($timeout, Sitepulse_Test_WP::$http_requests[0]['args']['timeout']);
    }

    public static function largePayloads(): array {
        return array('over half MB' => array(550000, 45), 'over MB' => array(1100000, 60));
    }

    public function test_vulnerability_scan_includes_registered_license_and_returns_findings(): void {
        $this->registered();
        $findings = array('wordpress_core' => array(array('title' => 'Stored XSS', 'severity' => 'high')));
        $this->queue(array('vulnerabilities' => $findings, 'new_license' => array('license_key' => 'rotated', 'type' => 'free')));
        $result = Sitepulse_Api_Service::check_vulnerabilities();
        $this->assertTrue($result['success']);
        $this->assertSame($findings, $result['vulnerabilities']);
        $this->assertSame('existing-license', $this->payload()['license_key']);
        $this->assertSame('rotated', get_option('sitepulse_license_key'));
        $this->assertSame('https://api.sitepulse.me/api/website/website-vulnerabilities', Sitepulse_Test_WP::$http_requests[0]['url']);
    }

    public function test_vulnerability_invalid_license_registers_and_retries_once_with_new_license(): void {
        $this->registered();
        $this->queue(array('message' => 'Invalid license key'), 401);
        $this->queue(array('new_license' => array('license_key' => 'refreshed')));
        $this->queue(array('vulnerabilities' => array()));
        $this->assertTrue(Sitepulse_Api_Service::check_vulnerabilities()['success']);
        $this->assertCount(3, Sitepulse_Test_WP::$http_requests);
        $this->assertSame('existing-license', $this->payload(0)['license_key']);
        $this->assertSame('refreshed', $this->payload(2)['license_key']);
    }

    public function test_vulnerability_retry_does_not_loop_when_refreshed_license_is_rejected(): void {
        $this->registered();
        $this->queue(array(), 401);
        $this->queue(array('license_key' => 'refreshed'));
        $this->queue(array(), 401);
        $this->assertFalse(Sitepulse_Api_Service::check_vulnerabilities()['success']);
        $this->assertCount(3, Sitepulse_Test_WP::$http_requests);
    }

    public function test_disabled_external_api_prevents_registered_vulnerability_and_ai_requests(): void {
        $this->registered();
        update_option('sitepulse_settings', array('external_api_enabled' => false));
        $this->assertFalse(Sitepulse_Api_Service::check_vulnerabilities()['success']);
        $this->assertFalse(Sitepulse_Api_Service::request_ai_diagnostic()['success']);
        $this->assertFalse(Sitepulse_Api_Service::check_ai_diagnostic_status()['success']);
        $this->assertSame(array(), Sitepulse_Test_WP::$http_requests);
    }

    public function test_vulnerability_rate_limit_does_not_trigger_registration_retry(): void {
        $this->registered();
        $this->queue(array('message' => 'Rate limit'), 429);
        $this->assertFalse(Sitepulse_Api_Service::check_vulnerabilities()['success']);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
    }

    public function test_ai_request_registers_first_and_persists_pending_state_and_queue_position(): void {
        update_option(SITEPULSE_CURL_API_KEY, array_map(static function ($i) { return sitepulse_test_http_event(array('url' => 'https://api.test/' . $i)); }, range(1, 25)));
        update_option(SITEPULSE_PROFILER_KEY, array('init' => sitepulse_test_recent_stat(array('key' => 'init')), 'retired' => sitepulse_test_recent_stat(array('key' => 'retired'), 100.0, 1, 3 * DAY_IN_SECONDS)));
        update_option('sitepulse_vulnerabilities_list', array(array('name' => 'XSS', 'version' => 'high')));
        $this->queue(array('license_key' => 'issued-license'));
        $this->queue(array('success' => true, 'status' => 'pending', 'ai_diagnostic_report_id' => 'report-42', 'queue_position' => 7));
        $result = Sitepulse_Api_Service::request_ai_diagnostic(true);
        $this->assertTrue($result['success']);
        $payload = $this->payload(1);
        $this->assertSame('issued-license', $payload['license_key']);
        $this->assertTrue($payload['force_new']);
        $this->assertStringNotContainsString('://', $payload['domain']);
        $this->assertSame(array_map(static function ($i) { return 'https://api.test/' . $i; }, range(6, 25)), array_column($payload['metrics']['api_requests'], 'url'));
        // The diagnosis is about current behavior: code that stopped running is left out.
        $this->assertSame(array(0), array_keys($payload['metrics']['hooks']));
        $this->assertSame(array('init'), array_column($payload['metrics']['hooks'], 'key'));
        $this->assertSame(array(array('name' => 'XSS', 'version' => 'high')), $payload['metrics']['vulnerabilities']);
        $this->assertSame('pending', get_option('sitepulse_ai_diagnostic_status'));
        $this->assertSame('report-42', get_option('sitepulse_ai_diagnostic_report_id'));
        $this->assertSame(current_time('mysql'), get_option('sitepulse_ai_diagnostic_requested_at'));
        $this->assertSame(7, get_transient('sitepulse_ai_diagnostic_queue_position'));
    }

    public function test_completed_ai_poll_stores_report_clears_queue_and_retains_request_time(): void {
        $this->pending();
        set_transient('sitepulse_ai_diagnostic_queue_position', 7, 600);
        $this->queue(array('success' => true, 'status' => 'completed', 'diagnostic_result' => array('summary' => 'Use caching')));
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertSame('completed', get_option('sitepulse_ai_diagnostic_status'));
        $this->assertSame(array('summary' => 'Use caching'), Sitepulse_Api_Service::get_ai_diagnostic_report());
        $this->assertFalse(get_transient('sitepulse_ai_diagnostic_queue_position'));
        $this->assertSame('2026-10-01 10:15:00', $result['requested_at']);
        $this->assertFalse($this->payload()['force_new']);
        $this->assertArrayNotHasKey('metrics', $this->payload());
    }

    public function test_completed_ai_request_stores_report_without_leaving_queue_position(): void {
        $this->registered();
        $this->queue(array('status' => 'completed', 'queue_position' => 1, 'diagnostic_result' => array('summary' => 'Done')));
        $this->assertTrue(Sitepulse_Api_Service::request_ai_diagnostic()['success']);
        $this->assertSame(array('summary' => 'Done'), Sitepulse_Api_Service::get_ai_diagnostic_report());
        $this->assertFalse(get_transient('sitepulse_ai_diagnostic_queue_position'));
    }

    /** @dataProvider cachedDiagnosticStates */
    public function test_terminal_and_empty_ai_states_are_served_without_network($status, $report, string $expected, bool $success): void {
        if ($status !== null) {
            update_option('sitepulse_ai_diagnostic_status', $status);
            update_option('sitepulse_ai_diagnostic_report_id', 'report-42');
        }
        if ($report !== null) {
            update_option('sitepulse_ai_diagnostic_report', json_encode($report));
        }
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertSame($expected, $result['status']);
        $this->assertSame($success, $result['success']);
        if ($expected === 'completed') {
            $this->assertSame($report, $result['diagnostic_result']);
        }
        $this->assertSame(array(), Sitepulse_Test_WP::$http_requests);
    }

    public static function cachedDiagnosticStates(): array {
        return array('empty' => array(null, null, 'none', true), 'legacy report' => array(null, array('score' => 8), 'completed', true), 'completed' => array('completed', array('score' => 9), 'completed', true), 'failed' => array('failed', null, 'failed', false));
    }

    public function test_transient_ai_transport_failure_preserves_pending_state_for_retry(): void {
        $this->pending();
        Sitepulse_Test_WP::$http_queue[] = new WP_Error('http_request_failed', 'Connection timed out');
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertFalse($result['success']);
        $this->assertSame('pending', $result['status']);
        $this->assertSame('pending', get_option('sitepulse_ai_diagnostic_status'));
    }

    /** @dataProvider aiClientErrors */
    public function test_ai_client_error_preserves_processing_state(int $status): void {
        $this->pending();
        update_option('sitepulse_ai_diagnostic_status', 'processing');
        $this->queue(array('message' => 'Try later'), $status);
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertFalse($result['success']);
        $this->assertSame('processing', $result['status']);
        $this->assertSame('processing', get_option('sitepulse_ai_diagnostic_status'));
    }

    public static function aiClientErrors(): array {
        return array('rate limit' => array(429), 'bad request' => array(400), 'forbidden' => array(403));
    }

    public function test_ai_invalid_license_refreshes_and_retries_with_new_key(): void {
        $this->pending();
        $this->queue(array('message' => 'Invalid license key'), 401);
        $this->queue(array('license_key' => 'refreshed'));
        $this->queue(array('status' => 'processing', 'success' => true));
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertSame('processing', $result['status']);
        $this->assertSame('refreshed', $this->payload(2)['license_key']);
        $this->assertCount(3, Sitepulse_Test_WP::$http_requests);
    }

    public function test_ai_request_without_a_license_registers_first_even_after_earlier_requests(): void {
        // The key was removed (or never issued) on a site that reached the API before.
        update_option('sitepulse_last_api_request', 1700000000);
        $this->queue(array('new_license' => array('license_key' => 'issued-license')));
        $this->queue(array('success' => true, 'status' => 'pending', 'ai_diagnostic_report_id' => 'report-42'));
        $this->assertTrue(Sitepulse_Api_Service::request_ai_diagnostic()['success']);
        $this->assertSame('https://api.sitepulse.me/api/website/website-request', Sitepulse_Test_WP::$http_requests[0]['url']);
        $this->assertArrayNotHasKey('license_key', $this->payload(0));
        $this->assertSame('issued-license', $this->payload(1)['license_key']);
    }

    /** @dataProvider refusedRegistrations */
    public function test_ai_request_explains_a_refused_registration_without_requesting_the_diagnosis(array $answer, int $status, string $reason): void {
        update_option('sitepulse_last_api_request', 1700000000);
        $this->queue($answer, $status);
        $result = Sitepulse_Api_Service::request_ai_diagnostic();
        $this->assertFalse($result['success']);
        $this->assertSame('This site is not registered with SitePulse yet: ' . $reason, $result['message']);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
        $this->assertNull(get_option('sitepulse_ai_diagnostic_status', null));
    }

    public static function refusedRegistrations(): array {
        return array(
            'domain owned by another key' => array(array('success' => false, 'error' => 'website_ownership_required', 'message' => 'The existing license key is required to update this website.'), 403, 'The existing license key is required to update this website.'),
            'refused without a reason' => array(array('success' => false), 403, 'SitePulse refused the request (HTTP 403).'),
            'no key issued' => array(array('success' => true), 200, 'the API did not issue a license key.'),
        );
    }

    public function test_ai_poll_without_a_license_registers_and_keeps_the_pending_state_when_refused(): void {
        $this->pending();
        delete_option('sitepulse_license_key');
        $this->queue(array('message' => 'Too many requests'), 429);
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertFalse($result['success']);
        $this->assertSame('This site is not registered with SitePulse yet: Too many requests to SitePulse. Please wait a minute and try again.', $result['message']);
        $this->assertSame('pending', $result['status']);
        $this->assertSame('2026-10-01 10:15:00', $result['requested_at']);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
        $this->assertSame('pending', get_option('sitepulse_ai_diagnostic_status'));

        $this->queue(array('license_key' => 'issued-license'));
        $this->queue(array('status' => 'processing', 'success' => true));
        $this->assertSame('processing', Sitepulse_Api_Service::check_ai_diagnostic_status()['status']);
        $this->assertSame('issued-license', $this->payload(2)['license_key']);
    }

    /** @dataProvider refusedScans */
    public function test_a_refused_vulnerability_scan_says_what_happened_and_what_to_do(array $answer, int $status, string $message): void {
        $this->registered();
        $this->queue($answer, $status);
        $result = Sitepulse_Api_Service::check_vulnerabilities();
        $this->assertFalse($result['success']);
        $this->assertSame($message, $result['message']);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
    }

    public static function refusedScans(): array {
        return array(
            'daily limit' => array(array('success' => false, 'message' => 'License limit reached try tomorrow'), 402, "This site has reached today's limit of free SitePulse requests. Please try again tomorrow."),
            'Pro license' => array(array('success' => false, 'error' => 'pro_endpoint_required', 'message' => 'Pro licenses must use the Pro API endpoints for entitlement validation.'), 409, 'This site has a SitePulse Pro license. Activate the SitePulse Pro plugin to use it.'),
            'invalid field' => array(array('message' => 'The given data was invalid.', 'errors' => array('website_info' => array('The website info field is required.'))), 422, 'The website info field is required.'),
            'invalid field as text' => array(array('errors' => array('domain' => 'The domain is not valid.')), 422, 'The domain is not valid.'),
            'rate limit' => array(array('message' => 'Too Many Attempts.'), 429, 'Too many requests to SitePulse. Please wait a minute and try again.'),
            'server error' => array(array('message' => 'Server Error'), 503, 'SitePulse is temporarily unavailable (HTTP 503). Please try again in a few minutes.'),
            'refusal with a reason' => array(array('message' => 'Website is <b>not active</b>'), 403, 'Website is not active'),
            'refusal without a reason' => array(array(), 400, 'SitePulse refused the request (HTTP 400).'),
        );
    }

    public function test_a_vulnerability_scan_without_a_license_registers_first(): void {
        update_option('sitepulse_last_api_request', 1700000000);
        $this->queue(array('new_license' => array('license_key' => 'issued-license')));
        $this->queue(array('vuln_wait' => true));
        $this->assertTrue(Sitepulse_Api_Service::check_vulnerabilities()['vuln_wait']);
        $this->assertArrayNotHasKey('license_key', $this->payload(0));
        $this->assertSame('issued-license', $this->payload(1)['license_key']);
    }

    public function test_a_vulnerability_scan_explains_a_refused_registration_without_scanning(): void {
        update_option('sitepulse_last_api_request', 1700000000);
        $this->queue(array('error' => 'website_ownership_required', 'message' => 'The existing license key is required to update this website.'), 403);
        $result = Sitepulse_Api_Service::check_vulnerabilities();
        $this->assertSame('This site is not registered with SitePulse yet: The existing license key is required to update this website.', $result['message']);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
    }

    public function test_a_failed_diagnostic_is_stored_with_its_reason_until_a_new_request_is_taken(): void {
        $this->pending();
        set_transient('sitepulse_ai_diagnostic_queue_position', 4, 600);
        // The API reports a failure with success false and instructions meant for its clients.
        $this->queue(array('success' => false, 'status' => 'failed', 'message' => 'Previous AI diagnostic failed. Set force_new=true to retry.', 'ai_diagnostic_report_id' => 'report-43', 'error_message' => 'All free AI providers <b>failed</b>', 'can_retry' => true));
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertFalse($result['success']);
        $this->assertSame('failed', $result['status']);
        $this->assertSame('The AI diagnosis failed: All free AI providers failed', $result['message']);
        $this->assertTrue($result['can_retry']);
        $this->assertSame('failed', get_option('sitepulse_ai_diagnostic_status'));
        $this->assertSame('report-43', get_option('sitepulse_ai_diagnostic_report_id'));
        $this->assertSame('All free AI providers failed', get_option('sitepulse_ai_diagnostic_error'));
        $this->assertFalse(get_transient('sitepulse_ai_diagnostic_queue_position'));

        $this->queue(array('success' => true, 'status' => 'pending', 'queue_position' => 2));
        $this->assertTrue(Sitepulse_Api_Service::request_ai_diagnostic(true)['success']);
        $this->assertSame('pending', get_option('sitepulse_ai_diagnostic_status'));
        $this->assertFalse(get_option('sitepulse_ai_diagnostic_error'));
        $this->assertSame(2, get_transient('sitepulse_ai_diagnostic_queue_position'));
    }

    public function test_a_failed_diagnostic_without_a_reason_still_says_it_failed_and_is_not_dated(): void {
        $this->registered();
        $this->queue(array('success' => false, 'status' => 'failed'));
        $result = Sitepulse_Api_Service::request_ai_diagnostic();
        $this->assertSame('The AI diagnosis could not be completed.', $result['message']);
        $this->assertSame('', get_option('sitepulse_ai_diagnostic_error'));
        $this->assertFalse(get_option('sitepulse_ai_diagnostic_requested_at'));
    }

    public function test_a_diagnostic_already_in_progress_is_shown_as_in_progress(): void {
        $this->registered();
        $this->queue(array('success' => false, 'message' => 'A diagnostic request is already queued or processing for this website.', 'status' => 'processing', 'ai_diagnostic_report_id' => 'report-9'));
        $result = Sitepulse_Api_Service::request_ai_diagnostic();
        $this->assertTrue($result['success']);
        $this->assertSame('An AI diagnosis of this site is already in progress.', $result['message']);
        $this->assertSame('processing', get_option('sitepulse_ai_diagnostic_status'));
        $this->assertSame('report-9', get_option('sitepulse_ai_diagnostic_report_id'));
        $this->assertSame(current_time('mysql'), get_option('sitepulse_ai_diagnostic_requested_at'));
    }

    public function test_a_diagnostic_the_api_could_not_queue_gives_its_reason_and_stores_nothing(): void {
        $this->registered();
        $this->queue(array('success' => false, 'status' => 'error', 'message' => 'The free AI <i>queue</i> is full.'));
        $result = Sitepulse_Api_Service::request_ai_diagnostic();
        $this->assertFalse($result['success']);
        $this->assertSame('The free AI queue is full.', $result['message']);
        $this->assertFalse(get_option('sitepulse_ai_diagnostic_status'));
    }

    /** @dataProvider temporaryDiagnosticFailures */
    public function test_a_temporary_failure_while_waiting_keeps_the_diagnostic_pending($answer, string $message): void {
        $this->pending();
        Sitepulse_Test_WP::$http_queue[] = $answer;
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertFalse($result['success']);
        $this->assertSame('pending', $result['status']);
        $this->assertSame($message, $result['message']);
        $this->assertSame('pending', get_option('sitepulse_ai_diagnostic_status'));
    }

    public static function temporaryDiagnosticFailures(): array {
        return array(
            'server error' => array(Sitepulse_Test_WP::response(array('message' => 'Bad gateway'), 502), 'SitePulse is temporarily unavailable (HTTP 502). Please try again in a few minutes.'),
            'unreadable answer' => array(Sitepulse_Test_WP::response('<html>Proxy page</html>'), 'SitePulse sent an answer that could not be read. Please try again in a few minutes.'),
            'Pro license' => array(Sitepulse_Test_WP::response(array('message' => 'Pro licenses must use the Pro AI diagnostic endpoint.'), 409), 'This site has a SitePulse Pro license. Activate the SitePulse Pro plugin to use it.'),
        );
    }

    public function test_a_server_error_on_a_new_request_keeps_the_previous_report(): void {
        $this->registered();
        update_option('sitepulse_ai_diagnostic_status', 'completed');
        update_option('sitepulse_ai_diagnostic_report', '{"summary":"previous"}');
        $this->queue(array('message' => 'AI diagnostic service is not available. Please try again later.'), 503);
        $result = Sitepulse_Api_Service::request_ai_diagnostic(true);
        $this->assertFalse($result['success']);
        $this->assertSame('completed', $result['status']);
        $this->assertSame('completed', get_option('sitepulse_ai_diagnostic_status'));
        $this->assertSame(array('summary' => 'previous'), Sitepulse_Api_Service::get_ai_diagnostic_report());
    }

    public function test_a_first_request_that_is_refused_does_not_look_pending(): void {
        $this->registered();
        $this->queue(array('message' => 'Too Many Attempts.'), 429);
        $result = Sitepulse_Api_Service::request_ai_diagnostic();
        $this->assertNull($result['status']);
        $this->assertFalse(get_option('sitepulse_ai_diagnostic_status'));
    }

    public function test_a_poll_that_finds_no_diagnostic_forgets_the_stale_request(): void {
        $this->pending();
        set_transient('sitepulse_ai_diagnostic_queue_position', 4, 600);
        update_option('sitepulse_ai_diagnostic_error', 'old reason');
        $this->queue(array('success' => true, 'status' => 'none', 'message' => 'No AI diagnostic is in progress for this website.'));
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertTrue($result['success']);
        $this->assertSame('none', $result['status']);
        foreach (array('sitepulse_ai_diagnostic_status', 'sitepulse_ai_diagnostic_report_id', 'sitepulse_ai_diagnostic_requested_at', 'sitepulse_ai_diagnostic_error') as $option) {
            $this->assertFalse(get_option($option), $option);
        }
        $this->assertFalse(get_transient('sitepulse_ai_diagnostic_queue_position'));
    }

    public function test_ai_invalid_json_fails_without_replacing_a_previous_report(): void {
        $this->pending();
        update_option('sitepulse_ai_diagnostic_report', 'previous');
        $this->queue(array());
        Sitepulse_Test_WP::$http_queue[0]['body'] = 'invalid-json';
        $result = Sitepulse_Api_Service::check_ai_diagnostic_status();
        $this->assertFalse($result['success']);
        $this->assertSame('previous', get_option('sitepulse_ai_diagnostic_report'));
    }

    public function test_clearing_ai_request_keeps_the_completed_report_available(): void {
        $this->pending();
        update_option('sitepulse_ai_diagnostic_report', '{"summary":"previous"}');
        Sitepulse_Api_Service::clear_ai_diagnostic_request();
        $this->assertFalse(get_option('sitepulse_ai_diagnostic_status'));
        $this->assertFalse(get_option('sitepulse_ai_diagnostic_report_id'));
        $this->assertFalse(get_option('sitepulse_ai_diagnostic_requested_at'));
        $this->assertSame(array('summary' => 'previous'), Sitepulse_Api_Service::check_ai_diagnostic_status()['diagnostic_result']);
        $this->assertSame(array(), Sitepulse_Test_WP::$http_requests);
    }
}
