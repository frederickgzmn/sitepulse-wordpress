<?php
require_once __DIR__ . '/Support/SubprocessCoverage.php';

/**
 * A site without its license, a site carrying another domain's license and a site the API knows
 * from the discontinued SitePulse Pro plugin prove that a registration is their own
 * (docs/remote-management.md, "Registering again without the license").
 */
final class RegistrationProofTest extends Sitepulse_Test_Case {
    private const TOKEN = 'a0B1c2D3e4F5a6B7c8D9e0F1a2B3c4D5a6B7c8D9e0F1a2B3c4D5e6F7a8B9c0D1';
    private const PRO_REFUSAL = "This site is still registered under the discontinued SitePulse Pro plugin. SitePulse registers it again by itself with its next site report, as soon as it can open the site's home page from the internet. Please try again after that.";

    /** What the API finds when it opens the site: the digest, or nothing. */
    private function digestOnTheSite(): string {
        $_GET['sitepulse_registration_proof'] = '1';
        try { return Sitepulse_Api_Service::registration_proof_digest(); } finally { unset($_GET['sitepulse_registration_proof']); }
    }

    private function payload(int $index = 0): array {
        return json_decode(Sitepulse_Test_WP::$http_requests[$index]['args']['body'], true);
    }

    public function test_a_site_without_a_license_proves_itself_while_it_registers_and_stops_afterwards(): void {
        $seen = array();
        Sitepulse_Test_WP::$http_queue[] = function () use (&$seen) {
            // The API checks the site while the registration is in flight.
            $seen = array(
                'token' => get_transient('sitepulse_registration_proof'),
                'kept_for' => Sitepulse_Test_WP::$transient_expirations['sitepulse_registration_proof'] ?? null,
                'digest' => $this->digestOnTheSite(),
            );
            return Sitepulse_Test_WP::response(array('success' => true, 'new_license' => 'ISSUED-LICENSE'));
        };

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertTrue($result['success']);
        $this->assertArrayNotHasKey('proof_required', $result);
        $payload = $this->payload();
        $this->assertArrayNotHasKey('license_key', $payload);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $payload['registration_proof']);
        $this->assertSame($payload['registration_proof'], $seen['token']);
        $this->assertSame(900, $seen['kept_for']);
        $this->assertSame(hash('sha256', $payload['registration_proof']), $seen['digest']);
        // One registration, one token: afterwards the site answers for none.
        $this->assertFalse(get_transient('sitepulse_registration_proof'));
        $this->assertSame('', $this->digestOnTheSite());
        $this->assertSame('ISSUED-LICENSE', get_option('sitepulse_license_key'));
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
    }

    public function test_a_registered_site_sends_no_proof_and_answers_no_check(): void {
        update_option('sitepulse_license_key', 'existing-license');
        $kept = 'not asked';
        Sitepulse_Test_WP::$http_queue[] = function () use (&$kept) {
            $kept = get_transient('sitepulse_registration_proof');
            return Sitepulse_Test_WP::response(array('license_key' => 'existing-license'));
        };

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);

        $this->assertFalse($kept);
        $this->assertArrayNotHasKey('registration_proof', $this->payload());
        $this->assertSame('existing-license', $this->payload()['license_key']);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
    }

    /** @dataProvider refusalsAProofAnswers */
    public function test_a_domain_the_api_knows_otherwise_proves_itself_and_registers_again(int $status, string $error): void {
        update_option('sitepulse_license_key', 'another-license');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => false, 'error' => $error, 'message' => 'Refused.'), $status);
        $digest = '';
        Sitepulse_Test_WP::$http_queue[] = function () use (&$digest) {
            $digest = $this->digestOnTheSite();
            return Sitepulse_Test_WP::response(array('success' => false, 'new_license' => 'REKEYED-LICENSE'));
        };

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertTrue($result['success']);
        $this->assertCount(2, Sitepulse_Test_WP::$http_requests);
        $this->assertArrayNotHasKey('registration_proof', $this->payload(0));
        $second = $this->payload(1);
        $this->assertSame('another-license', $second['license_key']);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $second['registration_proof']);
        $this->assertSame(hash('sha256', $second['registration_proof']), $digest);
        $this->assertSame('REKEYED-LICENSE', get_option('sitepulse_license_key'));
        $this->assertFalse(get_transient('sitepulse_registration_proof'));
    }

    public static function refusalsAProofAnswers(): array {
        return array(
            'registered under another license' => array(403, 'website_ownership_required'),
            'a site of the discontinued SitePulse Pro plugin' => array(409, 'pro_endpoint_required'),
        );
    }

    public function test_a_refusal_no_proof_answers_is_reported_without_another_request(): void {
        update_option('sitepulse_license_key', 'existing-license');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('message' => 'Website is not active'), 403);

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertSame(array('success' => false, 'message' => 'Website is not active', 'license_key' => null), $result);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
        $this->assertArrayNotHasKey('registration_proof', $this->payload());
        $this->assertFalse(get_transient('sitepulse_registration_proof'));
    }

    public function test_a_site_the_api_cannot_open_is_told_what_happens_next_after_one_attempt(): void {
        update_option('sitepulse_license_key', 'old-free-license');
        $refusal = Sitepulse_Test_WP::response(array('success' => false, 'error' => 'pro_endpoint_required', 'message' => 'Pro licenses must use the Pro API endpoints for entitlement validation.'), 409);
        Sitepulse_Test_WP::$http_queue = array($refusal, $refusal);

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertSame(array('success' => false, 'message' => self::PRO_REFUSAL, 'license_key' => null), $result);
        $this->assertCount(2, Sitepulse_Test_WP::$http_requests, 'One attempt with the proof, then no more.');
        $this->assertArrayHasKey('registration_proof', $this->payload(1));
        $this->assertSame('old-free-license', get_option('sitepulse_license_key'));
        $this->assertFalse(get_transient('sitepulse_registration_proof'));
    }

    public function test_a_site_without_a_license_that_is_refused_is_not_asked_twice(): void {
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => false, 'error' => 'website_ownership_required', 'message' => 'This domain is already registered with SitePulse.'), 403);

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertSame(array('success' => false, 'message' => 'This domain is already registered with SitePulse.', 'license_key' => null), $result);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
        $this->assertArrayHasKey('registration_proof', $this->payload());
        $this->assertFalse(get_transient('sitepulse_registration_proof'));
    }

    /** @dataProvider tokensTheSiteDoesNotAnswerFor */
    public function test_the_site_answers_only_for_a_token_it_keeps($kept): void {
        if (null !== $kept) { set_transient('sitepulse_registration_proof', $kept, 900); }

        $this->assertSame('', $this->digestOnTheSite());

        $_GET['sitepulse_registration_proof'] = '1';
        ob_start();
        Sitepulse_Api_Service::serve_registration_proof();
        $this->assertSame('', ob_get_clean(), 'The request goes on as for any other page.');
    }

    public static function tokensTheSiteDoesNotAnswerFor(): array {
        return array(
            'no token' => array(null),
            'too short' => array('abc123'),
            'other characters' => array(str_repeat('a', 40) . '<script>'),
            'not text' => array(array('token')),
        );
    }

    public function test_a_kept_token_is_shown_only_to_a_request_that_asks_for_it(): void {
        set_transient('sitepulse_registration_proof', self::TOKEN, 900);

        $this->assertSame('', Sitepulse_Api_Service::registration_proof_digest());
        $this->assertSame(hash('sha256', self::TOKEN), $this->digestOnTheSite());
    }

    public function test_the_api_check_gets_the_digest_alone_and_the_request_ends_there(): void {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/registration-proof.php', array('token' => self::TOKEN, 'asked' => true));

        $this->assertSame(0, $result['status'], $result['error']);
        $this->assertSame(hash('sha256', self::TOKEN), $result['output']);
    }

    /** @dataProvider requestsThatReachThePage */
    public function test_any_other_request_reaches_the_page(array $input): void {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/registration-proof.php', $input);

        $this->assertSame(0, $result['status'], $result['error']);
        $this->assertSame('the page', $result['output']);
    }

    public static function requestsThatReachThePage(): array {
        return array(
            'a token is kept but the request does not ask' => array(array('token' => self::TOKEN, 'asked' => false)),
            'the request asks but no registration is in flight' => array(array('asked' => true)),
        );
    }
}
