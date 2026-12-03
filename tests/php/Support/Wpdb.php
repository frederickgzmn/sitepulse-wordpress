<?php
/**
 * WordPress's database class, as far as a wp-content/db.php drop-in meets it: a query "runs" by being counted.
 * Only fresh processes that load the drop-in define it (see fixtures/sql-monitor.php).
 */
class wpdb {
    public $num_queries = 0;
    public $last_query = '';
    public $credentials;
    /** Query => the queries WordPress runs inside it first, as its character-set checks do. */
    public $nested = array();
    /** Query => microseconds it takes. */
    public $sleeps = array();
    /** Query => message of the error it ends with. */
    public $throws = array();
    /** WordPress's call list for a query: it leaves out its own class, not the collector's steps. */
    public $caller = "require('wp-blog-header.php'), WP_Query->get_posts, Sitepulse_DB->query, Sitepulse_DB->get_caller";
    /** Query => another call list for it; "!" for a call list that cannot be made. */
    public $callers = array();

    public function __construct($dbuser, $dbpassword, $dbname, $dbhost) { $this->credentials = array($dbuser, $dbpassword, $dbname, $dbhost); }

    public function query($query) {
        // WordPress runs nothing for an empty query.
        if ($query === '') { return false; }
        foreach ($this->nested[$query] ?? array() as $inner) { $this->query($inner); }
        if (isset($this->throws[$query])) { throw new RuntimeException($this->throws[$query]); }
        if (isset($this->sleeps[$query])) { usleep($this->sleeps[$query]); }
        $this->last_query = $query;
        $this->num_queries++;
        return 1;
    }

    public function get_caller() {
        $caller = $this->callers[$this->last_query] ?? $this->caller;
        if ($caller === '!') { throw new RuntimeException('No call list.'); }
        return $caller;
    }
}
