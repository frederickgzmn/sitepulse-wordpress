<?php
require_once __DIR__ . '/Support/LocalFilesystem.php';
require_once __DIR__ . '/Support/PresentationWordPress.php';
require_once __DIR__ . '/Support/SqlMonitor.php';
require_once __DIR__ . '/Support/SubprocessCoverage.php';

/**
 * The Database Queries monitor: off until an administrator turns it on, a collector file in
 * wp-content that is SitePulse's own or left alone, and bounded samples without table names or values.
 */
final class SqlMonitorTest extends Sitepulse_Test_Case {
    private const FOREIGN = "<?php // Another plugin's database layer.\n";

    /** What $wpdb was before the test, to hand it back. */
    private $database = null;

    protected function setUp(): void {
        parent::setUp();
        $this->database = $GLOBALS['wpdb'] ?? null;
        unset($GLOBALS['wpdb']);
        $this->cleanContentFolder();
        Sitepulse_Test_WP::$filesystem_factory = static function () { return new Sitepulse_Test_Local_Filesystem(); };
    }

    protected function tearDown(): void {
        $this->cleanContentFolder();
        unset($GLOBALS['wpdb']);
        if (null !== $this->database) { $GLOBALS['wpdb'] = $this->database; }
        parent::tearDown();
    }

    private function path(): string { return WP_CONTENT_DIR . '/db.php'; }

    private function collector(): string { return file_get_contents(SITEPULSE_PATH . 'inc/drop-ins/db.php'); }

    private function staged(): array { return glob(WP_CONTENT_DIR . '/db.php.sitepulse-*') ?: array(); }

    private function cleanContentFolder(): void {
        clearstatcache();
        if (is_link($this->path()) || is_file($this->path())) { unlink($this->path()); }
        foreach (array_merge($this->staged(), glob(WP_CONTENT_DIR . '/uploads/linked-db.php') ?: array()) as $file) { unlink($file); }
    }

    /** The collector's part of $wpdb for this page load. */
    private function capture(array $queries = array(), bool $active = true): Sitepulse_Test_Query_Capture_DB {
        return $GLOBALS['wpdb'] = new Sitepulse_Test_Query_Capture_DB($queries, $active);
    }

    private function turnOn(): void { update_option('sitepulse_sql_monitor_enabled', 1); }

    private function recorded(): array { return get_option('sitepulse_pro_sql_queries', array()); }

    /** Run the given queries as one recorded page load and return what was kept of it, or null. */
    private function record(array $queries): ?array {
        delete_option('sitepulse_pro_sql_queries');
        $this->turnOn();
        $this->capture($queries);
        Sitepulse_Sql_Monitor::analyze_and_capture();
        return $this->recorded()[0] ?? null;
    }

    private function reason(): string { return Sitepulse_Query_Collector::get_status()['reason']; }

    private function render(array $query = array()): string {
        $_GET = array_merge(array('page' => 'wpsp_sitepulse', 'sp_view' => 'sql-monitor'), $query);
        ob_start();
        try { require SITEPULSE_PATH . 'templates/easy/views/sql-monitor.php'; return ob_get_contents(); }
        finally { ob_end_clean(); }
    }

    private function fixture(array $input): array {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/sql-monitor.php', $input);
        $this->assertSame(0, $result['status'], $result['error'] . $result['output']);
        $this->assertSame('', $result['error']);
        $decoded = json_decode($result['output'], true);
        $this->assertIsArray($decoded, $result['output']);
        return $decoded;
    }

    /** Three page loads as they are stored, and two entries that cannot be read. */
    private function storePageLoads(): void {
        update_option('sitepulse_pro_sql_queries', array(
            // Recorded by this plugin: 2026-01-01 12:00 UTC.
            array(
                'timestamp' => 1767250800, 'timestamp_gmt' => 1767268800, 'url' => '/wp-admin/admin.php?page=wc-orders',
                'total_queries' => 120, 'total_time' => 1.5, 'truncated' => false, 'dropped_queries' => 0, 'timing_scope' => 'wordpress_query_call',
                'slow_query_count' => 25, 'duplicate_query_count' => 12,
                'slow_queries' => array(
                    array('sql' => 'UPDATE [values and identifiers omitted]', 'time' => 1.25, 'stack' => 'update_metadata', 'type' => 'UPDATE'),
                    array('sql' => 'SELECT [values and identifiers omitted]', 'time' => 0.25, 'stack' => 'orders.php:42', 'type' => 'SELECT'),
                ),
                'duplicates' => array(
                    array('sql' => 'SELECT [values and identifiers omitted]', 'count' => 7, 'total_time' => 0.5, 'stack' => 'get_option'),
                    array('sql' => 'SELECT [values and identifiers omitted]', 'count' => 3, 'total_time' => 0.75, 'stack' => 'get_post_meta'),
                ),
            ),
            // Recorded by SitePulse Pro, in part: no counts, no caller for the repeated query, and a statement kept whole by an early version.
            array(
                'timestamp' => 1767265200, 'url' => '/shop/', 'total_queries' => 2100, 'total_time' => 2.5, 'truncated' => true, 'dropped_queries' => 100,
                'slow_queries' => array(array('sql' => "DELETE FROM wp_users WHERE user_email = 'jane@example.test'", 'time' => 0.5, 'stack' => 'wp_delete_user'), 'not a query'),
                'duplicates' => array(array('sql' => '[SQL omitted]', 'count' => 3, 'total_time' => 0.125)),
            ),
            // A wp-admin screen with nothing to report: only its slowest query is kept.
            array(
                'timestamp_gmt' => 1767261600, 'url' => '/wp-admin/index.php', 'total_queries' => 30, 'total_time' => 0.0625, 'truncated' => false,
                'slow_query_count' => 0, 'duplicate_query_count' => 0,
                'slow_queries' => array(array('sql' => 'SELECT [values and identifiers omitted]', 'time' => 0.015625, 'stack' => 'get_option', 'type' => 'SELECT')),
                'duplicates' => array(),
            ),
            'not a page load',
            array('url' => array('broken'), 'total_queries' => 'many', 'slow_queries' => 'broken'),
        ), false);
    }

