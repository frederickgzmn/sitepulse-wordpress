<?php
/**
 * The database query collector behind the Database Queries monitor.
 *
 * WordPress loads the file wp-content/db.php before it connects to the database. While an
 * administrator has the monitor turned on, SitePulse keeps its own copy of inc/drop-ins/db.php
 * there: WordPress's database class with a bounded, in-memory record of query timings. This class
 * installs and removes that file, starts the record for the page loads SitePulse may measure and
 * reads it back.
 *
 * A wp-content/db.php that SitePulse did not write belongs to another plugin: it is never
 * replaced or deleted, and the monitor then reports itself as unavailable.
 *
 * @package SitePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Sitepulse_Query_Collector
 */
class Sitepulse_Query_Collector {

	/**
	 * Option that is on while an administrator has turned the monitor on. Off by default.
	 *
	 * @var string
	 */
	const ENABLED_OPTION = 'sitepulse_sql_monitor_enabled';

	/**
	 * Line in the header of wp-content/db.php that says the file is SitePulse's own.
	 *
	 * @var string
	 */
	const DROPIN_MARKER = 'SitePulse-Managed-Database: sitepulse-db-v1';

	/**
	 * Last line of the collector SitePulse ships. A copy without it was cut short and is never installed.
	 *
	 * @var string
	 */
	const DROPIN_END = '// End of the SitePulse database query collector.';

	/**
	 * Transient set for five minutes after the file could not be written, so SitePulse does not try on every page.
	 *
	 * @var string
	 */
	const RETRY_TRANSIENT = 'sitepulse_sql_dropin_retry';

	/**
	 * Whether an administrator has turned the monitor on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) get_option( self::ENABLED_OPTION, false );
	}

	/**
	 * Where WordPress looks for a database drop-in.
	 *
	 * @return string
	 */
	public static function dropin_path() {
		return WP_CONTENT_DIR . '/db.php';
	}

