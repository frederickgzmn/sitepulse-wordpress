<?php
/**
 * Performance history: the slowest hooks and external requests of each day, kept for 30 days.
 *
 * Once an hour, at the end of a request, the five slowest hook callbacks and the five slowest
 * external requests of the last 24 hours are compared with what is stored for the current UTC
 * day, and the day keeps its worst hour. The figures come from the 24-hour views of the profiler
 * and the request tracker, never from lifetime totals. Both histories stay in this site's
 * database and are not sent anywhere.
 *
 * The option names and the stored format are those of the discontinued SitePulse Pro plugin, so a
 * site that moves from it keeps the history it already has.
 *
 * @package SitePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Sitepulse_Performance_History
 */
class Sitepulse_Performance_History {

	/**
	 * Option with the slowest external requests of each day.
	 *
	 * @var string
	 */
	const REQUESTS_OPTION = 'sitepulse_top_api_history';

	/**
	 * Option with the slowest hook callbacks of each day.
	 *
	 * @var string
	 */
	const HOOKS_OPTION = 'sitepulse_top_hooks_history';

	/**
	 * Transient set while this hour's figures are already recorded.
	 *
	 * @var string
	 */
	const RECORDED_TRANSIENT = 'sitepulse_history_recorded';

	/**
	 * Days of history kept, today included.
	 *
	 * @var int
	 */
	const RETENTION_DAYS = 30;

	/**
	 * Entries kept for a day.
	 *
	 * @var int
	 */
	const TOP = 5;

	/**
	 * Record at the end of the request, after the profiler and the request tracker stored theirs.
	 */
	public static function init() {
		add_action( 'shutdown', array( __CLASS__, 'maybe_record' ), 999 );
	}

	/**
	 * Record the day's figures at most once an hour.
	 */
	public static function maybe_record() {
		// A page analysis measures one page load on its own: it says nothing about the day.
		if ( Sitepulse_Page_Tracker::is_analysis_request() || false !== get_transient( self::RECORDED_TRANSIENT ) ) {
			return;
		}

		set_transient( self::RECORDED_TRANSIENT, 1, HOUR_IN_SECONDS );
		self::record();
	}

	/**
	 * Compare the slowest hooks and requests of the last 24 hours with today's entry and keep the worse.
	 */
	public static function record() {
		$today = gmdate( 'Y-m-d' );

		$requests = self::slowest_requests();
		self::keep_worst( self::REQUESTS_OPTION, $today, $requests ? $requests[0]['elapsed'] : 0.0, $requests );

		$hooks = self::slowest_hooks();
		self::keep_worst( self::HOOKS_OPTION, $today, $hooks ? $hooks[0]['time'] : 0.0, $hooks );
	}

	/**
	 * The slowest external requests of each kept day, newest day first.
	 *
	 * @return array Date (Y-m-d, UTC) => array( 'max_time' => seconds, 'top_5' => entries ).
	 */
	public static function requests() {
		return self::read( self::REQUESTS_OPTION );
	}

	/**
	 * The slowest hook callbacks of each kept day, newest day first.
	 *
	 * @return array Date (Y-m-d, UTC) => array( 'max_time' => seconds, 'top_5' => entries ).
	 */
	public static function hooks() {
		return self::read( self::HOOKS_OPTION );
	}

	/**
	 * What the history view shows: every kept day, and two days side by side when there are two.
	 *
	 * @param array $query The request's query arguments: sp_date_a and sp_date_b choose the days to compare.
	 * @return array 'days' (date => label, hooks, requests), newest first, and 'compare' (null with fewer than two days).
	 */
	public static function view( array $query = array() ) {
		$requests = self::requests();
		$hooks    = self::hooks();
		$dates    = array_values( array_unique( array_merge( array_keys( $requests ), array_keys( $hooks ) ) ) );
		rsort( $dates );

		$today   = gmdate( 'Y-m-d' );
		$nothing = array(
			'max_time' => 0.0,
			'top_5'    => array(),
		);
		$days    = array();
		foreach ( $dates as $date ) {
			$days[ $date ] = array(
				// The stored days are UTC days: name them without moving them into the site's timezone.
				'label'    => $date === $today ? __( 'Today', 'sitepulse' ) : wp_date( 'M j', strtotime( $date . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) ),
				'hooks'    => isset( $hooks[ $date ] ) ? $hooks[ $date ] : $nothing,
				'requests' => isset( $requests[ $date ] ) ? $requests[ $date ] : $nothing,
			);
		}

		$compare = null;
		if ( count( $dates ) >= 2 ) {
			$day     = self::chosen_date( $query, 'sp_date_a', $dates, $dates[0] );
			$other   = self::chosen_date( $query, 'sp_date_b', $dates, $dates[1] );
			$compare = array(
				'a'        => $day,
				'b'        => $other,
				'hooks'    => self::change( $days[ $day ]['hooks']['max_time'], $days[ $other ]['hooks']['max_time'] ),
				'requests' => self::change( $days[ $day ]['requests']['max_time'], $days[ $other ]['requests']['max_time'] ),
			);
		}

		return array(
			'days'    => $days,
			'compare' => $compare,
		);
	}

