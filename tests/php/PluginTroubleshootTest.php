<?php
require_once __DIR__ . '/Support/SubprocessCoverage.php';
require_once __DIR__ . '/Support/PluginTroubleshoot.php';

/**
 * Plugin troubleshooting: an administrator turns plugins off for their own browser session, through
 * a helper file SitePulse writes to the must-use plugins folder only on request.
 */
final class PluginTroubleshootTest extends Sitepulse_Test_Case {
    private const CLASS_NAME = 'Sitepulse_Plugin_Troubleshoot';
    private const ACTIVE = array('sitepulse/loader.php', 'demo/main.php', 'forms/forms.php');
    private const VIEW_URL = 'https://example.test/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=troubleshoot';
    private const EXIT_URL = 'https://example.test/wp-admin/admin-post.php?action=sitepulse_troubleshoot&do=exit&_wp_http_referer=%2F&_wpnonce=nonce-sitepulse_troubleshoot';

    /** @var Sitepulse_Test_Troubleshoot_Filesystem */
    private $filesystem;

    protected function setUp(): void {
        parent::setUp();
        unset($_COOKIE['sitepulse_troubleshoot']);
        $this->emptyMustUseFolder();
        $GLOBALS['sitepulse_test_opcache_invalidated'] = array();
        Sitepulse_Test_WP::$plugins = array('demo/main.php' => array('Name' => 'Demo Shop'), 'forms/forms.php' => array('Name' => ''));
        update_option('active_plugins', self::ACTIVE);
        $filesystem = $this->filesystem = new Sitepulse_Test_Troubleshoot_Filesystem();
        Sitepulse_Test_WP::$filesystem_factory = static function () use ($filesystem) { return $filesystem; };
    }

    protected function tearDown(): void {
        unset($_COOKIE['sitepulse_troubleshoot']);
        $this->emptyMustUseFolder();
        parent::tearDown();
    }

