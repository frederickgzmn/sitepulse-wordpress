<?php
final class EasyModeTest extends Sitepulse_Test_Case {
    public function test_the_theme_is_per_user_and_anonymous_users_keep_the_default(): void {
        update_user_meta(1, 'sitepulse_easy_mode_theme', 'light');
        $this->assertSame('light', Sitepulse_Easy_Mode::get_theme());
        Sitepulse_Test_WP::$user_id = 2; $this->assertSame('dark', Sitepulse_Easy_Mode::get_theme());
        update_user_meta(2, 'sitepulse_easy_mode_theme', 'invalid'); $this->assertSame('dark', Sitepulse_Easy_Mode::get_theme());
        Sitepulse_Test_WP::$user_id = 0; $this->assertSame('dark', Sitepulse_Easy_Mode::get_theme());
    }
    /** @dataProvider storedViewChoices */
    public function test_the_dashboard_is_the_only_view_whatever_choice_was_stored($stored): void {
        if (null !== $stored) { update_user_meta(1, 'sitepulse_easy_mode', $stored); }
        $this->assertTrue(Sitepulse_Easy_Mode::is_enabled());
    }
    public static function storedViewChoices(): array { return array('never chose' => array(null), 'Simple' => array('1'), 'Advanced' => array('0'), 'Advanced, as earlier versions stored it' => array('')); }
    public function test_only_users_who_had_chosen_the_advanced_view_are_told_it_was_retired(): void {
        $this->assertFalse(Sitepulse_Easy_Mode::shows_advanced_view_retired_note(), 'Someone who never chose a view.');
        update_user_meta(1, 'sitepulse_easy_mode', '1'); $this->assertFalse(Sitepulse_Easy_Mode::shows_advanced_view_retired_note(), 'Someone who had chosen the Simple view.');
        update_user_meta(1, 'sitepulse_easy_mode', '0'); $this->assertTrue(Sitepulse_Easy_Mode::shows_advanced_view_retired_note());
        update_user_meta(1, 'sitepulse_easy_mode', ''); $this->assertTrue(Sitepulse_Easy_Mode::shows_advanced_view_retired_note(), 'The choice as earlier versions stored it.');
        Sitepulse_Test_WP::$user_id = 2; $this->assertFalse(Sitepulse_Easy_Mode::shows_advanced_view_retired_note(), 'The choice was another user\'s.');
        Sitepulse_Test_WP::$user_id = 0; $this->assertFalse(Sitepulse_Easy_Mode::shows_advanced_view_retired_note(), 'Nobody is logged in.');
    }
    public function test_dismissing_the_note_forgets_the_retired_choice_of_the_current_user_only(): void {
        update_user_meta(1, 'sitepulse_easy_mode', '0'); update_user_meta(1, 'sitepulse_dashboard_view', 'developer'); update_user_meta(1, 'sitepulse_easy_mode_theme', 'light');
        update_user_meta(2, 'sitepulse_easy_mode', '0');
        $_POST['nonce'] = 'nonce-wp_rest';
        $response = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_toggle_mode'));
        $this->assertTrue($response->success);
        $this->assertSame(array('enabled' => true), $response->data);
        $this->assertSame(array(1 => array('sitepulse_easy_mode_theme' => 'light'), 2 => array('sitepulse_easy_mode' => '0')), Sitepulse_Test_WP::$user_meta);
        $this->assertFalse(Sitepulse_Easy_Mode::shows_advanced_view_retired_note());
    }
    public function test_a_page_opened_before_the_update_gets_a_success_answer_from_its_view_switch(): void {
        // The Simple view's "Advanced View" button and the Advanced view's "Simple view" button both reload on success.
        update_user_meta(1, 'sitepulse_easy_mode', '1'); $_POST['nonce'] = 'nonce-wp_rest';
        $response = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_toggle_mode'));
        $this->assertTrue($response->success); $this->assertTrue($response->data['enabled']);
        $this->assertTrue(Sitepulse_Easy_Mode::is_enabled(), 'The reloaded page is this dashboard.');
        $this->assertNotFalse((function () { Sitepulse_Easy_Mode::init(); return has_action('wp_ajax_sitepulse_toggle_easy_mode', array('Sitepulse_Easy_Mode', 'ajax_toggle_mode')); })());
    }
    public function test_the_retired_choice_stays_when_the_request_is_refused(): void {
        update_user_meta(1, 'sitepulse_easy_mode', '0'); $_POST['nonce'] = 'nonce-wp_rest'; Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        $response = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_toggle_mode'));
        $this->assertSame(array(false, 403), array($response->success, $response->status)); $this->assertSame('0', get_user_meta(1, 'sitepulse_easy_mode', true));
        Sitepulse_Test_WP::$capabilities['manage_options'] = true; $_POST['nonce'] = 'invalid';
        try { Sitepulse_Easy_Mode::ajax_toggle_mode(); $this->fail('Expected nonce rejection'); } catch (Sitepulse_Test_Die $error) { $this->assertSame('0', get_user_meta(1, 'sitepulse_easy_mode', true)); }
    }
    /** @dataProvider themes */
    public function test_ajax_theme_allows_known_values_and_defaults_invalid_input($input, $expected): void {
        $_POST = array('nonce' => 'nonce-wp_rest', 'theme' => $input);
        $response = $this->ajaxResponse(array('Sitepulse_Easy_Mode', 'ajax_toggle_theme'));
        $this->assertTrue($response->success); $this->assertSame($expected, $response->data['theme']); $this->assertSame($expected, get_user_meta(1, 'sitepulse_easy_mode_theme', true));
    }
    public static function themes(): array { return array(array('light', 'light'), array('dark', 'dark'), array('<b>light</b>', 'light'), array('unexpected', 'dark')); }
    /** @dataProvider mutatingHandlers */
    public function test_ajax_preferences_reject_users_without_admin_permission($handler): void {
        $_POST['nonce'] = 'nonce-wp_rest'; Sitepulse_Test_WP::$capabilities['manage_options'] = false;
        $response = $this->ajaxResponse(array('Sitepulse_Easy_Mode', $handler)); $this->assertFalse($response->success); $this->assertSame(array(), Sitepulse_Test_WP::$user_meta);
    }
    public static function mutatingHandlers(): array { return array(array('ajax_toggle_mode'), array('ajax_toggle_theme'), array('ajax_clear_error_log'), array('ajax_enable_savequeries'), array('ajax_disable_savequeries')); }
    public function test_invalid_nonce_prevents_preference_writes(): void {
        $_POST['nonce'] = 'invalid';
        try { Sitepulse_Easy_Mode::ajax_toggle_mode(); $this->fail('Expected nonce rejection'); } catch (Sitepulse_Test_Die $error) { $this->assertSame(array(), Sitepulse_Test_WP::$user_meta); }
    }
    /** @dataProvider views */
    public function test_routing_prefers_valid_subviews_then_legacy_pages_and_defaults_unknown_input($page, $view, $expected): void {
        Sitepulse_Test_WP::$screen = (object) array('id' => 'toplevel_page_wpsp_sitepulse'); $_GET = array('page' => $page, 'sp_view' => $view);
        $this->assertSame($expected, Sitepulse_Easy_Mode::get_current_view());
    }
    public static function views(): array { return array(array('wpsp_sitepulse', 'security', 'security'), array('wpsp_curl_api', 'performance', 'performance'), array('wpsp_resource_load', '', 'resource-load'), array('wpsp_curl_api', '', 'api-monitor'), array('wpsp_settings', '', 'settings'), array('wpsp_sitepulse', '../../private', 'home')); }
    public function test_assets_expose_current_user_theme_and_nonce_with_jquery_dependency(): void {
        update_user_meta(1, 'sitepulse_easy_mode_theme', 'light'); Sitepulse_Easy_Mode::enqueue_assets();
        $config = Sitepulse_Test_WP::$localized['sitepulse-easy-mode-script']['SitePulseEasy'];
        $this->assertSame('light', $config['theme']); $this->assertSame('nonce-wp_rest', $config['nonce']); $this->assertSame('https://example.test/wp-admin/admin-ajax.php', $config['ajax_url']);
        $this->assertContains('jquery', Sitepulse_Test_WP::$scripts['sitepulse-easy-mode-script']['deps']);
        $this->assertSame('https://example.test/wp-json/', Sitepulse_Test_WP::$localized['sitepulse-backend-script']['SitePulse']['rest_url']);
    }
    public function test_navigation_urls_resolve_to_the_declared_views(): void {
        Sitepulse_Test_WP::$screen = (object) array('id' => 'toplevel_page_wpsp_sitepulse');
        foreach (Sitepulse_Easy_Mode::get_nav_items() as $item) { parse_str(parse_url($item['url'], PHP_URL_QUERY), $_GET); $this->assertSame($item['slug'], Sitepulse_Easy_Mode::get_current_view()); }
    }
}
