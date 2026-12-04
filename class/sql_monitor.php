<?php
/**
 * Database Queries monitor: slow and repeated database queries, page load by page load.
 *
 * Off until an administrator turns it on. While it is on, SitePulse's query collector (see
 * Sitepulse_Query_Collector) times the queries of wp-admin pages opened by an administrator
 * and of Page Analysis runs, and at the end of such a page load this class keeps a bounded
 * sample: how many queries ran and how long they took, up to 20 slow queries and up to 10 groups
 * of repeated queries. Of a query only the kind of statement, its duration and the code that ran
 * it are kept: table names and values are left out, because they can hold personal data. The last
 * 50 page loads stay in this site's database and are not sent anywhere.
 *
 * The option name and the stored format are those of the discontinued SitePulse Pro plugin, so a
 * site that moves from it keeps the page loads it already recorded.
 *
 * @package SitePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/query_collector.php';

/**
 * Class Sitepulse_Sql_Monitor
 */
class Sitepulse_Sql_Monitor {

	/**
	 * Option with the recorded page loads, newest first.
	 *
	 * @var string
	 */
	const HISTORY_OPTION = 'sitepulse_pro_sql_queries';

	/**
	 * Page loads kept.
	 *
	 * @var int
	 */
	const MAX_HISTORY_SIZE = 50;

	/**
	 * Seconds from which a query counts as slow.
	 *
	 * @var float
	 */
	const SLOW_SECONDS = 0.1;

	/**
	 * Slow queries kept for a page load.
	 *
	 * @var int
	 */
	const MAX_SLOW_QUERIES = 20;

	/**
	 * Groups of repeated queries kept for a page load.
	 *
	 * @var int
	 */
	const MAX_DUPLICATES = 10;

	/**
	 * Page loads listed on the Database Queries page.
	 *
	 * @var int
	 */
	const SHOWN_REQUESTS = 20;

	/**
	 * Slow queries and groups of repeated queries listed on the Database Queries page.
	 *
	 * @var int
	 */
	const SHOWN_ROWS = 30;

	/**
	 * admin-post action and nonce action of the page's buttons.
	 *
	 * @var string
	 */
	const ACTION = 'sitepulse_sql_monitor';

	/**
	 * Register the page's buttons and, while the monitor is on, the recording itself.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_action' ) );
		// WordPress fires this when SitePulse is deactivated.
		add_action( 'deactivate_' . plugin_basename( SITEPULSE_PLUGIN_FILE ), array( __CLASS__, 'on_deactivation' ) );

		if ( ! Sitepulse_Query_Collector::is_enabled() ) {
			return;
		}

		// The current user is known from here on.
		add_action( 'init', array( 'Sitepulse_Query_Collector', 'maybe_start' ), 0 );
		add_action( 'admin_init', array( 'Sitepulse_Query_Collector', 'maybe_sync_dropin' ) );
		add_action( 'shutdown', array( __CLASS__, 'analyze_and_capture' ), 999 );
	}

	/**
	 * Address of the Database Queries page.
	 *
	 * @return string
	 */
	public static function view_url() {
		return admin_url( 'admin.php?page=wpsp_sitepulse&sp_view=sql-monitor' );
	}

	/**
	 * Handle the page's buttons: turn the monitor on or off, or delete what was recorded.
	 */
	public static function handle_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitepulse' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$do     = isset( $_POST['sp_sql_do'] ) && is_string( $_POST['sp_sql_do'] ) ? sanitize_key( wp_unslash( $_POST['sp_sql_do'] ) ) : '';
		$notice = '';

		if ( 'enable' === $do ) {
			$notice = self::enable();
		} elseif ( 'disable' === $do ) {
			$notice = self::disable() ? 'disabled' : 'file_left';
		} elseif ( 'clear' === $do ) {
			self::clear_queries();
			$notice = 'cleared';
		}

