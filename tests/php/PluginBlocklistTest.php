<?php
require_once __DIR__ . '/Support/SubprocessCoverage.php';
// Plugin_Upgrader and Theme_Upgrader, as the remote management suites stand in for them.
require_once __DIR__ . '/Support/RemoteManagement.php';
require_once __DIR__ . '/Support/PluginBlocklist.php';

/**
 * Plugin blocklist: an administrator lists terms and exact slugs, and WordPress refuses to install
 * the plugins they name, from the Add Plugins screen and from any package it unpacks.
 */
final class PluginBlocklistTest extends Sitepulse_Test_Case {
    private const CLASS_NAME = 'Sitepulse_Plugin_Blocklist';
    private const OPTION = 'sitepulse_pro_plugin_blocklist';
    private const DEFAULT_MESSAGE = 'This plugin is blocked by the administrator of this site.';
    private const SETTINGS_URL = 'https://example.test/wp-admin/admin.php?page=wpsp_sitepulse_settings';
    private const INSTALL = array('type' => 'plugin', 'action' => 'install');

    /** @var string[] Folders this test put into the plugins folder. */
    private $installed = array();

    protected function setUp(): void {
        parent::setUp();
        clearstatcache();
        Sitepulse_Test_Plugin_Catalog::reset();
        // WordPress's file with plugins_api(); the function's stand-in is in Support/PluginBlocklist.php.
        $catalog = ABSPATH . 'wp-admin/includes/plugin-install.php';
        if (!is_file($catalog)) { file_put_contents($catalog, "<?php // Intentionally empty WordPress boundary fixture.\n"); }
        Sitepulse_Test_WP::$capabilities['install_plugins'] = true;
    }

    protected function tearDown(): void {
        $this->remove(WP_CONTENT_DIR . '/upgrade');
        foreach ($this->installed as $folder) { $this->remove(WP_PLUGIN_DIR . '/' . $folder); }
        $this->installed = array();
        parent::tearDown();
    }