    public function test_nothing_is_recorded_or_written_until_an_administrator_turns_it_on(): void {
        Sitepulse_Sql_Monitor::init();

        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());
        $this->assertSame(10, has_action('admin_post_sitepulse_sql_monitor', array('Sitepulse_Sql_Monitor', 'handle_action')));
        $this->assertSame(10, has_action('deactivate_sitepulse/loader.php', array('Sitepulse_Sql_Monitor', 'on_deactivation')));
        $this->assertFalse(has_action('init', array('Sitepulse_Query_Collector', 'maybe_start')));
        $this->assertFalse(has_action('admin_init', array('Sitepulse_Query_Collector', 'maybe_sync_dropin')));
        $this->assertFalse(has_action('shutdown', array('Sitepulse_Sql_Monitor', 'analyze_and_capture')));
        $this->assertFileDoesNotExist($this->path());
        $this->assertSame('disabled', $this->reason());
    }

    public function test_while_it_is_on_a_page_load_is_recorded_from_init_to_its_end(): void {
        $this->turnOn();

        Sitepulse_Sql_Monitor::init();

        $this->assertSame(0, has_action('init', array('Sitepulse_Query_Collector', 'maybe_start')));
        $this->assertSame(10, has_action('admin_init', array('Sitepulse_Query_Collector', 'maybe_sync_dropin')));
        $this->assertSame(999, has_action('shutdown', array('Sitepulse_Sql_Monitor', 'analyze_and_capture')));
    }

    public function test_the_file_in_wp_content_is_sitepulses_own_or_another_plugins(): void {
        $nothing = array('installed' => false, 'owned' => false, 'conflict' => false);
        $own = array('installed' => true, 'owned' => true, 'conflict' => false);
        $theirs = array('installed' => true, 'owned' => false, 'conflict' => true);
        $this->assertSame($nothing, Sitepulse_Query_Collector::get_dropin_status());

        file_put_contents($this->path(), $this->collector());
        $this->assertSame($own, Sitepulse_Query_Collector::get_dropin_status());

        file_put_contents($this->path(), self::FOREIGN);
        $this->assertSame($theirs, Sitepulse_Query_Collector::get_dropin_status());

        // The collector of the discontinued SitePulse Pro plugin was written by that plugin.
        file_put_contents($this->path(), "<?php\n/**\n * SitePulse-Managed-Database: sitepulse-pro-db-v1\n */\n");
        $this->assertSame($theirs, Sitepulse_Query_Collector::get_dropin_status());

        // A link is how other plugins install their file: it is theirs wherever it points, even when it points nowhere.
        unlink($this->path());
        $target = WP_CONTENT_DIR . '/uploads/linked-db.php';
        file_put_contents($target, $this->collector());
        symlink($target, $this->path());
        $this->assertSame($theirs, Sitepulse_Query_Collector::get_dropin_status());
        unlink($target);
        clearstatcache();
        $this->assertSame($theirs, Sitepulse_Query_Collector::get_dropin_status());
    }

    public function test_turning_it_on_installs_the_collector_and_reads_it_back(): void {
        set_transient('sitepulse_sql_dropin_retry', 1, 300);

        $this->assertSame('enabled', Sitepulse_Sql_Monitor::enable());

        $this->assertFileExists($this->path());
        $this->assertSame($this->collector(), file_get_contents($this->path()));
        $this->assertTrue(Sitepulse_Query_Collector::get_dropin_status()['owned']);
        $this->assertSame(1, get_option('sitepulse_sql_monitor_enabled'));
        $this->assertFalse(get_transient('sitepulse_sql_dropin_retry'));
        // The whole file was written beside its destination first, then moved into place.
        $writes = $GLOBALS['wp_filesystem']->writes;
        $this->assertCount(1, $writes);
        $this->assertMatchesRegularExpression('#/wp-content/db\.php\.sitepulse-[a-z0-9]{12}\.tmp\z#', $writes[0]['path']);
        $this->assertSame(strlen($this->collector()), $writes[0]['bytes']);
        $this->assertSame(array(), $this->staged());
        // PHP must not go on running a copy it compiled earlier.
        $this->assertContains(array($this->path(), 'opcache'), Sitepulse_Test_WP::$cache_deletes);
        $this->assertSame('reload_required', $this->reason(), 'WordPress loads the file with the next page.');
    }

    public function test_a_collector_that_is_already_there_is_not_written_again(): void {
        Sitepulse_Sql_Monitor::enable();
        $filesystem = $GLOBALS['wp_filesystem'];

        $this->assertTrue(Sitepulse_Query_Collector::install_dropin());
        $this->assertSame('enabled', Sitepulse_Sql_Monitor::enable());

        $this->assertSame($filesystem, $GLOBALS['wp_filesystem'], 'WordPress was not asked for file access again.');
        $this->assertCount(1, $filesystem->writes);
    }

    public function test_sitepulses_own_file_of_an_earlier_version_is_replaced(): void {
        file_put_contents($this->path(), "<?php\n/**\n * SitePulse-Managed-Database: sitepulse-db-v1\n * An earlier version of the collector.\n */\n");

        $this->assertTrue(Sitepulse_Query_Collector::install_dropin());

        $this->assertSame($this->collector(), file_get_contents($this->path()));
        $this->assertSame(array(), $this->staged());
    }

    public function test_another_plugins_file_is_never_replaced_or_deleted(): void {
        file_put_contents($this->path(), self::FOREIGN);

        $result = Sitepulse_Query_Collector::install_dropin();
        $this->assertSame('db_dropin_conflict', $result->get_error_code());
        $this->assertSame('Another plugin already uses the file wp-content/db.php. SitePulse leaves that file unchanged, so it cannot record database queries on this site.', $result->get_error_message());
        $this->assertSame('db_dropin_conflict', Sitepulse_Sql_Monitor::enable());
        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());
        $this->assertSame('conflict', $this->reason());

        // Turning the monitor off, deactivating SitePulse and an administrator's page load all leave it where it is.
        $this->turnOn();
        Sitepulse_Sql_Monitor::init();
        $this->assertSame('db_dropin_conflict', Sitepulse_Query_Collector::maybe_sync_dropin()->get_error_code());
        do_action('deactivate_sitepulse/loader.php');
        $this->assertTrue(Sitepulse_Sql_Monitor::disable(), 'None of SitePulse\'s files is in the folder.');
        $this->assertTrue(Sitepulse_Query_Collector::remove_dropin());

        $this->assertSame(self::FOREIGN, file_get_contents($this->path()));
        $this->assertSame(array(), $this->staged());
        $this->assertSame('conflict', $this->reason(), 'Unavailable, whether the monitor is on or off.');
    }

    public function test_a_file_another_plugin_installs_at_the_same_moment_is_kept(): void {
        $path = $this->path();
        // Another plugin writes its file after SitePulse looked and before SitePulse's own file is in place.
        Sitepulse_Test_WP::$filesystem_factory = static function () use ($path) {
            return new class($path) {
                private $files;
                private $path;
                public function __construct($path) { $this->files = new Sitepulse_Test_Local_Filesystem(); $this->path = $path; }
                public function put_contents($file, $contents, $mode = 0644) { file_put_contents($this->path, "<?php // Another plugin, a moment later.\n"); return $this->files->put_contents($file, $contents, $mode); }
                public function __call($method, $arguments) { return $this->files->$method(...$arguments); }
            };
        };

        $this->assertSame('db_dropin_conflict', Sitepulse_Sql_Monitor::enable());

        $this->assertSame("<?php // Another plugin, a moment later.\n", file_get_contents($this->path()));
        $this->assertSame(array(), $this->staged());
        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());
    }

    /** @dataProvider unwritableFolders */
    public function test_a_collector_that_cannot_be_written_is_reported_and_leaves_nothing_behind(callable $obstacle): void {
        $obstacle();

        $result = Sitepulse_Query_Collector::install_dropin();

        $this->assertSame('db_dropin_not_writable', $result->get_error_code());
        $this->assertSame('SitePulse could not write the file wp-content/db.php. Check that WordPress may change files on this site and write to the wp-content folder, then try again.', $result->get_error_message());
        $this->assertSame('db_dropin_not_writable', Sitepulse_Sql_Monitor::enable());
        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());
        $this->assertFileDoesNotExist($this->path());
        $this->assertSame(array(), $this->staged());
        $this->assertSame(array(), array_filter(Sitepulse_Test_WP::$cache_deletes, static function ($entry) { return 'opcache' === $entry[1]; }));
    }

    public static function unwritableFolders(): array {
        $failing = static function ($failure) {
            return static function () use ($failure) {
                Sitepulse_Test_WP::$filesystem_factory = static function () use ($failure) { $filesystem = new Sitepulse_Test_Local_Filesystem(); $filesystem->failure = $failure; return $filesystem; };
            };
        };
        $untouched = static function () { throw new RuntimeException('WordPress must not be asked for file access.'); };
        return array(
            'half the file is written' => array($failing('write_failed')),
            'the file cannot be moved into place' => array($failing('rename_failed')),
            'WordPress has no file access without credentials' => array(static function () { Sitepulse_Test_WP::$filesystem_factory = static function () { return null; }; }),
            'WordPress writes files over FTP, where paths are not the server\'s own' => array(static function () use ($untouched) { Sitepulse_Test_WP::$filesystem_method = 'ftpext'; Sitepulse_Test_WP::$filesystem_factory = $untouched; }),
            'the site forbids changes to its files' => array(static function () use ($untouched) { add_filter('file_mod_allowed', '__return_false'); Sitepulse_Test_WP::$filesystem_factory = $untouched; }),
        );
    }

    public function test_turning_it_off_stops_recording_and_removes_the_collector_but_keeps_what_was_recorded(): void {
        Sitepulse_Sql_Monitor::enable();
        set_transient('sitepulse_sql_dropin_retry', 1, 300);
        update_option('sitepulse_pro_sql_queries', array(array('url' => '/wp-admin/index.php')), false);
        $database = $this->capture();
        // An installation that was interrupted left its staged copy behind.
        file_put_contents($this->path() . '.sitepulse-0123456789ab.tmp', 'partial');
        Sitepulse_Test_WP::$cache_deletes = array();

        $this->assertTrue(Sitepulse_Sql_Monitor::disable());

        $this->assertFileDoesNotExist($this->path());
        $this->assertSame(array(), $this->staged());
        $this->assertSame(array(array($this->path(), 'opcache')), Sitepulse_Test_WP::$cache_deletes, 'PHP must not go on loading a copy it compiled earlier.');
        $this->assertSame(0, get_option('sitepulse_sql_monitor_enabled'));
        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());
        $this->assertFalse(get_transient('sitepulse_sql_dropin_retry'));
        $this->assertSame(array(0, 1), array($database->started, $database->stopped));
        $this->assertCount(1, $this->recorded());
        $this->assertSame('disabled', $this->reason());

        // The page load that turned it off is not recorded either.
        $database->capture = (new Sitepulse_Test_Query_Capture_DB(array(array('SELECT 1', 0.5, 'get_option')), false))->capture;
        Sitepulse_Sql_Monitor::analyze_and_capture();
        $this->assertCount(1, $this->recorded());
    }

    public function test_deactivating_sitepulse_removes_the_collector_and_turns_query_monitoring_off(): void {
        Sitepulse_Sql_Monitor::enable();
        Sitepulse_Sql_Monitor::init();
        $database = $this->capture();

        do_action('deactivate_sitepulse/loader.php');

        $this->assertFileDoesNotExist($this->path());
        $this->assertSame(1, $database->stopped);
        $this->assertFalse(has_action('shutdown', array('Sitepulse_Sql_Monitor', 'analyze_and_capture')), 'The page load that deactivates SitePulse is not recorded.');
        // Activating SitePulse again writes no file by itself: an administrator turns query monitoring on again.
        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());
        $this->assertNull(Sitepulse_Query_Collector::maybe_sync_dropin());
        $this->assertFileDoesNotExist($this->path());
    }

    public function test_deactivating_sitepulse_stores_nothing_when_query_monitoring_was_never_on(): void {
        Sitepulse_Sql_Monitor::init();

        do_action('deactivate_sitepulse/loader.php');

        $this->assertArrayNotHasKey('sitepulse_sql_monitor_enabled', Sitepulse_Test_WP::$options);
        $this->assertFileDoesNotExist($this->path());
    }

    public function test_the_collector_is_put_back_when_an_administrator_opens_wp_admin(): void {
        $this->assertNull(Sitepulse_Query_Collector::maybe_sync_dropin(), 'The monitor is off.');
        $this->assertFileDoesNotExist($this->path());

        $this->turnOn();
        $this->assertSame('missing', $this->reason());
        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        $this->assertNull(Sitepulse_Query_Collector::maybe_sync_dropin(), 'Not an administrator.');
        $this->assertFileDoesNotExist($this->path());

        Sitepulse_Test_WP::$capabilities['manage_options'] = true;
        Sitepulse_Test_WP::$doing_ajax = true;
        $this->assertNull(Sitepulse_Query_Collector::maybe_sync_dropin(), 'A background request of wp-admin.');
        $this->assertFileDoesNotExist($this->path());

        Sitepulse_Test_WP::$doing_ajax = false;
        $this->assertTrue(Sitepulse_Query_Collector::maybe_sync_dropin());
        $this->assertSame($this->collector(), file_get_contents($this->path()));
        $this->assertFalse(get_transient('sitepulse_sql_dropin_retry'));
    }

    public function test_after_a_failed_attempt_sitepulse_waits_five_minutes(): void {
        $this->turnOn();
        Sitepulse_Test_WP::$filesystem_factory = static function () { return null; };

        $this->assertSame('db_dropin_not_writable', Sitepulse_Query_Collector::maybe_sync_dropin()->get_error_code());
        $this->assertSame(300, Sitepulse_Test_WP::$transient_expirations['sitepulse_sql_dropin_retry']);

        Sitepulse_Test_WP::$filesystem_factory = static function () { return new Sitepulse_Test_Local_Filesystem(); };
        $this->assertNull(Sitepulse_Query_Collector::maybe_sync_dropin(), 'Waiting.');
        $this->assertFileDoesNotExist($this->path());

        // An administrator who turns it on does not wait.
        $this->assertSame('enabled', Sitepulse_Sql_Monitor::enable());
        $this->assertFileExists($this->path());
        $this->assertFalse(get_transient('sitepulse_sql_dropin_retry'));
    }

    public function test_wordpress_checking_the_plugin_in_its_sandbox_changes_nothing(): void {
        $this->assertSame(array('result' => null, 'file' => false), $this->fixture(array('mode' => 'sandbox')));
    }

    public function test_a_plugin_folder_without_the_collector_file_says_so(): void {
        $this->assertSame(array('result' => 'db_dropin_source_missing', 'enabled' => false, 'file' => false), $this->fixture(array('mode' => 'source_missing')));
        // After an update that was interrupted, the file has its beginning and not its end: WordPress could not load it.
        $this->assertSame(array('result' => 'db_dropin_source_missing', 'enabled' => false, 'file' => false), $this->fixture(array('mode' => 'source_cut_short')));
        $this->assertSame('The query collector file in the SitePulse plugin folder is missing or incomplete. Install SitePulse again, then turn query monitoring on.', Sitepulse_Query_Collector::error('db_dropin_source_missing')->get_error_message());
        $this->assertStringEndsWith("\n// End of the SitePulse database query collector.\n", $this->collector());
        $this->assertSame('', Sitepulse_Query_Collector::error('something else')->get_error_message());
    }

    public function test_only_wp_admin_pages_of_an_administrator_and_page_analysis_runs_are_recorded(): void {
        // WordPress's own database object: there is nothing to start.
        $GLOBALS['wpdb'] = new stdClass();
        Sitepulse_Query_Collector::maybe_start();
        Sitepulse_Query_Collector::stop();

        $database = $this->capture(array(), false);
        Sitepulse_Query_Collector::maybe_start();
        $this->assertSame(array(0, 1), array($database->started, $database->stopped), 'The monitor is off.');

        $this->turnOn();
        Sitepulse_Query_Collector::maybe_start();
        $this->assertSame(array(1, 1), array($database->started, $database->stopped), 'An administrator in wp-admin.');
        $this->assertTrue(Sitepulse_Query_Collector::is_eligible_request());

        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        Sitepulse_Query_Collector::maybe_start();
        $this->assertSame(array(1, 2), array($database->started, $database->stopped), 'Someone else in wp-admin.');

        Sitepulse_Test_WP::$capabilities['manage_options'] = true;
        Sitepulse_Test_WP::$is_admin = false;
        Sitepulse_Query_Collector::maybe_start();
        $this->assertSame(array(1, 3), array($database->started, $database->stopped), 'A visitor\'s page, even for an administrator.');
        $this->assertFalse(Sitepulse_Query_Collector::is_eligible_request());

        $this->startAnalysisRequest();
        Sitepulse_Query_Collector::maybe_start();
        $this->assertSame(array(2, 3), array($database->started, $database->stopped), 'A page SitePulse was asked to analyze.');

        Sitepulse_Monitoring::pause();
        Sitepulse_Query_Collector::maybe_start();
        $this->assertSame(array(2, 4), array($database->started, $database->stopped), 'SitePulse monitoring is paused.');
    }

    public function test_what_the_collector_recorded_is_read_without_trusting_its_shape(): void {
        $nothing = array('available' => false, 'active' => false, 'queries' => array(), 'total_queries' => 0, 'total_time' => 0.0, 'truncated' => false, 'dropped_queries' => 0, 'timing_scope' => 'wordpress_query_call');
        $this->assertSame($nothing, Sitepulse_Query_Collector::get_snapshot());

        $database = $this->capture(array(array('SELECT 1', 0.25, 'get_option')));
        $this->assertSame(array('available' => true, 'active' => true, 'queries' => array(array('SELECT 1', 0.25, 'get_option')), 'total_queries' => 1, 'total_time' => 0.25, 'truncated' => false, 'dropped_queries' => 0, 'timing_scope' => 'wordpress_query_call'), Sitepulse_Query_Collector::get_snapshot());

        $database->capture = null;
        $this->assertSame($nothing, Sitepulse_Query_Collector::get_snapshot());

        $database->capture = array('active' => 1, 'queries' => 'broken', 'total_queries' => -4, 'total_time' => INF, 'truncated' => 1, 'dropped_queries' => '7');
        $this->assertSame(array('available' => true, 'active' => true, 'queries' => array(), 'total_queries' => 0, 'total_time' => 0.0, 'truncated' => true, 'dropped_queries' => 7, 'timing_scope' => 'wordpress_query_call'), Sitepulse_Query_Collector::get_snapshot());

        $database->capture = array('total_time' => 'a while');
        $this->assertSame(array('available' => true) + $nothing, Sitepulse_Query_Collector::get_snapshot());
    }

    public function test_the_status_says_where_the_monitor_stands_and_what_to_do(): void {
        $status = Sitepulse_Query_Collector::get_status();
        $this->assertSame(array('enabled' => false, 'available' => false, 'active' => false, 'truncated' => false, 'reason' => 'disabled', 'message' => 'Query monitoring is off. Nothing is recorded, and SitePulse has no file in the wp-content folder.'), $status);

        // Off, but SitePulse's file could not be removed.
        file_put_contents($this->path(), $this->collector());
        $this->assertSame('file_left', $this->reason());
        $this->assertStringContainsString('could not remove its file wp-content/db.php', Sitepulse_Query_Collector::get_status()['message']);

        // On: WordPress loads the file with the next page.
        $this->turnOn();
        $this->assertSame('reload_required', $this->reason());
        $this->assertSame('Query monitoring is on. Recording starts with the next page you open.', Sitepulse_Query_Collector::get_status()['message']);

        // On, and the file is gone.
        unlink($this->path());
        $this->assertSame('missing', $this->reason());
        $this->assertStringContainsString('the file wp-content/db.php is missing', Sitepulse_Query_Collector::get_status()['message']);

        // The collector is loaded and recording.
        file_put_contents($this->path(), $this->collector());
        $database = $this->capture(array(), true);
        $database->capture['truncated'] = true;
        $this->assertSame(array('enabled' => true, 'available' => true, 'active' => true, 'truncated' => true, 'reason' => 'ready', 'message' => 'Query monitoring is on and this page load is being recorded.'), Sitepulse_Query_Collector::get_status());

        // Loaded, but this page load is not one SitePulse records.
        $database->capture['active'] = false;
        $this->assertSame('not_eligible', $this->reason());
        $this->assertStringContainsString('only wp-admin pages opened by an administrator and Page Analysis runs are', Sitepulse_Query_Collector::get_status()['message']);

        Sitepulse_Monitoring::pause();
        $this->assertSame('paused', $this->reason());
        $this->assertStringContainsString('SitePulse monitoring is paused', Sitepulse_Query_Collector::get_status()['message']);
        Sitepulse_Monitoring::resume();

        // Another plugin's file that offers the collector's methods can be used, and is still not SitePulse's to remove.
        file_put_contents($this->path(), self::FOREIGN);
        $database->capture['active'] = true;
        $this->assertSame('ready', $this->reason());
        $this->assertTrue(Sitepulse_Sql_Monitor::disable());
        $this->assertSame(self::FOREIGN, file_get_contents($this->path()));
        $this->assertSame('disabled', $this->reason());
    }

    public function test_a_page_load_keeps_its_totals_its_slow_queries_and_its_repeated_queries(): void {
        update_option('gmt_offset', -5);
        $_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=wc-orders&s=jane@example.test';
        $_REQUEST['page'] = 'wc-orders';
        $shop = 'wp-content/plugins/shop/includes/orders.php:42, WP_Query->get_posts';
        $before = time();

        $entry = $this->record(array(
            array("SELECT * FROM wp_users WHERE user_email = 'jane@example.test'", 0.25, "require('wp-admin/admin.php'), WC_Customer->load, get_user_by"),
            array("SELECT option_value FROM wp_options WHERE option_name = 'siteurl'", 0.0078125, 'get_option'),
            array("UPDATE wp_usermeta SET meta_value = 'secret' WHERE user_id = 7", 0.5, 'update_user_meta, update_metadata'),
            array("SELECT option_value FROM wp_options WHERE option_name = 'siteurl'", 0.0078125, 'get_option'),
            array("select meta_value\n\tFROM wp_postmeta WHERE post_id = 9", 0.015625, $shop),
            array("select meta_value\n\tFROM wp_postmeta WHERE post_id = 9", 0.015625, $shop),
            array("select meta_value\n\tFROM wp_postmeta WHERE post_id = 9", 0.015625, $shop),
            array('START TRANSACTION', 0.001953125, ''),
        ));

        $this->assertGreaterThanOrEqual($before, $entry['timestamp_gmt']);
        $this->assertLessThanOrEqual(time(), $entry['timestamp_gmt']);
        $this->assertSame(-18000, $entry['timestamp'] - $entry['timestamp_gmt'], 'The site\'s own time, as SitePulse Pro stored it.');
        unset($entry['timestamp'], $entry['timestamp_gmt']);
        $this->assertSame(array(
            'url' => '/wp-admin/admin.php?page=wc-orders',
            'total_queries' => 8,
            'total_time' => 0.814453125,
            'truncated' => false,
            'dropped_queries' => 0,
            'timing_scope' => 'wordpress_query_call',
            'slow_query_count' => 2,
            'duplicate_query_count' => 2,
            'slow_queries' => array(
                array('sql' => 'UPDATE [values and identifiers omitted]', 'time' => 0.5, 'stack' => 'update_metadata', 'type' => 'UPDATE'),
                array('sql' => 'SELECT [values and identifiers omitted]', 'time' => 0.25, 'stack' => 'get_user_by', 'type' => 'SELECT'),
            ),
            'duplicates' => array(
                array('sql' => 'SELECT [values and identifiers omitted]', 'count' => 3, 'total_time' => 0.046875, 'stack' => 'orders.php:42'),
                array('sql' => 'SELECT [values and identifiers omitted]', 'count' => 2, 'total_time' => 0.015625, 'stack' => 'get_option'),
            ),
        ), $entry);

        // Table names and values can hold personal data: none of them is stored.
        $stored = json_encode($this->recorded());
        foreach (array('jane', 'example.test', 'secret', 'wp_users', 'wp_usermeta', 'siteurl', 'user_id', 'post_id') as $private) { $this->assertStringNotContainsString($private, $stored); }
        // Read on its own page only.
        $this->assertFalse(Sitepulse_Test_WP::$autoload['sitepulse_pro_sql_queries']);
    }

    public function test_a_page_load_keeps_at_most_20_slow_queries_and_10_groups_of_repeated_ones(): void {
        $queries = array();
        for ($i = 1; $i <= 25; $i++) { $queries[] = array('SELECT ' . $i, 0.125 * $i, 'get_posts'); }
        for ($i = 1; $i <= 12; $i++) {
            $queries[] = array('UPDATE wp_options SET option_value = ' . $i, 0.0078125 * $i, 'update_option');
            $queries[] = array('UPDATE wp_options SET option_value = ' . $i, 0.0078125 * $i, 'update_option');
        }

        $entry = $this->record($queries);

        $this->assertSame(array(49, 25, 12), array($entry['total_queries'], $entry['slow_query_count'], $entry['duplicate_query_count']));
        $this->assertCount(20, $entry['slow_queries']);
        $this->assertSame(array(3.125, 0.75), array($entry['slow_queries'][0]['time'], $entry['slow_queries'][19]['time']), 'The slowest are kept.');
        $this->assertCount(10, $entry['duplicates']);
        $this->assertSame(array(0.1875, 0.046875), array($entry['duplicates'][0]['total_time'], $entry['duplicates'][9]['total_time']), 'The costliest are kept.');
        $this->assertSame(array('sql' => 'UPDATE [values and identifiers omitted]', 'count' => 2, 'total_time' => 0.1875, 'stack' => 'update_option'), $entry['duplicates'][0]);
    }

    public function test_a_page_load_recorded_in_part_claims_no_totals_of_slow_or_repeated_queries(): void {
        $this->turnOn();
        $database = $this->capture(array(array('SELECT 1', 0.5, 'get_option')));
        $database->capture = array('truncated' => true, 'dropped_queries' => 2100, 'total_queries' => 4100) + $database->capture;

        Sitepulse_Sql_Monitor::analyze_and_capture();

        $entry = $this->recorded()[0];
        $this->assertSame(array(4100, true, 2100), array($entry['total_queries'], $entry['truncated'], $entry['dropped_queries']));
        $this->assertArrayNotHasKey('slow_query_count', $entry);
        $this->assertArrayNotHasKey('duplicate_query_count', $entry);
        $this->assertCount(1, $entry['slow_queries']);
    }

    public function test_the_last_50_page_loads_are_kept_newest_first(): void {
        $old = array();
        for ($i = 0; $i < 50; $i++) { $old[] = array('url' => '/older-' . $i); }
        update_option('sitepulse_pro_sql_queries', $old, false);
        $this->turnOn();
        $this->capture(array(array('SELECT 1', 0.5, 'get_option')));
        $_SERVER['REQUEST_URI'] = '/wp-admin/index.php';

        Sitepulse_Sql_Monitor::analyze_and_capture();

        $recorded = $this->recorded();
        $this->assertCount(50, $recorded);
        $this->assertSame(array('/wp-admin/index.php', '/older-0', '/older-48'), array($recorded[0]['url'], $recorded[1]['url'], $recorded[49]['url']));

        // A stored value that is no list is replaced.
        update_option('sitepulse_pro_sql_queries', 'corrupt', false);
        $this->assertSame(array(), Sitepulse_Sql_Monitor::get_queries());
        Sitepulse_Sql_Monitor::analyze_and_capture();
        $this->assertCount(1, $this->recorded());
    }

    public function test_a_quiet_wp_admin_screen_is_kept_with_its_slowest_query(): void {
        unset($_SERVER['REQUEST_URI']);

        $entry = $this->record(array(array('START TRANSACTION', 0.0078125, ''), array('SELECT 1', 0.001953125, 'get_option')));

        $this->assertSame('', $entry['url']);
        $this->assertSame(array(0, 0), array($entry['slow_query_count'], $entry['duplicate_query_count']));
        $this->assertSame(array(array('sql' => '[SQL omitted]', 'time' => 0.0078125, 'stack' => 'unknown', 'type' => 'OTHER')), $entry['slow_queries']);
        $this->assertSame(array(), $entry['duplicates']);

        $_SERVER['REQUEST_URI'] = 'http:///no-address';
        $this->assertSame('', $this->record(array(array('SELECT 1', 0.001953125, 'get_option')))['url']);
    }

    public function test_background_requests_and_analyzed_pages_are_kept_only_with_something_to_report(): void {
        $quiet = array(array('SELECT 1', 0.001953125, 'get_option'), array('SELECT 1', 0.001953125, 'get_option'));
        $slow = array(array('SELECT 2', 0.125, 'get_posts'));
        $many = array_fill(0, 6, array('SELECT 3', 0.001953125, 'get_post_meta'));
        $costly = array(array('SELECT 4', 0.03125, 'get_terms'), array('SELECT 4', 0.03125, 'get_terms'));

        // WordPress's heartbeat and other background requests of wp-admin.
        Sitepulse_Test_WP::$doing_ajax = true;
        $_REQUEST['action'] = 'heartbeat';
        $this->assertNull($this->record($quiet));
        $this->assertSame('admin-ajax.php?action=heartbeat', $this->record($slow)['url']);
        $_REQUEST['action'] = array('not', 'a name');
        $this->assertSame('admin-ajax.php', $this->record($slow)['url']);

        // A page SitePulse was asked to analyze.
        Sitepulse_Test_WP::$doing_ajax = false;
        Sitepulse_Test_WP::$is_admin = false;
        $_REQUEST = array();
        $_SERVER['REQUEST_URI'] = '/shop/?orderby=price&customer=jane@example.test';
        $this->assertNull($this->record($quiet));
        $this->assertSame('/shop/', $this->record($slow)['url']);
        $this->assertSame(array(0, 1), array($this->record($many)['slow_query_count'], $this->record($many)['duplicate_query_count']), 'The same query six times.');
        $this->assertSame(0.0625, $this->record($costly)['duplicates'][0]['total_time'], 'A repeated query that took more than 50 ms in all.');
    }

    public function test_nothing_is_kept_without_the_collector_or_without_queries(): void {
        $this->turnOn();
        Sitepulse_Sql_Monitor::analyze_and_capture();
        $this->assertSame(array(), $this->recorded(), 'WordPress\'s own database object.');

        $this->assertNull($this->record(array()), 'No query ran while recording.');

        delete_option('sitepulse_sql_monitor_enabled');
        $this->capture(array(array('SELECT 1', 0.5, 'get_option')));
        Sitepulse_Sql_Monitor::analyze_and_capture();
        $this->assertSame(array(), $this->recorded(), 'The monitor is off.');
    }

    public function test_queries_in_a_shape_the_collector_does_not_use_are_read_as_far_as_they_can_be(): void {
        $this->turnOn();
        $database = $this->capture(array(
            'not a query',
            array('SELECT 1', 0.5),
            array('sql' => 'SELECT 2', 'seconds' => 0.25, 'caller' => 'get_option'),
            array(array('SELECT 3'), 'slow', null),
        ));
        $database->capture['total_queries'] = 4;

        Sitepulse_Sql_Monitor::analyze_and_capture();

        $entry = $this->recorded()[0];
        $this->assertSame(1, $entry['slow_query_count']);
        $this->assertSame(array(array('sql' => 'SELECT [values and identifiers omitted]', 'time' => 0.25, 'stack' => 'get_option', 'type' => 'SELECT')), $entry['slow_queries']);
        $this->assertSame(array(), $entry['duplicates']);
    }

    /** @dataProvider callers */
    public function test_a_query_is_attributed_to_the_code_that_ran_it(string $calls, string $expected): void {
        $this->assertSame($expected, $this->record(array(array('SELECT 1', 0.5, $calls)))['slow_queries'][0]['stack']);
    }

    public static function callers(): array {
        return array(
            'the function nearest to the query' => array("require('wp-blog-header.php'), wp, WP->main, WP_Query->get_posts", 'WP_Query->get_posts'),
            'a static method' => array('do_action(\'init\'), Shop_Cart::load', 'Shop_Cart::load'),
            'a file that WordPress includes' => array("require_once('/plugins/shop/shop.php')", 'require_once'),
            'a file and line of a plugin, before the WordPress function it went through' => array('wp-content/plugins/shop/includes/orders.php:42, WP_Query->get_posts', 'orders.php:42'),
            'a file of a theme' => array('wp-content/themes/store/functions.php:7, get_option', 'functions.php:7'),
            'something that is no function name' => array('{closure}', '{closure}'),
            'something long that is no function name' => array(str_repeat('{', 90), str_repeat('{', 80) . '...'),
            'no call list' => array('  ', 'unknown'),
        );
    }

    /** @dataProvider statements */
    public function test_of_a_statement_only_its_kind_is_kept(string $sql, string $kept, string $type): void {
        $row = $this->record(array(array($sql, 0.5, 'get_option')))['slow_queries'][0];

        $this->assertSame(array($kept, $type), array($row['sql'], $row['type']));
    }

    public static function statements(): array {
        return array(
            array('SELECT * FROM wp_posts', 'SELECT [values and identifiers omitted]', 'SELECT'),
            array("  insert into wp_comments (comment_author_email) VALUES ('jane@example.test')", 'INSERT [values and identifiers omitted]', 'INSERT'),
            array("SELECT\n\t\tt.term_id FROM wp_terms AS t", 'SELECT [values and identifiers omitted]', 'SELECT'),
            array('SHOW FULL COLUMNS FROM `wp_options`', 'SHOW [values and identifiers omitted]', 'SHOW'),
            array('SELECTION', '[SQL omitted]', 'OTHER'),
            array('/* jane@example.test */ CALL export_customers()', '[SQL omitted]', 'OTHER'),
            array('', '[SQL omitted]', 'OTHER'),
        );
    }

    public function test_recorded_page_loads_are_read_newest_first_and_can_be_deleted(): void {
        $this->assertSame(array(), Sitepulse_Sql_Monitor::get_queries());
        $this->storePageLoads();

        $this->assertSame(array('/wp-admin/admin.php?page=wc-orders', '/shop/'), array_column(Sitepulse_Sql_Monitor::get_queries(2), 'url'));
        $this->assertCount(4, Sitepulse_Sql_Monitor::get_queries(), 'What is no page load is left out.');
        $this->assertSame(array(), Sitepulse_Sql_Monitor::get_queries(-3));

        Sitepulse_Sql_Monitor::clear_queries();
        $this->assertArrayNotHasKey('sitepulse_pro_sql_queries', Sitepulse_Test_WP::$options);
    }

    public function test_the_page_lists_page_loads_slow_queries_and_repeated_queries(): void {
        $this->storePageLoads();

        $view = Sitepulse_Sql_Monitor::view();

        $this->assertSame(array('requests' => 4, 'avg_queries' => 563, 'avg_time' => 1.015625, 'slow' => 26, 'repeated' => 13), $view['statistics']);
        $this->assertTrue($view['partial']);
        $this->assertSame(array('off', 'disabled'), array($view['state'], $view['status']['reason']));
        $this->assertSame(array('enable' => 'Turn on query monitoring', 'clear' => 'Delete the recorded page loads'), $view['buttons']);
        $this->assertNull($view['notice']);

        $orders = array('when' => 'Jan 1, 12:00', 'url' => '/wp-admin/admin.php?page=wc-orders');
        $shop = array('when' => 'Jan 1, 11:00', 'url' => '/shop/');
        $this->assertSame(array(
            $orders + array('queries' => 120, 'time' => 1.5, 'partial' => false, 'slow' => 25, 'repeated' => 12, 'slowest' => array('type' => 'UPDATE', 'caller' => 'update_metadata', 'time' => 1.25) + $orders),
            $shop + array('queries' => 2100, 'time' => 2.5, 'partial' => true, 'slow' => 1, 'repeated' => 1, 'slowest' => array('type' => 'DELETE', 'caller' => 'wp_delete_user', 'time' => 0.5) + $shop),
            array('when' => 'Jan 1, 10:00', 'url' => '/wp-admin/index.php', 'queries' => 30, 'time' => 0.0625, 'partial' => false, 'slow' => 0, 'repeated' => 0, 'slowest' => array('type' => 'SELECT', 'caller' => 'get_option', 'time' => 0.015625, 'when' => 'Jan 1, 10:00', 'url' => '/wp-admin/index.php')),
            array('when' => '', 'url' => '', 'queries' => 0, 'time' => 0.0, 'partial' => false, 'slow' => 0, 'repeated' => 0, 'slowest' => null),
        ), $view['requests']);

        // The slowest first; a quiet page load's slowest query is no slow query.
        $this->assertSame(array(
            array('type' => 'UPDATE', 'caller' => 'update_metadata', 'time' => 1.25) + $orders,
            array('type' => 'DELETE', 'caller' => 'wp_delete_user', 'time' => 0.5) + $shop,
            array('type' => 'SELECT', 'caller' => 'orders.php:42', 'time' => 0.25) + $orders,
        ), $view['slow']);
        // The most repeated first, then the costlier.
        $this->assertSame(array(
            array('type' => 'SELECT', 'caller' => 'get_option', 'count' => 7, 'time' => 0.5) + $orders,
            array('type' => 'SELECT', 'caller' => 'get_post_meta', 'count' => 3, 'time' => 0.75) + $orders,
            array('type' => 'OTHER', 'caller' => '', 'count' => 3, 'time' => 0.125) + $shop,
        ), $view['repeated']);

        // A statement an early version of SitePulse Pro kept whole is shown by its kind alone.
        $shown = json_encode($view);
        $this->assertStringNotContainsString('jane', $shown);
        $this->assertStringNotContainsString('wp_users', $shown);
    }

    public function test_the_page_shows_20_page_loads_and_30_rows_of_each_list(): void {
        $entries = array();
        for ($i = 1; $i <= 25; $i++) {
            $entries[] = array(
                'timestamp_gmt' => 1767268800, 'url' => '/page-' . $i, 'total_queries' => 10, 'total_time' => 0.5,
                'slow_queries' => array(array('sql' => 'SELECT [values and identifiers omitted]', 'time' => 0.125 * $i), array('sql' => 'SELECT [values and identifiers omitted]', 'time' => 4.0 + $i)),
                'duplicates' => array(array('sql' => 'SELECT [values and identifiers omitted]', 'count' => $i + 1, 'total_time' => 0.25), array('sql' => 'SELECT [values and identifiers omitted]', 'count' => 2, 'total_time' => 0.0625)),
            );
        }
        update_option('sitepulse_pro_sql_queries', $entries, false);

        $view = Sitepulse_Sql_Monitor::view();

        $this->assertSame(array('requests' => 25, 'avg_queries' => 10, 'avg_time' => 0.5, 'slow' => 50, 'repeated' => 50), $view['statistics']);
        $this->assertFalse($view['partial']);
        $this->assertCount(20, $view['requests']);
        $this->assertCount(30, $view['slow']);
        $this->assertSame(array(29.0, '/page-25'), array($view['slow'][0]['time'], $view['slow'][0]['url']));
        $this->assertCount(30, $view['repeated']);
        $this->assertSame(array(26, '/page-25'), array($view['repeated'][0]['count'], $view['repeated'][0]['url']));
    }

    public function test_the_buttons_offered_follow_the_state_of_the_monitor(): void {
        $this->assertSame(array('enable' => 'Turn on query monitoring'), Sitepulse_Sql_Monitor::view()['buttons']);

        $this->turnOn();
        $this->assertSame(array('on', array('disable' => 'Turn off query monitoring')), array(Sitepulse_Sql_Monitor::view()['state'], Sitepulse_Sql_Monitor::view()['buttons']));

        // Another plugin's file is in the way: the monitor can be turned off, but not on.
        file_put_contents($this->path(), self::FOREIGN);
        $this->assertSame(array('unavailable', array('disable' => 'Turn off query monitoring')), array(Sitepulse_Sql_Monitor::view()['state'], Sitepulse_Sql_Monitor::view()['buttons']));
        delete_option('sitepulse_sql_monitor_enabled');
        $this->assertSame(array('unavailable', array()), array(Sitepulse_Sql_Monitor::view()['state'], Sitepulse_Sql_Monitor::view()['buttons']));
    }

    /** @dataProvider outcomes */
    public function test_the_outcome_of_a_button_is_told_in_words($code, ?string $type, string $text): void {
        $notice = Sitepulse_Sql_Monitor::view(array('sp_sql_notice' => $code))['notice'];

        if (null === $type) { $this->assertNull($notice); return; }
        $this->assertSame(array('type', 'text'), array_keys($notice));
        $this->assertSame($type, $notice['type']);
        $this->assertStringContainsString($text, $notice['text']);
    }

    public static function outcomes(): array {
        return array(
            array('enabled', 'success', 'SitePulse added the file wp-content/db.php, and recording starts with the next page you open.'),
            array('disabled', 'success', 'SitePulse removed its file wp-content/db.php. The recorded page loads stay until you delete them.'),
            array('cleared', 'success', 'The recorded page loads were deleted.'),
            array('file_left', 'warning', 'SitePulse could not remove its file wp-content/db.php.'),
            array('db_dropin_conflict', 'danger', 'Another plugin already uses the file wp-content/db.php.'),
            array('db_dropin_source_missing', 'danger', 'The query collector file in the SitePulse plugin folder is missing or incomplete.'),
            array('db_dropin_not_writable', 'danger', 'SitePulse could not write the file wp-content/db.php.'),
            array('<script>alert(1)</script>', null, ''),
            array(array('enabled'), null, ''),
            array('', null, ''),
        );
    }

    public function test_the_buttons_turn_the_monitor_on_and_off_and_delete_what_was_recorded(): void {
        $page = 'https://example.test/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=sql-monitor&sp_sql_notice=';
        $this->assertSame('https://example.test/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=sql-monitor', Sitepulse_Sql_Monitor::view_url());
        $press = function ($button) {
            $_REQUEST['_wpnonce'] = 'nonce-sitepulse_sql_monitor';
            $_POST['sp_sql_do'] = $button;
            try { Sitepulse_Sql_Monitor::handle_action(); } catch (Sitepulse_Test_Redirect $redirect) { return $redirect->getMessage(); }
            $this->fail('Expected a redirect to the Database Queries page.');
        };

        $this->assertSame($page . 'enabled', $press('enable'));
        $this->assertTrue(Sitepulse_Query_Collector::is_enabled());
        $this->assertSame($this->collector(), file_get_contents($this->path()));

        update_option('sitepulse_pro_sql_queries', array(array('url' => '/wp-admin/index.php')), false);
        $this->assertSame($page . 'cleared', $press('clear'));
        $this->assertSame(array(), $this->recorded());
        $this->assertTrue(Sitepulse_Query_Collector::is_enabled());

        $this->assertSame($page . 'disabled', $press('disable'));
        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());
        $this->assertFileDoesNotExist($this->path());

        file_put_contents($this->path(), self::FOREIGN);
        $this->assertSame($page . 'db_dropin_conflict', $press('enable'));
        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());

        // Anything else changes nothing.
        $this->assertSame($page, $press('reinstall'));
        $this->assertSame($page, $press(array('enable')));
        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());
        $this->assertSame(self::FOREIGN, file_get_contents($this->path()));
    }

    public function test_the_buttons_are_for_administrators_who_came_from_the_page(): void {
        $_POST['sp_sql_do'] = 'enable';
        $_REQUEST['_wpnonce'] = 'nonce-sitepulse_sql_monitor';
        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        try { Sitepulse_Sql_Monitor::handle_action(); $this->fail('Expected wp_die.'); } catch (Sitepulse_Test_Die $die) { $this->assertStringContainsString('sufficient permissions', $die->getMessage()); }

        Sitepulse_Test_WP::$capabilities['manage_options'] = true;
        $_REQUEST['_wpnonce'] = 'forged';
        try { Sitepulse_Sql_Monitor::handle_action(); $this->fail('Expected wp_die.'); } catch (Sitepulse_Test_Die $die) { $this->assertStringContainsString('expired', $die->getMessage()); }

        $this->assertFalse(Sitepulse_Query_Collector::is_enabled());
        $this->assertFileDoesNotExist($this->path());
        $this->assertSame(array(), Sitepulse_Test_WP::$redirects);
    }

    public function test_the_request_of_a_button_ends_with_the_way_back_to_the_page(): void {
        $result = $this->fixture(array('mode' => 'redirect_exit'));

        $this->assertSame(array('redirects' => array(array('url' => 'https://example.test/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=sql-monitor&sp_sql_notice=cleared', 'status' => 302)), 'recorded' => false), $result);
    }

    public function test_the_page_says_what_turning_it_on_writes_before_anything_is_written(): void {
        $html = $this->render(array('sp_sql_notice' => 'cleared'));

        $this->assertStringContainsString('<h2 class="sp-page-title">Database Queries</h2>', $html);
        $this->assertStringContainsString('id="sp-sql-state">Off</span>', $html);
        $this->assertStringContainsString('sp-badge-neutral', $html);
        $this->assertStringContainsString('data-reason="disabled">Query monitoring is off. Nothing is recorded, and SitePulse has no file in the wp-content folder.</p>', $html);
        // What is written, where it comes from, when it goes away, and what happens to another plugin's file.
        $this->assertStringContainsString('SitePulse adds one file to your site, wp-content/db.php', $html);
        $this->assertStringContainsString('a copy of the file inc/drop-ins/db.php of the SitePulse plugin', $html);
        $this->assertStringContainsString('Your database and wp-config.php are not changed.', $html);
        $this->assertStringContainsString('SitePulse removes the file when you turn query monitoring off, and when you deactivate or delete SitePulse.', $html);
        $this->assertStringContainsString('it puts it back when it is missing and replaces it when an update of SitePulse brings a newer one.', $html);
        $this->assertStringContainsString('Deactivating SitePulse turns query monitoring off, so after you activate SitePulse again nothing is written until you turn it on here.', $html);
        $this->assertStringContainsString('If another plugin already uses wp-content/db.php, SitePulse leaves that file alone', $html);
        // What is recorded, and where it stays.
        $this->assertStringContainsString('only wp-admin pages opened by an administrator, and Page Analysis runs', $html);
        $this->assertStringContainsString('Table names and values are left out, because they can hold personal data.', $html);
        $this->assertStringContainsString('are not sent to SitePulse or anywhere else', $html);
        // One button, sent to WordPress with the page's nonce.
        $this->assertSame(1, substr_count($html, '<form method="post" action="https://example.test/wp-admin/admin-post.php" class="sp-sql-form"'));
        $this->assertStringContainsString('<input type="hidden" name="action" value="sitepulse_sql_monitor">', $html);
        $this->assertStringContainsString('<input type="hidden" name="sp_sql_do" value="enable">', $html);
        $this->assertStringContainsString('<input type="hidden" name="_wpnonce" value="nonce-sitepulse_sql_monitor">', $html);
        $this->assertStringContainsString('<button type="submit" class="sp-btn sp-btn-sm sp-btn-primary">Turn on query monitoring</button>', $html);
        // Nothing recorded yet.
        $this->assertStringContainsString('No page loads recorded yet', $html);
        $this->assertStringContainsString('Turn query monitoring on to see which database queries are slow or run more than once.', $html);
        $this->assertStringNotContainsString('id="sp-sql-requests"', $html);
        // What the button that was used did.
        $this->assertStringContainsString('<div class="sp-alert sp-alert-success sp-mb-16" id="sp-sql-notice" role="status">', $html);
        $this->assertStringContainsString('<div>The recorded page loads were deleted.</div>', $html);
        $this->assertFileDoesNotExist($this->path());
    }

    public function test_the_page_of_a_monitor_that_is_on_offers_to_turn_it_off(): void {
        Sitepulse_Sql_Monitor::enable();
        $this->capture();

        $html = $this->render();

        $this->assertStringContainsString('id="sp-sql-state">On</span>', $html);
        $this->assertStringContainsString('sp-badge-success', $html);
        $this->assertStringContainsString('data-reason="ready">Query monitoring is on and this page load is being recorded.</p>', $html);
        $this->assertSame(1, substr_count($html, 'class="sp-sql-form"'));
        $this->assertStringContainsString('<input type="hidden" name="sp_sql_do" value="disable">', $html);
        $this->assertStringContainsString('<button type="submit" class="sp-btn sp-btn-sm sp-btn-outline">Turn off query monitoring</button>', $html);
        $this->assertStringContainsString('Open a few wp-admin pages or run a Page Analysis, then come back here.', $html);
        $this->assertStringNotContainsString('id="sp-sql-notice"', $html);
    }

    public function test_the_page_says_why_the_monitor_is_unavailable_beside_another_plugins_file(): void {
        file_put_contents($this->path(), self::FOREIGN);

        $html = $this->render(array('sp_sql_notice' => 'db_dropin_conflict'));

        $this->assertStringContainsString('id="sp-sql-state">Unavailable</span>', $html);
        $this->assertStringContainsString('sp-badge-danger', $html);
        $this->assertStringContainsString('data-reason="conflict">Another plugin already uses the file wp-content/db.php. SitePulse leaves that file unchanged, so it cannot record database queries on this site.</p>', $html);
        $this->assertStringContainsString('<div class="sp-alert sp-alert-danger sp-mb-16" id="sp-sql-notice" role="status">', $html);
        $this->assertStringNotContainsString('sp-sql-form', $html);
        $this->assertSame(self::FOREIGN, file_get_contents($this->path()));
    }

    public function test_the_page_lists_what_was_recorded(): void {
        $this->storePageLoads();

        $html = $this->render(array('sp_sql_notice' => '"><script>alert(1)</script>'));
        $text = preg_replace('/\s+/', ' ', strip_tags($html));

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('id="sp-sql-notice"', $html);
        $this->assertStringNotContainsString('No page loads recorded yet', $html);
        // Figures of all recorded page loads.
        $this->assertStringContainsString('4 Page loads recorded', $text);
        $this->assertStringContainsString('563 Queries per page load', $text);
        $this->assertStringContainsString('1.02 s Database time per page load', $text);
        $this->assertStringContainsString('26 Slow queries', $text);
        $this->assertStringContainsString('var(--sp-warning-soft)', $html);
        $this->assertStringContainsString('id="sp-sql-partial"', $html);
        $this->assertStringContainsString('Some page loads were recorded in part.', $html);
        // Each page load.
        $this->assertSame(4, substr_count($html, '<tr class="sp-sql-request">'));
        $this->assertStringContainsString('Jan 1, 12:00 /wp-admin/admin.php?page=wc-orders 120 1.50 s 25 12 1.25 s · UPDATE · update_metadata', $text);
        $this->assertStringContainsString('Jan 1, 11:00 /shop/ 2,100 in part 2.50 s 1 1 500.00 ms · DELETE · wp_delete_user', $text);
        $this->assertStringContainsString('Jan 1, 10:00 /wp-admin/index.php 30 62.50 ms 0 0 15.63 ms · SELECT · get_option', $text);
        $this->assertStringContainsString('0 0.00 ms 0 0 —', $text);
        $this->assertSame(1, substr_count($html, '<span class="sp-badge sp-badge-warning">in part</span>'));
        // Slow queries, the slowest first.
        $this->assertSame(3, substr_count($html, '<tr class="sp-sql-slow-row">'));
        $this->assertStringContainsString('1.25 s UPDATE update_metadata /wp-admin/admin.php?page=wc-orders Jan 1, 12:00 500.00 ms DELETE wp_delete_user /shop/ Jan 1, 11:00 250.00 ms SELECT orders.php:42', $text);
        $this->assertSame(1, substr_count($html, '<span class="sp-badge sp-badge-danger">1.25 s</span>'));
        $this->assertSame(1, substr_count($html, '<span class="sp-badge sp-badge-warning">500.00 ms</span>'));
        // Repeated queries, the most repeated first; SitePulse Pro stored no caller for them.
        $this->assertSame(3, substr_count($html, '<tr class="sp-sql-repeated-row">'));
        $this->assertStringContainsString('7&times;</span>', $html);
        $this->assertStringContainsString('500.00 ms SELECT get_option /wp-admin/admin.php?page=wc-orders Jan 1, 12:00', $text);
        $this->assertStringContainsString('125.00 ms OTHER — /shop/ Jan 1, 11:00', $text);
        $this->assertStringNotContainsString('sp-sql-nothing', $html);
        // What was recorded can be deleted.
        $this->assertSame(2, substr_count($html, 'class="sp-sql-form"'));
        $this->assertStringContainsString('<input type="hidden" name="sp_sql_do" value="clear">', $html);
        $this->assertStringContainsString('<button type="submit" class="sp-btn sp-btn-sm sp-btn-outline">Delete the recorded page loads</button>', $html);
        // Nothing of an early SitePulse Pro's whole statement.
        $this->assertStringNotContainsString('jane', $html);
        $this->assertStringNotContainsString('wp_users', $html);
    }

    public function test_the_page_says_when_no_recorded_page_load_had_slow_or_repeated_queries(): void {
        update_option('sitepulse_pro_sql_queries', array(array(
            'timestamp_gmt' => 1767261600, 'url' => '/wp-admin/index.php', 'total_queries' => 30, 'total_time' => 0.0625, 'truncated' => false,
            'slow_query_count' => 0, 'duplicate_query_count' => 0,
            'slow_queries' => array(array('sql' => 'SELECT [values and identifiers omitted]', 'time' => 0.015625, 'stack' => 'get_option', 'type' => 'SELECT')),
            'duplicates' => array(),
        )), false);

        $html = $this->render();

        $this->assertSame(1, substr_count($html, '<tr class="sp-sql-request">'));
        $this->assertSame(2, substr_count($html, 'sp-sql-nothing'));
        $this->assertStringContainsString('No slow queries in the recorded page loads.', $html);
        $this->assertStringContainsString('No repeated queries in the recorded page loads.', $html);
        $this->assertStringContainsString('var(--sp-success-soft)', $html);
        $this->assertStringNotContainsString('var(--sp-warning-soft)', $html);
        $this->assertStringNotContainsString('id="sp-sql-partial"', $html);
        $this->assertStringNotContainsString('sp-sql-slow-row', $html);
        $this->assertStringNotContainsString('sp-sql-repeated-row', $html);
    }

    public function test_the_collector_file_refuses_a_request_that_does_not_come_from_wordpress(): void {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/direct-access.php', array('file' => 'inc/drop-ins/db.php'));

        $this->assertSame(array('status' => 0, 'output' => '', 'error' => ''), $result);
    }

    public function test_the_collector_file_does_nothing_before_wordpress_has_its_database_class(): void {
        $this->assertSame(array('class' => null, 'collector' => false), $this->fixture(array('mode' => 'dropin', 'without_wpdb' => true)));
    }

    public function test_wordpress_gets_its_own_database_class_with_its_own_connection_settings(): void {
        $result = $this->fixture(array('mode' => 'dropin', 'constants' => array('DB_USER' => 'user', 'DB_PASSWORD' => 'password', 'DB_NAME' => 'name', 'DB_HOST' => 'host'), 'steps' => array(array('query', 'SELECT 1'), array('query', ''), array('capture'))));

        $this->assertSame('Sitepulse_DB', $result['class']);
        $this->assertSame(array('user', 'password', 'name', 'host'), $result['credentials']);
        $this->assertSame(1, $result['num_queries']);
        // Until SitePulse starts it, queries pass through and nothing is noted.
        $this->assertSame(array(1, false, array('active' => false, 'queries' => array(), 'total_queries' => 0, 'total_time' => 0.0, 'truncated' => false, 'dropped_queries' => 0, 'timing_scope' => 'wordpress_query_call')), $result['log']);

        $this->assertSame(array('', '', '', ''), $this->fixture(array('mode' => 'dropin'))['credentials'], 'As WordPress does without the constants.');
    }

    public function test_a_database_object_that_is_already_there_is_kept(): void {
        $result = $this->fixture(array('mode' => 'dropin', 'existing' => true));

        $this->assertSame(array('wpdb', true, array('their user', 'their password', 'their name', 'their host')), array($result['class'], $result['collector'], $result['credentials']));
    }

    public function test_the_collector_notes_each_query_with_its_duration_and_its_caller(): void {
        // A query from the page itself, and one that ran inside another query of a plugin.
        $callers = array('SELECT 2' => 'Sitepulse_DB->query, Sitepulse_DB->get_caller', 'SELECT 3' => 'wc_get_orders, Sitepulse_DB->query, WC_Order_Query->get_orders, Sitepulse_DB->query, Sitepulse_DB->get_caller');
        $result = $this->fixture(array('mode' => 'dropin', 'callers' => $callers, 'steps' => array(
            array('start'), array('query', 'SELECT 1'), array('query', 'SELECT 2'), array('query', ''), array('start'), array('capture'),
            array('stop'), array('query', 'SELECT 3'), array('caller'), array('capture'),
            array('start'), array('capture'),
        )));

        list($first, $second, $empty, $recording, $third, $caller, $stopped, $restarted) = $result['log'];
        $this->assertSame(array(1, 1, false, 1), array($first, $second, $empty, $third), 'WordPress\'s own answers.');
        // Whoever reads WordPress's call list (SAVEQUERIES) gets it as without this file, recording or not.
        $this->assertSame('wc_get_orders, WC_Order_Query->get_orders', $caller);
        $this->assertSame(3, $result['num_queries']);

        $this->assertSame(array('active', 'queries', 'total_queries', 'total_time', 'truncated', 'dropped_queries', 'timing_scope'), array_keys($recording));
        $this->assertTrue($recording['active']);
        $this->assertSame(array(2, false, 0, 'wordpress_query_call'), array($recording['total_queries'], $recording['truncated'], $recording['dropped_queries'], $recording['timing_scope']));
        $this->assertCount(2, $recording['queries'], 'A query WordPress did not run is not counted.');
        // The caller as WordPress names it, without the collector's own steps.
        $this->assertSame(array('SELECT 1', "require('wp-blog-header.php'), WP_Query->get_posts"), array($recording['queries'][0][0], $recording['queries'][0][2]));
        $this->assertSame(array('SELECT 2', ''), array($recording['queries'][1][0], $recording['queries'][1][2]));
        $this->assertGreaterThanOrEqual(0, $recording['queries'][0][1]);
        $this->assertEqualsWithDelta($recording['queries'][0][1] + $recording['queries'][1][1], $recording['total_time'], 0.000001);

        // Stopped: what was noted stays, nothing is added.
        $this->assertSame(array('active' => false) + $recording, $stopped);
        // Started again for a new recording.
        $this->assertSame(array(true, array(), 0, 0.0), array($restarted['active'], $restarted['queries'], $restarted['total_queries'], $restarted['total_time']));
    }

    public function test_a_query_that_runs_inside_another_is_timed_once(): void {
        $result = $this->fixture(array('mode' => 'dropin',
            'nested' => array('INSERT INTO wp_posts' => array('SHOW FULL COLUMNS FROM wp_posts'), 'UPDATE broken' => array('SELECT 9')),
            'sleeps' => array('SHOW FULL COLUMNS FROM wp_posts' => 200000),
            'throws' => array('UPDATE broken' => 'The database went away.', 'DELETE broken' => 'No connection.'),
            'steps' => array(array('start'), array('query', 'INSERT INTO wp_posts'), array('query', 'UPDATE broken'), array('query', 'DELETE broken'), array('query', 'SELECT 10'), array('capture')),
        ));

        list($insert, $update, $delete, $select, $recording) = $result['log'];
        // A query that fails still fails as it did, and is not counted as run.
        $this->assertSame(array(1, 'threw: The database went away.', 'threw: No connection.', 1), array($insert, $update, $delete, $select));
        $this->assertSame(array('SHOW FULL COLUMNS FROM wp_posts', 'INSERT INTO wp_posts', 'SELECT 9', 'SELECT 10'), array_column($recording['queries'], 0));
        $this->assertSame(4, $recording['total_queries']);
        $this->assertGreaterThanOrEqual(0.15, $recording['queries'][0][1], 'The query inside took 200 ms.');
        $this->assertLessThan($recording['queries'][0][1] / 2, $recording['queries'][1][1], 'The query around it is timed without it.');
        $this->assertEqualsWithDelta(array_sum(array_column($recording['queries'], 1)), $recording['total_time'], 0.000001);
    }

    public function test_the_collector_keeps_2000_queries_and_a_megabyte_and_counts_the_rest(): void {
        // Each kept query counts 512 bytes besides its statement and its call list, so only short ones reach 2,000.
        $result = $this->fixture(array('mode' => 'dropin', 'caller' => 'Sitepulse_DB->query', 'steps' => array(
            array('start'), array('repeat', 'Q', 2000), array('summary'),
            array('query', 'Q-more'), array('summary'),
        )));
        $this->assertSame(array(
            array('active' => true, 'kept' => 2000, 'total_queries' => 2000, 'dropped_queries' => 0, 'truncated' => false),
            1,
            array('active' => true, 'kept' => 2000, 'total_queries' => 2001, 'dropped_queries' => 1, 'truncated' => true),
        ), $result['log']);

        $result = $this->fixture(array('mode' => 'dropin', 'long_caller' => array('SELECT long-caller', 1048576), 'steps' => array(
            array('start'), array('query', 'SELECT 1'), array('long_query', 1048576), array('query', 'SELECT long-caller'), array('query', 'SELECT 2'), array('summary'),
        )));
        $this->assertSame(array(1, 1, 1, 1, array('active' => true, 'kept' => 2, 'total_queries' => 4, 'dropped_queries' => 2, 'truncated' => true)), $result['log'], 'A statement or a call list that does not fit is counted, and later queries are still kept.');
    }

    public function test_a_failure_while_measuring_stops_the_recording_and_never_the_query(): void {
        $result = $this->fixture(array('mode' => 'dropin', 'callers' => array('SELECT 2' => '!'), 'steps' => array(
            array('start'), array('query', 'SELECT 1'), array('query', 'SELECT 2'), array('query', 'SELECT 3'), array('summary'),
        )));

        $this->assertSame(array(1, 1, 1, array('active' => false, 'kept' => 1, 'total_queries' => 2, 'dropped_queries' => 1, 'truncated' => true)), $result['log']);
        $this->assertSame(3, $result['num_queries']);
    }

    /** @dataProvider filesAtUninstall */
    public function test_deleting_sitepulse_removes_its_own_collector_and_what_it_recorded(bool $own, bool $left): void {
        $result = $this->fixture(array('mode' => 'uninstall', 'own' => $own));

        $this->assertSame(array('file_left' => $left, 'options' => array('unrelated'), 'transients' => array()), $result);
    }

    public static function filesAtUninstall(): array {
        return array('SitePulse\'s own file' => array(true, false), 'another plugin\'s file' => array(false, true));
    }
}