	/**
	 * Say how a day's slowest time compares with another day's.
	 *
	 * @param array  $change What view() gives under 'hooks' or 'requests' of 'compare'.
	 * @param string $day    Name of the day.
	 * @param string $other  Name of the day it is compared with.
	 * @return string
	 */
	public static function change_text( array $change, $day, $other ) {
		if ( 'slower' === $change['direction'] ) {
			/* translators: 1: a day, 2: a percentage, 3: the day it is compared with */
			return sprintf( __( '%1$s was %2$d%% slower than %3$s.', 'sitepulse' ), $day, $change['percent'], $other );
		}
		if ( 'faster' === $change['direction'] ) {
			/* translators: 1: a day, 2: a percentage, 3: the day it is compared with */
			return sprintf( __( '%1$s was %2$d%% faster than %3$s.', 'sitepulse' ), $day, $change['percent'], $other );
		}
		if ( 'same' === $change['direction'] ) {
			/* translators: 1: a day, 2: the day it is compared with */
			return sprintf( __( '%1$s and %2$s were about the same.', 'sitepulse' ), $day, $other );
		}

		return __( 'One of the two days has nothing recorded to compare.', 'sitepulse' );
	}

	/**
	 * Name a stored hook entry: where it comes from, its callback and its hook.
	 *
	 * @param array $entry A 'top_5' entry of hooks().
	 * @return string
	 */
	public static function hook_label( array $entry ) {
		$callback = self::text( isset( $entry['sig'] ) ? $entry['sig'] : '' );
		$hook     = self::text( isset( $entry['hook'] ) ? $entry['hook'] : '' );
		$source   = self::text( isset( $entry['source'] ) ? $entry['source'] : '' );

		$hook  = '' !== $hook ? $hook : __( 'unknown hook', 'sitepulse' );
		$label = '' !== $callback ? $callback . ' (' . $hook . ')' : $hook;

		return '' !== $source ? $source . ': ' . $label : $label;
	}

	/**
	 * Name a stored request entry: what made it and where it went, without sensitive query arguments.
	 *
	 * @param array $entry A 'top_5' entry of requests().
	 * @return string
	 */
	public static function request_label( array $entry ) {
		$url    = Sitepulse_Utils::redact_url_query( self::text( isset( $entry['url'] ) ? $entry['url'] : '' ) );
		$origin = self::text( isset( $entry['origin'] ) ? $entry['origin'] : '' );

		$url = '' !== $url ? $url : __( 'unknown address', 'sitepulse' );

		return '' !== $origin ? $origin . ': ' . $url : $url;
	}

	/**
	 * The five slowest external requests of the last 24 hours, slowest first.
	 *
	 * @return array
	 */
	private static function slowest_requests() {
		$events = Sitepulse_CurLoader::get_recent_events();
		usort(
			$events,
			static function ( $a, $b ) {
				return (float) $b['elapsed'] <=> (float) $a['elapsed'];
			}
		);

		$slowest = array();
		foreach ( array_slice( $events, 0, self::TOP ) as $event ) {
			$slowest[] = array(
				'url'     => Sitepulse_Utils::redact_url_query( self::text( $event['url'] ) ),
				'elapsed' => round( (float) $event['elapsed'], 4 ),
				'code'    => (int) $event['code'],
				'origin'  => self::text( $event['origin'] ),
			);
		}

		return $slowest;
	}

