<?php
require_once __DIR__ . '/Support/LocalFilesystem.php';
require_once __DIR__ . '/Support/Database.php';
require_once __DIR__ . '/Support/PresentationWordPress.php';

/**
 * The Database Queries page inside the Simple dashboard. The dashboard's layout loads once per request.
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class SqlMonitorScreenTest extends Sitepulse_Test_Case {
    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_filesystem'] = new Sitepulse_Test_Local_Filesystem();
        $GLOBALS['wpdb'] = new Sitepulse_Test_Database();
        $GLOBALS['timestart'] = null;
        Sitepulse_Test_WP::$screen = (object) array('id' => 'toplevel_page_wpsp_sitepulse');
        update_option('admin_email', 'admin@example.test');
        update_option('date_format', 'Y-m-d'); update_option('time_format', 'H:i');
        Sitepulse_Easy_Mode::init();
        update_user_meta(1, 'sitepulse_easy_mode', true);
    }

    private function dashboard(string $view): string {
        $_GET = array('page' => 'wpsp_sitepulse', 'sp_view' => $view);
        ob_start();
        try { (new Sitepulse_Backend(new Sitepulse_Plugin()))->render_dashboard_section(); return ob_get_contents(); }
        finally { ob_end_clean(); }
    }

    public function test_the_simple_dashboard_opens_the_page_from_its_menu(): void {
        $this->assertContains(array('slug' => 'sql-monitor', 'label' => 'Database Queries', 'icon' => 'dashicons-database', 'url' => 'https://example.test/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=sql-monitor'), Sitepulse_Easy_Mode::get_nav_items());

        $html = $this->dashboard('sql-monitor');

        $this->assertStringContainsString('sp-easy-shell', $html);
        $this->assertStringContainsString('<h2 class="sp-page-title">Database Queries</h2>', $html);
        $this->assertStringContainsString('id="sp-sql-state">Off</span>', $html);
        $this->assertStringContainsString('<input type="hidden" name="sp_sql_do" value="enable">', $html);
        // Its menu entry is the current one.
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/sp_view=sql-monitor"\s+class="sp-nav-item active"\s+aria-current="page">\s*<span class="dashicons dashicons-database"><\/span>\s*<span class="sp-nav-label">Database Queries<\/span>/', $html);
    }

    public function test_the_dashboard_card_of_slow_queries_points_to_the_page(): void {
        $html = $this->dashboard('home');

        $this->assertStringContainsString('<a href="https://example.test/wp-admin/admin.php?page=wpsp_sitepulse&amp;sp_view=sql-monitor" class="sp-btn sp-btn-ghost sp-btn-sm">', $html);
        $this->assertStringContainsString('Database Queries: slow and repeated queries, page load by page load', $html);
        // The dashboard's own check of this page load stays as it was.
        $this->assertStringContainsString('id="sp-slow-queries-section"', $html);
        $this->assertStringContainsString('Enable SAVEQUERIES', $html);
    }
}
