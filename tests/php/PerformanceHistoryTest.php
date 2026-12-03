<?php
require_once __DIR__ . '/Support/RecentActivity.php';
require_once __DIR__ . '/Support/PresentationWordPress.php';

/** The slowest hooks and external requests of each day: kept for 30 days, listed and compared. */
final class PerformanceHistoryTest extends Sitepulse_Test_Case {
    private function today(): string { return gmdate('Y-m-d'); }

    private function daysAgo(int $days): string { return gmdate('Y-m-d', time() - $days * DAY_IN_SECONDS); }

    private function label(int $days): string { return gmdate('M j', time() - $days * DAY_IN_SECONDS); }

    /** External requests of the last minute, one per given duration in seconds. */
    private function requests(array $elapsed): void {
        $events = array();
        foreach ($elapsed as $i => $seconds) {
            $events[] = sitepulse_test_http_event(array('elapsed' => $seconds, 'url' => 'https://api.example.test/v' . $i, 'origin' => 'Plugin: Demo ' . $i));
        }
        update_option(SITEPULSE_CURL_API_KEY, $events);
    }

    /** Hook callbacks that ran in the last minute, one per given own time per page load in milliseconds. */
    private function hooks(array $load_ms): void {
        $stats = array();
        foreach ($load_ms as $i => $ms) {
            $stats['hook-' . $i] = sitepulse_test_recent_stat(array('key' => 'hook-' . $i, 'hook' => 'init', 'priority' => 10 + $i, 'sig' => 'callback_' . $i, 'source' => 'demo-' . $i), (float) $ms);
        }
        update_option(SITEPULSE_PROFILER_KEY, $stats);
    }

    /** Four kept days: today and yesterday with both, three days ago with requests only, five days ago with hooks only. */
    private function storeDays(): void {
        $shop = array('hook' => 'init', 'priority' => 10, 'sig' => 'shop_boot', 'source' => 'Plugin: Shop');
        update_option('sitepulse_top_hooks_history', array(
            $this->today() => array('max_time' => 0.9, 'top_5' => array($shop + array('time' => 0.9), array('hook' => 'wp_head', 'time' => 0.2))),
            $this->daysAgo(1) => array('max_time' => 0.45, 'top_5' => array($shop + array('time' => 0.45))),
            $this->daysAgo(5) => array('max_time' => 0.3, 'top_5' => array()),
        ));
        update_option('sitepulse_top_api_history', array(
            $this->today() => array('max_time' => 1.0, 'top_5' => array(array('url' => 'https://pay.example.test/charge?token=abc123&mode=live', 'elapsed' => 1.0, 'code' => 200, 'origin' => 'Plugin: Shop'))),
            $this->daysAgo(1) => array('max_time' => 2.0, 'top_5' => array(array('url' => 'https://pay.example.test/charge', 'elapsed' => 2.0, 'code' => 504, 'origin' => 'Plugin: Shop'))),
            $this->daysAgo(3) => array('max_time' => 1.0, 'top_5' => array(array('url' => 'https://cdn.example.test/', 'elapsed' => 1.0, 'code' => 200, 'origin' => ''))),
        ));
    }

    private function render(array $query = array()): string {
        $_GET = array_merge(array('page' => 'wpsp_sitepulse', 'sp_view' => 'history'), $query);
        ob_start();
        try { require SITEPULSE_PATH . 'templates/easy/views/history.php'; return ob_get_contents(); }
        finally { ob_end_clean(); }
    }

    public function test_the_day_is_noted_at_the_end_of_a_request_after_the_trackers_stored_theirs(): void {
        Sitepulse_Performance_History::init();

        $this->assertSame(999, has_action('shutdown', array('Sitepulse_Performance_History', 'maybe_record')));
    }

