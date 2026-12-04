<?php
require_once __DIR__ . '/Support/SubprocessCoverage.php';

/**
 * Whether this server accepts the certificate it is given at the site's own HTTPS address, and
 * whether it verifies the certificate of a server outside. The result stays on the site.
 */
final class SslHealthTest extends Sitepulse_Test_Case {
    private const OK = array('response' => array('code' => 200));
    private const OTHER_HOST = 'cURL error 60: SSL: no alternative certificate subject name matches target host name';
    private const UNTRUSTED = 'cURL error 60: SSL certificate problem: unable to get local issuer certificate';
    private const TIMED_OUT = 'cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received';
    private const HEADERS_ONLY = array('method' => 'HEAD', 'timeout' => 10, 'redirection' => 0, 'sslverify' => true);

    /** @var array[] Test servers started by a test: process and pipes. */
    private $servers = array();

    protected function tearDown(): void {
        foreach ($this->servers as $server) {
            foreach ($server['pipes'] as $pipe) { fclose($pipe); }
            proc_terminate($server['process']);
            proc_close($server['process']);
        }
        $this->servers = array();
        unset($_REQUEST['_wpnonce']);
        parent::tearDown();
    }

    /**
     * Start a server on this machine that answers one secure connection with a self-signed
     * certificate for a name.
     *
     * @return int Its port.
     */
    private function serverWithCertificateFor(string $name): int {
        $process = proc_open(array(PHP_BINARY, __DIR__ . '/fixtures/tls-server.php', $name), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
        $this->assertNotFalse($process, 'The test server could not be started.');
        $this->servers[] = array('process' => $process, 'pipes' => $pipes);
        $address = trim((string) fgets($pipes[1]));
        if (!preg_match('/^127\.0\.0\.1:(\d+)$/', $address, $match)) { $this->fail('The test server did not start: ' . stream_get_contents($pipes[2])); }

        return (int) $match[1];
    }

    /** A port of this machine on which nothing listens. */
    private function closedPort(): int {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private function failure(string $message): WP_Error { return new WP_Error('http_request_failed', $message); }

    /** A stored result, checked five minutes ago: everything works unless fields say otherwise. */
    private static function result(array $fields = array()): array {
        return array_merge(array(
            'is_https' => true, 'loopback_ok' => true, 'loopback_error' => null, 'loopback_error_type' => null, 'loopback_cert_cn' => null,
            'expected_domain' => 'example.test', 'cn_mismatch' => false, 'external_ok' => true, 'external_error' => null, 'external_error_type' => null,
            'checked_at' => time() - 300,
        ), $fields);
    }

    private function store(array $fields = array()): void { set_transient('sitepulse_ssl_health', self::result($fields)); }

    /** Addresses the check requested, in order. */
    private function requested(): array {
        return array_map(static function ($request) { return $request['url']; }, Sitepulse_Test_WP::$http_requests);
    }

    private function render(string $context = 'advanced'): string {
        ob_start();
        try { Sitepulse_SSL_Health::render($context); return ob_get_contents(); }
        finally { ob_end_clean(); }
    }

    private function callPrivate(string $method, ...$arguments) {
        $reflection = new ReflectionMethod('Sitepulse_SSL_Health', $method);
        if (PHP_VERSION_ID < 80100) { $reflection->setAccessible(true); }

        return $reflection->invoke(null, ...$arguments);
    }

    public function test_init_registers_the_check_after_an_administrators_page_and_the_check_now_link(): void {
        Sitepulse_SSL_Health::init();

        $this->assertNotFalse(has_action('admin_init', array('Sitepulse_SSL_Health', 'check_when_due')));
        $this->assertNotFalse(has_action('admin_post_sitepulse_ssl_health_check', array('Sitepulse_SSL_Health', 'handle_check')));
    }

    public function test_an_administrators_page_checks_once_it_is_sent_when_no_result_is_stored(): void {
        Sitepulse_SSL_Health::check_when_due();

        $this->assertNotFalse(has_action('shutdown', array('Sitepulse_SSL_Health', 'check_after_response')));
        $this->assertSame(1, get_transient('sitepulse_ssl_health_lock'));
        $this->assertSame(30, Sitepulse_Test_WP::$transient_expirations['sitepulse_ssl_health_lock'], 'A check that dies does not keep the next one from running.');
        $this->assertSame(array(), Sitepulse_Test_WP::$http_requests, 'Nothing is requested while the page loads.');

        Sitepulse_Test_WP::$http_queue = array(self::OK, self::OK);
        Sitepulse_SSL_Health::check_after_response();

        $this->assertSame(1, Sitepulse_Test_WP::$finished_requests, 'The page is sent before the check starts.');
        $this->assertSame(array(
            array('url' => 'https://example.test/', 'args' => self::HEADERS_ONLY),
            array('url' => 'https://api.wordpress.org/', 'args' => self::HEADERS_ONLY),
        ), Sitepulse_Test_WP::$http_requests);
        $stored = Sitepulse_SSL_Health::get_cached_result();
        $this->assertEqualsWithDelta(time(), $stored['checked_at'], 5);
        unset($stored['checked_at']);
        $this->assertSame(array(
            'is_https' => true, 'loopback_ok' => true, 'loopback_error' => null, 'loopback_error_type' => null, 'loopback_cert_cn' => null,
            'expected_domain' => 'example.test', 'cn_mismatch' => false, 'external_ok' => true, 'external_error' => null, 'external_error_type' => null,
        ), $stored);
        $this->assertSame(21600, Sitepulse_Test_WP::$transient_expirations['sitepulse_ssl_health'], 'A result is kept for 6 hours.');
        $this->assertFalse(get_transient('sitepulse_ssl_health_lock'));
    }

    /** @dataProvider requestsThatDoNotCheck */
    public function test_other_requests_do_not_check(callable $setup): void {
        $setup();

        Sitepulse_SSL_Health::check_when_due();

        $this->assertFalse(has_action('shutdown', array('Sitepulse_SSL_Health', 'check_after_response')));
    }

    public static function requestsThatDoNotCheck(): array {
        return array(
            'an AJAX request' => array(static function () { Sitepulse_Test_WP::$doing_ajax = true; }),
            'a WP-Cron request' => array(static function () { Sitepulse_Test_WP::$doing_cron = true; }),
            'a user who is not an administrator' => array(static function () { Sitepulse_Test_WP::$capabilities = array(); }),
            'a stored result' => array(static function () { set_transient('sitepulse_ssl_health', array('loopback_ok' => true)); }),
            'a check that is running' => array(static function () { set_transient('sitepulse_ssl_health_lock', 1); }),
        );
    }

    public function test_the_page_does_not_check_again_when_the_check_now_link_checked_in_the_same_request(): void {
        $this->store();

        Sitepulse_SSL_Health::check_after_response();

        $this->assertSame(array(), Sitepulse_Test_WP::$http_requests);
    }

    public function test_an_address_without_https_is_not_asked_for_a_certificate(): void {
        Sitepulse_Test_WP::$home_url = 'http://example.test';
        Sitepulse_Test_WP::$http_queue = array(self::OK);

        $result = Sitepulse_SSL_Health::check();

        $this->assertFalse($result['is_https']);
        $this->assertTrue($result['loopback_ok']);
        $this->assertSame(array('https://api.wordpress.org/'), $this->requested(), 'Connections to outside servers are checked all the same.');
    }

    public function test_the_certificate_of_another_host_is_named(): void {
        Sitepulse_Test_WP::$home_url = 'https://127.0.0.1:' . $this->serverWithCertificateFor('Server.Host.Example');
        Sitepulse_Test_WP::$http_queue = array($this->failure(self::OTHER_HOST), self::OK);

        $result = Sitepulse_SSL_Health::check();

        $this->assertFalse($result['loopback_ok']);
        $this->assertSame(self::OTHER_HOST, $result['loopback_error']);
        $this->assertSame('cn_mismatch', $result['loopback_error_type']);
        $this->assertSame('server.host.example', $result['loopback_cert_cn'], 'Read from the certificate this server is given, without verifying it.');
        $this->assertSame('127.0.0.1', $result['expected_domain']);
        $this->assertTrue($result['cn_mismatch']);
        $this->assertTrue($result['external_ok']);
        $this->assertSame(21600, Sitepulse_Test_WP::$transient_expirations['sitepulse_ssl_health']);
    }

    public function test_a_certificate_for_the_site_that_the_server_does_not_trust_is_not_another_hosts(): void {
        Sitepulse_Test_WP::$home_url = 'https://127.0.0.1:' . $this->serverWithCertificateFor('127.0.0.1');
        Sitepulse_Test_WP::$http_queue = array($this->failure('cURL error 60: SSL certificate problem: self-signed certificate'), self::OK);

        $result = Sitepulse_SSL_Health::check();

        $this->assertFalse($result['loopback_ok']);
        $this->assertSame('cert_untrusted', $result['loopback_error_type']);
        $this->assertSame('127.0.0.1', $result['loopback_cert_cn']);
        $this->assertFalse($result['cn_mismatch']);
    }

    public function test_a_certificate_that_cannot_be_read_leaves_the_error_of_the_request(): void {
        Sitepulse_Test_WP::$home_url = 'https://127.0.0.1:' . $this->closedPort();
        Sitepulse_Test_WP::$http_queue = array($this->failure('cURL error 35: OpenSSL SSL_connect: Connection reset by peer'), self::OK);

        $result = Sitepulse_SSL_Health::check();

        $this->assertFalse($result['loopback_ok']);
        $this->assertSame('handshake', $result['loopback_error_type']);
        $this->assertNull($result['loopback_cert_cn']);
        $this->assertFalse($result['cn_mismatch']);
    }

    public function test_a_site_that_does_not_answer_says_nothing_about_certificates_and_is_checked_again_after_an_hour(): void {
        Sitepulse_Test_WP::$http_queue = array($this->failure(self::TIMED_OUT), self::OK);

        $result = Sitepulse_SSL_Health::check();

        $this->assertTrue($result['loopback_ok'], 'The wp-admin check says whether the server reaches the site; this one is about certificates.');
        $this->assertSame(self::TIMED_OUT, $result['loopback_error']);
        $this->assertSame('not_ssl', $result['loopback_error_type']);
        $this->assertNull($result['loopback_cert_cn']);
        $this->assertFalse($result['cn_mismatch']);
        $this->assertSame(3600, Sitepulse_Test_WP::$transient_expirations['sitepulse_ssl_health']);
    }

    public function test_an_outside_certificate_that_cannot_be_verified_is_a_failure(): void {
        Sitepulse_Test_WP::$http_queue = array(self::OK, $this->failure(self::UNTRUSTED));

        $result = Sitepulse_SSL_Health::check();

        $this->assertTrue($result['loopback_ok']);
        $this->assertFalse($result['external_ok']);
        $this->assertSame(self::UNTRUSTED, $result['external_error']);
        $this->assertSame('cert_untrusted', $result['external_error_type']);
        $this->assertSame(21600, Sitepulse_Test_WP::$transient_expirations['sitepulse_ssl_health']);
    }

    public function test_an_outside_server_that_cannot_be_reached_says_nothing_about_certificates(): void {
        Sitepulse_Test_WP::$http_queue = array(self::OK, $this->failure('cURL error 6: Could not resolve host: api.wordpress.org'));

        $result = Sitepulse_SSL_Health::check();

        $this->assertTrue($result['external_ok']);
        $this->assertSame('cURL error 6: Could not resolve host: api.wordpress.org', $result['external_error']);
        $this->assertSame('not_ssl', $result['external_error_type']);
        $this->assertSame(3600, Sitepulse_Test_WP::$transient_expirations['sitepulse_ssl_health']);
    }

    public function test_a_long_error_is_cut_to_200_characters_without_breaking_a_character(): void {
        Sitepulse_Test_WP::$http_queue = array(self::OK, $this->failure('  cURL error 28: ' . str_repeat('é', 300)));

        $result = Sitepulse_SSL_Health::check();

        $this->assertSame('cURL error 28: ' . str_repeat('é', 185), $result['external_error']);
    }

    /** @dataProvider errorMessages */
    public function test_error_messages_are_told_apart(string $message, string $kind): void {
        $this->assertSame($kind, $this->callPrivate('classify', $message));
    }

    public static function errorMessages(): array {
        return array(
            'another host, current cURL' => array(self::OTHER_HOST . " 'example.test'", 'cn_mismatch'),
            'another host, older cURL' => array("cURL error 51: SSL: certificate subject name 'server.host.example' does not match target host name 'example.test'", 'cn_mismatch'),
            'expired, although it is also a certificate problem' => array('cURL error 60: SSL certificate problem: certificate has expired', 'cert_expired'),
            'unknown authority' => array(self::UNTRUSTED, 'cert_untrusted'),
            'self-signed' => array('cURL error 60: SSL certificate problem: self signed certificate', 'cert_untrusted'),
            'handshake' => array('cURL error 35: error:0A000410:SSL routines::sslv3 alert handshake failure', 'handshake'),
            'another secure connection error' => array('cURL error 58: unable to set private key file for TLS', 'unknown_ssl'),
            'a timeout' => array(self::TIMED_OUT, 'not_ssl'),
            'a timeout while connecting securely' => array('cURL error 28: SSL connection timeout', 'not_ssl'),
            'a name that does not resolve' => array('cURL error 6: Could not resolve host: ssl.example.test', 'not_ssl'),
            'a refused connection' => array('cURL error 7: Failed to connect to example.test port 443 after 2 ms: Connection refused', 'not_ssl'),
            'anything else' => array('A valid URL was not provided.', 'not_ssl'),
        );
    }

    public function test_a_certificate_gives_its_common_name_and_its_alternative_host_names(): void {
        $this->assertSame(
            array('example.com', '*.example.com', '203.0.113.5'),
            $this->callPrivate('names', array('subject' => array('CN' => 'Example.com'), 'extensions' => array('subjectAltName' => 'DNS:example.com, DNS:*.Example.com, IP Address:203.0.113.5, email:admin@example.com')))
        );
        $this->assertSame(array('shop.example.com'), $this->callPrivate('names', array('subject' => array('O' => 'Example'), 'extensions' => array('subjectAltName' => 'DNS:shop.example.com'))), 'A certificate without a common name.');
        $this->assertSame(array(), $this->callPrivate('names', array('subject' => array('CN' => array('a.example.com', 'b.example.com')))), 'A common name that is not a single name is not guessed.');
        $this->assertSame(array(), $this->callPrivate('names', false), 'A certificate that could not be read.');
    }

    /** @dataProvider certificateNames */
    public function test_a_certificate_covers_its_names_and_one_label_under_a_wildcard(array $names, string $host, bool $covered): void {
        $this->assertSame($covered, $this->callPrivate('names_cover', $names, $host));
    }

    public static function certificateNames(): array {
        return array(
            'the same name' => array(array('other.test', 'example.com'), 'example.com', true),
            'a wildcard for the host' => array(array('*.example.com'), 'shop.example.com', true),
            'a wildcard does not cover its own parent' => array(array('*.example.com'), 'example.com', false),
            'a wildcard covers one label only' => array(array('*.example.com'), 'a.shop.example.com', false),
            'www is another name' => array(array('www.example.com'), 'example.com', false),
            'a host without a dot' => array(array('*.localhost', 'other.test'), 'localhost', false),
        );
    }

    public function test_a_stored_value_that_is_not_a_result_counts_as_not_checked(): void {
        set_transient('sitepulse_ssl_health', 'broken');

        $this->assertFalse(Sitepulse_SSL_Health::get_cached_result());
        $this->assertSame(array(), Sitepulse_SSL_Health::view()['rows']);
    }

    public function test_check_now_needs_an_administrator_and_a_valid_nonce(): void {
        Sitepulse_Test_WP::$capabilities = array();
        try { Sitepulse_SSL_Health::handle_check(); $this->fail('Expected wp_die.'); } catch (Sitepulse_Test_Die $die) { $this->assertStringContainsString('sufficient permissions', $die->getMessage()); }

        Sitepulse_Test_WP::$capabilities = array('manage_options' => true);
        $_REQUEST['_wpnonce'] = 'nonce-another-action';
        try { Sitepulse_SSL_Health::handle_check(); $this->fail('Expected wp_die.'); } catch (Sitepulse_Test_Die $die) { $this->assertStringContainsString('expired', $die->getMessage()); }

        $this->assertSame(array(), Sitepulse_Test_WP::$http_requests);
        $this->assertFalse(Sitepulse_SSL_Health::get_cached_result());
    }

    public function test_check_now_checks_and_returns_to_the_page_that_shows_the_result(): void {
        $_REQUEST['_wpnonce'] = 'nonce-sitepulse_ssl_health_check';
        Sitepulse_Test_WP::$http_queue = array(self::OK, self::OK);

        try { Sitepulse_SSL_Health::handle_check(); $this->fail('Expected a redirect.'); }
        catch (Sitepulse_Test_Redirect $redirect) { $this->assertSame('https://example.test/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=system#sitepulse-ssl-health', $redirect->getMessage()); }

        $this->assertSame(array('https://example.test/', 'https://api.wordpress.org/'), $this->requested());
        $this->assertTrue(Sitepulse_SSL_Health::get_cached_result()['loopback_ok']);
    }

    public function test_check_now_ends_the_request_after_the_redirect(): void {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/ssl-health.php', array());

        $this->assertSame(0, $result['status'], $result['error']);
        $this->assertSame('', $result['error']);
        $data = json_decode($result['output'], true);
        $this->assertIsArray($data, $result['output']);
        $this->assertSame('http://example.test/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=system#sitepulse-ssl-health', $data['redirects'][0]['url']);
        $this->assertFalse($data['result']['is_https']);
    }

    public function test_the_result_is_shown_on_site_information_or_in_the_settings(): void {
        $this->assertSame('https://example.test/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=system#sitepulse-ssl-health', Sitepulse_SSL_Health::page_url(), 'Site Information on the Simple dashboard.');
        update_user_meta(1, 'sitepulse_easy_mode', '0');
        $this->assertSame('https://example.test/wp-admin/admin.php?page=wpsp_sitepulse_settings#sitepulse-ssl-health', Sitepulse_SSL_Health::page_url(), 'The settings on the Advanced one.');
    }

    /** @dataProvider ownAddressResults */
    public function test_the_pages_say_what_was_found_at_the_sites_own_address(array $fields, string $label, string $tone, string $detail, string $message): void {
        $this->store($fields);

        $row = Sitepulse_SSL_Health::view()['rows'][0];

        $this->assertSame('To this site', $row['title']);
        $this->assertSame($label, $row['label']);
        $this->assertSame($tone, $row['tone']);
        $this->assertStringContainsString($detail, $row['detail']);
        $this->assertSame($message, $row['message']);
    }

    public static function ownAddressResults(): array {
        return array(
            'accepted' => array(array(), 'Trusted', 'success', 'This server accepts the certificate', ''),
            'no HTTPS' => array(array('is_https' => false), 'No HTTPS', 'neutral', 'does not use HTTPS', ''),
            'the certificate of another host' => array(
                array('loopback_ok' => false, 'cn_mismatch' => true, 'loopback_cert_cn' => 'server.host.example', 'loopback_error' => self::OTHER_HOST, 'loopback_error_type' => 'cn_mismatch'),
                'Wrong certificate', 'danger', 'the certificate of server.host.example instead of the one of example.test. Visitors get the right certificate.', self::OTHER_HOST,
            ),
            'a certificate the server does not trust' => array(
                array('loopback_ok' => false, 'loopback_error' => self::UNTRUSTED, 'loopback_error_type' => 'cert_untrusted'),
                'Not trusted', 'danger', 'This server does not accept the certificate', self::UNTRUSTED,
            ),
            'no answer' => array(
                array('loopback_error' => self::TIMED_OUT, 'loopback_error_type' => 'not_ssl'),
                'Could not check', 'neutral', 'The site did not answer its own server', self::TIMED_OUT,
            ),
        );
    }

    /** @dataProvider outsideResults */
    public function test_the_pages_say_whether_outside_certificates_are_verified(array $fields, string $label, string $tone, string $detail, string $message): void {
        $this->store($fields);

        $row = Sitepulse_SSL_Health::view()['rows'][1];

        $this->assertSame('To other servers', $row['title']);
        $this->assertSame($label, $row['label']);
        $this->assertSame($tone, $row['tone']);
        $this->assertStringContainsString($detail, $row['detail']);
        $this->assertSame($message, $row['message']);
    }

    public static function outsideResults(): array {
        return array(
            'verified' => array(array(), 'Working', 'success', 'verified the certificate of api.wordpress.org', ''),
            'not verified' => array(array('external_ok' => false, 'external_error' => self::UNTRUSTED, 'external_error_type' => 'cert_untrusted'), 'Failing', 'danger', 'could not verify the certificate of api.wordpress.org', self::UNTRUSTED),
            'no answer' => array(array('external_error' => self::TIMED_OUT, 'external_error_type' => 'not_ssl'), 'Could not check', 'neutral', 'api.wordpress.org did not answer', self::TIMED_OUT),
        );
    }

    public function test_a_result_the_pro_plugin_stored_is_shown(): void {
        set_transient('sitepulse_ssl_health', array(
            'loopback_ok' => false, 'loopback_error' => self::UNTRUSTED, 'loopback_error_type' => 'cert_untrusted', 'loopback_cert_cn' => 'example.test', 'expected_domain' => 'example.test',
            'cn_mismatch' => false, 'external_ok' => true, 'external_error' => null, 'checked_at' => time() - 7200, 'wp_cron_affected' => false, 'is_https' => true,
        ));

        $view = Sitepulse_SSL_Health::view();

        $this->assertSame('Not trusted', $view['rows'][0]['label']);
        $this->assertSame('Working', $view['rows'][1]['label']);
        $this->assertSame('Checked 2 hours ago.', $view['note']);
    }

    public function test_the_pages_say_when_it_was_not_checked_yet(): void {
        $view = Sitepulse_SSL_Health::view();

        $this->assertSame(array(), $view['rows']);
        $this->assertStringContainsString('Not checked yet.', $view['note']);
        $this->assertStringContainsString('https://example.test/wp-admin/admin-post.php?action=sitepulse_ssl_health_check', $view['url']);
        $this->assertStringContainsString('_wpnonce=nonce-sitepulse_ssl_health_check', $view['url']);

        $easy = $this->render('easy');
        $this->assertStringContainsString('Not checked yet.', $easy);
        $this->assertStringNotContainsString('sp-badge', $easy);
        $this->assertStringContainsString('Not checked yet.', $this->render());
    }

    public function test_the_simple_dashboard_shows_both_results_and_the_errors_own_words(): void {
        $this->store(array('loopback_ok' => false, 'cn_mismatch' => true, 'loopback_cert_cn' => 'server.host.example', 'loopback_error' => '<b>no alternative certificate subject name</b>', 'loopback_error_type' => 'cn_mismatch'));

        $html = $this->render('easy');

        $this->assertStringContainsString('<div class="sp-card sp-mb-16" id="sitepulse-ssl-health">', $html);
        $this->assertStringContainsString('Secure Connections</h3>', $html);
        $this->assertStringContainsString('<p class="sp-text-sm sp-fw-500 sp-mb-0">To this site</p>', $html);
        $this->assertStringContainsString('<span class="sp-badge sp-badge-danger">Wrong certificate</span>', $html);
        $this->assertStringContainsString('<p class="sp-text-xs sp-mono sp-mb-0">&lt;b&gt;no alternative certificate subject name&lt;/b&gt;</p>', $html);
        $this->assertStringContainsString('<span class="sp-badge sp-badge-success">Working</span>', $html);
        $this->assertSame(1, substr_count($html, 'sp-mono'), 'A result without an error has no line for one.');
        $this->assertStringContainsString('Checked 5 mins ago. This server asks the site and api.wordpress.org for one page each', $html);
        $this->assertStringContainsString('href="https://example.test/wp-admin/admin-post.php?action=sitepulse_ssl_health_check', $html);
        $this->assertStringContainsString('>Check now</a>', $html);
    }

    public function test_the_advanced_dashboard_shows_both_results_and_the_errors_own_words(): void {
        $this->store(array('external_ok' => false, 'external_error' => '<b>unable to get local issuer certificate</b>', 'external_error_type' => 'cert_untrusted'));

        $html = $this->render();

        $this->assertStringContainsString('<div class="sp-detail-item" id="sitepulse-ssl-health">', $html);
        $this->assertStringContainsString('<span class="badge bg-success">Trusted</span> <strong>To this site</strong> This server accepts the certificate', $html);
        $this->assertStringContainsString('<span class="badge bg-danger">Failing</span> <strong>To other servers</strong>', $html);
        $this->assertStringContainsString('<div class="sp-detail-meta font-monospace">&lt;b&gt;unable to get local issuer certificate&lt;/b&gt;</div>', $html);
        $this->assertSame(1, substr_count($html, 'font-monospace'), 'A result without an error has no line for one.');
        $this->assertStringContainsString('Checked 5 mins ago.', $html);
        $this->assertStringContainsString('href="https://example.test/wp-admin/admin-post.php?action=sitepulse_ssl_health_check', $html);
    }

    public function test_only_administrators_see_it(): void {
        $this->store();
        Sitepulse_Test_WP::$capabilities = array();

        $this->assertSame('', $this->render());
        $this->assertSame('', $this->render('easy'));
    }
}