		wp_safe_redirect( add_query_arg( 'sp_sql_notice', $notice, self::view_url() ) );
		exit;
	}

	/**
	 * Turn the monitor on: install the query collector, then remember the choice.
	 *
	 * @return string "enabled", or the code of the error that kept the collector from being installed.
	 */
	public static function enable() {
		$installed = Sitepulse_Query_Collector::install_dropin();
		if ( is_wp_error( $installed ) ) {
			return $installed->get_error_code();
		}

		update_option( Sitepulse_Query_Collector::ENABLED_OPTION, 1 );
		delete_transient( Sitepulse_Query_Collector::RETRY_TRANSIENT );

		return 'enabled';
	}

	/**
	 * Turn the monitor off: stop recording and remove SitePulse's query collector. Recorded page loads are kept.
	 *
	 * @return bool False when SitePulse's file is still in the wp-content folder.
	 */
	public static function disable() {
		// A monitor that was never on has no choice to store: deactivating SitePulse then leaves no option behind.
		if ( Sitepulse_Query_Collector::is_enabled() ) {
			update_option( Sitepulse_Query_Collector::ENABLED_OPTION, 0 );
		}
		delete_transient( Sitepulse_Query_Collector::RETRY_TRANSIENT );
		Sitepulse_Query_Collector::stop();

		return Sitepulse_Query_Collector::remove_dropin();
	}

	/**
	 * SitePulse is being deactivated: keep nothing of this page load and turn query monitoring off,
	 * which stops recording and removes SitePulse's query collector.
	 *
	 * Activating SitePulse again writes no file by itself: an administrator turns query monitoring
	 * on again, on the page that says what is written.
	 */
	public static function on_deactivation() {
		remove_action( 'shutdown', array( __CLASS__, 'analyze_and_capture' ), 999 );
		self::disable();
	}

	/**
	 * At the end of a recorded page load, keep its totals, its slow queries and its repeated queries.
	 */
	public static function analyze_and_capture() {
		if ( ! Sitepulse_Query_Collector::is_enabled() ) {
			return;
		}

		$snapshot = Sitepulse_Query_Collector::get_snapshot();
		if ( ! $snapshot['available'] || 0 === $snapshot['total_queries'] ) {
			return;
		}

		$slow    = array();
		$groups  = array();
		$slowest = null;

		foreach ( $snapshot['queries'] as $query ) {
			if ( ! is_array( $query ) || count( $query ) < 3 ) {
				continue;
			}

			$query   = array_values( $query );
			$sql     = is_string( $query[0] ) ? $query[0] : '';
			$elapsed = is_numeric( $query[1] ) ? (float) $query[1] : 0.0;
			$row     = array(
				'sql'   => self::redact_sql( $sql ),
				'time'  => $elapsed,
				'stack' => self::format_caller( is_string( $query[2] ) ? $query[2] : '' ),
				'type'  => self::query_type( $sql ),
			);

			if ( null === $slowest || $elapsed > $slowest['time'] ) {
				$slowest = $row;
			}
			if ( $elapsed > self::SLOW_SECONDS ) {
				$slow[] = $row;
			}

			// The same statement with the same values, run again.
			$hash = md5( $sql );
			if ( ! isset( $groups[ $hash ] ) ) {
				$groups[ $hash ] = array(
					'sql'        => $row['sql'],
					'count'      => 0,
					'total_time' => 0.0,
					'stack'      => $row['stack'],
				);
			}
			++$groups[ $hash ]['count'];
			$groups[ $hash ]['total_time'] += $elapsed;
		}

		$slow_count = count( $slow );
		if ( 0 === $slow_count && null !== $slowest ) {
			// A page load without slow queries keeps its slowest one, so there is something to tell it by.
			$slow[] = $slowest;
		}

		$duplicates = array();
		$notable    = $slow_count > 0;
		foreach ( $groups as $group ) {
			if ( $group['count'] > 1 ) {
				$duplicates[] = $group;
				$notable      = $notable || $group['count'] > 5 || $group['total_time'] > 0.05;
			}
		}

		// Without anything notable, only wp-admin screens are kept: background requests would crowd them out.
		if ( ! $notable && ( ! is_admin() || wp_doing_ajax() ) ) {
			return;
		}

		usort( $slow, static function ( $a, $b ) {
			return $b['time'] <=> $a['time'];
		} );
		usort( $duplicates, static function ( $a, $b ) {
			return $b['total_time'] <=> $a['total_time'];
		} );

		$now   = time();
		$entry = array(
			'timestamp'             => $now + (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ),
			'timestamp_gmt'         => $now,
			'url'                   => self::current_path(),
			'total_queries'         => $snapshot['total_queries'],
			'total_time'            => $snapshot['total_time'],
			'truncated'             => $snapshot['truncated'],
			'dropped_queries'       => $snapshot['dropped_queries'],
			'timing_scope'          => $snapshot['timing_scope'],
			'slow_query_count'      => $slow_count,
			'duplicate_query_count' => count( $duplicates ),
			'slow_queries'          => array_slice( $slow, 0, self::MAX_SLOW_QUERIES ),
			'duplicates'            => array_slice( $duplicates, 0, self::MAX_DUPLICATES ),
		);

		// When the collector reached its limit, the counts are no totals: leave them out.
		if ( $snapshot['truncated'] ) {
			unset( $entry['slow_query_count'], $entry['duplicate_query_count'] );
		}

		$history = get_option( self::HISTORY_OPTION, array() );
		$history = is_array( $history ) ? $history : array();
		array_unshift( $history, $entry );

		// Read on its own page only, so WordPress need not load it on every request.
		update_option( self::HISTORY_OPTION, array_slice( $history, 0, self::MAX_HISTORY_SIZE ), false );
	}

	/**
	 * The recorded page loads, newest first.
	 *
	 * @param int $limit How many to return.
	 * @return array
	 */
	public static function get_queries( $limit = 25 ) {
		$history = get_option( self::HISTORY_OPTION, array() );
		if ( ! is_array( $history ) ) {
			return array();
		}

		return array_slice( array_values( array_filter( $history, 'is_array' ) ), 0, max( 0, (int) $limit ) );
	}

	/**
	 * Delete the recorded page loads.
	 */
	public static function clear_queries() {
		delete_option( self::HISTORY_OPTION );
	}

	/**
	 * What the Database Queries page shows.
	 *
	 * @param array $query The request's query arguments: sp_sql_notice names the outcome of a button.
	 * @return array 'status', 'state' (on, off or unavailable), 'buttons' (what to do => label), 'notice' (null or type and text), 'statistics', 'partial', 'requests', 'slow' and 'repeated'.
	 */
	public static function view( array $query = array() ) {
		$requests = array();
		$slow     = array();
		$repeated = array();
		$partial  = false;
		$totals   = array(
			'queries'  => 0,
			'time'     => 0.0,
			'slow'     => 0,
			'repeated' => 0,
		);

		foreach ( self::get_queries( self::MAX_HISTORY_SIZE ) as $entry ) {
			$time    = self::number( $entry, 'timestamp_gmt' ) > 0 ? self::number( $entry, 'timestamp_gmt' ) : self::number( $entry, 'timestamp' );
			$request = array(
				'when'     => $time > 0 ? (string) wp_date( 'M j, H:i', (int) $time ) : '',
				'url'      => self::text( $entry, 'url' ),
				'queries'  => (int) self::number( $entry, 'total_queries' ),
				'time'     => self::number( $entry, 'total_time' ),
				'partial'  => ! empty( $entry['truncated'] ),
				'slow'     => 0,
				'repeated' => 0,
				'slowest'  => null,
			);

			foreach ( self::rows( $entry, 'slow_queries' ) as $row ) {
				$item = array(
					'type'   => self::query_type( self::text( $row, 'sql' ) ),
					'caller' => self::text( $row, 'stack' ),
					'time'   => self::number( $row, 'time' ),
					'when'   => $request['when'],
					'url'    => $request['url'],
				);

				if ( null === $request['slowest'] || $item['time'] > $request['slowest']['time'] ) {
					$request['slowest'] = $item;
				}
				// A page load without slow queries keeps its slowest one: that one is no slow query.
				if ( $item['time'] > self::SLOW_SECONDS ) {
					$slow[] = $item;
					++$request['slow'];
				}
			}

			foreach ( self::rows( $entry, 'duplicates' ) as $row ) {
				$repeated[] = array(
					'type'   => self::query_type( self::text( $row, 'sql' ) ),
					'caller' => self::text( $row, 'stack' ),
					'count'  => (int) self::number( $row, 'count' ),
					'time'   => self::number( $row, 'total_time' ),
					'when'   => $request['when'],
					'url'    => $request['url'],
				);
				++$request['repeated'];
			}

			// The page load's own counts cover all of its queries; the kept rows are only the worst of them.
			$request['slow']     = max( $request['slow'], (int) self::number( $entry, 'slow_query_count' ) );
			$request['repeated'] = max( $request['repeated'], (int) self::number( $entry, 'duplicate_query_count' ) );

			$totals['queries']  += $request['queries'];
			$totals['time']     += $request['time'];
			$totals['slow']     += $request['slow'];
			$totals['repeated'] += $request['repeated'];
			$partial             = $partial || $request['partial'];
			$requests[]          = $request;
		}

		usort( $slow, static function ( $a, $b ) {
			return $b['time'] <=> $a['time'];
		} );
		usort( $repeated, static function ( $a, $b ) {
			return array( $b['count'], $b['time'] ) <=> array( $a['count'], $a['time'] );
		} );

		$status = Sitepulse_Query_Collector::get_status();
		$state  = $status['enabled'] ? 'on' : 'off';
		$count  = count( $requests );

		// The monitor can always be turned off; it can be turned on unless another plugin's file is in the way.
		$buttons = array();
		if ( $status['enabled'] ) {
			$buttons['disable'] = __( 'Turn off query monitoring', 'sitepulse' );
		} elseif ( 'conflict' !== $status['reason'] ) {
			$buttons['enable'] = __( 'Turn on query monitoring', 'sitepulse' );
		}
		if ( $count > 0 ) {
			$buttons['clear'] = __( 'Delete the recorded page loads', 'sitepulse' );
		}

		return array(
			'status'     => $status,
			'state'      => 'conflict' === $status['reason'] ? 'unavailable' : $state,
			'buttons'    => $buttons,
			'notice'     => self::notice( isset( $query['sp_sql_notice'] ) && is_string( $query['sp_sql_notice'] ) ? $query['sp_sql_notice'] : '' ),
			'statistics' => array(
				'requests'    => $count,
				'avg_queries' => $count > 0 ? (int) round( $totals['queries'] / $count ) : 0,
				'avg_time'    => $count > 0 ? $totals['time'] / $count : 0.0,
				'slow'        => $totals['slow'],
				'repeated'    => $totals['repeated'],
			),
			'partial'    => $partial,
			'requests'   => array_slice( $requests, 0, self::SHOWN_REQUESTS ),
			'slow'       => array_slice( $slow, 0, self::SHOWN_ROWS ),
			'repeated'   => array_slice( $repeated, 0, self::SHOWN_ROWS ),
		);
	}

	/**
	 * What to tell the administrator after a button of the page was used.
	 *
	 * @param string $code Outcome named in the page's address.
	 * @return array|null 'type' (success, warning or danger) and 'text', or null for an unknown outcome.
	 */
	private static function notice( $code ) {
		$notices = array(
			'enabled'   => array( 'success', __( 'Query monitoring is on. SitePulse added the file wp-content/db.php, and recording starts with the next page you open.', 'sitepulse' ) ),
			'disabled'  => array( 'success', __( 'Query monitoring is off, and SitePulse removed its file wp-content/db.php. The recorded page loads stay until you delete them.', 'sitepulse' ) ),
			'cleared'   => array( 'success', __( 'The recorded page loads were deleted.', 'sitepulse' ) ),
			'file_left' => array( 'warning', __( 'Query monitoring is off, but SitePulse could not remove its file wp-content/db.php.', 'sitepulse' ) ),
		);

		foreach ( array( 'db_dropin_conflict', 'db_dropin_source_missing', 'db_dropin_not_writable' ) as $error ) {
			$notices[ $error ] = array( 'danger', Sitepulse_Query_Collector::error( $error )->get_error_message() );
		}

		if ( ! isset( $notices[ $code ] ) ) {
			return null;
		}

		return array(
			'type' => $notices[ $code ][0],
			'text' => $notices[ $code ][1],
		);
	}

	/**
	 * The kind of statement, and nothing else of it.
	 *
	 * @param string $sql SQL statement.
	 * @return string SELECT, INSERT, UPDATE and so on, or OTHER.
	 */
	private static function query_type( $sql ) {
		return preg_match( '/\A\s*(SELECT|INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|SHOW|SET|EXPLAIN|WITH)\b/i', $sql, $match ) ? strtoupper( $match[1] ) : 'OTHER';
	}

	/**
	 * What is kept of a statement: its kind. Table names and values can hold personal data.
	 *
	 * @param string $sql SQL statement.
	 * @return string
	 */
	private static function redact_sql( $sql ) {
		$type = self::query_type( $sql );

		return 'OTHER' === $type ? '[SQL omitted]' : $type . ' [values and identifiers omitted]';
	}

	/**
	 * The code that ran a query: a plugin's or theme's file when the call list names one, else the function nearest to the query.
	 *
	 * @param string $stack Comma-separated list of calls, as WordPress records it.
	 * @return string
	 */
	private static function format_caller( $stack ) {
		if ( '' === trim( $stack ) ) {
			return 'unknown';
		}

		$parts  = array_map( 'trim', explode( ',', $stack ) );
		$caller = end( $parts );
		foreach ( $parts as $part ) {
			if ( false !== strpos( $part, 'wp-content/plugins/' ) || false !== strpos( $part, 'wp-content/themes/' ) ) {
				$caller = $part;
				break;
			}
		}

		// A file and a line.
		if ( preg_match( '/([^\/\\\\]+\.php):(\d+)/', $caller, $matches ) ) {
			return $matches[1] . ':' . $matches[2];
		}

		// A function or a method, without its arguments.
		if ( preg_match( '/^([a-zA-Z_][a-zA-Z0-9_]*(?:::|->)?[a-zA-Z_][a-zA-Z0-9_]*)/', $caller, $matches ) ) {
			return $matches[1];
		}

		return strlen( $caller ) > 80 ? substr( $caller, 0, 80 ) . '...' : $caller;
	}

	/**
	 * The page that was loaded: its path and, of its query string, only the admin page or the AJAX action.
	 *
	 * @return string
	 */
	private static function current_path() {
		if ( wp_doing_ajax() ) {
			return 'admin-ajax.php' . self::request_name( 'action' );
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = wp_parse_url( $uri, PHP_URL_PATH );

		return ( is_string( $path ) ? substr( $path, 0, 255 ) : '' ) . self::request_name( 'page' );
	}

	/**
	 * One request argument that names a screen or an action, as "?name=value".
	 *
	 * @param string $name Argument name.
	 * @return string Empty when the request has no such argument.
	 */
	private static function request_name( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read to label the recorded page load; nothing is changed.
		$value = isset( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ? substr( sanitize_key( wp_unslash( $_REQUEST[ $name ] ) ), 0, 64 ) : '';

		return '' === $value ? '' : '?' . $name . '=' . $value;
	}

	/**
	 * The rows stored under a key of a recorded page load.
	 *
	 * @param array  $entry Recorded page load.
	 * @param string $key   slow_queries or duplicates.
	 * @return array
	 */
	private static function rows( array $entry, $key ) {
		return isset( $entry[ $key ] ) && is_array( $entry[ $key ] ) ? array_filter( $entry[ $key ], 'is_array' ) : array();
	}

	/**
	 * A stored number, never negative.
	 *
	 * @param array  $values Stored record.
	 * @param string $key    Its key.
	 * @return float Zero when the record has no number there.
	 */
	private static function number( array $values, $key ) {
		return isset( $values[ $key ] ) && is_numeric( $values[ $key ] ) ? max( 0.0, (float) $values[ $key ] ) : 0.0;
	}

	/**
	 * A stored text.
	 *
	 * @param array  $values Stored record.
	 * @param string $key    Its key.
	 * @return string Empty when the record has no text there.
	 */
	private static function text( array $values, $key ) {
		return isset( $values[ $key ] ) && is_string( $values[ $key ] ) ? $values[ $key ] : '';
	}
}