    private function remove(string $path): void {
        if (!is_dir($path)) { return; }
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) { $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()); }
        rmdir($path);
    }

    /** Store a blocklist the way the settings form, and the SitePulse Pro plugin before it, stores one. */
    private function block(array $terms = array(), array $exact = array(), string $message = ''): void {
        update_option(self::OPTION, array('terms' => $terms, 'exact' => $exact, 'message' => $message), false);
    }

    /** A plugin that is in the plugins folder already. */
    private function installed(string $folder): void {
        mkdir(WP_PLUGIN_DIR . '/' . $folder, 0777, true);
        $this->installed[] = $folder;
    }

    /** An unpacked package as WordPress hands it to upgrader_source_selection: its folder in wp-content/upgrade, with a closing slash. */
    private function package(string $folder, array $files = array()): string {
        $path = WP_CONTENT_DIR . '/upgrade/' . $folder . '.zip-work/' . $folder;
        mkdir($path, 0777, true);
        foreach ($files as $name => $contents) { file_put_contents($path . '/' . $name, $contents); }
        return $path . '/';
    }

    /** The header of a plugin's main file. */
    private function header(string $name, string $text_domain = ''): string {
        return "<?php\n/**\n * Plugin Name: {$name}\n" . ($text_domain === '' ? '' : " * Text Domain: {$text_domain}\n") . " */\n";
    }

    /** What WordPress gets back when it is about to copy an unpacked plugin package into the plugins folder. */
    private function install(string $source, array $hook_extra = self::INSTALL, $upgrader = null) {
        return Sitepulse_Plugin_Blocklist::block_package($source, dirname($source), $upgrader ?: new Plugin_Upgrader(), $hook_extra);
    }

    /** Follow an install link (update.php?action=install-plugin): the page WordPress dies with, or null when the request goes on. */
    private function repoInstall($plugin): ?string {
        $_REQUEST = array('action' => 'install-plugin', 'plugin' => $plugin, '_wpnonce' => 'nonce-install-plugin_' . (is_string($plugin) ? $plugin : ''));
        try { Sitepulse_Plugin_Blocklist::block_repo_install(); } catch (Sitepulse_Test_Die $die) { return $die->getMessage(); }
        return null;
    }

    /** Press Install Now on a card: the answer sent in place of WordPress's own, or null when the request goes on. */
    private function ajaxInstall(array $post, string $nonce = 'nonce-updates'): ?Sitepulse_Test_Json_Response {
        $_POST = $post;
        $_REQUEST = array_merge($post, array('action' => 'install-plugin', '_ajax_nonce' => $nonce));
        try { Sitepulse_Plugin_Blocklist::block_ajax_install(); } catch (Sitepulse_Test_Json_Response $response) { return $response; }
        return null;
    }

    /** Send the settings form: where the request is redirected to. */
    private function save(array $post, string $referer = '') {
        $_POST = $post;
        $_REQUEST = array('_wpnonce' => 'nonce-sitepulse_plugin_blocklist');
        if ($referer !== '') { $_REQUEST['_wp_http_referer'] = $referer; }
        try { Sitepulse_Plugin_Blocklist::handle_save(); } catch (Sitepulse_Test_Redirect $redirect) { return $redirect->getMessage(); }
        $this->fail('Expected a redirect back to the settings.');
    }

    private function settings(string $context): string {
        ob_start();
        try { do_action('sitepulse_settings_after_form', $context); return ob_get_contents(); }
        finally { ob_end_clean(); }
    }

    private function fixture(array $input): array {
        $result = sitepulse_test_subprocess($this, __DIR__ . '/fixtures/plugin-blocklist.php', $input);
        $this->assertSame(0, $result['status'], $result['error'] . $result['output']);
        $this->assertSame('', $result['error']);
        $decoded = json_decode($result['output'], true);
        $this->assertIsArray($decoded, $result['output']);
        return $decoded;
    }

    public function test_init_registers_the_form_the_refusals_and_the_add_plugins_screen(): void {
        Sitepulse_Plugin_Blocklist::init();

        $this->assertSame(10, has_action('admin_post_sitepulse_plugin_blocklist', array(self::CLASS_NAME, 'handle_save')));
        $this->assertSame(20, has_action('sitepulse_settings_after_form', array(self::CLASS_NAME, 'render_settings')), 'Below the remote management settings.');
        $this->assertSame(10, has_filter('upgrader_source_selection', array(self::CLASS_NAME, 'block_package')));
        $this->assertSame(4, $GLOBALS['wp_filter']['upgrader_source_selection']->callbacks[10][self::CLASS_NAME . '::block_package']['accepted_args']);
        $this->assertSame(10, has_action('admin_action_install-plugin', array(self::CLASS_NAME, 'block_repo_install')));
        $this->assertSame(0, has_action('wp_ajax_install-plugin', array(self::CLASS_NAME, 'block_ajax_install')), "Before WordPress's own handler.");
        $this->assertSame(99, has_filter('plugin_install_action_links', array(self::CLASS_NAME, 'mark_card')));
        $this->assertSame(2, $GLOBALS['wp_filter']['plugin_install_action_links']->callbacks[99][self::CLASS_NAME . '::mark_card']['accepted_args']);
        $this->assertSame(10, has_action('admin_enqueue_scripts', array(self::CLASS_NAME, 'enqueue_assets')));
    }

    public function test_beside_the_sitepulse_pro_plugin_the_blocklist_is_left_to_it(): void {
        $this->assertSame(array('hooks' => array()), $this->fixture(array('mode' => 'pro_active')));
    }

    public function test_nothing_is_blocked_until_an_administrator_lists_something(): void {
        $this->assertSame(array('terms' => array(), 'exact' => array(), 'message' => self::DEFAULT_MESSAGE), Sitepulse_Plugin_Blocklist::get_blocklist());
        $this->assertSame(self::DEFAULT_MESSAGE, Sitepulse_Plugin_Blocklist::default_message());
        $this->assertSame(self::DEFAULT_MESSAGE, Sitepulse_Plugin_Blocklist::get_blocked_message());
        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('akismet', 'Akismet Anti-spam'));
        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('', ''));
    }

    public function test_the_list_the_sitepulse_pro_plugin_stored_is_used_as_it_is(): void {
        // As Sitepulse_Pro_Plugin_Blocklist saved it: the option's name, its keys, and Pro's default message.
        $stored = array('terms' => array('file manager', 'seo'), 'exact' => array('hello-dolly'), 'message' => "Plugin can't be installed, blocked by your admin");
        update_option('sitepulse_pro_plugin_blocklist', $stored, false);

        $this->assertSame($stored, Sitepulse_Plugin_Blocklist::get_blocklist());
        $this->assertSame("Plugin can't be installed, blocked by your admin", Sitepulse_Plugin_Blocklist::get_blocked_message());
        $this->assertTrue(Sitepulse_Plugin_Blocklist::is_plugin_blocked('wp-file-manager', 'File Manager'));
        $this->assertTrue(Sitepulse_Plugin_Blocklist::is_plugin_blocked('hello-dolly', 'Hello Dolly'));
        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('akismet', 'Akismet Anti-spam'));
    }

    /** @dataProvider damagedLists */
    public function test_a_damaged_stored_list_blocks_only_what_can_still_be_read($stored, array $expected): void {
        update_option(self::OPTION, $stored);

        $this->assertSame($expected, Sitepulse_Plugin_Blocklist::get_blocklist());
        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('safe-tool', 'Safe Tool'));
    }

    public static function damagedLists(): array {
        $empty = array('terms' => array(), 'exact' => array(), 'message' => self::DEFAULT_MESSAGE);
        return array(
            'not a list' => array('invalid legacy configuration', $empty),
            'lists that are texts' => array(array('terms' => 'backup', 'exact' => 'hello-dolly', 'message' => array('x')), $empty),
            'entries that are not texts' => array(
                array('terms' => array('', '  ', array('nested'), 7, null, ' Backup '), 'exact' => array(false, ' Hello-Dolly '), 'message' => "  \n"),
                array('terms' => array('backup'), 'exact' => array('hello-dolly'), 'message' => self::DEFAULT_MESSAGE),
            ),
            'no message and no slugs' => array(array('terms' => array('backup')), array('terms' => array('backup'), 'exact' => array(), 'message' => self::DEFAULT_MESSAGE)),
        );
    }

    /** @dataProvider termMatches */
    public function test_a_term_blocks_by_slug_or_by_name(array $terms, string $slug, string $name, bool $blocked): void {
        $this->block($terms);

        $this->assertSame($blocked, Sitepulse_Plugin_Blocklist::is_plugin_blocked($slug, $name));
    }

    public static function termMatches(): array {
        return array(
            'in the slug' => array(array('file'), 'simple-file', 'Simple', true),
            'in the name' => array(array('seo'), 'rank-math', 'Rank Math SEO', true),
            'in neither' => array(array('seo'), 'rank-math', 'Rank Math', false),
            'inside a longer word' => array(array('file'), 'profile-builder', 'Profile Builder', true),
            'whatever the capitals' => array(array('SEO'), 'anything', 'Any Seo Tool', true),
            'every word, in the slug' => array(array('file manager'), 'wp-file-manager', '', true),
            'every word, in the name' => array(array('file manager'), 'filebird', 'FileBird - Media Library Folders &amp; File Manager', true),
            'every word, in any order' => array(array('manager file'), 'wp-file-manager', '', true),
            'one word of two' => array(array('file manager'), 'file-browser', 'File Browser', false),
            'the other word of two' => array(array('file manager'), 'manager-pro', 'Manager Pro', false),
            'words split between slug and name' => array(array('file manager'), 'file-tools', 'Task Manager', false),
            'slug with underscores' => array(array('file manager'), 'file_manager', '', true),
            'slug with dots' => array(array('file manager'), 'file.manager.1.2', '', true),
            'term written as a slug' => array(array('wp-file_manager'), 'wp-file-manager', '', true),
            'term of separators only' => array(array('- . _'), 'wp-file-manager', 'File - Manager', false),
            'the ampersand of a name is not the term amp' => array(array('amp'), 'folders', 'Folders &amp; Files', false),
            'a name in another alphabet' => array(array('ÜBERSETZUNG'), 'translate', 'Die Übersetzung', true),
            'a name without a slug' => array(array('backup'), '', 'Backup Tool', true),
            'no slug and no name' => array(array('backup'), '', '', false),
            'the second term' => array(array('seo', 'backup'), 'backup-tool', '', true),
        );
    }

    public function test_an_exact_slug_blocks_that_plugin_and_no_other(): void {
        $this->block(array(), array('hello-dolly'));

        $this->assertTrue(Sitepulse_Plugin_Blocklist::is_plugin_blocked('hello-dolly', 'Hello Dolly'));
        $this->assertTrue(Sitepulse_Plugin_Blocklist::is_plugin_blocked(' Hello-Dolly '), 'Capitals, and spaces around a slug, make no difference.');
        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('hello-dolly-pro', 'Hello Dolly Pro'));
        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('', 'hello-dolly'), 'A name is not a slug.');
        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked(array('hello-dolly'), null));
    }

    public function test_sitepulse_itself_is_never_blocked(): void {
        $this->block(array('pulse', 'performance monitor'), array('sitepulse'));

        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('sitepulse', 'SitePulse - Performance Monitor and AI Diagnostics'));
        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('SitePulse'));
        $this->assertTrue(Sitepulse_Plugin_Blocklist::is_plugin_blocked('pulse-checker', 'Pulse Checker'), 'The same list still blocks other plugins.');
    }

    public function test_a_plugin_that_is_already_installed_is_left_alone(): void {
        $this->block(array('file manager'), array('hello-dolly'));
        $this->installed('wp-file-manager');
        $this->installed('hello-dolly');

        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('wp-file-manager', 'File Manager'));
        $this->assertFalse(Sitepulse_Plugin_Blocklist::is_plugin_blocked('hello-dolly', 'Hello Dolly'));
        $this->assertTrue(Sitepulse_Plugin_Blocklist::is_plugin_blocked('advanced-file-manager', 'Advanced File Manager'), 'Another plugin the same term names is still refused.');
        // Only a folder of the plugins folder counts as installed, and nothing that leads out of it.
        foreach (array('..', '.', '../plugins', 'wp-file-manager/..', 'wp-file-manager\\..', "wp-file\0-manager") as $folder) {
            $this->assertTrue(Sitepulse_Plugin_Blocklist::is_plugin_blocked($folder, 'File Manager'), var_export($folder, true));
        }
    }

    public function test_what_the_form_sends_is_stored_in_lowercase_and_once_each(): void {
        $list = Sitepulse_Plugin_Blocklist::sanitize_blocklist(array(
            'terms'   => " File  Manager , SEO\r\nfile manager,\n\n<b>Backup</b> \t\n,",
            'exact'   => "Hello-Dolly\nAKISMET, not a slug\n-dash\nwoo_commerce\nhello-dolly\nunder score.php",
            'message' => "  <b>Ask</b> the   office \n first ",
        ));

        $this->assertSame(array('file manager', 'seo', 'backup'), $list['terms']);
        $this->assertSame(array('hello-dolly', 'akismet', 'woo_commerce'), $list['exact'], 'A line that is not a slug is left out whole, not cut into slugs.');
        $this->assertSame('Ask the office first', $list['message']);
        $this->assertSame(array('terms', 'exact', 'message'), array_keys($list), 'The format the SitePulse Pro plugin stored.');
    }

    public function test_a_form_without_usable_fields_gives_an_empty_list_and_the_default_message(): void {
        $empty = array('terms' => array(), 'exact' => array(), 'message' => self::DEFAULT_MESSAGE);

        $this->assertSame($empty, Sitepulse_Plugin_Blocklist::sanitize_blocklist('invalid submission'));
        $this->assertSame($empty, Sitepulse_Plugin_Blocklist::sanitize_blocklist(array()));
        $this->assertSame($empty, Sitepulse_Plugin_Blocklist::sanitize_blocklist(array('terms' => array('backup'), 'exact' => array('hello-dolly'), 'message' => array('x'))));
        $this->assertSame($empty, Sitepulse_Plugin_Blocklist::sanitize_blocklist(array('terms' => " ,\n , ", 'exact' => "\n", 'message' => ' <i></i> ')));
    }

    public function test_a_long_message_is_cut_at_255_characters(): void {
        $list = Sitepulse_Plugin_Blocklist::sanitize_blocklist(array('message' => str_repeat('é', 300)));

        $this->assertSame(str_repeat('é', 255), $list['message'], 'Characters, not bytes.');
        $this->assertSame(255, Sitepulse_Plugin_Blocklist::MAX_MESSAGE_LENGTH);
    }

    public function test_saving_stores_the_list_and_returns_to_the_settings_the_administrator_came_from(): void {
        $back = $this->save(
            array('sitepulse_blocklist_terms' => "File Manager\nseo", 'sitepulse_blocklist_exact' => 'Hello-Dolly', 'sitepulse_blocklist_message' => 'Ask the \\"IT\\" office'),
            '/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=settings&sp_blocklist=slugs_left_out'
        );

        $this->assertSame('/wp-admin/admin.php?page=wpsp_sitepulse&sp_view=settings&sp_blocklist=saved#sitepulse-plugin-blocklist', $back);
        $this->assertSame(array('terms' => array('file manager', 'seo'), 'exact' => array('hello-dolly'), 'message' => 'Ask the "IT" office'), get_option(self::OPTION));
        $this->assertFalse(Sitepulse_Test_WP::$autoload[self::OPTION], 'Read on the Add Plugins screen and in the settings, not on every request.');
        $this->assertTrue(Sitepulse_Plugin_Blocklist::is_plugin_blocked('wp-file-manager'));
    }

    public function test_saving_says_when_a_line_under_exact_slugs_was_left_out(): void {
        $back = $this->save(array('sitepulse_blocklist_terms' => '', 'sitepulse_blocklist_exact' => "hello-dolly\nWP File Manager\nhello-dolly", 'sitepulse_blocklist_message' => ''));

        $this->assertSame(self::SETTINGS_URL . '&sp_blocklist=slugs_left_out#sitepulse-plugin-blocklist', $back, 'Without a page to return to, the settings page.');
        $this->assertSame(array('terms' => array(), 'exact' => array('hello-dolly'), 'message' => self::DEFAULT_MESSAGE), get_option(self::OPTION));
        // A slug written twice leaves nothing out.
        $this->assertSame(self::SETTINGS_URL . '&sp_blocklist=saved#sitepulse-plugin-blocklist', $this->save(array('sitepulse_blocklist_exact' => "hello-dolly\nHello-Dolly")));
    }

    public function test_saving_reads_fields_that_are_not_texts_as_empty(): void {
        $this->block(array('seo'), array('hello-dolly'), 'Old message');

        $this->save(array('sitepulse_blocklist_terms' => array('backup'), 'sitepulse_blocklist_exact' => array('akismet'), 'sitepulse_blocklist_message' => array('x')));

        $this->assertSame(array('terms' => array(), 'exact' => array(), 'message' => self::DEFAULT_MESSAGE), get_option(self::OPTION));
    }

    public function test_saving_is_for_administrators_who_came_from_the_settings(): void {
        $_POST = array('sitepulse_blocklist_terms' => 'seo');
        $_REQUEST = array('_wpnonce' => 'nonce-sitepulse_plugin_blocklist');
        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        try { Sitepulse_Plugin_Blocklist::handle_save(); $this->fail('Expected wp_die.'); } catch (Sitepulse_Test_Die $die) { $this->assertStringContainsString('sufficient permissions', $die->getMessage()); }

        Sitepulse_Test_WP::$capabilities['manage_options'] = true;
        $_REQUEST['_wpnonce'] = 'forged';
        try { Sitepulse_Plugin_Blocklist::handle_save(); $this->fail('Expected wp_die.'); } catch (Sitepulse_Test_Die $die) { $this->assertStringContainsString('expired', $die->getMessage()); }

        $this->assertFalse(get_option(self::OPTION));
        $this->assertSame(array(), Sitepulse_Test_WP::$redirects);
    }

    public function test_the_request_that_saves_ends_with_the_way_back_to_the_settings(): void {
        $result = $this->fixture(array('mode' => 'redirect_exit'));

        $this->assertSame(array(
            'redirects' => array(array('url' => self::SETTINGS_URL . '&sp_blocklist=saved#sitepulse-plugin-blocklist', 'status' => 302)),
            'stored'    => array('terms' => array('file manager'), 'exact' => array(), 'message' => self::DEFAULT_MESSAGE),
        ), $result);
    }

    /** @dataProvider dashboards */
    public function test_the_settings_show_the_list_on_both_dashboards(string $context, string $badge, string $notice): void {
        $this->block(array('file manager', '</textarea><script>bad()</script>'), array('hello-dolly'), '"><script>bad()</script>');
        $_GET = array('sp_blocklist' => 'saved');
        $this->assertSame('', $this->settings($context), 'Nothing renders before init() hooks the settings.');

        Sitepulse_Plugin_Blocklist::init();
        $html = $this->settings($context);

        $this->assertStringContainsString('id="sitepulse-plugin-blocklist"', $html);
        $this->assertStringContainsString($badge . '">3 entries</span>', $html);
        $this->assertStringContainsString($notice . '" role="status">', $html);
        $this->assertStringContainsString('The plugin blocklist was saved.', $html);
        $this->assertStringContainsString('action="https://example.test/wp-admin/admin-post.php"', $html);
        $this->assertStringContainsString('name="action" value="sitepulse_plugin_blocklist"', $html);
        $this->assertStringContainsString('name="_wpnonce" value="nonce-sitepulse_plugin_blocklist"', $html);
        $this->assertStringContainsString(">file manager\n&lt;/textarea&gt;&lt;script&gt;bad()&lt;/script&gt;</textarea>", $html);
        $this->assertStringContainsString('>hello-dolly</textarea>', $html);
        $this->assertStringContainsString('maxlength="255" value="&quot;&gt;&lt;script&gt;bad()&lt;/script&gt;"', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('SitePulse itself is never blocked.', $html);
    }

    public static function dashboards(): array {
        return array(
            'simple'   => array('easy', 'sp-badge sp-badge-warning', 'sp-alert sp-alert-success sp-mb-16'),
            'advanced' => array('advanced', 'badge bg-warning text-dark', 'alert alert-success'),
        );
    }

    public function test_the_settings_of_an_empty_list_and_of_a_list_saved_in_part(): void {
        Sitepulse_Plugin_Blocklist::init();

        $easy = $this->settings('easy');
        $this->assertStringContainsString('<span class="sp-badge sp-badge-neutral">Nothing blocked</span>', $easy);
        $this->assertStringNotContainsString('role="status"', $easy);
        $this->assertStringContainsString('value="' . self::DEFAULT_MESSAGE . '"', $easy);
        $advanced = $this->settings('advanced');
        $this->assertStringContainsString('<span class="badge bg-secondary">Nothing blocked</span>', $advanced);
        $this->assertStringNotContainsString('role="status"', $advanced);

        $_GET = array('sp_blocklist' => 'slugs_left_out');
        $this->assertStringContainsString('<div class="sp-alert sp-alert-warning sp-mb-16" role="status">', $this->settings('easy'));
        $this->assertStringContainsString('<div class="alert alert-warning" role="status">The plugin blocklist was saved without some lines under Exact slugs.', $this->settings('advanced'));

        Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        $this->assertSame('', $this->settings('easy'), 'For administrators only.');
    }

    public function test_view_gives_the_form_its_values(): void {
        $this->block(array('seo'), array(), 'Ask the office');

        $this->assertSame(array(
            'terms' => 'seo', 'exact' => '', 'message' => 'Ask the office', 'max_length' => 255, 'count' => 1, 'label' => '1 entry', 'notice' => null,
            'action' => 'https://example.test/wp-admin/admin-post.php', 'nonce_action' => 'sitepulse_plugin_blocklist',
        ), Sitepulse_Plugin_Blocklist::view(array('sp_blocklist' => array('saved'))));
        $this->assertNull(Sitepulse_Plugin_Blocklist::view()['notice']);
        $this->assertNull(Sitepulse_Plugin_Blocklist::view(array('sp_blocklist' => 'unknown'))['notice']);
        $this->assertSame(array('type' => 'success', 'text' => 'The plugin blocklist was saved.'), Sitepulse_Plugin_Blocklist::view(array('sp_blocklist' => 'saved'))['notice']);
        $this->assertSame('warning', Sitepulse_Plugin_Blocklist::view(array('sp_blocklist' => 'slugs_left_out'))['notice']['type']);
    }

    public function test_a_package_is_refused_by_the_folder_it_unpacks_to(): void {
        $this->block(array('seo'), array(), 'Ask the office');
        $source = $this->package('seo-tool', array('seo-tool.php' => $this->header('Rank Helper')));

        $refused = $this->install($source);

        $this->assertInstanceOf(WP_Error::class, $refused);
        $this->assertSame('sitepulse_plugin_blocked', $refused->get_error_code());
        $this->assertSame('Ask the office', $refused->get_error_message());
        $this->assertFileExists($source . 'seo-tool.php', 'WordPress removes what it unpacked; SitePulse deletes nothing.');
    }

    public function test_a_package_is_refused_by_the_name_in_its_plugin_header(): void {
        $this->block(array('file manager'));
        // The first PHP file has no plugin header; the name is in the second.
        $source = $this->package('filebird', array(
            'a-helper.php' => "<?php // No plugin header.\n",
            'filebird.php' => $this->header('FileBird - Media Library Folders & File Manager'),
            'readme.txt'   => 'Plugin Name: Not A Header',
        ));

        $refused = $this->install($source);

        $this->assertInstanceOf(WP_Error::class, $refused);
        $this->assertSame(self::DEFAULT_MESSAGE, $refused->get_error_message());
    }

    public function test_a_package_without_a_plugin_header_is_judged_by_its_folder_alone(): void {
        $this->block(array('backup manager'), array('blocked-package'));

        $empty = $this->package('some-tool');
        $this->assertSame($empty, $this->install($empty));
        $headerless = $this->package('other-tool', array('main.php' => "<?php\n// This package has no plugin header.\n"));
        $this->assertSame($headerless, $this->install($headerless));

        $this->assertInstanceOf(WP_Error::class, $this->install($this->package('blocked-package')));
        $this->assertInstanceOf(WP_Error::class, $this->install($this->package('backup_manager.2.1')));
    }

    public function test_updates_and_other_installers_are_let_through(): void {
        $this->block(array('seo'));
        $source = $this->package('seo-tool', array('seo-tool.php' => $this->header('SEO Tool')));
        $upgrader = new Plugin_Upgrader();

        // An update from the Plugins screen or an automatic one, several updates at once, and a filter call without details.
        $this->assertSame($source, $this->install($source, array('plugin' => 'seo-tool/seo-tool.php', 'type' => 'plugin', 'action' => 'update')));
        $this->assertSame($source, $this->install($source, array('plugin' => 'seo-tool/seo-tool.php')));
        $this->assertSame($source, Sitepulse_Plugin_Blocklist::block_package($source, dirname($source), $upgrader, null));
        $this->assertSame($source, Sitepulse_Plugin_Blocklist::block_package($source, dirname($source), $upgrader));
        // A theme with a blocked word in its name is not a plugin.
        $this->assertSame($source, $this->install($source, self::INSTALL, new Theme_Upgrader()));
        $this->assertSame($source, Sitepulse_Plugin_Blocklist::block_package($source));
        // The same package, as a new plugin, is refused.
        $this->assertInstanceOf(WP_Error::class, $this->install($source));
    }

    public function test_what_wordpress_could_not_unpack_is_handed_back_untouched(): void {
        $this->block(array('backup'), array('missing-backup'));
        $upgrader = new Plugin_Upgrader();
        $error = new WP_Error('incompatible_archive', 'The package could not be installed.');

        $this->assertSame($error, Sitepulse_Plugin_Blocklist::block_package($error, '', $upgrader, self::INSTALL));
        $this->assertSame('', Sitepulse_Plugin_Blocklist::block_package('', '', $upgrader, self::INSTALL));
        $this->assertNull(Sitepulse_Plugin_Blocklist::block_package(null, '', $upgrader, self::INSTALL));
        // A folder that is not there has no header to read: its name alone is checked.
        $missing = WP_CONTENT_DIR . '/upgrade/gone/safe-tool/';
        $this->assertDirectoryDoesNotExist($missing);
        $this->assertSame($missing, Sitepulse_Plugin_Blocklist::block_package($missing, '', $upgrader, self::INSTALL));
    }

    public function test_replacing_or_rolling_back_an_installed_plugin_is_not_a_new_installation(): void {
        $this->block(array('seo'), array('hello-dolly'));
        $this->installed('seo-tool');
        $this->installed('hello-dolly');

        // An uploaded zip file that replaces the installed plugin, and SitePulse's rollback of an update, install over the plugin's folder.
        $upload = $this->package('seo-tool', array('seo-tool.php' => $this->header('SEO Tool')));
        $this->assertSame($upload, $this->install($upload));
        $rollback = $this->package('hello-dolly', array('hello.php' => $this->header('Hello Dolly')));
        $this->assertSame($rollback, $this->install($rollback));

        // The same list refuses a plugin that is not there yet.
        $this->assertInstanceOf(WP_Error::class, $this->install($this->package('seo-pack', array('seo-pack.php' => $this->header('SEO Pack')))));
    }

    public function test_a_package_of_sitepulse_is_never_refused(): void {
        $this->block(array('pulse', 'performance'), array('sitepulse', 'sitepulse-main'));
        $name = 'SitePulse - Performance Monitor and AI Diagnostics';

        $own = $this->package('sitepulse', array('loader.php' => $this->header($name, 'sitepulse')));
        $this->assertSame($own, $this->install($own));
        // From a source archive, whose folder carries a branch or a version.
        $branch = $this->package('sitepulse-main', array('loader.php' => $this->header($name, 'sitepulse')));
        $this->assertSame($branch, $this->install($branch));

        // The discontinued SitePulse Pro plugin is another plugin.
        $pro = $this->package('sitepulse-pro', array('loader.php' => $this->header('SitePulse Pro', 'sitepulse-pro')));
        $this->assertInstanceOf(WP_Error::class, $this->install($pro));
    }

    public function test_wordpress_reaches_the_refusal_and_the_card_through_its_own_filters(): void {
        Sitepulse_Plugin_Blocklist::init();
        $this->block(array('seo'));
        $source = $this->package('seo-tool', array('seo-tool.php' => $this->header('SEO Tool')));

        $this->assertInstanceOf(WP_Error::class, apply_filters('upgrader_source_selection', $source, dirname($source), new Plugin_Upgrader(), self::INSTALL));
        $this->assertSame($source, apply_filters('upgrader_source_selection', $source, dirname($source), new Plugin_Upgrader(), array('plugin' => 'seo-tool/seo-tool.php', 'type' => 'plugin', 'action' => 'update')));
        $links = apply_filters('plugin_install_action_links', array('<a class="install-now button" href="#">Install Now</a>'), array('slug' => 'seo-tool', 'name' => 'SEO Tool'));
        $this->assertCount(1, $links);
        $this->assertStringContainsString('sitepulse-blocked-button', $links[0]);
    }

    public function test_an_install_link_for_a_blocked_slug_is_refused_before_anything_is_downloaded(): void {
        $this->block(array('file'), array('hello-dolly'), 'Ask <the> office');

        $page = $this->repoInstall('WP-File-Manager');

        $this->assertSame('<h1>Plugin installation blocked</h1><p>Ask &lt;the&gt; office</p><p><a href="https://example.test/wp-admin/plugin-install.php">Back to Add Plugins</a></p>', $page);
        $this->assertStringContainsString('<p>Ask &lt;the&gt; office</p>', (string) $this->repoInstall('hello-dolly'));
        $this->assertSame(array(), Sitepulse_Test_Plugin_Catalog::$calls, 'The slug decided: WordPress.org was not asked.');
    }

    public function test_an_install_link_is_refused_by_the_name_wordpress_org_gives_the_plugin(): void {
        $this->block(array('file manager'), array(), 'Ask the office');
        Sitepulse_Test_Plugin_Catalog::$plugins = array('filebird' => 'FileBird - Media Library Folders &amp; File Manager', 'akismet' => 'Akismet Anti-spam');

        $this->assertStringContainsString('<p>Ask the office</p>', (string) $this->repoInstall('filebird'));
        $this->assertNull($this->repoInstall('akismet'), 'A plugin the list does not name goes on to WordPress.');
        $this->assertSame(array(array('plugin_information', 'filebird'), array('plugin_information', 'akismet')), Sitepulse_Test_Plugin_Catalog::$calls);
    }

    public function test_wordpress_org_is_asked_only_when_a_term_could_still_match_the_name(): void {
        Sitepulse_Test_Plugin_Catalog::$plugins = array('akismet' => 'File Manager for Akismet', 'file-tools' => 'File Manager Tools', 'sitepulse' => 'SitePulse File Manager');

        // An empty list, and a list of exact slugs only: the name cannot matter.
        $this->assertNull($this->repoInstall('akismet'));
        $this->block(array(), array('hello-dolly'));
        $this->assertNull($this->repoInstall('akismet'));

        // SitePulse and an installed plugin are never refused, whatever their names.
        $this->block(array('file manager'));
        $this->installed('file-tools');
        $this->assertNull($this->repoInstall('file-tools'));
        $this->assertNull($this->repoInstall('sitepulse'));
        // A request without a usable slug, and a user WordPress refuses itself.
        $this->assertNull($this->repoInstall(''));
        $this->assertNull($this->repoInstall(array('wp-file-manager')));
        $_REQUEST = array('action' => 'install-plugin');
        Sitepulse_Plugin_Blocklist::block_repo_install();
        Sitepulse_Test_WP::$capabilities['install_plugins'] = false;
        $this->assertNull($this->repoInstall('wp-file-manager'));

        $this->assertSame(array(), Sitepulse_Test_Plugin_Catalog::$calls);
    }

    public function test_an_install_link_goes_on_when_wordpress_org_does_not_name_the_plugin(): void {
        $this->block(array('file manager'));
        Sitepulse_Test_Plugin_Catalog::$plugins = array(
            'offline'       => new WP_Error('http_request_failed', 'Connection refused'),
            'nameless'      => (object) array('slug' => 'nameless'),
            'odd-name'      => (object) array('name' => array('File Manager')),
            'not-an-object' => array('name' => 'File Manager'),
        );

        foreach (array('offline', 'nameless', 'odd-name', 'not-an-object', 'unknown-plugin') as $slug) {
            $this->assertNull($this->repoInstall($slug), $slug);
        }
        $this->assertCount(5, Sitepulse_Test_Plugin_Catalog::$calls, 'WordPress.org was asked each time; the package itself is still checked once WordPress unpacks it.');
    }

    public function test_install_now_is_answered_with_the_message_for_a_blocked_plugin(): void {
        $this->block(array('file manager'), array(), 'Ask the office');
        Sitepulse_Test_Plugin_Catalog::$plugins = array('filebird' => 'FileBird - Media Library Folders & File Manager', 'akismet' => 'Akismet Anti-spam');

        $answer = $this->ajaxInstall(array('slug' => 'WP-File-Manager'));
        $this->assertFalse($answer->success);
        $this->assertSame(array('install' => 'plugin', 'slug' => 'wp-file-manager', 'errorCode' => 'sitepulse_plugin_blocked', 'errorMessage' => 'Ask the office'), $answer->data);
        $this->assertSame(array(), Sitepulse_Test_Plugin_Catalog::$calls);

        $this->assertSame('filebird', $this->ajaxInstall(array('slug' => 'filebird'))->data['slug'], 'Blocked by the name WordPress.org gives it.');
        $this->assertNull($this->ajaxInstall(array('slug' => 'akismet')), "A plugin the list does not name is left to WordPress's own handler.");
        $this->assertNull($this->ajaxInstall(array()));
        $this->assertNull($this->ajaxInstall(array('slug' => array('wp-file-manager'))));
    }

    public function test_install_now_without_wordpress_nonce_is_left_for_wordpress_to_refuse(): void {
        $this->block(array('file'));

        $this->assertNull($this->ajaxInstall(array('slug' => 'wp-file-manager'), 'forged'));
        $this->assertNull($this->ajaxInstall(array('slug' => 'wp-file-manager'), ''));
        $this->assertInstanceOf(Sitepulse_Test_Json_Response::class, $this->ajaxInstall(array('slug' => 'wp-file-manager')));
    }

    public function test_the_card_of_a_blocked_plugin_gets_a_disabled_button_that_carries_the_message(): void {
        $this->block(array('file manager'), array('hello-dolly'), 'Ask "IT" <now>');
        $install = '<a class="install-now button" data-slug="wp-file-manager" href="https://example.test/wp-admin/update.php?action=install-plugin&amp;plugin=wp-file-manager" aria-label="Install File Manager 8.0 now" data-name="File Manager 8.0" role="button">Install Now</a>';
        $details = '<a href="https://example.test/wp-admin/plugin-install.php?tab=plugin-information&amp;plugin=wp-file-manager" class="thickbox open-plugin-details-modal">More Details</a>';
        $button = '<button type="button" class="button button-disabled sitepulse-blocked-button" disabled="disabled" data-sitepulse-blocked="Ask &quot;IT&quot; &lt;now&gt;" title="Ask &quot;IT&quot; &lt;now&gt;">Blocked</button>';

        // WordPress hands the plugin over as WordPress.org describes it: blocked by its name, by its slug, and given as an object.
        $this->assertSame(array($button, $details), Sitepulse_Plugin_Blocklist::mark_card(array($install, $details), array('slug' => 'filebird', 'name' => 'FileBird &#8211; Folders &amp; File Manager')));
        $this->assertSame(array($button, $details), Sitepulse_Plugin_Blocklist::mark_card(array($install, $details), array('slug' => 'hello-dolly')));
        $this->assertSame(array($button, $details), Sitepulse_Plugin_Blocklist::mark_card(array($install, $details), (object) array('slug' => 'wp-file-manager', 'name' => 'File Manager')));
        // A card that WordPress gave no Install Now button (the plugin needs a newer PHP) says it is blocked all the same.
        $cannot = '<button type="button" class="button button-disabled" disabled="disabled">Cannot Install</button>';
        $this->assertSame(array($button, $cannot, 7), Sitepulse_Plugin_Blocklist::mark_card(array($cannot, 7), array('slug' => 'hello-dolly', 'name' => 'Hello Dolly')));
    }

    public function test_other_cards_are_left_as_wordpress_printed_them(): void {
        $this->block(array('file manager'), array('hello-dolly'));
        $this->installed('wp-file-manager');
        $links = array('<a class="install-now button" data-slug="akismet" href="#">Install Now</a>', '<a href="#" class="open-plugin-details-modal">More Details</a>');
        $update = array('<a class="update-now button aria-button-if-js" data-plugin="wp-file-manager/file_folder_manager.php" data-slug="wp-file-manager" href="#">Update Now</a>');

        $this->assertSame($links, Sitepulse_Plugin_Blocklist::mark_card($links, array('slug' => 'akismet', 'name' => 'Akismet Anti-spam')));
        $this->assertSame($update, Sitepulse_Plugin_Blocklist::mark_card($update, array('slug' => 'wp-file-manager', 'name' => 'File Manager')), 'An installed plugin keeps its Update Now and Activate buttons.');
        $this->assertSame($links, Sitepulse_Plugin_Blocklist::mark_card($links, array('slug' => 'sitepulse', 'name' => 'SitePulse File Manager')));
        // Anything that is not a card.
        $this->assertSame($links, Sitepulse_Plugin_Blocklist::mark_card($links, array('name' => 'File Manager')));
        $this->assertSame($links, Sitepulse_Plugin_Blocklist::mark_card($links, 'hello-dolly'));
        $this->assertSame('hello', Sitepulse_Plugin_Blocklist::mark_card('hello', array('slug' => 'hello-dolly')));
        $this->assertNull(Sitepulse_Plugin_Blocklist::mark_card(null, null));
    }

    public function test_the_add_plugins_screen_loads_the_style_and_script_of_blocked_cards_when_something_is_blocked(): void {
        Sitepulse_Plugin_Blocklist::enqueue_assets('plugin-install.php');
        $this->assertSame(array(), Sitepulse_Test_WP::$scripts, 'Nothing is blocked, so there is nothing to show.');

        $this->block(array(), array('hello-dolly'));
        Sitepulse_Plugin_Blocklist::enqueue_assets('plugins.php');
        Sitepulse_Plugin_Blocklist::enqueue_assets();
        $this->assertSame(array(), Sitepulse_Test_WP::$scripts);
        $this->assertSame(array(), Sitepulse_Test_WP::$styles);

        Sitepulse_Plugin_Blocklist::enqueue_assets('plugin-install.php');
        $this->assertSame(array('src' => SITEPULSE_URL . 'assets/css/plugin-blocklist.css', 'deps' => array(), 'ver' => SITEPULSE_VERSION, 'media' => 'all'), Sitepulse_Test_WP::$styles['sitepulse-plugin-blocklist']);
        $this->assertSame(array('src' => SITEPULSE_URL . 'assets/js/plugin-blocklist.js', 'deps' => array(), 'ver' => SITEPULSE_VERSION, 'args' => true), Sitepulse_Test_WP::$scripts['sitepulse-plugin-blocklist']);
        $this->assertFileExists(SITEPULSE_PATH . 'assets/css/plugin-blocklist.css');
        $this->assertFileExists(SITEPULSE_PATH . 'assets/js/plugin-blocklist.js');
        $this->assertSame(array(), Sitepulse_Test_WP::$localized, 'The message travels on the button of each card.');
    }
}
