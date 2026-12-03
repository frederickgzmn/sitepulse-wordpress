<?php
/**
 * Plugin Name: SitePulse Database Queries (drop-in)
 * Description: Lets SitePulse time database queries while its Database Queries monitor is on. SitePulse installs and removes this file.
 * SitePulse-Managed-Database: sitepulse-db-v1
 *
 * WordPress loads wp-content/db.php before it connects to the database. SitePulse copies this file
 * there while its Database Queries monitor is turned on, and removes the copy when the monitor is
 * turned off and when SitePulse is deactivated or deleted.
 *
 * The file keeps WordPress's own database class and adds a record of query timings that is held in
 * memory, is limited in size and stays off until SitePulse starts it for a page load it may
 * measure. Nothing is stored or sent from here, and no SitePulse file is needed to load it.
 *
 * @package SitePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// WordPress loads its database class before this file. Without it there is nothing to extend.
if ( ! class_exists( 'wpdb', false ) ) {
	return;
}

if ( ! class_exists( 'Sitepulse_DB', false ) ) {
	/**
	 * WordPress's database class with a bounded record of the queries of one page load.
	 */
	class Sitepulse_DB extends wpdb {

		/**
		 * Queries kept for one page load; later ones are only counted.
		 */
		const SITEPULSE_MAX_QUERIES = 2000;

		/**
		 * Memory the kept queries may take, in bytes.
		 */
		const SITEPULSE_MAX_BYTES = 1048576;

		/**
		 * Whether SitePulse started recording for this page load.
		 *
		 * @var bool
		 */
		private $sitepulse_capture_active = false;

		/**
		 * Kept queries: SQL, seconds, caller.
		 *
		 * @var array
		 */
		private $sitepulse_queries = array();

		/**
		 * Queries run while recording.
		 *
		 * @var int
		 */
		private $sitepulse_query_count = 0;

		/**
		 * Seconds those queries took, each without the queries it ran inside itself.
		 *
		 * @var float
		 */
		private $sitepulse_query_time = 0.0;

		/**
		 * Estimated memory of the kept queries, in bytes.
		 *
		 * @var int
		 */
		private $sitepulse_query_bytes = 0;

		/**
		 * Queries that were counted but not kept.
		 *
		 * @var int
		 */
		private $sitepulse_dropped_queries = 0;

		/**
		 * One frame per query call in progress, so a query run inside another is not timed twice.
		 *
		 * @var array
		 */
		private $sitepulse_query_frames = array();

		/**
		 * Start recording this page load. A recording already in progress is kept.
		 */
		public function sitepulse_start_query_capture() {
			if ( $this->sitepulse_capture_active ) {
				return;
			}
			$this->sitepulse_queries         = array();
			$this->sitepulse_query_count     = 0;
			$this->sitepulse_query_time      = 0.0;
			$this->sitepulse_query_bytes     = 0;
			$this->sitepulse_dropped_queries = 0;
			$this->sitepulse_capture_active  = true;
		}

		/**
		 * Stop recording. What was recorded so far stays readable.
		 */
		public function sitepulse_stop_query_capture() {
			$this->sitepulse_capture_active = false;
		}

		/**
		 * What was recorded: the kept queries and the totals of all of them.
		 *
		 * @return array Durations are in seconds and cover the whole query call: WordPress's filters and checks, the query and reading its result.
		 */
		public function sitepulse_get_query_capture() {
			return array(
				'active'          => $this->sitepulse_capture_active,
				'queries'         => $this->sitepulse_queries,
				'total_queries'   => $this->sitepulse_query_count,
				'total_time'      => $this->sitepulse_query_time,
				'truncated'       => $this->sitepulse_dropped_queries > 0,
				'dropped_queries' => $this->sitepulse_dropped_queries,
				'timing_scope'    => 'wordpress_query_call',
			);
		}

		/**
		 * The functions that led to the current query, as WordPress lists them, without this class's own steps.
		 *
		 * WordPress leaves its own database class out of the list; this keeps the list the same with
		 * this file in place, for SitePulse and for everything else that reads it (SAVEQUERIES).
		 *
		 * @return string Comma-separated list of calls.
		 */
		public function get_caller() {
			return implode( ', ', array_diff( explode( ', ', (string) parent::get_caller() ), array( __CLASS__ . '->query', __CLASS__ . '->get_caller' ) ) );
		}

		/**
		 * Run the query as WordPress does and, while recording, note how long it took.
		 *
		 * @param string $query SQL statement.
		 * @return int|bool What WordPress returns for the query.
		 */
		public function query( $query ) {
			if ( ! $this->sitepulse_capture_active ) {
				return parent::query( $query );
			}

			$started = hrtime( true );
			$before  = $this->num_queries;
			$depth   = count( $this->sitepulse_query_frames );

			$this->sitepulse_query_frames[] = array(
				'elapsed'  => 0.0,
				'executed' => 0,
			);

			try {
				return parent::query( $query );
			} finally {
				$elapsed  = ( hrtime( true ) - $started ) / 1e9;
				$frame    = array_pop( $this->sitepulse_query_frames );
				$executed = $this->num_queries - $before;

				try {
					// Queries run inside this call were counted on their own.
					if ( $executed > $frame['executed'] ) {
						$duration = max( 0.0, $elapsed - $frame['elapsed'] );
						$sql      = (string) $this->last_query;
						$bytes    = strlen( $sql ) + 512;

						++$this->sitepulse_query_count;
						$this->sitepulse_query_time += $duration;

						if ( count( $this->sitepulse_queries ) >= self::SITEPULSE_MAX_QUERIES || $this->sitepulse_query_bytes + $bytes > self::SITEPULSE_MAX_BYTES ) {
							++$this->sitepulse_dropped_queries;
						} else {
							$caller = $this->get_caller();
							$bytes += strlen( $caller );

							if ( $this->sitepulse_query_bytes + $bytes > self::SITEPULSE_MAX_BYTES ) {
								++$this->sitepulse_dropped_queries;
							} else {
								$this->sitepulse_queries[]    = array( $sql, $duration, $caller );
								$this->sitepulse_query_bytes += $bytes;
							}
						}
					}
				} catch ( Throwable $error ) {
					// Measuring must never replace a query's result or its error.
					$this->sitepulse_capture_active = false;
					++$this->sitepulse_dropped_queries;
				}

				if ( $depth > 0 ) {
					// The query that ran this one leaves out the time spent here, measuring included.
					$this->sitepulse_query_frames[ $depth - 1 ]['elapsed']  += ( hrtime( true ) - $started ) / 1e9;
					$this->sitepulse_query_frames[ $depth - 1 ]['executed'] += $executed;
				}
			}
		}
	}
}

// WordPress creates its database object after this file returns. One that is already there is kept.
if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new Sitepulse_DB( defined( 'DB_USER' ) ? DB_USER : '', defined( 'DB_PASSWORD' ) ? DB_PASSWORD : '', defined( 'DB_NAME' ) ? DB_NAME : '', defined( 'DB_HOST' ) ? DB_HOST : '' );
}

// End of the SitePulse database query collector.