	/**
	 * Look at wp-content/db.php without following a symbolic link.
	 *
	 * @return array 'installed' (a file or link is there), 'owned' (it is SitePulse's own file), 'conflict' (it is someone else's).
	 */
	public static function get_dropin_status() {
		$path      = self::dropin_path();
		$installed = file_exists( $path ) || is_link( $path );
		$owned     = false;

		if ( $installed && ! is_link( $path ) && is_file( $path ) && is_readable( $path ) ) {
			$header = file_get_contents( $path, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			$owned  = is_string( $header ) && false !== strpos( $header, self::DROPIN_MARKER );
		}

		return array(
			'installed' => $installed,
			'owned'     => $owned,
			'conflict'  => $installed && ! $owned,
		);
	}

	/**
	 * Copy SitePulse's collector to wp-content/db.php, or refresh SitePulse's own copy there.
	 *
	 * The file is written beside its destination first and then moved into place, so WordPress
	 * never loads half a file, and the result is read back before it counts as installed.
	 *
	 * @return true|WP_Error True when wp-content/db.php is SitePulse's current collector.
	 */
	public static function install_dropin() {
		if ( self::get_dropin_status()['conflict'] ) {
			return self::error( 'db_dropin_conflict' );
		}

		$source   = SITEPULSE_PATH . 'inc/drop-ins/db.php';
		$contents = is_readable( $source ) ? (string) file_get_contents( $source ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		// WordPress loads wp-content/db.php before any plugin: a file that was cut short would stop the whole site.
		if ( false === strpos( $contents, self::DROPIN_MARKER ) || self::DROPIN_END !== substr( rtrim( $contents ), -strlen( self::DROPIN_END ) ) ) {
			return self::error( 'db_dropin_source_missing' );
		}

		if ( self::dropin_is( $contents ) ) {
			return true;
		}

		$filesystem = self::filesystem();
		if ( null === $filesystem ) {
			return self::error( 'db_dropin_not_writable' );
		}

		$destination = self::dropin_path();
		$staged      = $destination . '.sitepulse-' . strtolower( wp_generate_password( 12, false ) ) . '.tmp';

		if ( $filesystem->put_contents( $staged, $contents, FS_CHMOD_FILE ) ) {
			// Look again right before the file goes into place: a file of another plugin is never replaced.
			$status = self::get_dropin_status();
			if ( ! $status['conflict'] ) {
				$filesystem->move( $staged, $destination, $status['owned'] );
			}
		}

		if ( $filesystem->exists( $staged ) ) {
			$filesystem->delete( $staged );
		}

		if ( self::dropin_is( $contents ) ) {
			wp_opcache_invalidate( $destination, true );
			return true;
		}

		return self::error( self::get_dropin_status()['conflict'] ? 'db_dropin_conflict' : 'db_dropin_not_writable' );
	}

	/**
	 * Remove wp-content/db.php when, and only when, it is SitePulse's own file, and whatever an
	 * interrupted installation left beside it.
	 *
	 * @return bool True when none of SitePulse's files is left there.
	 */
	public static function remove_dropin() {
		$path = self::dropin_path();

		if ( self::get_dropin_status()['owned'] ) {
			// PHP must not go on loading a copy it compiled earlier.
			function_exists( 'wp_opcache_invalidate' ) && wp_opcache_invalidate( $path, true );
			wp_delete_file( $path );
		}

		foreach ( glob( $path . '.sitepulse-*.tmp' ) ?: array() as $staged ) {
			wp_delete_file( $staged );
		}

		return ! self::get_dropin_status()['owned'];
	}

	/**
	 * Put the collector back, or refresh it after an update, while an administrator has the monitor on.
	 *
	 * Runs when an administrator opens a wp-admin page, not for the background requests of one. After
	 * a failed attempt it waits five minutes.
	 *
	 * @return true|WP_Error|null Null when there was nothing to do or it is waiting.
	 */
	public static function maybe_sync_dropin() {
		// WordPress loads the plugin in a sandbox to check it after an edit or an update: change nothing then.
		if ( ! self::is_enabled() || wp_doing_ajax() || ! current_user_can( 'manage_options' ) || ( defined( 'WP_SANDBOX_SCRAPING' ) && WP_SANDBOX_SCRAPING ) || false !== get_transient( self::RETRY_TRANSIENT ) ) {
			return null;
		}

		$result = self::install_dropin();
		if ( is_wp_error( $result ) ) {
			set_transient( self::RETRY_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );
		}

		return $result;
	}

	/**
	 * Start recording this page load when the monitor is on, SitePulse's monitoring is not paused and the page load may be measured; stop otherwise.
	 */
	public static function maybe_start() {
		global $wpdb;

		if ( ! self::has_driver() ) {
			return;
		}

		if ( self::is_enabled() && ! Sitepulse_Monitoring::is_paused() && self::is_eligible_request() ) {
			$wpdb->sitepulse_start_query_capture();
			return;
		}

		$wpdb->sitepulse_stop_query_capture();
	}

	/**
	 * Stop recording this page load.
	 */
	public static function stop() {
		global $wpdb;

		if ( self::has_driver() ) {
			$wpdb->sitepulse_stop_query_capture();
		}
	}

	/**
	 * Page loads SitePulse records: wp-admin pages opened by an administrator, and Page Analysis runs.
	 *
	 * @return bool
	 */
	public static function is_eligible_request() {
		return ( is_admin() && current_user_can( 'manage_options' ) ) || Sitepulse_Page_Tracker::is_analysis_request();
	}

	/**
	 * What the collector recorded for this page load so far. Reading it runs no query.
	 *
	 * @return array 'available' (the collector is loaded), 'active' (it is recording), 'queries' (SQL, seconds, caller), totals and limits.
	 */
	public static function get_snapshot() {
		global $wpdb;

		$snapshot = array(
			'available'       => false,
			'active'          => false,
			'queries'         => array(),
			'total_queries'   => 0,
			'total_time'      => 0.0,
			'truncated'       => false,
			'dropped_queries' => 0,
			'timing_scope'    => 'wordpress_query_call',
		);

		if ( ! self::has_driver() ) {
			return $snapshot;
		}

		$capture = $wpdb->sitepulse_get_query_capture();
		if ( ! is_array( $capture ) ) {
			return $snapshot;
		}

		$snapshot['available']       = true;
		$snapshot['active']          = ! empty( $capture['active'] );
		$snapshot['queries']         = isset( $capture['queries'] ) && is_array( $capture['queries'] ) ? $capture['queries'] : array();
		$snapshot['total_queries']   = isset( $capture['total_queries'] ) ? max( 0, (int) $capture['total_queries'] ) : 0;
		$snapshot['total_time']      = isset( $capture['total_time'] ) && is_numeric( $capture['total_time'] ) && is_finite( (float) $capture['total_time'] ) ? max( 0.0, (float) $capture['total_time'] ) : 0.0;
		$snapshot['truncated']       = ! empty( $capture['truncated'] );
		$snapshot['dropped_queries'] = isset( $capture['dropped_queries'] ) ? max( 0, (int) $capture['dropped_queries'] ) : 0;

		return $snapshot;
	}

	/**
	 * Where the monitor stands, in words an administrator can act on.
	 *
	 * @return array 'enabled', 'available', 'active', 'truncated', 'reason' (ready, not_eligible, paused, reload_required, missing, disabled, file_left or conflict) and 'message'.
	 */
	public static function get_status() {
		$snapshot = self::get_snapshot();
		$dropin   = self::get_dropin_status();
		$status   = array(
			'enabled'   => self::is_enabled(),
			'available' => $snapshot['available'],
			'active'    => $snapshot['active'],
			'truncated' => $snapshot['truncated'],
			'reason'    => 'ready',
			'message'   => __( 'Query monitoring is on and this page load is being recorded.', 'sitepulse' ),
		);

		if ( $dropin['conflict'] && ! $status['available'] ) {
			$status['reason']  = 'conflict';
			$status['message'] = self::error( 'db_dropin_conflict' )->get_error_message();
		} elseif ( ! $status['enabled'] && $dropin['owned'] ) {
			$status['reason']  = 'file_left';
			$status['message'] = __( 'Query monitoring is off, but SitePulse could not remove its file wp-content/db.php. Delete that file, or check that WordPress may write to the wp-content folder and turn query monitoring on and off again.', 'sitepulse' );
		} elseif ( ! $status['enabled'] ) {
			$status['reason']  = 'disabled';
			$status['message'] = __( 'Query monitoring is off. Nothing is recorded, and SitePulse has no file in the wp-content folder.', 'sitepulse' );
		} elseif ( ! $status['available'] && $dropin['owned'] ) {
			$status['reason']  = 'reload_required';
			$status['message'] = __( 'Query monitoring is on. Recording starts with the next page you open.', 'sitepulse' );
		} elseif ( ! $status['available'] ) {
			$status['reason']  = 'missing';
			$status['message'] = __( 'Query monitoring is on, but the file wp-content/db.php is missing. SitePulse puts it back when an administrator opens a wp-admin page; if it stays missing, check that WordPress may write to the wp-content folder.', 'sitepulse' );
		} elseif ( ! $status['active'] && Sitepulse_Monitoring::is_paused() ) {
			$status['reason']  = 'paused';
			$status['message'] = __( 'Query monitoring is on, but SitePulse monitoring is paused, so nothing is recorded. Choose "Resume monitoring" in the SitePulse toolbar menu to record again.', 'sitepulse' );
		} elseif ( ! $status['active'] ) {
			$status['reason']  = 'not_eligible';
			$status['message'] = __( 'Query monitoring is on. This page load is not recorded: only wp-admin pages opened by an administrator and Page Analysis runs are.', 'sitepulse' );
		}

		return $status;
	}

	/**
	 * Whether the database object of this page load is a collector SitePulse can start and read.
	 *
	 * @return bool
	 */
	private static function has_driver() {
		global $wpdb;

		return is_object( $wpdb ) && method_exists( $wpdb, 'sitepulse_start_query_capture' ) && method_exists( $wpdb, 'sitepulse_stop_query_capture' ) && method_exists( $wpdb, 'sitepulse_get_query_capture' );
	}

	/**
	 * Whether wp-content/db.php is SitePulse's own file with exactly these contents.
	 *
	 * @param string $contents The collector SitePulse ships.
	 * @return bool
	 */
	private static function dropin_is( $contents ) {
		return self::get_dropin_status()['owned'] && file_get_contents( self::dropin_path() ) === $contents; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	/**
	 * WordPress's filesystem access, as its own updates use it.
	 *
	 * @return object|null Null when the site forbids changes to its files, or when WordPress does not write files itself (over FTP or SSH the paths are not the server's own).
	 */
	private static function filesystem() {
		global $wp_filesystem;

		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( ! wp_is_file_mod_allowed( 'sitepulse_query_collector' ) || 'direct' !== get_filesystem_method() || ! WP_Filesystem() ) {
			return null;
		}

		return $wp_filesystem;
	}

	/**
	 * An error of the collector's installation, with a message an administrator can act on.
	 *
	 * @param string $code db_dropin_conflict, db_dropin_source_missing or db_dropin_not_writable.
	 * @return WP_Error
	 */
	public static function error( $code ) {
		$messages = array(
			'db_dropin_conflict'       => __( 'Another plugin already uses the file wp-content/db.php. SitePulse leaves that file unchanged, so it cannot record database queries on this site.', 'sitepulse' ),
			'db_dropin_source_missing' => __( 'The query collector file in the SitePulse plugin folder is missing or incomplete. Install SitePulse again, then turn query monitoring on.', 'sitepulse' ),
			'db_dropin_not_writable'   => __( 'SitePulse could not write the file wp-content/db.php. Check that WordPress may change files on this site and write to the wp-content folder, then try again.', 'sitepulse' ),
		);

		return new WP_Error( $code, isset( $messages[ $code ] ) ? $messages[ $code ] : '' );
	}
}
