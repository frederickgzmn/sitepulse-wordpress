<?php
/** Boundaries of the Database Queries monitor: WordPress's opcode-cache reset and a database object that carries the collector. */
if (!function_exists('wp_opcache_invalidate')) {
    function wp_opcache_invalidate($filepath, $force = false) { Sitepulse_Test_WP::$cache_deletes[] = array($filepath, 'opcache'); return true; }
}

/** What $wpdb is while a query collector is loaded: it hands back the record the test gives it. */
final class Sitepulse_Test_Query_Capture_DB {
    public $capture;
    public $started = 0;
    public $stopped = 0;

    /** @param array $queries SQL, seconds and caller of each query the page load ran. */
    public function __construct(array $queries = array(), $active = true) {
        $seconds = array_map(static function ($query) { return is_array($query) && isset($query[1]) && is_numeric($query[1]) ? (float) $query[1] : 0.0; }, $queries);
        $this->capture = array(
            'active' => $active, 'queries' => $queries, 'total_queries' => count($queries), 'total_time' => (float) array_sum($seconds),
            'truncated' => false, 'dropped_queries' => 0, 'timing_scope' => 'wordpress_query_call',
        );
    }

    public function sitepulse_start_query_capture() { $this->started++; $this->capture['active'] = true; }
    public function sitepulse_stop_query_capture() { $this->stopped++; $this->capture['active'] = false; }
    public function sitepulse_get_query_capture() { return $this->capture; }
    public function db_version() { return '8.0.36'; }
}