    public function test_today_keeps_the_five_slowest_requests_and_hooks_of_the_last_24_hours(): void {
        $this->requests(array(0.2, 1.5, 0.9, 0.4, 2.25, 0.1, 0.7));
        $events = get_option(SITEPULSE_CURL_API_KEY);
        $events[4]['url'] = 'https://api.example.test/pay?token=secret-value&page=2';
        // Slower than all of them, but two days old: not part of the last 24 hours.
        $events[] = sitepulse_test_http_event(array('elapsed' => 9.0, 'url' => 'https://old.example.test/'), 2 * DAY_IN_SECONDS);
        update_option(SITEPULSE_CURL_API_KEY, $events);
        $this->hooks(array(120, 640, 80, 300, 45, 510));

        Sitepulse_Performance_History::record();

        $requests = get_option('sitepulse_top_api_history');
        $this->assertSame(array($this->today()), array_keys($requests));
        $this->assertSame(2.25, $requests[$this->today()]['max_time']);
        $this->assertSame(array(2.25, 1.5, 0.9, 0.7, 0.4), array_column($requests[$this->today()]['top_5'], 'elapsed'));
        $slowest = $requests[$this->today()]['top_5'][0];
        $this->assertSame(array('url', 'elapsed', 'code', 'origin'), array_keys($slowest));
        $this->assertStringStartsWith('https://api.example.test/pay?', $slowest['url']);
        $this->assertStringNotContainsString('secret-value', $slowest['url']);
        $this->assertSame(array(200, 'Plugin: Demo 4'), array($slowest['code'], $slowest['origin']));

        $hooks = get_option('sitepulse_top_hooks_history');
        $this->assertSame(array($this->today()), array_keys($hooks));
        $this->assertSame(0.64, $hooks[$this->today()]['max_time']);
        $this->assertSame(array(0.64, 0.51, 0.3, 0.12, 0.08), array_column($hooks[$this->today()]['top_5'], 'time'));
        $this->assertSame(array('hook' => 'init', 'priority' => 11, 'time' => 0.64, 'sig' => 'callback_1', 'source' => 'demo-1'), $hooks[$this->today()]['top_5'][0]);

        // History is read on its own page, so WordPress need not load it on every request.
        $this->assertFalse(Sitepulse_Test_WP::$autoload['sitepulse_top_api_history']);
        $this->assertFalse(Sitepulse_Test_WP::$autoload['sitepulse_top_hooks_history']);
    }

    public function test_a_day_keeps_its_worst_hour_and_writes_only_what_changed(): void {
        $this->requests(array(1.5));
        $this->hooks(array(400));
        Sitepulse_Performance_History::record();

        $this->requests(array(0.5));
        $this->hooks(array(100));
        Sitepulse_Performance_History::record();
        $this->assertSame(1.5, get_option('sitepulse_top_api_history')[$this->today()]['max_time']);
        $this->assertSame(0.4, get_option('sitepulse_top_hooks_history')[$this->today()]['max_time']);

        $writes = count(Sitepulse_Test_WP::$option_writes);
        Sitepulse_Performance_History::record();
        $this->assertCount($writes, Sitepulse_Test_WP::$option_writes, 'A quieter hour changes nothing, so nothing is written.');

        $this->requests(array(0.5, 3.0));
        $this->hooks(array(100, 900));
        Sitepulse_Performance_History::record();
        $this->assertSame(3.0, get_option('sitepulse_top_api_history')[$this->today()]['max_time']);
        $this->assertSame(array(3.0, 0.5), array_column(get_option('sitepulse_top_api_history')[$this->today()]['top_5'], 'elapsed'));
        $this->assertSame(0.9, get_option('sitepulse_top_hooks_history')[$this->today()]['max_time']);
    }

    public function test_the_day_is_noted_at_most_once_an_hour_and_never_from_a_page_analysis(): void {
        $this->requests(array(1.5));
        Sitepulse_Performance_History::maybe_record();
        $this->assertSame(1.5, get_option('sitepulse_top_api_history')[$this->today()]['max_time']);
        $this->assertSame(HOUR_IN_SECONDS, Sitepulse_Test_WP::$transient_expirations['sitepulse_history_recorded']);

        $this->requests(array(4.0));
        Sitepulse_Performance_History::maybe_record();
        $this->assertSame(1.5, get_option('sitepulse_top_api_history')[$this->today()]['max_time'], 'Already noted this hour.');

        // An analyzed page load is measured on its own and is no part of the day.
        delete_transient('sitepulse_history_recorded');
        $this->startAnalysisRequest();
        Sitepulse_Performance_History::maybe_record();
        $this->assertSame(1.5, get_option('sitepulse_top_api_history')[$this->today()]['max_time']);
        $this->assertFalse(get_transient('sitepulse_history_recorded'));
    }

