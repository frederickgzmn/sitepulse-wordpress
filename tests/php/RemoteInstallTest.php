<?php
require_once __DIR__ . '/Support/RemoteManagement.php';
require_once __DIR__ . '/Support/Database.php';

final class RemoteInstallTest extends Sitepulse_Test_Case {
    private const COMMAND = '01JINSTALL0000000000000000';
    private const UPDRAFTPLUS = 'updraftplus/updraftplus.php';
    private const BACKWPUP = 'backwpup/backwpup.php';
    private const PACKAGE = 'https://downloads.wordpress.org/plugin/updraftplus.1.26.9.zip';

    private $files = array();

    protected function setUp(): void {
        parent::setUp();
        Sitepulse_Test_Backups::reset();
        Sitepulse_Test_Upgrades::reset();
        $GLOBALS['wpdb'] = new Sitepulse_Test_Database();
        update_option('sitepulse_license_key', SITEPULSE_TEST_LICENSE);
        add_filter('sitepulse_remote_health_check_delay', '__return_zero');
    }

    protected function tearDown(): void {
        foreach (array_reverse($this->files) as $path) { if (is_dir($path)) { rmdir($path); } elseif (is_file($path)) { unlink($path); } }
        Sitepulse_Test_Backups::reset();
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    /** A plugin on disk, as WordPress lists it. */
    private function plugin(string $file, string $version): void {
        Sitepulse_Test_WP::$plugins[$file] = array('Name' => ucfirst(dirname($file)), 'Version' => $version);
        $path = WP_PLUGIN_DIR . '/' . $file;
        if (!is_dir(dirname($path))) { mkdir(dirname($path)); $this->files[] = dirname($path); }
        if (!is_file($path)) { touch($path); $this->files[] = $path; }
    }

    /** WordPress.org offers UpdraftPlus 1.26.9, and installing its package puts the plugin on disk. */
    private function updraftplusAtWordpressOrg(array $info = array()): void {
        Sitepulse_Test_Upgrades::$plugin_info['updraftplus'] = (object) ($info + array('slug' => 'updraftplus', 'version' => '1.26.9', 'requires' => '3.2', 'requires_php' => '7.2', 'download_link' => self::PACKAGE));
        Sitepulse_Test_Upgrades::$outcomes['install:' . self::PACKAGE] = function () { $this->plugin(self::UPDRAFTPLUS, '1.26.9'); return true; };
    }

    private function start(array $args = array('provider' => 'updraftplus')): ?array { return Sitepulse_Remote_Install::run_command(self::COMMAND, $args); }

    private function job(): ?array { return get_option(Sitepulse_Remote_Install::JOB_OPTION, null); }

    /** The stored installation, changed. */
    private function changeJob(array $changes): void { update_option(Sitepulse_Remote_Install::JOB_OPTION, array_replace($this->job(), $changes), false); }

    private function api(): void { Sitepulse_Test_WP::$http_queue[] = sitepulse_test_remote_response(array('success' => true)); }

    /** Start the command and run its job, with the API there for the answer. */
    private function install(array $args = array('provider' => 'updraftplus')): array {
        $this->assertNull($this->start($args));
        $this->api();
        Sitepulse_Remote_Install::run_job();

        return $this->results();
    }

    private function results(): array {
        foreach (Sitepulse_Test_WP::$http_requests as $request) {
            if (false !== strpos($request['url'], '/remote/command-result')) { return array_diff_key(json_decode($request['args']['body'], true), array('id' => 1)); }
        }
        $this->fail('No command result was sent.');
    }

    private function calls(string $name): array {
        return array_values(array_filter(Sitepulse_Test_Upgrades::$calls, static function ($call) use ($name) { return $call[0] === $name; }));
    }

    private function details(array $changes = array()): array {
        return array_replace(array('provider' => 'updraftplus', 'file' => self::UPDRAFTPLUS, 'version' => '1.26.9', 'supported' => true, 'installed' => true, 'active' => true), $changes);
    }

    /** @dataProvider invalidArguments */
    public function test_only_updraftplus_and_backwpup_can_be_asked_for(array $args): void {
        $this->assertSame(array('status' => 'failed', 'result' => null, 'error' => 'invalid_arguments'), $this->start($args));
        $this->assertNull($this->job());
        $this->assertSame(array(), Sitepulse_Test_WP::$scheduled);
    }

    public static function invalidArguments(): array {
        return array(
            'no plugin' => array(array()),
            'another plugin' => array(array('provider' => 'duplicator')),
            'a slug that looks like one of them' => array(array('provider' => 'updraftplus/../akismet')),
            'a list' => array(array('provider' => array('updraftplus'))),
            'an address' => array(array('provider' => 'https://example.com/plugin.zip')),
        );
    }

    public function test_an_installation_starts_in_cron_and_runs_alone(): void {
        $this->assertNull($this->start(array('provider' => 'backwpup', 'package' => 'https://example.com/evil.zip')));

        $job = $this->job();
        $this->assertSame(array('command' => self::COMMAND, 'provider' => 'backwpup', 'args' => array('provider' => 'backwpup'), 'phase' => 'waiting', 'file' => '', 'installed' => false, 'since' => 0, 'baseline' => array()), array_diff_key($job, array('received_at' => 1)), 'Nothing but the plugin asked for is kept.');
        $this->assertEqualsWithDelta(time(), $job['received_at'], 2);
        $this->assertEqualsWithDelta(time(), wp_next_scheduled(Sitepulse_Remote_Install::JOB_HOOK), 2);
        $this->assertTrue(Sitepulse_Remote_Install::running());
        $this->assertSame('update_running', $this->start()['error']);
        $this->assertSame('update_running', Sitepulse_Remote_Updates::run_command('01JUPDATE00000000000000000', 'update_plugins', array('plugins' => array('seo/seo.php')))['error']);
        $this->assertSame('update_running', Sitepulse_Remote_Recovery::run_command('01JRESTORE0000000000000000', 'rollback_item', array('kind' => 'plugin', 'item' => 'seo/seo.php', 'version' => '1.0'))['error']);

        delete_option(Sitepulse_Remote_Install::JOB_OPTION);
        update_option(Sitepulse_Remote_Updates::JOB_OPTION, array('command' => '01JUPDATE00000000000000000', 'items' => array(), 'results' => array()));
        $this->assertSame('update_running', $this->start()['error'], 'Not while an update runs.');

        delete_option(Sitepulse_Remote_Updates::JOB_OPTION);
        update_option(Sitepulse_Remote_Recovery::JOB_OPTION, array('command' => '01JRESTORE0000000000000000', 'type' => 'rollback_item', 'args' => array()));
        $this->assertSame('update_running', $this->start()['error'], 'Not while an update is undone.');
    }

    public function test_a_stored_installation_of_anything_else_is_not_one(): void {
        update_option(Sitepulse_Remote_Install::JOB_OPTION, array('command' => self::COMMAND, 'provider' => 'duplicator', 'args' => array(), 'phase' => 'waiting', 'file' => '', 'installed' => false, 'since' => 0, 'baseline' => array(), 'received_at' => time()));
        $this->assertFalse(Sitepulse_Remote_Install::running());
        update_option(Sitepulse_Remote_Install::JOB_OPTION, 'updraftplus');
        $this->assertFalse(Sitepulse_Remote_Install::running());
    }

    public function test_a_second_backup_plugin_is_not_installed(): void {
        Sitepulse_Test_Backups::updraftplus();
        $this->assertSame(array('status' => 'failed', 'result' => null, 'error' => 'backup_plugin_active'), $this->start(array('provider' => 'backwpup')));
        $this->assertNull($this->job());

        Sitepulse_Test_Backups::reset();
        Sitepulse_Test_Backups::$backwpup_version = '5.7.8';
        $this->assertSame('backup_plugin_active', $this->start()['error']);

        // A backup plugin SitePulse cannot use does not stand in the way of one it can.
        Sitepulse_Test_Backups::$backwpup_version = '4.1.5';
        $this->assertNull($this->start());
    }

    /** @dataProvider unwritableSites */
    public function test_sites_where_wordpress_cannot_write_files_get_no_plugin(callable $setup): void {
        $setup();
        $this->assertSame('cannot_update', $this->start()['error']);
        $this->assertNull($this->job());
    }

    public static function unwritableSites(): array {
        return array(
            'file changes disallowed' => array(static function () { add_filter('file_mod_allowed', '__return_false'); }),
            'FTP credentials needed' => array(static function () { Sitepulse_Test_WP::$filesystem_method = 'ftpext'; }),
        );
    }

    public function test_a_lost_installation_is_rescheduled_from_the_dashboard_or_cron(): void {
        Sitepulse_Remote_Install::init();
        $this->assertFalse(wp_next_scheduled(Sitepulse_Remote_Install::JOB_HOOK));
        $this->start();
        Sitepulse_Remote_Install::unschedule();

        Sitepulse_Test_WP::$is_admin = false;
        Sitepulse_Remote_Install::init();
        $this->assertFalse(wp_next_scheduled(Sitepulse_Remote_Install::JOB_HOOK), 'Page views do not check.');
        Sitepulse_Test_WP::$doing_cron = true;
        Sitepulse_Remote_Install::init();
        $this->assertNotFalse(wp_next_scheduled(Sitepulse_Remote_Install::JOB_HOOK));
        $this->assertNotFalse(has_action(Sitepulse_Remote_Install::JOB_HOOK, array('Sitepulse_Remote_Install', 'run_job')));
    }

    public function test_updraftplus_is_installed_from_wordpress_org_activated_and_checked(): void {
        Sitepulse_Remote_Events::init();
        update_option(Sitepulse_Remote_Management::STATE_OPTION, array('active' => true));
        $this->updraftplusAtWordpressOrg();
        Sitepulse_Test_Upgrades::$outcomes['install:' . self::PACKAGE] = function () {
            $this->assertTrue(Sitepulse_Remote_Events::$updating);
            $this->assertSame(1, get_transient(Sitepulse_Remote_Install::LOCK));
            $this->assertSame('installing', $this->job()['phase']);
            $this->assertNotFalse(has_action('shutdown'));
            $this->plugin(self::UPDRAFTPLUS, '1.26.9');
            do_action('upgrader_process_complete', new stdClass(), array('action' => 'install', 'type' => 'plugin'));
            return true;
        };
        Sitepulse_Test_Upgrades::$activations[self::UPDRAFTPLUS] = function () {
            $this->assertSame(array('phase' => 'activating', 'file' => self::UPDRAFTPLUS, 'installed' => true), array_intersect_key($this->job(), array('phase' => 1, 'file' => 1, 'installed' => 1)));
            $this->assertGreaterThan(0, $this->job()['since']);
            $this->assertSame(array(home_url('/'), admin_url()), array_keys($this->job()['baseline']), 'The pages as they were, for a request that has to go on from here.');
        };

        $this->assertSame(array('status' => 'done', 'result' => $this->details(array('activated' => true)), 'error' => null), $this->install());

        $this->assertSame(array('plugins_api', 'plugin_information', array('slug' => 'updraftplus', 'fields' => array('sections' => false, 'reviews' => false, 'banners' => false, 'icons' => false))), $this->calls('plugins_api')[0]);
        $this->assertSame(array(array('install', self::PACKAGE, array())), $this->calls('install'), 'WordPress installs the package; it replaces nothing.');
        $this->assertSame(array(array('activate', self::UPDRAFTPLUS)), $this->calls('activate'));
        $this->assertSame(array(), $this->calls('deactivate'));
        $this->assertSame(array(array('phase' => 'installing', 'percent' => null, 'backup' => null, 'done' => 0, 'total' => 1, 'item' => self::UPDRAFTPLUS)), Sitepulse_Test_Upgrades::$progress);
        $this->assertTrue(is_plugin_active(self::UPDRAFTPLUS));
        $this->assertFalse(Sitepulse_Remote_Events::$updating);
        $this->assertNull($this->job());
        $this->assertFalse(get_transient(Sitepulse_Remote_Install::LOCK));
        $this->assertFalse(has_action('shutdown'));
        $this->assertFalse(wp_next_scheduled(Sitepulse_Remote_Install::JOB_HOOK));
        $this->assertTrue(Sitepulse_Remote_Management::state()['inventory_due'], 'The dashboard sees the new backup plugin at the next check-in.');
        $this->assertSame(array('Dashboard request done: install and activate UpdraftPlus.'), array_column(Sitepulse_Remote_Management::log_entries(), 'message'));
        $this->assertSame(array('plugin.activated'), array_column((array) get_option(Sitepulse_Remote_Management::EVENTS_OPTION), 'type'), 'The activation is in the site\'s history; the install is the command\'s result.');
    }

    public function test_backwpup_is_installed_from_wordpress_org(): void {
        $package = 'https://downloads.wordpress.org/plugin/backwpup.5.7.8.zip';
        Sitepulse_Test_Upgrades::$plugin_info['backwpup'] = (object) array('version' => '5.7.8', 'download_link' => $package);
        Sitepulse_Test_Upgrades::$outcomes['install:' . $package] = function () { $this->plugin(self::BACKWPUP, '5.7.8'); return true; };

        $this->assertSame(array('status' => 'done', 'result' => array('provider' => 'backwpup', 'file' => self::BACKWPUP, 'version' => '5.7.8', 'supported' => true, 'installed' => true, 'active' => true, 'activated' => true), 'error' => null), $this->install(array('provider' => 'backwpup')));
        $this->assertSame(array('Dashboard request done: install and activate BackWPup.'), array_column(Sitepulse_Remote_Management::log_entries(), 'message'));
    }

    /** @dataProvider installedCopies */
    public function test_a_plugin_that_is_installed_is_only_activated(string $file): void {
        $this->plugin('other/backwpup.php.bak', '1.0');
        $this->plugin('backwpup.php', '0.1');
        $this->plugin($file, '5.7.8');

        $result = $this->install(array('provider' => 'backwpup'));

        $this->assertSame(array('status' => 'done', 'result' => array('provider' => 'backwpup', 'file' => $file, 'version' => '5.7.8', 'supported' => true, 'installed' => false, 'active' => true, 'activated' => true), 'error' => null), $result);
        $this->assertSame(array(), $this->calls('plugins_api'));
        $this->assertSame(array(), $this->calls('install'));
        $this->assertSame(array(array('activate', $file)), $this->calls('activate'));
    }

    public static function installedCopies(): array {
        return array(
            'in its usual folder' => array(self::BACKWPUP),
            'in another folder, as a premium edition is' => array('backwpup-pro/backwpup.php'),
        );
    }

    /** @dataProvider outdatedCopies */
    public function test_an_inactive_copy_sitepulse_cannot_use_is_not_activated(string $provider, string $file, string $version): void {
        $this->plugin($file, $version);

        $result = $this->install(array('provider' => $provider));

        $this->assertSame(array('status' => 'failed', 'result' => array('provider' => $provider, 'file' => $file, 'version' => $version, 'supported' => false, 'installed' => false, 'active' => false), 'error' => 'outdated_copy'), $result);
        $this->assertSame(array(), Sitepulse_Test_Upgrades::$calls, 'Nothing is asked of WordPress.org, installed, activated or checked.');
        $this->assertFalse(is_plugin_active($file));
        $this->assertNull($this->job());
    }

    public static function outdatedCopies(): array {
        return array(
            'an UpdraftPlus before 1.26' => array('updraftplus', self::UPDRAFTPLUS, '1.25.9'),
            'a BackWPup 4' => array('backwpup', self::BACKWPUP, '4.1.7'),
            'a BackWPup 4 in another folder' => array('backwpup', 'backwpup-pro/backwpup.php', '4.1.7'),
        );
    }

    public function test_a_plugin_that_is_active_is_left_as_it_is(): void {
        $this->plugin(self::UPDRAFTPLUS, '1.25.1');
        update_option('active_plugins', array(self::UPDRAFTPLUS));
        Sitepulse_Test_Upgrades::$pages[home_url('/')] = array('status' => 500);

        $result = $this->install();

        $this->assertSame(array('status' => 'done', 'result' => $this->details(array('version' => '1.25.1', 'supported' => false, 'installed' => false, 'activated' => false)), 'error' => null), $result, 'It says that this version cannot back the site up.');
        $this->assertSame(array(), Sitepulse_Test_Upgrades::$calls);
    }

    /** @dataProvider unusableBaselines */
    public function test_nothing_is_installed_on_a_site_whose_pages_fail_or_cannot_be_checked(array $page, string $error, string $problem): void {
        $this->updraftplusAtWordpressOrg();
        Sitepulse_Test_Upgrades::$pages[home_url('/')] = $page;

        $this->assertSame(array('status' => 'failed', 'result' => array('provider' => 'updraftplus', 'problems' => array(home_url('/') . ': ' . $problem)), 'error' => $error), $this->install(), 'The dashboard is told which page failed, and how.');
        $this->assertSame(array(), Sitepulse_Test_Upgrades::$calls);
        $this->assertNull($this->job());
    }

    public static function unusableBaselines(): array {
        return array(
            'a page that fails' => array(array('status' => 500), 'site_unhealthy', 'HTTP 500'),
            'a site in maintenance mode' => array(array('status' => 503), 'site_unhealthy', 'HTTP 503'),
            'a site that cannot load its own pages' => array(array('status' => 0), 'health_check_unavailable', 'no answer'),
        );
    }

    /** @dataProvider unusablePackages */
    public function test_only_a_usable_package_of_wordpress_org_is_installed($info, string $error, array $args = array('provider' => 'updraftplus')): void {
        Sitepulse_Test_Upgrades::$plugin_info[$args['provider']] = $info;

        $this->assertSame(array('status' => 'failed', 'result' => null, 'error' => $error), $this->install($args));
        $this->assertSame(array(), $this->calls('install'));
        $this->assertSame(array(), $this->calls('activate'));
    }

    public static function unusablePackages(): array {
        $info = array('version' => '1.26.9', 'download_link' => self::PACKAGE);

        return array(
            'WordPress.org cannot be reached' => array(new WP_Error('plugins_api_failed', 'An unexpected error occurred.'), 'no_package'),
            'no answer that is one' => array(false, 'no_package'),
            'no package' => array((object) array('version' => '1.26.9'), 'no_package'),
            'a package from elsewhere' => array((object) array('download_link' => 'https://example.com/updraftplus.zip'), 'no_package'),
            'a package over plain HTTP' => array((object) array('download_link' => 'http://downloads.wordpress.org/plugin/updraftplus.1.26.9.zip'), 'no_package'),
            'the package of another plugin' => array((object) array('download_link' => 'https://downloads.wordpress.org/plugin/akismet.5.3.zip'), 'no_package'),
            'a plugin whose name only starts the same' => array((object) array('download_link' => 'https://downloads.wordpress.org/plugin/updraftplus-extra.zip'), 'no_package'),
            'an address that goes on after the package' => array((object) array('download_link' => self::PACKAGE . '?to=https://example.com/x.zip'), 'no_package'),
            'a newer PHP is needed' => array((object) (array('requires_php' => '99.0') + $info), 'requirements'),
            'a newer WordPress is needed' => array((object) (array('requires' => '99.0') + $info), 'requirements'),
            'an UpdraftPlus too old to back up with' => array((object) (array('version' => '1.25.9') + $info), 'unsupported_version'),
            'a BackWPup SitePulse does not know yet' => array((object) array('version' => '6.0.0', 'download_link' => 'https://downloads.wordpress.org/plugin/backwpup.6.0.0.zip'), 'unsupported_version', array('provider' => 'backwpup')),
        );
    }

    public function test_a_package_without_a_version_number_is_installed(): void {
        $package = 'https://downloads.wordpress.org/plugin/updraftplus.zip';
        Sitepulse_Test_Upgrades::$plugin_info['updraftplus'] = (object) array('download_link' => $package);
        Sitepulse_Test_Upgrades::$outcomes['install:' . $package] = function () { $this->plugin(self::UPDRAFTPLUS, '1.26.9'); return true; };

        $this->assertSame('done', $this->install()['status']);
    }

    /** @dataProvider failedInstalls */
    public function test_a_plugin_wordpress_could_not_install_is_reported(callable $install, array $result): void {
        $this->updraftplusAtWordpressOrg();
        Sitepulse_Test_Upgrades::$outcomes['install:' . self::PACKAGE] = $install;

        $this->assertSame(array('status' => 'failed', 'result' => $result, 'error' => 'install_failed'), $this->install());
        $this->assertSame(array(), $this->calls('activate'));
        $this->assertFalse(Sitepulse_Remote_Events::$updating);
        $this->assertSame(array('Dashboard request failed: install and activate UpdraftPlus (install_failed).'), array_column(Sitepulse_Remote_Management::log_entries(), 'message'));
    }

    public static function failedInstalls(): array {
        return array(
            'WordPress says why' => array(static function () { return new WP_Error('download_failed', "<strong>Download failed.</strong> Not Found\nmore"); }, array('provider' => 'updraftplus', 'message' => 'Download failed. Not Found')),
            'WordPress tells its skin that the download failed' => array(static function ($upgrader) { $upgrader->skin->feedback('Downloading installation package from <span>https://downloads.wordpress.org/plugin/updraftplus.1.26.9.zip</span>&#8230;'); $upgrader->skin->feedback('Download failed. cURL error 7: Failed to connect to downloads.wordpress.org port 443'); return array(); }, array('provider' => 'updraftplus', 'message' => 'Download failed. cURL error 7: Failed to connect to downloads.wordpress.org port 443')),
            'WordPress tells its skin why the installation failed' => array(static function ($upgrader) { $upgrader->skin->result = new WP_Error('mkdir_failed_destination', 'Could not create directory.'); $upgrader->skin->feedback('Could not create directory. /var/www/wp-content/plugins/updraftplus/'); $upgrader->skin->feedback('Plugin installation failed.'); return array(); }, array('provider' => 'updraftplus', 'message' => 'Could not create directory.')),
            'WordPress says nothing' => array(static function () { return false; }, array('provider' => 'updraftplus')),
            'the plugin is not there afterwards' => array(static function () { return true; }, array('provider' => 'updraftplus')),
        );
    }

    public function test_an_install_that_throws_frees_the_installation(): void {
        $this->updraftplusAtWordpressOrg();
        Sitepulse_Test_Upgrades::$outcomes['install:' . self::PACKAGE] = static function () { throw new RuntimeException('The disk is full.'); };
        $this->start();

        try {
            Sitepulse_Remote_Install::run_job();
            $this->fail('The error was swallowed.');
        } catch (RuntimeException $error) {
            $this->assertSame('The disk is full.', $error->getMessage());
        }

        $this->assertFalse(Sitepulse_Remote_Events::$updating);
        $this->assertFalse(get_transient(Sitepulse_Remote_Install::LOCK));
        $this->assertFalse(has_action('shutdown'));
        $this->assertSame('installing', $this->job()['phase'], 'The next request answers for it.');
    }

    /** @dataProvider failedActivations */
    public function test_a_plugin_that_cannot_be_activated_stays_inactive(callable $activation, array $message): void {
        $this->updraftplusAtWordpressOrg();
        Sitepulse_Test_Upgrades::$activations[self::UPDRAFTPLUS] = $activation;
        $buffers = ob_get_level();

        $result = $this->install();

        $this->assertSame(array('status' => 'failed', 'result' => $this->details(array('active' => false)) + $message, 'error' => 'activation_failed'), $result);
        $this->assertSame($buffers, ob_get_level(), 'What the plugin printed is dropped.');
        $this->assertFalse(is_plugin_active(self::UPDRAFTPLUS));
        $this->assertSame(1, count($this->calls('install')), 'Its files stay, for the site\'s administrator to look at or delete.');
    }

    public static function failedActivations(): array {
        return array(
            'WordPress refuses it' => array(static function () { return new WP_Error('plugin_php_incompatible', '<strong>Error:</strong> Current PHP version does not meet minimum requirements for UpdraftPlus.'); }, array('message' => 'Error: Current PHP version does not meet minimum requirements for UpdraftPlus.')),
            'its code fails' => array(static function () { echo 'half a page'; throw new Error("Call to undefined function updraft_missing() in " . ABSPATH . "wp-content/plugins/updraftplus/updraftplus.php:12\nStack trace:\n#0"); }, array('message' => 'Call to undefined function updraft_missing() in wp-content/plugins/updraftplus/updraftplus.php:12')),
            'it gives no reason' => array(static function () { return new WP_Error('plugin_invalid', ''); }, array()),
            'a very long reason' => array(static function () { return new WP_Error('plugin_invalid', str_repeat('x', 400)); }, array('message' => str_repeat('x', 300))),
        );
    }

    public function test_a_plugin_that_prints_while_it_is_activated_is_active_and_checked(): void {
        $this->updraftplusAtWordpressOrg();
        Sitepulse_Test_Upgrades::$activations[self::UPDRAFTPLUS] = static function () { echo 'Welcome to UpdraftPlus'; };
        $buffers = ob_get_level();

        $this->assertSame(array('status' => 'done', 'result' => $this->details(array('activated' => true)), 'error' => null), $this->install());
        $this->assertSame($buffers, ob_get_level());
    }

    public function test_a_plugin_that_breaks_a_page_is_deactivated_again(): void {
        Sitepulse_Remote_Events::init();
        update_option(Sitepulse_Remote_Management::STATE_OPTION, array('active' => true));
        $this->updraftplusAtWordpressOrg();
        Sitepulse_Test_Upgrades::$activations[self::UPDRAFTPLUS] = static function () {
            Sitepulse_Test_Upgrades::$pages[admin_url()] = array('status' => 500, 'fatal' => 'Uncaught Error: Class "Updraft" not found');
        };

        $result = $this->install();

        $this->assertSame(array('status' => 'failed', 'result' => $this->details(array('active' => false, 'problems' => array(admin_url() . ': Uncaught Error: Class "Updraft" not found'))), 'error' => 'health_check_failed'), $result);
        $this->assertSame(array(array('deactivate', self::UPDRAFTPLUS)), $this->calls('deactivate'));
        $this->assertFalse(is_plugin_active(self::UPDRAFTPLUS));
        $this->assertSame(array('plugin.activated', 'plugin.deactivated'), array_column((array) get_option(Sitepulse_Remote_Management::EVENTS_OPTION), 'type'));
    }

    public function test_a_fatal_error_the_plugin_logged_on_another_page_deactivates_it_too(): void {
        $this->updraftplusAtWordpressOrg();
        $errors = array();
        foreach (range(1, 7) as $number) { $errors[] = array('is_fatal' => true, 'timestamp' => (int) current_time('timestamp') + 1, 'file' => WP_PLUGIN_DIR . '/updraftplus/class-' . $number . '.php', 'message' => 'Fatal ' . $number); }
        $errors[] = array('is_fatal' => true, 'timestamp' => (int) current_time('timestamp') + 1, 'file' => WP_PLUGIN_DIR . '/updraftplus-extra/x.php', 'message' => 'Another plugin');
        $GLOBALS['wpdb']->var = serialize(array('errors' => $errors));

        $result = $this->install();

        $this->assertSame('health_check_failed', $result['error']);
        $this->assertSame(array('Fatal 1', 'Fatal 2', 'Fatal 3', 'Fatal 4', 'Fatal 5'), $result['result']['problems']);
        $this->assertFalse(is_plugin_active(self::UPDRAFTPLUS));
    }

    public function test_a_request_that_ends_while_installing_frees_the_installation_as_it_ends(): void {
        $this->updraftplusAtWordpressOrg();
        Sitepulse_Test_Upgrades::$outcomes['install:' . self::PACKAGE] = function () {
            // A PHP time limit: WordPress runs its shutdown actions, then the request is gone.
            do_action('shutdown');
            $this->assertFalse(get_transient(Sitepulse_Remote_Install::LOCK));
            return false;
        };

        $this->assertSame('install_failed', $this->install()['error']);
    }

    /** @dataProvider interruptions */
    public function test_an_installation_a_request_did_not_finish_is_answered_by_the_next(array $job, callable $setup, array $expected, array $deactivated): void {
        $this->start();
        $this->changeJob($job);
        $setup($this);
        $this->api();

        Sitepulse_Remote_Install::run_job();

        $this->assertSame($expected, $this->results());
        $this->assertSame($deactivated, $this->calls('deactivate'));
        $this->assertSame(array(), $this->calls('install'), 'It is not run again.');
        $this->assertSame(array(), $this->calls('activate'));
        $this->assertNull($this->job());
    }

    public static function interruptions(): array {
        $details = array('provider' => 'updraftplus', 'file' => self::UPDRAFTPLUS, 'version' => '1.26.9', 'supported' => true, 'installed' => true, 'active' => false);
        $there = static function (self $test) { $test->plugin(self::UPDRAFTPLUS, '1.26.9'); };
        $activating = array('phase' => 'activating', 'file' => self::UPDRAFTPLUS, 'installed' => true, 'since' => 1760000000);

        return array(
            'before the plugin was there' => array(array('phase' => 'installing'), static function () {}, array('status' => 'failed', 'result' => array('provider' => 'updraftplus'), 'error' => 'interrupted'), array()),
            'after the plugin was unpacked' => array(array('phase' => 'installing'), $there, array('status' => 'failed', 'result' => $details, 'error' => 'interrupted'), array()),
            'while it was checked a second time' => array(
                array('phase' => 'checking') + $activating,
                static function (self $test) use ($there) { $there($test); update_option('active_plugins', array(self::UPDRAFTPLUS)); },
                array('status' => 'failed', 'result' => $details, 'error' => 'interrupted'),
                array(array('deactivate', self::UPDRAFTPLUS)),
            ),
            'while it was checked a second time, and someone deactivated it since' => array(array('phase' => 'checking') + $activating, $there, array('status' => 'failed', 'result' => $details, 'error' => 'interrupted'), array()),
            'by the plugin itself, which logged why' => array(
                $activating,
                static function (self $test) use ($there) {
                    $there($test);
                    $GLOBALS['wpdb']->var = serialize(array('errors' => array(array('is_fatal' => true, 'timestamp' => 1760000001, 'file' => WP_PLUGIN_DIR . '/updraftplus/updraftplus.php', 'message' => "Cannot redeclare updraft()\nStack trace"))));
                },
                array('status' => 'failed', 'result' => $details + array('message' => 'Cannot redeclare updraft()'), 'error' => 'activation_failed'),
                array(),
            ),
            'by the plugin itself, without a trace' => array($activating, $there, array('status' => 'failed', 'result' => $details, 'error' => 'activation_failed'), array()),
            'while a copy that was already there was activated' => array(
                array('installed' => false) + $activating,
                $there,
                array('status' => 'failed', 'result' => array_replace($details, array('installed' => false)), 'error' => 'activation_failed'),
                array(),
            ),
        );
    }

    /** The stored installation of a request that activated the plugin and ended before it checked the site. */
    private function activatedAndCutShort(): void {
        $this->start();
        $this->plugin(self::UPDRAFTPLUS, '1.26.9');
        update_option('active_plugins', array(self::UPDRAFTPLUS));
        $healthy = array('status' => 200, 'fatal' => null, 'checked' => true);
        $this->changeJob(array('phase' => 'activating', 'file' => self::UPDRAFTPLUS, 'installed' => true, 'since' => (int) current_time('timestamp'), 'baseline' => array(home_url('/') => $healthy, admin_url() => $healthy)));
        $this->api();
    }

    public function test_a_plugin_that_ended_the_request_activating_it_is_checked_by_the_next_and_kept(): void {
        $this->activatedAndCutShort();
        $checked = false;
        add_filter('sitepulse_remote_health_check_delay', function ($seconds) use (&$checked) {
            $checked = array($this->job()['phase'], get_transient(Sitepulse_Remote_Install::LOCK), false !== has_action('shutdown'));
            return 0;
        });

        Sitepulse_Remote_Install::run_job();

        $this->assertSame(array('status' => 'done', 'result' => $this->details(array('activated' => true)), 'error' => null), $this->results());
        $this->assertSame(array('checking', 1, true), $checked, 'It is checked once, by one request.');
        $this->assertSame(array(), Sitepulse_Test_Upgrades::$calls, 'Nothing is installed or activated again.');
        $this->assertTrue(is_plugin_active(self::UPDRAFTPLUS));
        $this->assertFalse(get_transient(Sitepulse_Remote_Install::LOCK));
        $this->assertFalse(has_action('shutdown'));
        $this->assertNull($this->job());
    }

    public function test_a_plugin_that_ended_the_request_activating_it_and_broke_a_page_is_deactivated_by_the_next(): void {
        $this->activatedAndCutShort();
        Sitepulse_Test_Upgrades::$pages[home_url('/')] = array('status' => 500);

        Sitepulse_Remote_Install::run_job();

        $this->assertSame(array('status' => 'failed', 'result' => $this->details(array('active' => false, 'problems' => array(home_url('/') . ': HTTP 500'))), 'error' => 'health_check_failed'), $this->results());
        $this->assertSame(array(array('deactivate', self::UPDRAFTPLUS)), Sitepulse_Test_Upgrades::$calls);
    }

    public function test_an_installation_that_could_not_start_within_an_hour_expires(): void {
        $this->updraftplusAtWordpressOrg();
        $this->start();
        $this->changeJob(array('received_at' => time() - Sitepulse_Remote_Install::START_SECONDS - 60));
        $this->api();

        Sitepulse_Remote_Install::run_job();

        $this->assertSame(array('status' => 'failed', 'result' => null, 'error' => 'expired'), $this->results());
        $this->assertSame(array(), Sitepulse_Test_Upgrades::$calls);
    }

    public function test_an_installation_wp_cron_never_started_does_not_hold_up_what_comes_later(): void {
        $this->updraftplusAtWordpressOrg();
        $this->start();
        $this->assertTrue(Sitepulse_Remote_Install::running());
        $this->assertSame('update_running', Sitepulse_Remote_Install::run_command('01JINSTALL0000000000000001', array('provider' => 'backwpup'))['error'], 'While it may still start, nothing else does.');

        // The site's WP-Cron does not run. An hour later the installation is over.
        $this->changeJob(array('received_at' => time() - Sitepulse_Remote_Install::START_SECONDS - 60));
        $this->assertFalse(Sitepulse_Remote_Install::running(), 'It no longer holds up the site\'s updates and recoveries.');
        $this->assertNotNull($this->job(), 'It is still there to be answered.');

        // The next installation answers the old command and takes its place.
        $this->api();
        $this->assertNull(Sitepulse_Remote_Install::run_command('01JINSTALL0000000000000001', array('provider' => 'backwpup')));

        $answers = array_values(array_filter(Sitepulse_Test_WP::$http_requests, static function ($request) { return false !== strpos($request['url'], '/remote/command-result'); }));
        $this->assertCount(1, $answers);
        $this->assertSame(array('id' => self::COMMAND, 'status' => 'failed', 'result' => null, 'error' => 'expired'), json_decode($answers[0]['args']['body'], true));
        $this->assertSame(array('command' => '01JINSTALL0000000000000001', 'provider' => 'backwpup', 'phase' => 'waiting'), array_intersect_key($this->job(), array('command' => 1, 'provider' => 1, 'phase' => 1)));
        $this->assertTrue(Sitepulse_Remote_Install::running());
        $this->assertNotFalse(wp_next_scheduled(Sitepulse_Remote_Install::JOB_HOOK));
        $this->assertSame(array(), Sitepulse_Test_Upgrades::$calls, 'Nothing was installed by the old request.');
    }

    public function test_an_installation_that_started_keeps_holding_up_what_comes_later(): void {
        $this->updraftplusAtWordpressOrg();
        $this->start();
        // The request that installs it is running, or ended in the middle: only the next cron run can tell.
        $this->changeJob(array('phase' => 'installing', 'received_at' => time() - Sitepulse_Remote_Install::START_SECONDS - 60));

        $this->assertTrue(Sitepulse_Remote_Install::running());
        $this->assertSame('update_running', Sitepulse_Remote_Install::run_command('01JINSTALL0000000000000001', array('provider' => 'backwpup'))['error']);
        $this->assertSame(self::COMMAND, $this->job()['command']);
    }

    public function test_nothing_is_installed_once_the_administrator_blocks_remote_management(): void {
        $this->updraftplusAtWordpressOrg();
        $this->start();
        update_option('sitepulse_settings', array('remote_management_blocked' => true) + (array) get_option('sitepulse_settings', array()));
        $this->api();

        Sitepulse_Remote_Install::run_job();

        $this->assertSame(array('status' => 'failed', 'result' => null, 'error' => 'blocked'), $this->results());
        $this->assertSame(array(), Sitepulse_Test_Upgrades::$calls);
    }

    public function test_a_site_that_cannot_connect_still_installs(): void {
        $this->updraftplusAtWordpressOrg();
        $this->start();
        delete_option('sitepulse_license_key');

        Sitepulse_Remote_Install::run_job();

        $this->assertSame(array(), Sitepulse_Test_Upgrades::$progress);
        $this->assertSame('done', Sitepulse_Remote_Management::state()['pending_results'][0]['status'], 'Its result waits for the next check-in.');
        $this->assertTrue(is_plugin_active(self::UPDRAFTPLUS));
    }

    public function test_one_request_at_a_time_runs_the_installation(): void {
        Sitepulse_Remote_Install::run_job();
        $this->assertSame(array(), Sitepulse_Test_WP::$scheduled, 'Nothing to do without an installation.');

        $this->start();
        set_transient(Sitepulse_Remote_Install::LOCK, 1);
        Sitepulse_Remote_Install::run_job();

        $this->assertSame('waiting', $this->job()['phase']);
        $this->assertEqualsWithDelta(time() + 60, wp_next_scheduled(Sitepulse_Remote_Install::JOB_HOOK), 2);
    }

    public function test_a_plugin_the_dashboard_cannot_ask_for_has_no_other_name(): void {
        $this->assertSame('duplicator', Sitepulse_Remote_Install::name('duplicator'));
        $this->assertSame('BackWPup', Sitepulse_Remote_Install::name('backwpup'));
    }

    public function test_check_in_starts_an_installation_and_it_is_answered_when_done(): void {
        update_option(Sitepulse_Remote_Management::STATE_OPTION, array('active' => true, 'inventory_sent_at' => time()));
        $commands = array(array('id' => self::COMMAND, 'type' => 'install_backup_plugin', 'args' => array('provider' => 'backwpup')));
        Sitepulse_Test_WP::$http_queue = array(sitepulse_test_remote_response(array('success' => true, 'remote_management' => array('enabled' => true, 'active' => true), 'commands' => $commands)));
        $this->api();

        Sitepulse_Remote_Management::check_in();

        $this->assertContains('install_backup_plugin', sitepulse_test_remote_request_body(0)['features'], 'The site says it can.');
        $this->assertSame(array('id' => self::COMMAND, 'status' => 'running', 'result' => null, 'error' => null), sitepulse_test_remote_request_body(1));
        $this->assertSame('backwpup', $this->job()['provider']);
        $this->assertSame(array('Dashboard request started: install and activate BackWPup.'), array_column(Sitepulse_Remote_Management::log_entries(), 'message'));
    }
}