	/**
	 * The five hook callbacks that cost most per page load in the last 24 hours, slowest first.
	 *
	 * @return array
	 */
	private static function slowest_hooks() {
		$slowest = array();
		// The profiler ranks its 24-hour figures by a callback's own time per page load.
		foreach ( array_slice( Sitepulse_Profiler::get_recent_stats(), 0, self::TOP ) as $stat ) {
			$slowest[] = array(
				'hook'     => self::text( isset( $stat['hook'] ) ? $stat['hook'] : '' ),
				'priority' => (int) ( isset( $stat['priority'] ) ? $stat['priority'] : 0 ),
				'time'     => round( (float) $stat['load_ms'] / 1000, 4 ),
				'sig'      => self::text( isset( $stat['sig'] ) ? $stat['sig'] : '' ),
				'source'   => self::text( isset( $stat['source'] ) ? $stat['source'] : '' ),
			);
		}

		return $slowest;
	}

	/**
	 * Store today's entry when it is worse than what the day already has, and drop expired days.
	 *
	 * @param string $option  History option.
	 * @param string $today   Today's date (Y-m-d, UTC).
	 * @param float  $worst   The slowest time now, in seconds.
	 * @param array  $slowest The entries behind it.
	 */
	private static function keep_worst( $option, $today, $worst, array $slowest ) {
		$history = self::read( $option );

		if ( $worst > ( isset( $history[ $today ] ) ? $history[ $today ]['max_time'] : 0.0 ) ) {
			$history[ $today ] = array(
				'max_time' => (float) $worst,
				'top_5'    => $slowest,
			);
			krsort( $history );
		}

		// Write only what changed: a new worst, or days that expired.
		if ( get_option( $option, array() ) !== $history ) {
			update_option( $option, $history, false );
		}
	}

	/**
	 * A stored history without expired days and without anything that is not a day's entry.
	 *
	 * @param string $option History option.
	 * @return array Date => array( 'max_time' => float, 'top_5' => array ), newest first.
	 */
	private static function read( $option ) {
		$history = get_option( $option, array() );
		if ( ! is_array( $history ) ) {
			return array();
		}

		$oldest = gmdate( 'Y-m-d', time() - ( self::RETENTION_DAYS - 1 ) * DAY_IN_SECONDS );
		$days   = array();
		foreach ( $history as $date => $day ) {
			if ( ! is_string( $date ) || 1 !== preg_match( '/\A\d{4}-\d{2}-\d{2}\z/', $date ) || $date < $oldest || ! is_array( $day ) ) {
				continue;
			}

			$days[ $date ] = array(
				'max_time' => isset( $day['max_time'] ) && is_numeric( $day['max_time'] ) ? (float) $day['max_time'] : 0.0,
				'top_5'    => isset( $day['top_5'] ) && is_array( $day['top_5'] ) ? array_values( array_filter( $day['top_5'], 'is_array' ) ) : array(),
			);
		}
		krsort( $days );

		return $days;
	}

	/**
	 * The day a request chose to compare, when it is one of the kept days.
	 *
	 * @param array  $query   Query arguments.
	 * @param string $key     Name of the argument.
	 * @param array  $dates   Kept days.
	 * @param string $default Day to use otherwise.
	 * @return string
	 */
	private static function chosen_date( array $query, $key, array $dates, $default ) {
		$date = isset( $query[ $key ] ) && is_string( $query[ $key ] ) ? sanitize_text_field( wp_unslash( $query[ $key ] ) ) : '';

		return in_array( $date, $dates, true ) ? $date : $default;
	}

	/**
	 * How a day's slowest time compares with another day's.
	 *
	 * @param float $time  Seconds on the day.
	 * @param float $other Seconds on the day it is compared with.
	 * @return array 'direction' (slower, faster, same or unknown) and 'percent'.
	 */
	private static function change( $time, $other ) {
		if ( $time <= 0.0 || $other <= 0.0 ) {
			return array(
				'direction' => 'unknown',
				'percent'   => 0,
			);
		}

		$percent = (int) round( ( $time - $other ) / $other * 100 );
		if ( 0 === $percent ) {
			return array(
				'direction' => 'same',
				'percent'   => 0,
			);
		}

		return array(
			'direction' => $percent > 0 ? 'slower' : 'faster',
			'percent'   => abs( $percent ),
		);
	}

	/**
	 * A stored value as text; anything that is not text or a number reads as empty.
	 *
	 * @param mixed $value Stored value.
	 * @return string
	 */
	private static function text( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