    public function test_expired_days_and_unreadable_entries_are_dropped(): void {
        update_option('sitepulse_top_api_history', array(
            $this->daysAgo(30) => array('max_time' => 5, 'top_5' => array()),
            $this->daysAgo(29) => array('max_time' => '0.8', 'top_5' => array(array('url' => 'https://a.example.test/', 'elapsed' => 0.8), 'not an entry')),
            'not-a-date' => array('max_time' => 1),
            7 => array('max_time' => 1),
            $this->daysAgo(2) => 'not a day',
            $this->daysAgo(1) => array('max_time' => array('broken'), 'top_5' => 'broken'),
        ));
        update_option('sitepulse_top_hooks_history', 'corrupt');

        $kept = array(
            $this->daysAgo(1) => array('max_time' => 0.0, 'top_5' => array()),
            $this->daysAgo(29) => array('max_time' => 0.8, 'top_5' => array(array('url' => 'https://a.example.test/', 'elapsed' => 0.8))),
        );
        $this->assertSame($kept, Sitepulse_Performance_History::requests());
        $this->assertSame(array(), Sitepulse_Performance_History::hooks());

        // Noting the day stores the cleaned history even when nothing new was measured.
        Sitepulse_Performance_History::record();
        $this->assertSame($kept, get_option('sitepulse_top_api_history'));
        $this->assertSame(array(), get_option('sitepulse_top_hooks_history'));
    }

    public function test_the_view_lists_every_kept_day_and_compares_the_two_most_recent(): void {
        $this->storeDays();

        $view = Sitepulse_Performance_History::view();

        $this->assertSame(array($this->today(), $this->daysAgo(1), $this->daysAgo(3), $this->daysAgo(5)), array_keys($view['days']));
        $this->assertSame(array('Today', $this->label(1), $this->label(3), $this->label(5)), array_column($view['days'], 'label'));
        $nothing = array('max_time' => 0.0, 'top_5' => array());
        $this->assertSame($nothing, $view['days'][$this->daysAgo(3)]['hooks'], 'A day with requests only still shows.');
        $this->assertSame($nothing, $view['days'][$this->daysAgo(5)]['requests'], 'A day with hooks only still shows.');
        $this->assertSame(0.9, $view['days'][$this->today()]['hooks']['max_time']);
        $this->assertSame(array(
            'a' => $this->today(), 'b' => $this->daysAgo(1),
            'hooks' => array('direction' => 'slower', 'percent' => 100),
            'requests' => array('direction' => 'faster', 'percent' => 50),
        ), $view['compare']);
    }

    /** @dataProvider chosenDays */
    public function test_two_kept_days_can_be_chosen_and_anything_else_falls_back($day, $other, int $expected_day, int $expected_other, array $hooks, array $requests): void {
        $this->storeDays();
        $query = array(
            'sp_date_a' => is_int($day) ? $this->daysAgo($day) : $day,
            'sp_date_b' => is_int($other) ? $this->daysAgo($other) : $other,
        );

        $compare = Sitepulse_Performance_History::view($query)['compare'];

        $this->assertSame(array('a' => $this->daysAgo($expected_day), 'b' => $this->daysAgo($expected_other), 'hooks' => $hooks, 'requests' => $requests), $compare);
    }

    public static function chosenDays(): array {
        $unknown = array('direction' => 'unknown', 'percent' => 0);
        $slower = array('direction' => 'slower', 'percent' => 100);
        $faster = array('direction' => 'faster', 'percent' => 50);
        return array(
            'an older day against yesterday' => array(3, 1, 3, 1, $unknown, $faster),
            'yesterday against today' => array(1, 0, 1, 0, $faster, $slower),
            'two days with the same slowest request' => array(0, 3, 0, 3, $unknown, array('direction' => 'same', 'percent' => 0)),
            'a day that is not kept' => array(10, 1, 0, 1, $slower, $faster),
            'not a date and not text' => array('yesterday', array('x'), 0, 1, $slower, $faster),
        );
    }

    public function test_fewer_than_two_days_cannot_be_compared(): void {
        $this->assertSame(array('days' => array(), 'compare' => null), Sitepulse_Performance_History::view());

        update_option('sitepulse_top_hooks_history', array($this->today() => array('max_time' => 0.9, 'top_5' => array())));
        $view = Sitepulse_Performance_History::view(array('sp_date_a' => $this->today(), 'sp_date_b' => $this->today()));
        $this->assertSame(array($this->today()), array_keys($view['days']));
        $this->assertNull($view['compare']);
    }

    public function test_the_comparison_is_put_in_words(): void {
        $say = static function ($direction, $percent) {
            return Sitepulse_Performance_History::change_text(array('direction' => $direction, 'percent' => $percent), 'Today', 'Mar 3');
        };

        $this->assertSame('Today was 100% slower than Mar 3.', $say('slower', 100));
        $this->assertSame('Today was 50% faster than Mar 3.', $say('faster', 50));
        $this->assertSame('Today and Mar 3 were about the same.', $say('same', 0));
        $this->assertSame('One of the two days has nothing recorded to compare.', $say('unknown', 0));
    }