    private function emptyMustUseFolder(): void {
        clearstatcache();
        if (!is_dir(WPMU_PLUGIN_DIR)) { return; }
        foreach (array_diff(scandir(WPMU_PLUGIN_DIR), array('.', '..')) as $entry) {
            $path = WPMU_PLUGIN_DIR . '/' . $entry;
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        rmdir(WPMU_PLUGIN_DIR);
    }

    private static function token(): string { return str_repeat('a1B2', 10); }

    /** A session of this browser, as an earlier request stored it. */
    private function session(array $plugins, int $user = 1, int $lasts = 3600): int {
        $expires = time() + $lasts;
        $_COOKIE['sitepulse_troubleshoot'] = self::token();
        update_option('sitepulse_troubleshoot_sessions', array(hash('sha256', self::token()) => array('user' => $user, 'plugins' => $plugins, 'expires' => $expires)));
        return $expires;
    }

    private function install(): void {
        $this->assertSame('installed', Sitepulse_Plugin_Troubleshoot::install_helper());
    }

    /** The request reaches WordPress with this browser's plugins left out, as the helper file arranges. */
    private function leaveOut(array $active = self::ACTIVE): array {
        $this->assertTrue(Sitepulse_Plugin_Troubleshoot::start_filtering($active, 'sitepulse/loader.php'));
        return apply_filters('option_active_plugins', $active);
    }

    private function redirect(): string {
        try { Sitepulse_Plugin_Troubleshoot::handle(); } catch (Sitepulse_Test_Redirect $redirect) { return $redirect->getMessage(); }
        $this->fail('Expected a redirect.');
    }

    private function render(array $query = array()): string {
        $_GET = array_merge(array('page' => 'wpsp_sitepulse', 'sp_view' => 'troubleshoot'), $query);
        ob_start();
        try { require SITEPULSE_PATH . 'templates/easy/views/troubleshoot.php'; return ob_get_contents(); }
        finally { ob_end_clean(); }
    }

    private function notice(): string {
        ob_start();
        try { Sitepulse_Plugin_Troubleshoot::admin_notice(); return ob_get_contents(); }
        finally { ob_end_clean(); }
    }

    private function request(array $input): array {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/plugin-troubleshoot.php', $input);
        $this->assertSame(0, $result['status'], $result['error'] . $result['output']);
        $this->assertSame('', $result['error']);
        $data = json_decode(trim($result['output']), true);
        $this->assertIsArray($data, $result['output']);
        return $data;
    }

    public function test_the_feature_registers_its_actions_toolbar_notice_and_plugins_screen_rules(): void {
        Sitepulse_Plugin_Troubleshoot::init();

        $this->assertSame(10, has_action('admin_post_sitepulse_troubleshoot', array(self::CLASS_NAME, 'handle')));
        $this->assertSame(100, has_action('admin_bar_menu', array(self::CLASS_NAME, 'admin_bar')), 'After the SitePulse toolbar menu it is added to.');
        $this->assertSame(10, has_action('admin_notices', array(self::CLASS_NAME, 'admin_notice')));
        $this->assertSame(10, has_action('load-plugins.php', array(self::CLASS_NAME, 'show_stored_plugins')));
        $this->assertSame(20, has_action('load-plugins.php', array(self::CLASS_NAME, 'block_hidden_deactivation')));
        $this->assertSame(20, has_filter('plugin_action_links', array(self::CLASS_NAME, 'plugin_links')));
        $this->assertSame(2, $GLOBALS['wp_filter']['plugin_action_links']->callbacks[20][self::CLASS_NAME . '::plugin_links']['accepted_args']);
        $this->assertSame(10, has_action('wp_logout', array(self::CLASS_NAME, 'end_session')));
        $this->assertSame(10, has_action('deactivate_sitepulse/loader.php', array(self::CLASS_NAME, 'remove_helper')), 'Deactivating SitePulse removes its helper file.');
    }

    public function test_troubleshooting_is_for_single_sites(): void {
        $this->assertTrue(Sitepulse_Plugin_Troubleshoot::is_supported());

        Sitepulse_Test_WP::$multisite = true;

        $this->assertFalse(Sitepulse_Plugin_Troubleshoot::is_supported());
    }

    public function test_a_session_is_this_browsers_token_for_as_long_as_it_lasts(): void {
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session());
        $this->assertSame(array(), Sitepulse_Plugin_Troubleshoot::disabled_plugins());

        $expires = $this->session(array('demo/main.php', 7, array('x'), 'forms/forms.php'));

        $this->assertSame(array('user' => 1, 'plugins' => array('demo/main.php', 'forms/forms.php'), 'expires' => $expires), Sitepulse_Plugin_Troubleshoot::current_session());
        $this->assertSame(array('demo/main.php', 'forms/forms.php'), Sitepulse_Plugin_Troubleshoot::disabled_plugins());

        foreach (array('short', str_repeat('a1B-', 10), str_repeat('z', 40), array(self::token())) as $cookie) {
            $_COOKIE['sitepulse_troubleshoot'] = $cookie;
            $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session(), json_encode($cookie));
        }
    }

    /** @dataProvider sessionsThatDoNotCount */
    public function test_an_ended_or_damaged_session_turns_nothing_off($stored): void {
        $_COOKIE['sitepulse_troubleshoot'] = self::token();
        update_option('sitepulse_troubleshoot_sessions', $stored);

        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session());
        $this->assertFalse(Sitepulse_Plugin_Troubleshoot::start_filtering(self::ACTIVE, 'sitepulse/loader.php'));
    }

    public static function sessionsThatDoNotCount(): array {
        $key = hash('sha256', self::token());
        return array(
            'ended a second ago' => array(array($key => array('user' => 1, 'plugins' => array('demo/main.php'), 'expires' => time() - 1))),
            'not a list of sessions' => array('corrupt'),
            'not a session' => array(array($key => 'corrupt')),
            'no plugins' => array(array($key => array('user' => 1, 'expires' => time() + 60))),
            'plugins are not a list' => array(array($key => array('user' => 1, 'plugins' => 'demo/main.php', 'expires' => time() + 60))),
            'no end' => array(array($key => array('user' => 1, 'plugins' => array('demo/main.php')))),
        );
    }

    public function test_the_chosen_plugins_are_left_out_for_this_browser_and_sitepulse_always_loads(): void {
        $active = array('sitepulse/loader.php', 'demo/main.php', 'forms/forms.php', 'seo/seo.php');
        $this->session(array('demo/main.php', 'sitepulse/loader.php', 'seo/seo.php'));

        $this->assertSame(array('sitepulse/loader.php', 'forms/forms.php'), $this->leaveOut($active));

        $this->assertSame(-999, has_filter('option_active_plugins', array(self::CLASS_NAME, 'filter_plugins')), 'Before anything else reads the list.');
        $this->assertSame(999, has_filter('pre_update_option_active_plugins', array(self::CLASS_NAME, 'keep_hidden_plugins')));
        $this->assertSame(0, has_action('init', array(self::CLASS_NAME, 'verify_owner')));
        $this->assertSame(array('demo/main.php', 'seo/seo.php'), Sitepulse_Plugin_Troubleshoot::hidden_plugins());
        $this->assertFalse(apply_filters('option_active_plugins', false), 'A damaged option is left as it is.');
        $this->assertSame(array(7, 'forms/forms.php'), Sitepulse_Plugin_Troubleshoot::filter_plugins(array(7, 'forms/forms.php')));
    }

    public function test_nothing_is_left_out_without_a_session_on_a_network_beside_sitepulse_pro_or_for_a_paused_request(): void {
        $start = static function (array $active = self::ACTIVE) { return Sitepulse_Plugin_Troubleshoot::start_filtering($active, 'sitepulse/loader.php'); };

        $this->assertFalse($start(), 'No session.');

        $this->session(array('sitepulse/loader.php'));
        $this->assertFalse($start(), 'SitePulse itself is never turned off.');

        $this->session(array('demo/main.php'));
        Sitepulse_Test_WP::$multisite = true;
        $this->assertFalse($start(), 'A multisite network.');
        Sitepulse_Test_WP::$multisite = false;

        $this->assertFalse($start(array('sitepulse/loader.php', 7, 'demo/main.php', 'sitepulse-pro/loader.php')), 'SitePulse stays off beside the discontinued SitePulse Pro plugin.');

        $_GET['sitepulse_troubleshoot_pause'] = '1';
        $this->assertFalse($start(), 'The address that loads every plugin once.');
        unset($_GET['sitepulse_troubleshoot_pause']);

        $this->assertFalse(has_filter('option_active_plugins'));
        $this->assertSame(array(), Sitepulse_Plugin_Troubleshoot::hidden_plugins());
        $this->assertTrue($start(), 'The same session on an ordinary request.');
    }

    public function test_the_file_sitepulse_pro_left_behind_does_not_filter_a_second_time(): void {
        $pro = array('Sitepulse_Pro_Plugin_Manager_Early', 'filter_plugins');
        add_filter('option_active_plugins', $pro, -999);
        add_filter('site_option_active_sitewide_plugins', $pro, -999);
        $this->session(array('demo/main.php'));

        $this->assertSame(array('sitepulse/loader.php', 'forms/forms.php'), $this->leaveOut());

        $this->assertFalse(has_filter('option_active_plugins', $pro));
        $this->assertFalse(has_filter('site_option_active_sitewide_plugins', $pro));
    }

    public function test_a_saved_list_of_active_plugins_keeps_the_plugins_left_out_of_this_request(): void {
        $active = array('sitepulse/loader.php', 'demo/main.php', 'forms/forms.php', 'seo/seo.php');
        $this->session(array('demo/main.php', 'seo/seo.php'));
        $loaded = $this->leaveOut($active);

        // WordPress activates a plugin: it reads the list, adds the plugin and saves the list.
        $saved = apply_filters('pre_update_option_active_plugins', array_merge($loaded, array('new/new.php')));

        $this->assertSame(array('sitepulse/loader.php', 'forms/forms.php', 'new/new.php', 'demo/main.php', 'seo/seo.php'), $saved, 'The two plugins stay active for everyone.');
        $this->assertSame($active, apply_filters('pre_update_option_active_plugins', $active), 'A list that has them is saved as it is.');
        $this->assertSame('corrupt', Sitepulse_Plugin_Troubleshoot::keep_hidden_plugins('corrupt'));
    }

    public function test_a_session_ends_when_the_logged_in_user_is_not_its_administrator(): void {
        Sitepulse_Plugin_Troubleshoot::verify_owner();
        $this->session(array('demo/main.php'));

        Sitepulse_Plugin_Troubleshoot::verify_owner();
        $this->assertNotNull(Sitepulse_Plugin_Troubleshoot::current_session(), 'Its own administrator keeps it.');

        Sitepulse_Test_WP::$user_id = 2;
        Sitepulse_Plugin_Troubleshoot::verify_owner();
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session(), 'Another user, or nobody logged in.');
        $this->assertArrayNotHasKey('sitepulse_troubleshoot', $_COOKIE);
        $this->assertFalse(get_option('sitepulse_troubleshoot_sessions'));

        Sitepulse_Test_WP::$user_id = 1;
        $this->session(array('demo/main.php'));
        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        Sitepulse_Plugin_Troubleshoot::verify_owner();
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session(), 'An administrator who may no longer manage the site.');
    }

    public function test_exiting_ends_this_browsers_session_and_no_other(): void {
        $other = hash('sha256', str_repeat('z', 40));
        $this->session(array('demo/main.php'));
        $sessions = get_option('sitepulse_troubleshoot_sessions');
        $sessions[$other] = array('user' => 2, 'plugins' => array('seo/seo.php'), 'expires' => time() + 600);
        $sessions['ended'] = array('user' => 3, 'plugins' => array('demo/main.php'), 'expires' => time() - 600);
        update_option('sitepulse_troubleshoot_sessions', $sessions);

        Sitepulse_Plugin_Troubleshoot::end_session();

        $this->assertSame(array($other), array_keys(get_option('sitepulse_troubleshoot_sessions')), 'This one and the one that had ended are gone.');
        $this->assertFalse(Sitepulse_Test_WP::$autoload['sitepulse_troubleshoot_sessions'], 'Not loaded on every request.');
        $this->assertArrayNotHasKey('sitepulse_troubleshoot', $_COOKIE);

        Sitepulse_Plugin_Troubleshoot::end_session();
        $this->assertSame(array($other), array_keys(get_option('sitepulse_troubleshoot_sessions')), 'A browser without a session ends nothing.');
    }

    public function test_every_active_plugin_but_sitepulse_can_be_turned_off_and_the_sites_own_list_is_read(): void {
        $this->assertSame(array('demo/main.php', 'forms/forms.php'), Sitepulse_Plugin_Troubleshoot::manageable_plugins());

        update_option('active_plugins', array('sitepulse/loader.php', 7, 'demo/main.php'));
        $this->assertSame(array('demo/main.php'), Sitepulse_Plugin_Troubleshoot::manageable_plugins());
        update_option('active_plugins', 'corrupt');
        $this->assertSame(array(), Sitepulse_Plugin_Troubleshoot::manageable_plugins());

        // WordPress passes the stored list through the option's filters when it is read.
        update_option('active_plugins', self::ACTIVE);
        add_filter('pre_option_active_plugins', static function () { return apply_filters('option_active_plugins', Sitepulse_Test_WP::$options['active_plugins']); });
        $this->session(array('demo/main.php'));
        $this->leaveOut();

        $this->assertSame(array('sitepulse/loader.php', 'forms/forms.php'), get_option('active_plugins'), 'What this request loads.');
        $this->assertSame(array('demo/main.php', 'forms/forms.php'), Sitepulse_Plugin_Troubleshoot::manageable_plugins(), 'What is active on the site.');
        $this->assertSame(-999, has_filter('option_active_plugins', array(self::CLASS_NAME, 'filter_plugins')), 'The session applies again afterwards.');
        $this->assertSame(array('sitepulse/loader.php', 'forms/forms.php'), get_option('active_plugins'));
    }

    public function test_the_helper_file_is_written_on_request_checked_and_removed_again(): void {
        $path = WPMU_PLUGIN_DIR . '/sitepulse-troubleshoot.php';
        $this->assertSame($path, Sitepulse_Plugin_Troubleshoot::helper_path());
        $this->assertSame(realpath(SITEPULSE_PATH . 'inc/mu-plugin/sitepulse-troubleshoot.php'), realpath(Sitepulse_Plugin_Troubleshoot::helper_source()));
        $this->assertSame('missing', Sitepulse_Plugin_Troubleshoot::helper_status());
        update_option('sitepulse_troubleshoot_sessions', array('from an earlier installation' => array()));

        $this->assertSame('installed', Sitepulse_Plugin_Troubleshoot::install_helper());

        $this->assertFileEquals(Sitepulse_Plugin_Troubleshoot::helper_source(), $path);
        $this->assertSame('installed', Sitepulse_Plugin_Troubleshoot::helper_status());
        $this->assertSame('sitepulse/loader.php', get_option('sitepulse_troubleshoot_mu')['plugin']);
        $this->assertFalse(Sitepulse_Test_WP::$autoload['sitepulse_troubleshoot_mu']);
        $this->assertFalse(get_option('sitepulse_troubleshoot_sessions'), 'Sessions from before do not come back with the file.');
        $this->assertSame(array($path), $GLOBALS['sitepulse_test_opcache_invalidated']);

        $this->assertSame('installed', Sitepulse_Plugin_Troubleshoot::install_helper());
        $this->assertSame(array($path), $GLOBALS['sitepulse_test_opcache_invalidated'], 'A file that is in place is not written again.');

        $this->session(array('demo/main.php'));
        $this->assertTrue(Sitepulse_Plugin_Troubleshoot::remove_helper());

        $this->assertFileDoesNotExist($path);
        $this->assertFalse(get_option('sitepulse_troubleshoot_mu'));
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session(), 'Nobody is left troubleshooting.');
        $this->assertSame('missing', Sitepulse_Plugin_Troubleshoot::helper_status());
        $this->assertTrue(Sitepulse_Plugin_Troubleshoot::remove_helper(), 'Nothing there: nothing to do.');
    }

    public function test_a_file_sitepulse_did_not_write_is_never_replaced_or_deleted(): void {
        $path = Sitepulse_Plugin_Troubleshoot::helper_path();
        mkdir(WPMU_PLUGIN_DIR, 0777, true);
        file_put_contents($path, "<?php // somebody else's file\n");
        update_option('sitepulse_troubleshoot_mu', array('plugin' => 'sitepulse/loader.php', 'installed' => 1));

        $this->assertSame('foreign', Sitepulse_Plugin_Troubleshoot::helper_status());
        $this->assertSame('foreign', Sitepulse_Plugin_Troubleshoot::install_helper());
        $this->assertFalse(Sitepulse_Plugin_Troubleshoot::remove_helper());

        $this->assertSame("<?php // somebody else's file\n", file_get_contents($path));
        $this->assertSame(array(), $this->filesystem->deleted);
        $this->assertFalse(get_option('sitepulse_troubleshoot_mu'), 'SitePulse stops counting on it.');

        // A folder in the file's place is not SitePulse's either.
        unlink($path);
        mkdir($path);
        $this->assertSame('foreign', Sitepulse_Plugin_Troubleshoot::helper_status());
        $this->assertFalse(Sitepulse_Plugin_Troubleshoot::remove_helper());
        $this->assertDirectoryExists($path);
    }

    public function test_a_helper_file_from_another_version_or_plugin_folder_is_outdated_until_it_is_written_again(): void {
        $this->install();
        $path = Sitepulse_Plugin_Troubleshoot::helper_path();
        file_put_contents($path, file_get_contents($path) . "\n// what an earlier version of SitePulse wrote");

        $this->assertSame('outdated', Sitepulse_Plugin_Troubleshoot::helper_status());
        $this->assertSame('helper', Sitepulse_Plugin_Troubleshoot::start_session(array('demo/main.php')), 'No session starts on it.');
        $this->assertSame('installed', Sitepulse_Plugin_Troubleshoot::install_helper());
        $this->assertFileEquals(Sitepulse_Plugin_Troubleshoot::helper_source(), $path);

        update_option('sitepulse_troubleshoot_mu', array('plugin' => 'sitepulse-old/loader.php', 'installed' => 1));
        $this->assertSame('outdated', Sitepulse_Plugin_Troubleshoot::helper_status(), 'Written for SitePulse in another folder.');
        delete_option('sitepulse_troubleshoot_mu');
        $this->assertSame('outdated', Sitepulse_Plugin_Troubleshoot::helper_status(), 'No record of it.');

        $this->assertSame('installed', Sitepulse_Plugin_Troubleshoot::install_helper());
        $this->assertSame('sitepulse/loader.php', get_option('sitepulse_troubleshoot_mu')['plugin']);
    }

    public function test_a_server_that_cannot_take_the_file_is_left_as_it_was(): void {
        Sitepulse_Test_WP::$filesystem_method = 'ftpext';
        $this->assertSame('unwritable', Sitepulse_Plugin_Troubleshoot::install_helper(), 'WordPress would need FTP credentials.');
        Sitepulse_Test_WP::$filesystem_method = 'direct';

        add_filter('file_mod_allowed', '__return_false');
        $this->assertSame('unwritable', Sitepulse_Plugin_Troubleshoot::install_helper(), 'File changes are switched off on this site.');
        remove_filter('file_mod_allowed', '__return_false');

        $this->filesystem->fail = 'mkdir';
        $this->assertSame('unwritable', Sitepulse_Plugin_Troubleshoot::install_helper());
        $this->assertDirectoryDoesNotExist(WPMU_PLUGIN_DIR);
        $this->assertFalse(get_option('sitepulse_troubleshoot_mu'));

        foreach (array('write', 'partial', 'altered') as $failure) {
            $this->filesystem->fail = $failure;
            $this->assertSame('failed', Sitepulse_Plugin_Troubleshoot::install_helper(), $failure);
            $this->assertFileDoesNotExist(Sitepulse_Plugin_Troubleshoot::helper_path(), $failure);
            $this->assertFalse(get_option('sitepulse_troubleshoot_mu'), $failure);
        }
        $this->assertSame(array(), $GLOBALS['sitepulse_test_opcache_invalidated']);

        $this->filesystem->fail = '';
        $this->assertSame('installed', Sitepulse_Plugin_Troubleshoot::install_helper());
    }

    public function test_a_session_needs_the_helper_file_and_a_plugin_other_than_sitepulse(): void {
        $this->assertSame('helper', Sitepulse_Plugin_Troubleshoot::start_session(array('demo/main.php')));
        $this->assertFalse(get_option('sitepulse_troubleshoot_sessions'));

        $this->install();
        $this->assertSame('ended', Sitepulse_Plugin_Troubleshoot::start_session(array('sitepulse/loader.php', 'inactive/plugin.php', array('demo/main.php'), 7)));
        $this->assertFalse(get_option('sitepulse_troubleshoot_sessions'));

        $this->session(array('demo/main.php'));
        $this->assertSame('ended', Sitepulse_Plugin_Troubleshoot::start_session(array()), 'Nothing chosen ends the session.');
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session());
    }

    public function test_installing_starting_and_the_next_request_through_the_helper_file(): void {
        $flow = $this->request(array('mode' => 'flow', 'plugins' => array('demo/main.php', 'sitepulse/loader.php', 'unknown/plugin.php')));

        $this->assertSame('installed', $flow['install']);
        $this->assertTrue($flow['installed_copy_matches']);
        $this->assertSame('started', $flow['save']);
        $token = $flow['first']['token'];
        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9]{40}\z/', $token);
        $this->assertSame(array(hash('sha256', $token)), array_keys($flow['first']['sessions']), 'The site keeps the token\'s SHA-256, not the token.');
        $session = $flow['first']['sessions'][hash('sha256', $token)];
        $this->assertSame(1, $session['user']);
        $this->assertSame(array('demo/main.php'), $session['plugins'], 'Only active plugins other than SitePulse.');
        $this->assertEqualsWithDelta($flow['now'] + 12 * HOUR_IN_SECONDS, $session['expires'], 5);
        $this->assertStringNotContainsString($token, json_encode($flow['first']['sessions']));
        $this->assertFalse($flow['first']['autoload']);

        $this->assertSame(-999, $flow['filtering']);
        $this->assertSame(array('sitepulse/loader.php', 'forms/forms.php'), $flow['loaded']);
        $this->assertSame(array('demo/main.php'), $flow['hidden']);

        $this->assertSame('started', $flow['toggle']);
        $this->assertNotSame($token, $flow['second_token']);
        $this->assertSame(array(hash('sha256', $flow['second_token'])), array_keys($flow['sessions']), 'The browser\'s earlier session is replaced.');
        $this->assertSame(array('demo/main.php', 'forms/forms.php'), $flow['off']);
    }

    public function test_no_session_is_stored_when_the_cookie_cannot_be_sent(): void {
        $flow = $this->request(array('mode' => 'flow', 'plugins' => array('demo/main.php'), 'output_first' => true));

        $this->assertSame('installed', $flow['install']);
        $this->assertSame('headers', $flow['save']);
        $this->assertSame(array('token' => '', 'sessions' => array(), 'autoload' => null), $flow['first']);
        $this->assertFalse($flow['filtering']);
        $this->assertSame(self::ACTIVE, $flow['loaded']);
        $this->assertSame('headers', $flow['toggle']);
        $this->assertSame(array(), $flow['off']);
    }

    /** @dataProvider requestsTheHelperFileLeavesAlone */
    public function test_the_helper_file_does_nothing_for_other_requests(array $input, bool $class_loaded): void {
        $result = $this->request(array('mode' => 'helper') + $input);

        $this->assertSame(array('class_loaded' => $class_loaded, 'filtering' => false, 'plugins' => $input['active'] ?? self::ACTIVE, 'leaked' => array()), $result);
    }

    public static function requestsTheHelperFileLeavesAlone(): array {
        $record = array('plugin' => 'sitepulse/loader.php', 'installed' => 1);
        $session = array('cookie' => self::token(), 'off' => array('demo/main.php'));
        return array(
            'a visitor without the cookie' => array(array('record' => $record, 'sitepulse_folder' => true), false),
            'a multisite network' => array($session + array('record' => $record, 'sitepulse_folder' => true, 'multisite' => true), false),
            'no record that SitePulse wrote the file' => array($session + array('sitepulse_folder' => true), false),
            'a damaged record' => array($session + array('record' => array('plugin' => array('sitepulse/loader.php')), 'sitepulse_folder' => true), false),
            'a record that leaves the plugins folder' => array($session + array('record' => array('plugin' => '../sitepulse/loader.php'), 'active' => array('../sitepulse/loader.php', 'demo/main.php'), 'sitepulse_folder' => true), false),
            'SitePulse is not active' => array($session + array('record' => $record, 'active' => array('demo/main.php', 'forms/forms.php'), 'sitepulse_folder' => true), false),
            'SitePulse is not in its folder' => array($session + array('record' => $record), false),
            'a cookie without a session' => array(array('cookie' => self::token(), 'record' => $record, 'sitepulse_folder' => true), true),
            'the address that loads every plugin once' => array($session + array('record' => $record, 'sitepulse_folder' => true, 'get' => array('sitepulse_troubleshoot_pause' => '1')), true),
        );
    }

    public function test_the_helper_file_leaves_the_sessions_plugins_out_before_wordpress_loads_plugins(): void {
        $result = $this->request(array('mode' => 'helper', 'cookie' => self::token(), 'off' => array('demo/main.php'), 'record' => array('plugin' => 'sitepulse/loader.php', 'installed' => 1), 'sitepulse_folder' => true));

        $this->assertSame(array('class_loaded' => true, 'filtering' => -999, 'plugins' => array('sitepulse/loader.php', 'forms/forms.php'), 'leaked' => array()), $result);
    }

    public function test_the_helper_file_refuses_direct_access_and_names_what_this_class_uses(): void {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/plugin-troubleshoot.php', array('mode' => 'guard'));
        $this->assertSame(array('status' => 0, 'output' => '', 'error' => ''), $result);

        $source = file_get_contents(Sitepulse_Plugin_Troubleshoot::helper_source());
        $this->assertStringContainsString(' * ' . Sitepulse_Plugin_Troubleshoot::HELPER_MARKER . "\n", $source);
        $this->assertStringContainsString("\$_COOKIE['" . Sitepulse_Plugin_Troubleshoot::COOKIE . "']", $source);
        $this->assertStringContainsString("get_option( '" . Sitepulse_Plugin_Troubleshoot::HELPER_OPTION . "' )", $source);
        $this->assertStringContainsString("'/class/plugin_troubleshoot.php'", $source);
        $this->assertSame(12 * HOUR_IN_SECONDS, Sitepulse_Plugin_Troubleshoot::TTL);
    }

    public function test_changes_need_the_capability_and_the_nonce(): void {
        $_REQUEST = array('_wpnonce' => 'nonce-sitepulse_troubleshoot', 'do' => 'install');
        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        try { Sitepulse_Plugin_Troubleshoot::handle(); $this->fail('Expected wp_die.'); } catch (Sitepulse_Test_Die $die) { $this->assertStringContainsString('sufficient permissions', $die->getMessage()); }

        Sitepulse_Test_WP::$capabilities['manage_options'] = true;
        $_REQUEST['_wpnonce'] = 'forged';
        try { Sitepulse_Plugin_Troubleshoot::handle(); $this->fail('Expected wp_die.'); } catch (Sitepulse_Test_Die $die) { $this->assertStringContainsString('expired', $die->getMessage()); }

        $this->assertSame('missing', Sitepulse_Plugin_Troubleshoot::helper_status());
    }

    public function test_the_page_installs_and_removes_the_helper_file_and_is_told_what_happened(): void {
        $_REQUEST = array('_wpnonce' => 'nonce-sitepulse_troubleshoot', 'do' => 'install');
        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=installed', $this->redirect());
        $this->assertSame('installed', Sitepulse_Plugin_Troubleshoot::helper_status());

        $_REQUEST['do'] = 'remove';
        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=removed', $this->redirect());
        $this->assertSame('missing', Sitepulse_Plugin_Troubleshoot::helper_status());

        mkdir(Sitepulse_Plugin_Troubleshoot::helper_path());
        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=remove_failed', $this->redirect(), 'Something SitePulse did not write is in the way.');
        $_REQUEST['do'] = 'install';
        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=foreign', $this->redirect());

        $_REQUEST['do'] = 'Something Else';
        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=unknown', $this->redirect());
        unset($_REQUEST['do']);
        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=unknown', $this->redirect());
    }

    public function test_on_a_network_nothing_is_installed_or_started_but_the_way_out_stays(): void {
        $this->session(array('demo/main.php'));
        Sitepulse_Test_WP::$multisite = true;

        foreach (array('install', 'save', 'toggle') as $do) {
            $this->assertSame('unsupported', Sitepulse_Plugin_Troubleshoot::run($do), $do);
        }
        $this->assertSame('missing', Sitepulse_Plugin_Troubleshoot::helper_status());
        $this->assertNotNull(Sitepulse_Plugin_Troubleshoot::current_session());

        $this->assertSame('ended', Sitepulse_Plugin_Troubleshoot::run('exit'));
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session());
        $this->assertSame('removed', Sitepulse_Plugin_Troubleshoot::run('remove'));
    }

    public function test_saving_with_nothing_ticked_exits_and_the_page_says_so(): void {
        $this->install();
        $this->session(array('demo/main.php'));
        $_REQUEST = array('_wpnonce' => 'nonce-sitepulse_troubleshoot', 'do' => 'save');

        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=ended', $this->redirect());
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session());

        $this->session(array('demo/main.php'));
        $_POST = array('plugins' => 'sitepulse/loader.php');
        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=ended', $this->redirect(), 'SitePulse alone is nothing to turn off.');
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session());
    }

    public function test_the_plugins_screen_link_turns_one_plugin_off_or_back_on_and_returns_there(): void {
        $_REQUEST = array('_wpnonce' => 'nonce-sitepulse_troubleshoot', 'do' => 'toggle', 'plugin' => 'demo/main.php', '_wp_http_referer' => '/wp-admin/plugins.php?plugin_status=all&sitepulse_troubleshoot_pause=1');

        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=helper', $this->redirect(), 'Without the helper file the page explains what is missing.');

        $this->session(array('demo/main.php'));
        $this->assertSame('/wp-admin/plugins.php?plugin_status=all', $this->redirect(), 'The last plugin turned back on: back on the Plugins screen, every plugin loading.');
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session());

        unset($_REQUEST['plugin'], $_REQUEST['_wp_http_referer']);
        $this->assertSame(self::VIEW_URL . '&sp_troubleshoot=ended', $this->redirect(), 'No plugin named and no page to return to.');
    }

    public function test_the_way_out_ends_the_session_and_returns_to_the_page_it_came_from(): void {
        $this->session(array('demo/main.php'));
        $_REQUEST = array('_wpnonce' => 'nonce-sitepulse_troubleshoot', 'do' => 'exit');
        Sitepulse_Test_WP::$referer = 'https://example.test/shop/?sitepulse_troubleshoot_pause=1';

        $this->assertSame('https://example.test/shop/', $this->redirect());
        $this->assertNull(Sitepulse_Plugin_Troubleshoot::current_session());
        $this->assertFalse(get_option('sitepulse_troubleshoot_sessions'));
    }

    public function test_the_way_out_stops_the_request_after_redirecting(): void {
        $result = $this->request(array('mode' => 'exit'));

        $this->assertSame(array('redirects' => array(array('url' => self::VIEW_URL . '&sp_troubleshoot=ended', 'status' => 302)), 'sessions' => false, 'cookie' => false), $result);
    }

    public function test_the_toolbar_leads_to_the_page_and_shows_the_way_out_while_plugins_are_off(): void {
        $bar = new Sitepulse_Test_Troubleshoot_Bar();
        Sitepulse_Plugin_Troubleshoot::admin_bar($bar);
        $this->assertSame(array('wpsp_troubleshoot'), array_keys($bar->nodes));
        $this->assertSame('wpsp', $bar->nodes['wpsp_troubleshoot']['parent']);
        $this->assertSame('Plugin troubleshooting', $bar->nodes['wpsp_troubleshoot']['title']);
        $this->assertSame(self::VIEW_URL, $bar->nodes['wpsp_troubleshoot']['href']);

        $this->session(array('demo/main.php', 'forms/forms.php'));
        $bar = new Sitepulse_Test_Troubleshoot_Bar();
        Sitepulse_Plugin_Troubleshoot::admin_bar($bar);
        $this->assertSame(array('wpsp_troubleshoot', 'sitepulse_troubleshoot_exit'), array_keys($bar->nodes));
        $this->assertSame('Troubleshooting: 2 plugins are off for you. Exit', $bar->nodes['sitepulse_troubleshoot_exit']['title']);
        $this->assertSame(self::EXIT_URL, $bar->nodes['sitepulse_troubleshoot_exit']['href']);
        $this->assertArrayNotHasKey('parent', $bar->nodes['sitepulse_troubleshoot_exit'], 'In the toolbar itself, not inside a menu.');

        $this->session(array('demo/main.php'));
        Sitepulse_Test_WP::$multisite = true;
        $bar = new Sitepulse_Test_Troubleshoot_Bar();
        Sitepulse_Plugin_Troubleshoot::admin_bar($bar);
        $this->assertSame(array('sitepulse_troubleshoot_exit'), array_keys($bar->nodes), 'Where troubleshooting cannot be used, a session can still be left.');
        $this->assertSame('Troubleshooting: 1 plugin is off for you. Exit', $bar->nodes['sitepulse_troubleshoot_exit']['title']);

        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        $bar = new Sitepulse_Test_Troubleshoot_Bar();
        Sitepulse_Plugin_Troubleshoot::admin_bar($bar);
        $this->assertSame(array(), $bar->nodes);
    }

    public function test_admin_screens_say_that_plugins_are_off_for_this_administrator_and_how_to_exit(): void {
        $this->assertSame('', $this->notice());

        $this->session(array('demo/main.php', 'forms/forms.php'));
        $notice = $this->notice();
        $this->assertStringContainsString('<div class="notice notice-warning"><p>SitePulse troubleshooting is on: 2 plugins are turned off for you only.', $notice);
        $this->assertStringContainsString('<a href="' . esc_url(self::EXIT_URL) . '">Exit troubleshooting</a>', $notice);

        $this->session(array('demo/main.php'));
        $this->assertStringContainsString('1 plugin is turned off for you only', $this->notice());

        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        $this->assertSame('', $this->notice());
    }

    public function test_the_plugins_screen_offers_to_turn_a_plugin_off_for_yourself_once_the_helper_file_is_installed(): void {
        $actions = array('deactivate' => '<a href="#">Deactivate</a>', 'details' => 'Details');
        $this->assertSame($actions, Sitepulse_Plugin_Troubleshoot::plugin_links($actions, 'demo/main.php'), 'Nothing is offered before the helper file is installed.');

        $this->install();
        $links = Sitepulse_Plugin_Troubleshoot::plugin_links($actions, 'demo/main.php');
        $this->assertSame(array('deactivate', 'details', 'sitepulse_troubleshoot'), array_keys($links));
        $this->assertSame('<a href="https://example.test/wp-admin/admin-post.php?action=sitepulse_troubleshoot&amp;do=toggle&amp;_wp_http_referer=%2F&amp;plugin=demo%2Fmain.php&amp;_wpnonce=nonce-sitepulse_troubleshoot">Turn off for me only</a>', $links['sitepulse_troubleshoot']);

        $this->assertSame($actions, Sitepulse_Plugin_Troubleshoot::plugin_links($actions, 'sitepulse/loader.php'), 'Not SitePulse itself.');
        $this->assertSame(array('activate' => 'Activate'), Sitepulse_Plugin_Troubleshoot::plugin_links(array('activate' => 'Activate'), 'demo/main.php'), 'Not a plugin that is not active.');
        $this->assertSame('not a list of links', Sitepulse_Plugin_Troubleshoot::plugin_links('not a list of links', 'demo/main.php'));
        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        $this->assertSame($actions, Sitepulse_Plugin_Troubleshoot::plugin_links($actions, 'demo/main.php'));
    }

    public function test_a_plugin_that_did_not_load_cannot_be_deactivated_for_everyone_but_can_be_turned_back_on(): void {
        $this->install();
        $this->session(array('demo/main.php'));
        $this->leaveOut();
        $actions = array('deactivate' => 'Deactivate', 'details' => 'Details');

        $links = Sitepulse_Plugin_Troubleshoot::plugin_links($actions, 'demo/main.php');
        $this->assertSame(array('details', 'sitepulse_troubleshoot'), array_keys($links), 'WordPress could not run its clean-up.');
        $this->assertStringContainsString('plugin=demo%2Fmain.php', $links['sitepulse_troubleshoot']);
        $this->assertStringEndsWith('>Turn back on for me</a>', $links['sitepulse_troubleshoot']);

        $links = Sitepulse_Plugin_Troubleshoot::plugin_links($actions, 'forms/forms.php');
        $this->assertSame(array('deactivate', 'details', 'sitepulse_troubleshoot'), array_keys($links));
        $this->assertStringEndsWith('>Turn off for me only</a>', $links['sitepulse_troubleshoot']);
    }

    public function test_a_request_that_loaded_every_plugin_keeps_wordpress_own_deactivation(): void {
        // The session is on, and this request was paused: every plugin loaded.
        $this->session(array('demo/main.php'));
        $_REQUEST = array('action' => 'deactivate', 'plugin' => 'demo/main.php');

        Sitepulse_Plugin_Troubleshoot::block_hidden_deactivation();
        $links = Sitepulse_Plugin_Troubleshoot::plugin_links(array('deactivate' => 'Deactivate'), 'demo/main.php');

        $this->assertSame(array('deactivate', 'sitepulse_troubleshoot'), array_keys($links));
        $this->assertStringEndsWith('>Turn back on for me</a>', $links['sitepulse_troubleshoot']);
    }

    public function test_the_plugins_screen_reads_the_sites_list_and_refuses_to_deactivate_a_plugin_that_did_not_load(): void {
        $this->session(array('demo/main.php'));
        $this->leaveOut();

        Sitepulse_Plugin_Troubleshoot::show_stored_plugins();
        $this->assertFalse(has_filter('option_active_plugins', array(self::CLASS_NAME, 'filter_plugins')), 'WordPress works on the stored list there.');

        $refused = function (): bool {
            try { Sitepulse_Plugin_Troubleshoot::block_hidden_deactivation(); return false; }
            catch (Sitepulse_Test_Die $die) { $this->assertStringContainsString('Exit troubleshooting, then deactivate it. No plugin was deactivated.', $die->getMessage()); return true; }
        };

        $_REQUEST = array('action' => 'deactivate', 'plugin' => 'forms/forms.php');
        $this->assertFalse($refused(), 'A plugin that loaded.');
        $_REQUEST = array('action' => 'activate', 'plugin' => 'demo/main.php');
        $this->assertFalse($refused(), 'Another action.');
        $_REQUEST = array('action' => 'deactivate-selected');
        $_POST = array('checked' => array('forms/forms.php', array('demo/main.php')));
        $this->assertFalse($refused(), 'A selection without it.');
        $_REQUEST = array();
        $_POST = array();
        $this->assertFalse($refused(), 'The list itself.');

        $_REQUEST = array('action' => 'deactivate', 'plugin' => 'demo/main.php');
        $this->assertTrue($refused(), 'The plugin that did not load.');
        $_REQUEST = array('action' => '-1', 'action2' => 'deactivate-selected');
        $_POST = array('checked' => array('forms/forms.php', ' demo/main.php '));
        $this->assertTrue($refused(), 'A selection with it is refused as a whole.');
        $_POST = array('checked' => 'demo/main.php');
        $this->assertTrue($refused());
    }

    public function test_the_page_explains_itself_where_troubleshooting_cannot_be_used(): void {
        Sitepulse_Test_WP::$multisite = true;

        $html = $this->render();

        $this->assertStringContainsString('Not available on this site', $html);
        $this->assertStringNotContainsString('Helper file', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public function test_the_page_says_what_installing_writes_before_it_is_installed(): void {
        mkdir(WPMU_PLUGIN_DIR, 0777, true);
        $pro_file = WPMU_PLUGIN_DIR . '/sitepulse-pro-early-collector.php';
        file_put_contents($pro_file, '<?php // SitePulse Pro');

        $html = $this->render(array('sp_troubleshoot' => 'removed'));

        $this->assertStringContainsString('<div class="sp-alert sp-alert-success sp-mb-16" role="status">', $html);
        $this->assertStringContainsString('The helper file is removed and troubleshooting is off for everyone who was using it.', $html);
        $this->assertStringContainsString('Not installed', $html);
        $this->assertStringContainsString('copies one file from SitePulse to this place, outside SitePulse&#039;s own folder:', $html);
        $this->assertStringContainsString('<code>' . WPMU_PLUGIN_DIR . '/sitepulse-troubleshoot.php</code>', $html);
        $this->assertStringContainsString('SitePulse also removes it when you deactivate or delete SitePulse.', $html);
        $this->assertStringContainsString('<form method="post" action="https://example.test/wp-admin/admin-post.php">', $html);
        $this->assertStringContainsString('<input type="hidden" name="action" value="sitepulse_troubleshoot">', $html);
        $this->assertStringContainsString('<input type="hidden" name="do" value="install">', $html);
        $this->assertStringContainsString('<input type="hidden" name="_wpnonce" value="nonce-sitepulse_troubleshoot">', $html);
        $this->assertStringContainsString('<code>https://example.test/wp-admin/?sitepulse_troubleshoot_pause=1</code>', $html);
        $this->assertStringNotContainsString('Plugins to turn off for you', $html);
        $this->assertStringNotContainsString('value="remove"', $html);

        // What the discontinued SitePulse Pro plugin left behind is named and left where it is.
        $this->assertStringContainsString('A file of the discontinued SitePulse Pro plugin is still installed', $html);
        $this->assertStringContainsString('<code>' . $pro_file . '</code>', $html);
        $this->assertSame('<?php // SitePulse Pro', file_get_contents($pro_file));

        foreach (array('never heard of', array('removed')) as $unknown) {
            $this->assertStringNotContainsString('role="status"', $this->render(array('sp_troubleshoot' => $unknown)));
        }
        $this->assertStringNotContainsString('role="status"', $this->render());
    }

    public function test_the_page_leaves_a_file_it_did_not_write_alone_and_offers_to_update_its_own(): void {
        mkdir(WPMU_PLUGIN_DIR, 0777, true);
        file_put_contents(Sitepulse_Plugin_Troubleshoot::helper_path(), '<?php // not SitePulse');

        $html = $this->render(array('sp_troubleshoot' => 'foreign'));
        $this->assertStringContainsString('<div class="sp-alert sp-alert-danger sp-mb-16" role="status">', $html);
        $this->assertStringContainsString('SitePulse will not replace or delete it.', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('SitePulse Pro plugin is still installed', $html);

        unlink(Sitepulse_Plugin_Troubleshoot::helper_path());
        $this->install();
        file_put_contents(Sitepulse_Plugin_Troubleshoot::helper_path(), "\n// older", FILE_APPEND);

        $html = $this->render();
        $this->assertStringContainsString('Update the helper file', $html);
        $this->assertStringContainsString('<input type="hidden" name="do" value="install">', $html);
        $this->assertStringContainsString('<input type="hidden" name="do" value="remove">', $html);
        $this->assertStringContainsString('Not installed', $html);
        $this->assertStringNotContainsString('Plugins to turn off for you', $html);
    }

    public function test_the_page_lists_the_plugins_to_turn_off_once_the_helper_file_is_installed(): void {
        $this->install();

        $html = $this->render(array('sp_troubleshoot' => 'installed'));
        $this->assertStringContainsString('Plugins to turn off for you', $html);
        $this->assertStringContainsString('<input type="hidden" name="do" value="save">', $html);
        $this->assertStringContainsString('<input type="hidden" name="do" value="remove">', $html);
        $this->assertStringNotContainsString('Update the helper file', $html);
        $this->assertStringContainsString('<input type="checkbox" name="plugins[]" value="demo/main.php" >', $html);
        $this->assertStringContainsString('<span class="sp-list-item-title">Demo Shop</span>', $html);
        $this->assertStringContainsString('<span class="sp-list-item-title">forms/forms.php</span>', $html, 'A plugin without a name goes by its file.');
        $this->assertStringNotContainsString('value="sitepulse/loader.php"', $html);
        $this->assertStringContainsString('>Start troubleshooting</button>', $html);
        $this->assertStringNotContainsString('sp-troubleshoot-exit', $html);

        $this->session(array('demo/main.php'), 1, 11400);
        $html = $this->render();
        $this->assertStringContainsString('<input type="checkbox" name="plugins[]" value="demo/main.php"  checked="checked">', $html);
        $this->assertStringContainsString('<input type="checkbox" name="plugins[]" value="forms/forms.php" >', $html);
        $this->assertStringContainsString('Troubleshooting is on for you', $html);
        $this->assertStringContainsString('It ends by itself in 3 hours.', $html);
        $this->assertStringContainsString('<a class="sp-troubleshoot-exit" href="' . esc_url(self::EXIT_URL) . '">Exit troubleshooting</a>', $html);
        $this->assertStringContainsString('>Save changes</button>', $html);

        unset($_COOKIE['sitepulse_troubleshoot']);
        update_option('active_plugins', array('sitepulse/loader.php'));
        $html = $this->render();
        $this->assertStringContainsString('No other plugin is active, so there is nothing to turn off.', $html);
        $this->assertStringNotContainsString('name="plugins[]"', $html);
    }
}
