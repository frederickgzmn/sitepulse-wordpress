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

    protected function setUp(): void {
        parent::setUp();
        require_once __DIR__ . '/Support/Database.php';
        $GLOBALS['wpdb'] = new Sitepulse_Test_Options_Table();
    }

    protected function tearDown(): void {
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    /** What the API finds when it opens the site: the digest, or nothing. */
    private function digestOnTheSite(): string {
        $_GET['sitepulse_registration_proof'] = '1';
        try { return Sitepulse_Api_Service::registration_proof_digest(); } finally { unset($_GET['sitepulse_registration_proof']); }
    }

    /** The token the site keeps for a registration in flight, as the plugin stores it. */
    private function keep($token, int $seconds = 900): void {
        update_option('sitepulse_registration_proof', array('token' => $token, 'expires' => time() + $seconds), false);
    }

    private function payload(int $index = 0): array {
        return json_decode(Sitepulse_Test_WP::$http_requests[$index]['args']['body'], true);
    }

    public function test_a_site_without_a_license_proves_itself_while_it_registers_and_stops_afterwards(): void {
        $seen = array();
        Sitepulse_Test_WP::$http_queue[] = function () use (&$seen) {
            // The API checks the site while the registration is in flight.
            $seen = array(
                'kept' => get_option('sitepulse_registration_proof'),
                'autoload' => Sitepulse_Test_WP::$autoload['sitepulse_registration_proof'] ?? null,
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
        // Kept in the database, where the PHP process that answers the API's check finds it whatever
        // the object cache does with transients, and not loaded with every page.
        $this->assertSame(array('token', 'expires'), array_keys($seen['kept']));
        $this->assertSame($payload['registration_proof'], $seen['kept']['token']);
        $this->assertEqualsWithDelta(time() + 900, $seen['kept']['expires'], 2);
        $this->assertFalse($seen['autoload']);
        $this->assertSame(array(), Sitepulse_Test_WP::$transients);
        $this->assertSame(hash('sha256', $payload['registration_proof']), $seen['digest']);
        // One registration, one token: afterwards the site answers for none.
        $this->assertFalse(get_option('sitepulse_registration_proof'));
        $this->assertSame('', $this->digestOnTheSite());
        $this->assertSame('ISSUED-LICENSE', get_option('sitepulse_license_key'));
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
    }

    public function test_a_registered_site_sends_no_proof_and_answers_no_check(): void {
        update_option('sitepulse_license_key', 'existing-license');
        update_option('sitepulse_remote_key', 'rk_rotated');
        $kept = 'not asked';
        Sitepulse_Test_WP::$http_queue[] = function () use (&$kept) {
            $kept = get_option('sitepulse_registration_proof');
            return Sitepulse_Test_WP::response(array('success' => true, 'message' => 'License key is valid. Proceeding with the website request.'));
        };
        $before = Sitepulse_Test_WP::$options;

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);

        $this->assertFalse($kept);
        // Nothing changes on the site but the time of its last report (and the error log the report reads, which starts empty).
        $after = Sitepulse_Test_WP::$options;
        unset($after['sitepulse_last_api_request'], $after['sitepulse_error_log']);
        $this->assertSame($before, $after);
        $this->assertSame(array(), Sitepulse_Test_WP::$transients);
        $this->assertArrayNotHasKey('registration_proof', $this->payload());
        $this->assertSame('existing-license', $this->payload()['license_key']);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
    }

    /** @dataProvider refusalsAProofAnswers */
    public function test_a_domain_the_api_knows_otherwise_proves_itself_and_registers_again(int $status, string $error): void {
        update_option('sitepulse_license_key', 'another-license');
        update_option('sitepulse_remote_key', 'rk_rotated_for_the_old_license');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => false, 'error' => $error, 'message' => 'Refused.'), $status);
        $digest = '';
        Sitepulse_Test_WP::$http_queue[] = function () use (&$digest) {
            $digest = $this->digestOnTheSite();
            return Sitepulse_Test_WP::response(array('success' => false, 'new_license' => 'REKEYED-LICENSE', 'remote_signing_key' => 'license'));
        };

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertTrue($result['success']);
        $this->assertTrue($result['remote_key_reset']);
        $this->assertCount(2, Sitepulse_Test_WP::$http_requests);
        $this->assertArrayNotHasKey('registration_proof', $this->payload(0));
        $second = $this->payload(1);
        $this->assertSame('another-license', $second['license_key']);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $second['registration_proof']);
        $this->assertSame(hash('sha256', $second['registration_proof']), $digest);
        $this->assertSame('REKEYED-LICENSE', get_option('sitepulse_license_key'));
        $this->assertFalse(get_option('sitepulse_registration_proof'));
        // The API forgot the key the dashboard had rotated and says so: the site signs with its new license.
        $this->assertFalse(get_option('sitepulse_remote_key'));
    }

    /** The key the API and the plugin make from a proof token. */
    private static function keyFrom(string $token): string { return hash_hmac('sha256', 'sitepulse-remote-signing-key-v1', $token); }

    public function test_a_site_that_proved_itself_signs_with_the_key_made_from_its_proof_when_the_api_says_so(): void {
        // The dashboard had rotated the site's key. The API does not go back to the license, which may
        // have leaked: both sides make the new key from the proof, which nobody else knows.
        update_option('sitepulse_license_key', 'another-license');
        update_option('sitepulse_remote_key', 'rk_lost_meaning');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => false, 'error' => 'website_ownership_required', 'message' => 'Refused.'), 403);
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true, 'new_license' => 'REKEYED-LICENSE', 'remote_signing_key' => 'proof'));

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertTrue($result['remote_key_reset']);
        $token = $this->payload(1)['registration_proof'];
        $key = get_option('sitepulse_remote_key');
        $this->assertSame(self::keyFrom($token), $key);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $key);
        $this->assertNotSame($token, $key);
        $this->assertNotSame(hash('sha256', $token), $key, 'Not the digest the site serves to everybody.');
        $this->assertFalse(Sitepulse_Test_WP::$autoload['sitepulse_remote_key'] ?? null);
        $this->assertSame('REKEYED-LICENSE', get_option('sitepulse_license_key'));
        $this->assertFalse(get_option('sitepulse_registration_proof'));
    }

    public function test_the_key_made_from_a_proof_is_the_one_the_api_makes(): void {
        // The example of docs/remote-management.md, which the API's tests use too.
        $method = new ReflectionMethod(Sitepulse_Api_Service::class, 'proof_signing_key');
        $method->setAccessible(true);
        $this->assertSame('a7e6867d676e2f18ed034d97364812a4299ffcb654421e714dc61944b1c0bca2', $method->invoke(null, self::TOKEN));
    }

    public function test_a_site_whose_key_sitepulse_refuses_takes_the_key_made_from_its_proof_and_checks_in_with_it(): void {
        // Restored from before a rotation: the license is right, the API holds a rotated key.
        update_option('sitepulse_license_key', 'RIGHT-LICENSE');
        $this->keyRefused();
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true, 'message' => 'License key is valid. Proceeding with the website request.', 'remote_signing_key' => 'proof'));
        Sitepulse_Test_WP::$http_queue[] = function ($url, $args) {
            $answer = sitepulse_test_remote_response(array('success' => true, 'remote_management' => array('enabled' => false, 'active' => false), 'commands' => array()), 200, array('license' => self::keyFrom($this->payload()['registration_proof'])));
            return $answer($url, $args);
        };

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertTrue($result['remote_key_reset']);
        $this->assertCount(2, Sitepulse_Test_WP::$http_requests);
        $key = self::keyFrom($this->payload()['registration_proof']);
        $this->assertSame(array('RIGHT-LICENSE', $key), array(get_option('sitepulse_license_key'), get_option('sitepulse_remote_key')));
        $check_in = Sitepulse_Test_WP::$http_requests[1]['args'];
        $this->assertSame(Sitepulse_Remote_Client::request_signature('POST', '/api/website/remote/check-in', 'example.test', $check_in['headers']['X-SitePulse-Timestamp'], $check_in['headers']['X-SitePulse-Nonce'], $check_in['body'], $key), $check_in['headers']['X-SitePulse-Signature']);
        $this->assertSame('', get_option('sitepulse_remote_state')['last_refusal'], 'The answer was signed with the new key and accepted.');
    }

    /** @dataProvider answersThatDoNotSayHowTheSiteSigns */
    public function test_a_license_issued_by_an_api_that_does_not_say_how_the_site_signs_keeps_the_rotated_key(array $answer): void {
        // An API from before 1.5.3's answer re-keys a site that proved itself but keeps the key the
        // dashboard rotated. A site that still holds that key goes on checking in with it; had the
        // site deleted it, its check-ins would be refused until the API is updated.
        update_option('sitepulse_license_key', 'another-license');
        update_option('sitepulse_remote_key', 'rk_the_api_still_holds');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => false, 'error' => 'website_ownership_required', 'message' => 'Refused.'), 403);
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response($answer);

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertTrue($result['success']);
        $this->assertArrayNotHasKey('remote_key_reset', $result);
        $this->assertCount(2, Sitepulse_Test_WP::$http_requests);
        $this->assertSame('REKEYED-LICENSE', get_option('sitepulse_license_key'));
        $this->assertSame('rk_the_api_still_holds', get_option('sitepulse_remote_key'));
        $this->assertFalse(get_option('sitepulse_registration_proof'));
    }

    public static function answersThatDoNotSayHowTheSiteSigns(): array {
        return array(
            'nothing about the key' => array(array('success' => true, 'new_license' => 'REKEYED-LICENSE')),
            'another word about the key' => array(array('success' => true, 'new_license' => 'REKEYED-LICENSE', 'remote_signing_key' => 'rotated')),
            'not a word' => array(array('success' => true, 'new_license' => 'REKEYED-LICENSE', 'remote_signing_key' => array('license'))),
            'true' => array(array('success' => true, 'new_license' => 'REKEYED-LICENSE', 'remote_signing_key' => true)),
        );
    }

    /** The state remote management keeps after SitePulse refused the key of the site's last check-in. */
    private function keyRefused(string $refusal = 'invalid_signature'): void {
        update_option('sitepulse_remote_state', array('last_error' => 'http_401', 'last_refusal' => $refusal));
    }

    public function test_a_site_whose_key_sitepulse_refuses_proves_itself_with_its_license_and_drops_the_key_the_api_forgot(): void {
        // The license is right, the key is not: a copy of another site that carries its rotated key,
        // or a site restored from before a rotation. One request, with the license and the proof.
        update_option('sitepulse_license_key', 'RIGHT-LICENSE');
        update_option('sitepulse_remote_key', 'rk_of_another_time');
        $this->keyRefused();
        $digest = '';
        Sitepulse_Test_WP::$http_queue[] = function () use (&$digest) {
            $digest = $this->digestOnTheSite();
            return Sitepulse_Test_WP::response(array('success' => true, 'message' => 'License key is valid. Proceeding with the website request.', 'remote_signing_key' => 'license'));
        };

        // The site checks in at once with its license, so the next report is a plain one again.
        Sitepulse_Test_WP::$http_queue[] = sitepulse_test_remote_response(array('success' => true, 'remote_management' => array('enabled' => false, 'active' => false), 'commands' => array()), 200, array('license' => 'RIGHT-LICENSE'));

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertTrue($result['success']);
        $this->assertTrue($result['remote_key_reset']);
        $this->assertNull($result['license_key'], 'The API issued no license.');
        $this->assertSame(array('/api/website/website-request', '/api/website/remote/check-in'), array_map(static function ($request) { return parse_url($request['url'], PHP_URL_PATH); }, Sitepulse_Test_WP::$http_requests));
        $payload = $this->payload();
        $this->assertSame('RIGHT-LICENSE', $payload['license_key']);
        $this->assertSame(hash('sha256', $payload['registration_proof']), $digest);
        $this->assertSame('RIGHT-LICENSE', get_option('sitepulse_license_key'));
        $this->assertFalse(get_option('sitepulse_remote_key'));
        $this->assertFalse(get_option('sitepulse_registration_proof'));
        $check_in = Sitepulse_Test_WP::$http_requests[1]['args'];
        $this->assertSame(Sitepulse_Remote_Client::request_signature('POST', '/api/website/remote/check-in', 'example.test', $check_in['headers']['X-SitePulse-Timestamp'], $check_in['headers']['X-SitePulse-Nonce'], $check_in['body'], 'RIGHT-LICENSE'), $check_in['headers']['X-SitePulse-Signature']);
        $this->assertSame('', get_option('sitepulse_remote_state')['last_refusal']);

        // The next report is one plain request.
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true));
        Sitepulse_Api_Service::send_website_data();
        $this->assertCount(3, Sitepulse_Test_WP::$http_requests);
        $this->assertArrayNotHasKey('registration_proof', $this->payload(2));
    }

    public function test_a_site_that_is_still_refused_after_the_api_said_that_the_license_signs_checks_in_once_and_sends_no_other_report(): void {
        update_option('sitepulse_license_key', 'RIGHT-LICENSE');
        update_option('sitepulse_remote_key', 'rk_of_another_time');
        $this->keyRefused();
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true, 'remote_signing_key' => 'license'));
        Sitepulse_Test_WP::$http_queue[] = sitepulse_test_remote_refusals()['invalid_signature'][0];

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['remote_key_reset']);

        $this->assertCount(2, Sitepulse_Test_WP::$http_requests, 'The report and one check-in: no loop.');
        $this->assertSame(array(), Sitepulse_Test_WP::$http_queue);
        $this->assertSame('invalid_signature', get_option('sitepulse_remote_state')['last_refusal']);
    }

    public function test_a_site_that_registers_for_the_first_time_does_not_check_in_with_its_report(): void {
        // The API says that the license signs (a new record has no rotated key); the first check-in comes by its schedule.
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true, 'new_license' => 'ISSUED-LICENSE', 'remote_signing_key' => 'license'));

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['remote_key_reset']);

        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
    }

    /** @dataProvider answersToAProofTheApiDidNotUse */
    public function test_a_site_whose_key_sitepulse_refuses_changes_nothing_when_the_api_does_not_say_that_the_license_signs($answer, bool $success): void {
        // The API could not open the site, or it is an API from before this answer, which ignores
        // the proof of a site that holds its license: the report is a plain report.
        update_option('sitepulse_license_key', 'RIGHT-LICENSE');
        update_option('sitepulse_remote_key', 'rk_of_another_time');
        $this->keyRefused();
        Sitepulse_Test_WP::$http_queue[] = $answer;

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertSame($success, $result['success']);
        $this->assertArrayNotHasKey('remote_key_reset', $result);
        $this->assertArrayNotHasKey('proof_required', $result);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests, 'A request that carried a proof is not sent again.');
        $this->assertArrayHasKey('registration_proof', $this->payload());
        $this->assertSame('RIGHT-LICENSE', get_option('sitepulse_license_key'));
        $this->assertSame('rk_of_another_time', get_option('sitepulse_remote_key'));
        $this->assertFalse(get_option('sitepulse_registration_proof'));
    }

    public static function answersToAProofTheApiDidNotUse(): array {
        return array(
            'accepted as any report' => array(Sitepulse_Test_WP::response(array('success' => true, 'message' => 'License key is valid. Proceeding with the website request.')), true),
            'refused: the license is not the record\'s either' => array(Sitepulse_Test_WP::response(array('success' => false, 'error' => 'website_ownership_required', 'message' => 'Refused.'), 403), false),
            'no answer' => array(new WP_Error('http_request_failed', 'timeout'), false),
        );
    }

    /** @dataProvider statesThatAskForNoProof */
    public function test_a_site_with_a_license_sends_a_proof_only_after_its_key_was_refused($state): void {
        update_option('sitepulse_license_key', 'existing-license');
        update_option('sitepulse_remote_state', $state);
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true));

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);

        $this->assertArrayNotHasKey('registration_proof', $this->payload());
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
    }

    public static function statesThatAskForNoProof(): array {
        return array(
            'a check-in that worked' => array(array('last_error' => '', 'last_refusal' => '')),
            'another refusal' => array(array('last_error' => 'http_401', 'last_refusal' => 'request_expired')),
            'SitePulse not reached' => array(array('last_error' => 'unreachable')),
            'a state that is no state' => array('invalid_signature'),
        );
    }

    public function test_a_site_proves_itself_at_once_when_a_connection_button_was_refused(): void {
        // The connection box asks for it: the refusal it got is not in the state of the check-ins.
        update_option('sitepulse_license_key', 'RIGHT-LICENSE');
        update_option('sitepulse_remote_key', 'rk_of_another_time');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true, 'remote_signing_key' => 'license'));

        $result = Sitepulse_Api_Service::send_website_data(true);

        $this->assertTrue($result['remote_key_reset']);
        $this->assertArrayHasKey('registration_proof', $this->payload());
        $this->assertFalse(get_option('sitepulse_remote_key'));
    }

    public function test_the_remote_management_state_has_one_name_in_both_classes(): void {
        $this->assertSame(Sitepulse_Remote_Management::STATE_OPTION, Sitepulse_Api_Service::REMOTE_STATE_OPTION);
    }

    public function test_a_proven_registration_that_brings_the_license_the_site_already_held_drops_the_rotated_key(): void {
        // A free license is derived from the domain and the address the site registers from, so the
        // API can issue the same one again. It forgot the rotated key all the same, and says so.
        update_option('sitepulse_license_key', 'SAME-LICENSE');
        update_option('sitepulse_remote_key', 'rk_rotated');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => false, 'error' => 'website_ownership_required', 'message' => 'Refused.'), 403);
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true, 'new_license' => 'SAME-LICENSE', 'remote_signing_key' => 'license'));

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);

        $this->assertCount(2, Sitepulse_Test_WP::$http_requests);
        $this->assertSame('SAME-LICENSE', get_option('sitepulse_license_key'));
        $this->assertFalse(get_option('sitepulse_remote_key'));
        $this->assertFalse(get_option('sitepulse_registration_proof'));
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
        $this->assertFalse(get_option('sitepulse_registration_proof'));
    }

    public function test_a_site_the_api_cannot_open_is_told_what_happens_next_after_one_attempt(): void {
        update_option('sitepulse_license_key', 'old-free-license');
        update_option('sitepulse_remote_key', 'rk_rotated');
        $refusal = Sitepulse_Test_WP::response(array('success' => false, 'error' => 'pro_endpoint_required', 'message' => 'Pro licenses must use the Pro API endpoints for entitlement validation.'), 409);
        Sitepulse_Test_WP::$http_queue = array($refusal, $refusal);

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertSame(array('success' => false, 'message' => self::PRO_REFUSAL, 'license_key' => null), $result);
        $this->assertCount(2, Sitepulse_Test_WP::$http_requests, 'One attempt with the proof, then no more.');
        $this->assertArrayHasKey('registration_proof', $this->payload(1));
        $this->assertSame('old-free-license', get_option('sitepulse_license_key'));
        $this->assertSame('rk_rotated', get_option('sitepulse_remote_key'), 'A refusal changes nothing on the site.');
        $this->assertFalse(get_option('sitepulse_registration_proof'));
    }

    public function test_a_site_without_a_license_that_is_refused_is_not_asked_twice(): void {
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => false, 'error' => 'website_ownership_required', 'message' => 'This domain is already registered with SitePulse.'), 403);

        $result = Sitepulse_Api_Service::send_website_data();

        $this->assertSame(array('success' => false, 'message' => 'This domain is already registered with SitePulse.', 'license_key' => null), $result);
        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
        $this->assertArrayHasKey('registration_proof', $this->payload());
        $this->assertFalse(get_option('sitepulse_registration_proof'));
    }

    public function test_a_site_without_a_license_drops_a_rotated_key_left_from_an_earlier_registration(): void {
        update_option('sitepulse_remote_key', 'rk_left_behind');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true, 'new_license' => array('license_key' => 'ISSUED-LICENSE', 'type' => 'free', 'status' => 'active'), 'remote_signing_key' => 'license'));

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);

        $this->assertSame('ISSUED-LICENSE', get_option('sitepulse_license_key'));
        $this->assertFalse(get_option('sitepulse_remote_key'));
    }

    /** @dataProvider renewals */
    public function test_a_license_renewed_without_a_proof_keeps_the_rotated_key(array $answer): void {
        // An expired free license is replaced on the API's own decision: the API keeps the rotated key, and so does the site.
        update_option('sitepulse_license_key', 'expired-license');
        update_option('sitepulse_remote_key', 'rk_rotated');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response($answer);

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);

        $this->assertCount(1, Sitepulse_Test_WP::$http_requests);
        $this->assertArrayNotHasKey('registration_proof', $this->payload());
        $this->assertSame('RENEWED-LICENSE', get_option('sitepulse_license_key'));
        $this->assertSame('rk_rotated', get_option('sitepulse_remote_key'));
        $this->assertFalse(get_option('sitepulse_registration_proof'));
    }

    public static function renewals(): array {
        return array(
            'an expired license' => array(array('success' => true, 'message' => 'Provided license key is expired. A new free license has been generated.', 'new_license' => 'RENEWED-LICENSE')),
            'a license the API replaces' => array(array('success' => false, 'message' => 'Provided license key is invalid. A new free license has been generated. Scan scheduled for next month.', 'new_license' => 'RENEWED-LICENSE')),
            'a license with its details' => array(array('success' => true, 'new_license' => array('license_key' => 'RENEWED-LICENSE', 'type' => 'free'))),
        );
    }

    public function test_a_proven_registration_that_brings_no_new_license_keeps_the_rotated_key(): void {
        // The site deletes its rotated key only when the API says that the license signs: an answer without that means it ignored the proof.
        update_option('sitepulse_license_key', 'pro-row-license');
        update_option('sitepulse_remote_key', 'rk_rotated');
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => false, 'error' => 'pro_endpoint_required', 'message' => 'Refused.'), 409);
        Sitepulse_Test_WP::$http_queue[] = Sitepulse_Test_WP::response(array('success' => true, 'message' => 'License key is valid. Proceeding with the website request.'));

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);

        $this->assertSame('pro-row-license', get_option('sitepulse_license_key'));
        $this->assertSame('rk_rotated', get_option('sitepulse_remote_key'));
        $this->assertFalse(get_option('sitepulse_registration_proof'));
    }

    public function test_the_rotated_key_has_one_name_in_both_classes(): void {
        // WP-Cron can load the API service without remote management, so the service names the option itself.
        $this->assertSame(Sitepulse_Remote_Management::KEY_OPTION, Sitepulse_Api_Service::REMOTE_KEY_OPTION);
    }

    public function test_a_registration_that_returns_leaves_the_token_of_another_one_in_flight(): void {
        $other = strrev(self::TOKEN);
        Sitepulse_Test_WP::$http_queue[] = function () use ($other) {
            // Another PHP process starts a registration while this one waits for the API.
            $this->keep($other);
            return Sitepulse_Test_WP::response(array('success' => true, 'new_license' => 'ISSUED-LICENSE'));
        };

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);

        $this->assertSame($other, get_option('sitepulse_registration_proof')['token']);
        $this->assertSame(hash('sha256', $other), $this->digestOnTheSite());
    }

    public function test_a_registration_that_returns_removes_a_token_record_it_cannot_read(): void {
        Sitepulse_Test_WP::$http_queue[] = static function () {
            update_option('sitepulse_registration_proof', 'damaged', false);
            return Sitepulse_Test_WP::response(array('success' => true, 'new_license' => 'ISSUED-LICENSE'));
        };

        $this->assertTrue(Sitepulse_Api_Service::send_website_data()['success']);

        $this->assertFalse(get_option('sitepulse_registration_proof'));
    }

    public function test_a_token_whose_request_never_returned_is_not_answered_for_after_15_minutes(): void {
        $this->keep(self::TOKEN, 2);
        $this->assertSame(hash('sha256', self::TOKEN), $this->digestOnTheSite());

        $this->keep(self::TOKEN, -1);
        $this->assertSame('', $this->digestOnTheSite());
    }

    /** @dataProvider tokensTheSiteDoesNotAnswerFor */
    public function test_the_site_answers_only_for_a_token_it_keeps($kept, bool $transient = false): void {
        if ($transient) { set_transient('sitepulse_registration_proof', self::TOKEN, 900); }
        if (null !== $kept) { update_option('sitepulse_registration_proof', $kept, false); }

        $this->assertSame('', $this->digestOnTheSite());
    }

    public static function tokensTheSiteDoesNotAnswerFor(): array {
        return array(
            'no token' => array(null),
            'too short' => array(array('token' => 'abc123', 'expires' => PHP_INT_MAX)),
            'other characters' => array(array('token' => str_repeat('a', 40) . '<script>', 'expires' => PHP_INT_MAX)),
            'not text' => array(array('token' => array(self::TOKEN), 'expires' => PHP_INT_MAX)),
            'no expiry' => array(array('token' => self::TOKEN)),
            'the token alone, as a transient kept it' => array(self::TOKEN),
            'a transient of the same name' => array(null, true),
        );
    }

    public function test_the_token_is_read_from_the_database_not_from_this_process_object_cache(): void {
        // The registration runs in another PHP process (WP-Cron on the command line, another web
        // server). With a persistent object cache the two do not share, this process's cache says
        // there is no token, or still holds the token of an earlier registration.
        $GLOBALS['wpdb'] = new Sitepulse_Test_Database();
        $GLOBALS['wpdb']->var = serialize(array('token' => self::TOKEN, 'expires' => time() + 900));

        $this->assertSame(hash('sha256', self::TOKEN), $this->digestOnTheSite(), 'The cache knows no token; the database row answers.');
        $this->assertSame(array("SELECT option_value FROM wp_options WHERE option_name = 'sitepulse_registration_proof' LIMIT 1"), $GLOBALS['wpdb']->queries);

        $this->keep(str_repeat('b', 64));
        $this->assertSame(hash('sha256', self::TOKEN), $this->digestOnTheSite(), 'A token left in the cache does not answer for the one in the database.');

        $GLOBALS['wpdb']->var = null;
        $this->assertSame('', $this->digestOnTheSite(), 'No row, no answer, whatever the cache holds.');
    }

    public function test_a_kept_token_is_shown_only_to_a_request_that_asks_for_it(): void {
        $this->keep(self::TOKEN);

        $this->assertSame('', Sitepulse_Api_Service::registration_proof_digest());
        $this->assertSame(hash('sha256', self::TOKEN), $this->digestOnTheSite());
    }

    public function test_the_api_check_gets_the_digest_alone_and_the_request_ends_there(): void {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/registration-proof.php', array('token' => self::TOKEN, 'asked' => true));

        $this->assertSame(0, $result['status'], $result['error']);
        $this->assertSame(hash('sha256', self::TOKEN), $result['output']);
    }

    /** @dataProvider requestsThatReachThePage */
    public function test_any_other_request_reaches_the_page(array $input, string $expected): void {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/registration-proof.php', $input);

        $this->assertSame(0, $result['status'], $result['error']);
        $this->assertSame($expected, $result['output']);
    }

    public static function requestsThatReachThePage(): array {
        return array(
            'a token is kept but the request does not ask' => array(array('token' => self::TOKEN, 'asked' => false), 'the page'),
            // A page cache that kept the home page under this address would answer the API's check of a later registration.
            'the request asks but no registration is in flight' => array(array('asked' => true), 'the page, kept out of page caches'),
            'the request asks after the token expired' => array(array('token' => self::TOKEN, 'expires_in' => -1, 'asked' => true), 'the page, kept out of page caches'),
            'the request asks for a token that is no token' => array(array('token' => 'abc123', 'asked' => true), 'the page, kept out of page caches'),
        );
    }
}