    public function test_stored_entries_are_named_by_origin_without_sensitive_query_values(): void {
        $this->assertSame('Plugin: Shop: shop_boot (init)', Sitepulse_Performance_History::hook_label(array('hook' => 'init', 'sig' => 'shop_boot', 'source' => 'Plugin: Shop')));
        $this->assertSame('wp_head', Sitepulse_Performance_History::hook_label(array('hook' => 'wp_head')));
        $this->assertSame('unknown hook', Sitepulse_Performance_History::hook_label(array('hook' => array('broken'), 'sig' => null)));

        $label = Sitepulse_Performance_History::request_label(array('url' => 'https://pay.example.test/charge?token=abc123&mode=live', 'origin' => 'Plugin: Shop'));
        $this->assertStringStartsWith('Plugin: Shop: https://pay.example.test/charge?', $label);
        $this->assertStringEndsWith('&mode=live', $label);
        $this->assertStringNotContainsString('abc123', $label);
        $this->assertSame('https://cdn.example.test/', Sitepulse_Performance_History::request_label(array('url' => 'https://cdn.example.test/')));
        $this->assertSame('unknown address', Sitepulse_Performance_History::request_label(array('origin' => array('broken'))));
    }

    public function test_the_page_says_when_nothing_is_recorded_yet(): void {
        $html = $this->render();

        $this->assertStringContainsString('Performance History', $html);
        $this->assertStringContainsString('No history yet', $html);
        $this->assertStringNotContainsString('Day by day', $html);
        $this->assertStringNotContainsString('id="sp-history-compare"', $html);
    }

    public function test_one_day_is_listed_without_a_comparison(): void {
        update_option('sitepulse_top_hooks_history', array($this->today() => array('max_time' => 0.9, 'top_5' => array())));

        $html = $this->render();

        $this->assertStringContainsString('1 day', $html);
        $this->assertStringContainsString('>Today</span>', $html);
        $this->assertStringContainsString('Hook: 900.00 ms', $html);
        $this->assertStringContainsString('Request: 0.00 ms', $html);
        $this->assertStringNotContainsString('No history yet', $html);
        $this->assertStringNotContainsString('id="sp-history-compare"', $html);
    }

    public function test_two_days_are_shown_side_by_side_with_what_was_slowest(): void {
        $this->storeDays();

        $html = $this->render();

        $this->assertStringContainsString('4 days', $html);
        $this->assertStringContainsString('<form method="get" action="https://example.test/wp-admin/admin.php"', $html);
        $this->assertStringContainsString('<input type="hidden" name="sp_view" value="history">', $html);
        $this->assertStringContainsString('<option value="' . $this->today() . '" selected="selected">Today</option>', $html);
        $this->assertStringContainsString('<option value="' . $this->daysAgo(1) . '" selected="selected">' . $this->label(1) . '</option>', $html);
        $this->assertSame(2, substr_count($html, 'selected="selected"'));
        $this->assertStringContainsString('Today was 100% slower than ' . $this->label(1) . '.', $html);
        $this->assertStringContainsString('Today was 50% faster than ' . $this->label(1) . '.', $html);
        $this->assertStringContainsString('data-date="' . $this->today() . '"', $html);
        $this->assertStringContainsString('data-date="' . $this->daysAgo(1) . '"', $html);
        $this->assertStringContainsString('Plugin: Shop: shop_boot (init)', $html);
        $this->assertStringContainsString('>wp_head<', $html);
        $this->assertStringContainsString('>200.00 ms<', $html);
        $this->assertStringContainsString('>450.00 ms<', $html);
        $this->assertStringContainsString('>2.00 s<', $html);
        $this->assertStringNotContainsString('abc123', $html);
        $this->assertStringNotContainsString('sp-history-nothing', $html);
    }

    public function test_a_chosen_day_with_nothing_recorded_says_so(): void {
        $this->storeDays();

        $html = $this->render(array('sp_date_a' => $this->daysAgo(3), 'sp_date_b' => $this->daysAgo(5)));

        $this->assertStringContainsString('<option value="' . $this->daysAgo(3) . '" selected="selected">' . $this->label(3) . '</option>', $html);
        $this->assertStringContainsString('<option value="' . $this->daysAgo(5) . '" selected="selected">' . $this->label(5) . '</option>', $html);
        $this->assertSame(2, substr_count($html, 'No hooks recorded on this day.'));
        $this->assertSame(1, substr_count($html, 'No external requests recorded on this day.'));
        $this->assertSame(2, substr_count($html, 'One of the two days has nothing recorded to compare.'));
        $this->assertStringContainsString('>https://cdn.example.test/<', $html);
    }
}
