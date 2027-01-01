<?php
require_once __DIR__ . '/Support/LocalFilesystem.php';
final class EasyModeSaveQueriesTest extends Sitepulse_Test_Case {
    protected function setUp(): void {
        parent::setUp(); $_POST['nonce'] = 'nonce-wp_rest';
        Sitepulse_Test_WP::$filesystem_factory = static function () { return new Sitepulse_Test_Local_Filesystem(); };
    }
    protected function tearDown(): void {
        foreach (glob(ABSPATH . 'wp-config*') ?: array() as $file) { unlink($file); }
        parent::tearDown();
    }
    public function test_savequeries_ajax_writes_real_disposable_config_and_returns_success(): void {
        file_put_contents(ABSPATH . 'wp-config.php', "<?php\ndefine('SAVEQUERIES', false);\n");
        $response = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_enable_savequeries'));
        $this->assertTrue($response->success); $this->assertTrue($response->data['changed']);
        $this->assertStringContainsString("define('SAVEQUERIES', true);", file_get_contents(ABSPATH . 'wp-config.php'));
        $this->assertFileExists($response->data['backup']);
    }
    public function test_query_logging_is_turned_off_again_from_the_same_card_and_can_be_turned_on_after_that(): void {
        Sitepulse_Easy_Mode::init();
        $this->assertNotFalse(has_action('wp_ajax_sitepulse_disable_savequeries', array('Sitepulse_Easy_Mode', 'ajax_disable_savequeries')));
        file_put_contents(ABSPATH . 'wp-config.php', "<?php\ndefine('SAVEQUERIES', true);\nrequire_once(ABSPATH . 'wp-settings.php');\n");
        $response = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_disable_savequeries'));
        $this->assertTrue($response->success); $this->assertTrue($response->data['changed']); $this->assertTrue($response->data['previous']); $this->assertFalse($response->data['new']);
        $config = file_get_contents(ABSPATH . 'wp-config.php');
        $this->assertStringContainsString("define('SAVEQUERIES', false);", $config); $this->assertSame(1, substr_count($config, 'SAVEQUERIES'), 'The line is changed in place, not added a second time.');
        $this->assertStringContainsString("define('SAVEQUERIES', true);", file_get_contents($response->data['backup']), 'The backup holds the file as it was.');
        $again = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_disable_savequeries'));
        $this->assertTrue($again->success); $this->assertFalse($again->data['changed'], 'Already off: nothing is written.');
        unlink($response->data['backup']); // A backup is named after the second it was made in, and this test does not wait for the next one.
        $on = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_enable_savequeries'));
        $this->assertTrue($on->success); $this->assertStringContainsString("define('SAVEQUERIES', true);", file_get_contents(ABSPATH . 'wp-config.php'));
    }
    /** @dataProvider refusedTurnOffs */
    public function test_turning_query_logging_off_passes_the_checks_of_turning_it_on($prepare, $message): void {
        $original = "<?php\ndefine('SAVEQUERIES', true);\n"; file_put_contents(ABSPATH . 'wp-config.php', $original); $prepare();
        try { $response = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_disable_savequeries')); $this->assertFalse($response->success); $this->assertStringContainsString($message, $response->data['message']); }
        catch (Sitepulse_Test_Die $refused) { $this->assertSame('nonce', $message, 'Only a wrong nonce ends the request without an answer.'); }
        $this->assertSame($original, file_get_contents(ABSPATH . 'wp-config.php')); $this->assertSame(array(ABSPATH . 'wp-config.php'), glob(ABSPATH . 'wp-config*'), 'No backup is made for a refused request.');
    }
    public static function refusedTurnOffs(): array {
        return array(
            'wrong nonce' => array(static function () { $_POST['nonce'] = 'invalid'; }, 'nonce'),
            'not an administrator' => array(static function () { Sitepulse_Test_WP::$capabilities['manage_options'] = false; }, 'Permission denied'),
            'config file not writable' => array(static function () { Sitepulse_Test_WP::$filesystem_factory = static function () { $filesystem = new Sitepulse_Test_Local_Filesystem(); $filesystem->failure = 'not_writable'; return $filesystem; }; }, 'not writable'),
        );
    }
    public function test_savequeries_ajax_returns_missing_configuration_error(): void {
        $response = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_enable_savequeries'));
        $this->assertFalse($response->success); $this->assertStringContainsString('wp-config.php', $response->data['message']);
        $this->assertFileDoesNotExist(ABSPATH . 'wp-config.php');
    }
}
