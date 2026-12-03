<?php
/**
 * Plugin troubleshooting: an administrator turns plugins off for their own browser session.
 *
 * To find the plugin behind a problem, an administrator chooses plugins and SitePulse leaves them
 * out of the plugins WordPress loads, for requests from that administrator's browser only. Every
 * other visitor and administrator keeps getting the full site, and no plugin is deactivated.
 *
 * WordPress decides which plugins to load before it loads any of them, so the choice has to be
 * applied from the must-use plugins folder. SitePulse writes a small helper file there
 * (inc/mu-plugin/sitepulse-troubleshoot.php), only when an administrator asks for it on the
 * Troubleshooting page, and removes it again on request, on deactivation and on uninstall. The
 * helper does nothing without this session's cookie; with it, it loads this class and calls
 * start_filtering(), so the rules below stay current when SitePulse updates.
 *
 * A session is a random token in a cookie (HttpOnly, for the browser session). The site stores
 * only its SHA-256 with the administrator's user ID, the chosen plugins and when it ends (12
 * hours). A request whose logged-in user is not that administrator ends the session. SitePulse
 * itself is never turned off. Single sites only: on a network the must-use folder belongs to
 * every site.
 *
 * While plugins are off for a request, WordPress must not save that shorter list as the site's
 * active plugins, and must not deactivate a plugin that did not load (its clean-up would not
 * run): see keep_hidden_plugins(), show_stored_plugins() and block_hidden_deactivation().
 *
 * @package SitePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Sitepulse_Plugin_Troubleshoot
 */
class Sitepulse_Plugin_Troubleshoot {

	/**
	 * Cookie with the session's token. The helper file reads the same name.
	 *
	 * @var string
	 */
	const COOKIE = 'sitepulse_troubleshoot';

	/**
	 * Option with the sessions: SHA-256 of a token => user, plugins, expires.
	 *
	 * @var string
	 */
	const SESSIONS_OPTION = 'sitepulse_troubleshoot_sessions';

	/**
	 * Option recording that SitePulse wrote the helper file, and for which plugin folder. The helper file reads it.
	 *
	 * @var string
	 */
	const HELPER_OPTION = 'sitepulse_troubleshoot_mu';

	/**
	 * Name of the helper file in the must-use plugins folder.
	 *
	 * @var string
	 */
	const HELPER_FILE = 'sitepulse-troubleshoot.php';

	/**
	 * Line in the helper file's header that says SitePulse wrote it.
	 *
	 * @var string
	 */
	const HELPER_MARKER = 'SitePulse-Managed-File: sitepulse-troubleshoot';

	/**
	 * Must-use file the discontinued SitePulse Pro plugin installed for its own troubleshooting.
	 *
	 * @var string
	 */
	const PRO_FILE = 'sitepulse-pro-early-collector.php';

	/**
	 * Seconds a session lasts: 12 hours.
	 *
	 * @var int
	 */
	const TTL = 43200;

	/**
	 * admin-post action and nonce action of every change.
	 *
	 * @var string
	 */
	const ACTION = 'sitepulse_troubleshoot';

	/**
	 * Query argument that loads every plugin for one request while a session is on.
	 *
	 * @var string
	 */
	const PAUSE_ARG = 'sitepulse_troubleshoot_pause';

	/**
	 * Plugins this request leaves out.
	 *
	 * @var string[]
	 */
	private static $hide = array();

	/**
	 * Plugins that were active and did not load for this request (plugin => true).
	 *
	 * @var array
	 */
	private static $hidden = array();

	/**
	 * Register the page's actions, the toolbar entries, the notice and the Plugins screen rules.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 100 );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_action( 'load-plugins.php', array( __CLASS__, 'show_stored_plugins' ) );
		add_action( 'load-plugins.php', array( __CLASS__, 'block_hidden_deactivation' ), 20 );
		add_filter( 'plugin_action_links', array( __CLASS__, 'plugin_links' ), 20, 2 );
		add_action( 'wp_logout', array( __CLASS__, 'end_session' ) );
		// Deactivating SitePulse takes its helper file out of the must-use plugins folder.
		add_action( 'deactivate_' . plugin_basename( SITEPULSE_PLUGIN_FILE ), array( __CLASS__, 'remove_helper' ) );
	}

	/**
	 * Whether troubleshooting can be used here: on a single site, without the discontinued SitePulse Pro plugin.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return ! is_multisite() && ! ( defined( 'SITEPULSE_PRO_IS_ACTIVE' ) && SITEPULSE_PRO_IS_ACTIVE );
	}

	/*
	 * The request: which plugins load.
	 */

	/**
	 * Leave this session's plugins out of the plugins WordPress loads. Called by the helper file,
	 * before WordPress reads the list, and only for a request that carries the cookie.
	 *
	 * @param array  $active Active plugins as stored.
	 * @param string $own    SitePulse's own plugin file, which always loads.
	 * @return bool Whether plugins are left out of this request.
	 */
	public static function start_filtering( array $active, $own ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- loads every plugin for this one request and changes nothing.
		if ( is_multisite() || self::pro_plugin_listed( $active ) || isset( $_GET[ self::PAUSE_ARG ] ) ) {
			return false;
		}

		$session = self::current_session();
		$hide    = null === $session ? array() : array_values( array_diff( $session['plugins'], array( $own ) ) );
		if ( ! $hide ) {
			return false;
		}

		// The file SitePulse Pro left behind has no page to end its sessions any more: only this filter runs.
		foreach ( array( 'option_active_plugins', 'site_option_active_sitewide_plugins' ) as $hook ) {
			remove_filter( $hook, array( 'Sitepulse_Pro_Plugin_Manager_Early', 'filter_plugins' ), -999 );
		}

		self::$hide = $hide;
		add_filter( 'option_active_plugins', array( __CLASS__, 'filter_plugins' ), -999 );
		add_filter( 'pre_update_option_active_plugins', array( __CLASS__, 'keep_hidden_plugins' ), 999 );
		add_action( 'init', array( __CLASS__, 'verify_owner' ), 0 );

		return true;
	}

	/**
	 * Whether the discontinued SitePulse Pro plugin is among the active plugins. SitePulse stays off then.
	 *
	 * @param array $plugins Active plugins.
	 * @return bool
	 */
	private static function pro_plugin_listed( array $plugins ) {
		foreach ( $plugins as $plugin ) {
			if ( is_string( $plugin ) && 0 === strpos( $plugin, 'sitepulse-pro/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Take this session's plugins out of the active plugins WordPress reads.
	 *
	 * @param mixed $plugins Active plugins as stored.
	 * @return mixed The plugins that load for this request.
	 */
	public static function filter_plugins( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}

		$kept = array();
		foreach ( $plugins as $plugin ) {
			if ( is_string( $plugin ) && in_array( $plugin, self::$hide, true ) ) {
				self::$hidden[ $plugin ] = true;
				continue;
			}
			$kept[] = $plugin;
		}

		return $kept;
	}

	/**
	 * Plugins that are active on the site and did not load for this request.
	 *
	 * @return string[]
	 */
	public static function hidden_plugins() {
		return array_keys( self::$hidden );
	}

	/**
	 * Keep the plugins this request left out in any list of active plugins WordPress saves.
	 *
	 * Activating a plugin, or anything else that reads the list, changes it and saves it, would
	 * otherwise deactivate them for everyone without their own clean-up.
	 *
	 * @param mixed $plugins Active plugins about to be saved.
	 * @return mixed
	 */
	public static function keep_hidden_plugins( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}

		foreach ( array_keys( self::$hidden ) as $plugin ) {
			if ( ! in_array( $plugin, $plugins, true ) ) {
				$plugins[] = $plugin;
			}
		}

		return $plugins;
	}

	/**
	 * End a session that does not belong to the logged-in user, or whose user may no longer manage the site.
	 */
	public static function verify_owner() {
		$session = self::current_session();
		if ( null !== $session && ( get_current_user_id() !== $session['user'] || ! current_user_can( 'manage_options' ) ) ) {
			self::end_session();
		}
	}

	/**
	 * The Plugins screen shows and changes the site's stored list, not this session's.
	 */
	public static function show_stored_plugins() {
		remove_filter( 'option_active_plugins', array( __CLASS__, 'filter_plugins' ), -999 );
	}

	/**
	 * Refuse to deactivate a plugin that did not load for this request: WordPress could not run its clean-up.
	 *
	 * The whole request is refused, before WordPress deactivates anything. WordPress checks the
	 * nonce and the capability itself when it goes on.
	 */
	public static function block_hidden_deactivation() {
		if ( ! self::$hidden ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- only compared with the plugins that did not load; nothing is changed or printed.
		$actions = array( isset( $_REQUEST['action'] ) ? $_REQUEST['action'] : '', isset( $_REQUEST['action2'] ) ? $_REQUEST['action2'] : '' );
		$targets = array();
		if ( in_array( 'deactivate', $actions, true ) && isset( $_REQUEST['plugin'] ) ) {
			$targets[] = $_REQUEST['plugin'];
		}
		if ( in_array( 'deactivate-selected', $actions, true ) && isset( $_POST['checked'] ) ) {
			$targets = array_merge( $targets, (array) $_POST['checked'] );
		}
		// phpcs:enable

		foreach ( $targets as $target ) {
			if ( is_string( $target ) && isset( self::$hidden[ plugin_basename( trim( wp_unslash( $target ) ) ) ] ) ) {
				wp_die(
					esc_html__( 'A plugin you chose is turned off for you by SitePulse troubleshooting, so WordPress cannot run its clean-up. Exit troubleshooting, then deactivate it. No plugin was deactivated.', 'sitepulse' ),
					esc_html__( 'Exit troubleshooting first', 'sitepulse' ),
					array(
						'response'  => 409,
						'back_link' => true,
					)
				);
			}
		}
	}

	/*
	 * Sessions.
	 */

	/**
	 * This browser's token, or '' without a well-formed one.
	 *
	 * @return string
	 */
	private static function token() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- accepted only as 40 letters and digits.
		$value = isset( $_COOKIE[ self::COOKIE ] ) ? $_COOKIE[ self::COOKIE ] : '';

		return is_string( $value ) && 1 === preg_match( '/\A[A-Za-z0-9]{40}\z/', $value ) ? $value : '';
	}

	/**
	 * The sessions that have not ended.
	 *
	 * @return array SHA-256 of a token => array( 'user' => int, 'plugins' => string[], 'expires' => int ).
	 */
	private static function sessions() {
		$stored = get_option( self::SESSIONS_OPTION, array() );
		$live   = array();

		foreach ( is_array( $stored ) ? $stored : array() as $key => $session ) {
			if ( is_array( $session ) && isset( $session['user'], $session['plugins'], $session['expires'] ) && is_array( $session['plugins'] ) && (int) $session['expires'] > time() ) {
				$live[ $key ] = array(
					'user'    => (int) $session['user'],
					'plugins' => array_values( array_filter( $session['plugins'], 'is_string' ) ),
					'expires' => (int) $session['expires'],
				);
			}
		}

		return $live;
	}

	/**
	 * Save the sessions, outside the options WordPress loads on every request.
	 *
	 * @param array $sessions Sessions to keep.
	 */
	private static function store_sessions( array $sessions ) {
		if ( $sessions ) {
			update_option( self::SESSIONS_OPTION, $sessions, false );
			return;
		}

		delete_option( self::SESSIONS_OPTION );
	}

	/**
	 * This browser's session.
	 *
	 * @return array|null User, plugins and expiry, or null without a session.
	 */
	public static function current_session() {
		$token = self::token();
		if ( '' === $token ) {
			return null;
		}

		$sessions = self::sessions();
		$key      = hash( 'sha256', $token );

		return isset( $sessions[ $key ] ) ? $sessions[ $key ] : null;
	}

	/**
	 * Plugins that are turned off for this browser's session.
	 *
	 * @return string[]
	 */
	public static function disabled_plugins() {
		$session = self::current_session();

		return null === $session ? array() : $session['plugins'];
	}

	/**
	 * Active plugins an administrator may turn off: all but SitePulse.
	 *
	 * @return string[]
	 */
	public static function manageable_plugins() {
		// Read the site's list, not this session's.
		$priority = has_filter( 'option_active_plugins', array( __CLASS__, 'filter_plugins' ) );
		if ( false !== $priority ) {
			remove_filter( 'option_active_plugins', array( __CLASS__, 'filter_plugins' ), $priority );
		}
		$plugins = get_option( 'active_plugins', array() );
		if ( false !== $priority ) {
			add_filter( 'option_active_plugins', array( __CLASS__, 'filter_plugins' ), $priority );
		}

		$plugins = array_filter( is_array( $plugins ) ? $plugins : array(), 'is_string' );

		return array_values( array_diff( $plugins, array( plugin_basename( SITEPULSE_PLUGIN_FILE ) ) ) );
	}

	/**
	 * Turn the given plugins off for this browser, replacing its session. Without a plugin, the session ends.
	 *
	 * @param array $plugins Plugin files; only active plugins other than SitePulse are kept.
	 * @return string 'started', 'ended', 'helper' (the helper file is not in place) or 'headers' (the cookie could not be sent).
	 */
	public static function start_session( array $plugins ) {
		$plugins = array_values( array_intersect( self::manageable_plugins(), array_filter( $plugins, 'is_string' ) ) );
		if ( ! $plugins ) {
			self::end_session();
			return 'ended';
		}

		if ( 'installed' !== self::helper_status() ) {
			return 'helper';
		}

		$token = wp_generate_password( 40, false );
		if ( ! self::send_cookie( $token, 0 ) ) {
			return 'headers';
		}

		$sessions = self::sessions();
		unset( $sessions[ hash( 'sha256', self::token() ) ] );
		$sessions[ hash( 'sha256', $token ) ] = array(
			'user'    => get_current_user_id(),
			'plugins' => $plugins,
			'expires' => time() + self::TTL,
		);
		self::store_sessions( $sessions );
		$_COOKIE[ self::COOKIE ] = $token;

		return 'started';
	}

	/**
	 * End this browser's session: every plugin loads again from its next request.
	 */
	public static function end_session() {
		$token = self::token();
		if ( '' !== $token ) {
			$sessions = self::sessions();
			unset( $sessions[ hash( 'sha256', $token ) ] );
			self::store_sessions( $sessions );
		}

		unset( $_COOKIE[ self::COOKIE ] );
		self::send_cookie( '', time() - 86400 );
	}

	/**
	 * Send the session cookie: for the browser session, not readable by scripts.
	 *
	 * @param string $value   Token, or '' to remove the cookie.
	 * @param int    $expires 0 for the browser session, or a time in the past to remove the cookie.
	 * @return bool Whether the cookie was sent.
	 */
	private static function send_cookie( $value, $expires ) {
		$path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
		$domain = defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '';

		return ! headers_sent() && setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => $path,
				'domain'   => $domain,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/*
	 * The helper file in the must-use plugins folder.
	 */

	/**
	 * Where SitePulse keeps the helper file it copies.
	 *
	 * @return string
	 */
	public static function helper_source() {
		return dirname( __DIR__ ) . '/inc/mu-plugin/' . self::HELPER_FILE;
	}

	/**
	 * Where the helper file goes.
	 *
	 * @return string
	 */
	public static function helper_path() {
		return WPMU_PLUGIN_DIR . '/' . self::HELPER_FILE;
	}

	/**
	 * What is at the helper file's place.
	 *
	 * @return string|null The contents of a file SitePulse wrote, '' when nothing is there, null for anything else.
	 */
	private static function helper_contents() {
		$path = self::helper_path();
		if ( ! file_exists( $path ) && ! is_link( $path ) ) {
			return '';
		}

		$contents = is_file( $path ) && ! is_link( $path ) && is_readable( $path ) ? (string) file_get_contents( $path ) : '';

		return false === strpos( $contents, self::HELPER_MARKER ) ? null : $contents;
	}

	/**
	 * State of the helper file.
	 *
	 * @return string 'missing', 'installed', 'outdated' (SitePulse's file, from another version or plugin folder) or 'foreign' (not SitePulse's).
	 */
	public static function helper_status() {
		$contents = self::helper_contents();
		if ( '' === $contents ) {
			return 'missing';
		}
		if ( null === $contents ) {
			return 'foreign';
		}

		$recorded = get_option( self::HELPER_OPTION );
		$current  = is_array( $recorded ) && isset( $recorded['plugin'] ) && plugin_basename( SITEPULSE_PLUGIN_FILE ) === $recorded['plugin'];

		return $current && file_get_contents( self::helper_source() ) === $contents ? 'installed' : 'outdated';
	}

	/**
	 * Copy the helper file into the must-use plugins folder and check the copy.
	 *
	 * Only on an administrator's request. A file SitePulse did not write is never replaced.
	 *
	 * @return string 'installed', 'foreign', 'unwritable' or 'failed'.
	 */
	public static function install_helper() {
		global $wp_filesystem;

		$status = self::helper_status();
		if ( 'foreign' === $status || 'installed' === $status ) {
			return $status;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! wp_is_file_mod_allowed( 'sitepulse_troubleshoot' ) || 'direct' !== get_filesystem_method() || ! WP_Filesystem() ) {
			return 'unwritable';
		}

		$path = self::helper_path();
		if ( ! $wp_filesystem->is_dir( dirname( $path ) ) && ! $wp_filesystem->mkdir( dirname( $path ), FS_CHMOD_DIR ) ) {
			return 'unwritable';
		}

		$written = $wp_filesystem->put_contents( $path, file_get_contents( self::helper_source() ), FS_CHMOD_FILE );
		update_option(
			self::HELPER_OPTION,
			array(
				'plugin'    => plugin_basename( SITEPULSE_PLUGIN_FILE ),
				'installed' => time(),
			),
			false
		);

		if ( ! $written || 'installed' !== self::helper_status() ) {
			// There was no file here, or SitePulse's own: what is deleted is what this call wrote.
			$wp_filesystem->delete( $path );
			delete_option( self::HELPER_OPTION );
			return 'failed';
		}

		delete_option( self::SESSIONS_OPTION );
		wp_opcache_invalidate( $path, true );

		return 'installed';
	}

	/**
	 * Delete the helper file and end every session. A file SitePulse did not write stays.
	 *
	 * Runs on request, when SitePulse is deactivated and when it is uninstalled.
	 *
	 * @return bool Whether no helper file of SitePulse's is left.
	 */
	public static function remove_helper() {
		delete_option( self::HELPER_OPTION );
		delete_option( self::SESSIONS_OPTION );

		if ( null === self::helper_contents() ) {
			return false;
		}

		wp_delete_file( self::helper_path() );

		return ! file_exists( self::helper_path() );
	}

	/*
	 * The page, the toolbar and the Plugins screen.
	 */

	/**
	 * Address of the Troubleshooting page.
	 *
	 * @return string
	 */
	public static function view_url() {
		return admin_url( 'admin.php?page=wpsp_sitepulse&sp_view=troubleshoot' );
	}

	/**
	 * Link that makes a change and returns to the current page.
	 *
	 * @param string $do   'exit' or 'toggle'.
	 * @param array  $args More query arguments.
	 * @return string
	 */
	public static function action_url( $do, array $args = array() ) {
		$args = array_merge(
			array(
				'action'           => self::ACTION,
				'do'               => $do,
				'_wp_http_referer' => isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- encoded below and validated by WordPress when it redirects.
			),
			$args
		);

		return wp_nonce_url( add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin-post.php' ) ), self::ACTION );
	}

	/**
	 * Handle a change asked for on the Troubleshooting page, the toolbar or the Plugins screen.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitepulse' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$do     = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$result = self::run( $do );

		// The toolbar and the Plugins screen return to where they were; the page shows what happened.
		$back = in_array( $do, array( 'exit', 'toggle' ), true ) && in_array( $result, array( 'started', 'ended' ), true ) ? wp_get_referer() : false;
		wp_safe_redirect( $back ? remove_query_arg( self::PAUSE_ARG, $back ) : add_query_arg( 'sp_troubleshoot', $result, self::view_url() ) );
		exit;
	}

	/**
	 * Make one change. The caller has checked the nonce and the capability.
	 *
	 * @param string $do 'install', 'remove', 'save', 'toggle' or 'exit'.
	 * @return string What happened: a key of messages().
	 */
	public static function run( $do ) {
		if ( 'exit' === $do ) {
			self::end_session();
			return 'ended';
		}
		if ( 'remove' === $do ) {
			return self::remove_helper() ? 'removed' : 'remove_failed';
		}
		if ( ! self::is_supported() ) {
			return 'unsupported';
		}
		if ( 'install' === $do ) {
			return self::install_helper();
		}

		// phpcs:disable WordPress.Security.NonceVerification -- handle() checked the nonce.
		if ( 'save' === $do ) {
			return self::start_session( isset( $_POST['plugins'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['plugins'] ) ) : array() );
		}
		if ( 'toggle' !== $do ) {
			return 'unknown';
		}

		$plugin = isset( $_REQUEST['plugin'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['plugin'] ) ) : '';
		// phpcs:enable
		$off = self::disabled_plugins();

		return self::start_session( in_array( $plugin, $off, true ) ? array_diff( $off, array( $plugin ) ) : array_merge( $off, array( $plugin ) ) );
	}

	/**
	 * What the page says after a change.
	 *
	 * @return array Result => array( kind of notice, text ).
	 */
	private static function messages() {
		return array(
			'installed'     => array( 'success', __( 'The helper file is in place. Choose the plugins to turn off for yourself below.', 'sitepulse' ) ),
			'removed'       => array( 'success', __( 'The helper file is removed and troubleshooting is off for everyone who was using it.', 'sitepulse' ) ),
			'started'       => array( 'success', __( 'Troubleshooting is on. The plugins you chose are off for you only.', 'sitepulse' ) ),
			'ended'         => array( 'success', __( 'Troubleshooting is off. Every plugin loads for you again.', 'sitepulse' ) ),
			'helper'        => array( 'warning', __( 'Install the helper file first: without it SitePulse cannot turn a plugin off for you only.', 'sitepulse' ) ),
			'headers'       => array( 'danger', __( 'WordPress could not set the troubleshooting cookie, so nothing changed. Please try again.', 'sitepulse' ) ),
			'foreign'       => array( 'danger', __( 'A file SitePulse did not write is already in the helper file\'s place. SitePulse left it unchanged.', 'sitepulse' ) ),
			'unwritable'    => array( 'danger', __( 'SitePulse cannot write to the must-use plugins folder on this server, so nothing was installed.', 'sitepulse' ) ),
			'failed'        => array( 'danger', __( 'The helper file could not be written completely. SitePulse removed what it wrote; nothing changed.', 'sitepulse' ) ),
			'remove_failed' => array( 'danger', __( 'Troubleshooting is off, but SitePulse could not delete the file in the must-use plugins folder. Please delete it by hand.', 'sitepulse' ) ),
			'unsupported'   => array( 'danger', __( 'Troubleshooting is not available on this site.', 'sitepulse' ) ),
		);
	}

	/**
	 * What the Troubleshooting page shows.
	 *
	 * @param array $query The request's query arguments: sp_troubleshoot names the change that was just made.
	 * @return array
	 */
	public static function view( array $query = array() ) {
		$code     = isset( $query['sp_troubleshoot'] ) && is_string( $query['sp_troubleshoot'] ) ? $query['sp_troubleshoot'] : '';
		$messages = self::messages();
		$session  = self::current_session();
		$off      = null === $session ? array() : $session['plugins'];
		$names    = function_exists( 'get_plugins' ) ? get_plugins() : array();
		$plugins  = array();

		foreach ( self::manageable_plugins() as $file ) {
			$plugins[] = array(
				'file' => $file,
				'name' => isset( $names[ $file ]['Name'] ) && '' !== $names[ $file ]['Name'] ? $names[ $file ]['Name'] : $file,
				'off'  => in_array( $file, $off, true ),
			);
		}

		$pro_file = WPMU_PLUGIN_DIR . '/' . self::PRO_FILE;

		return array(
			'supported' => self::is_supported(),
			'message'   => isset( $messages[ $code ] ) ? $messages[ $code ] : null,
			'status'    => self::helper_status(),
			'path'      => self::helper_path(),
			'pro_file'  => file_exists( $pro_file ) ? $pro_file : '',
			'active'    => null !== $session,
			'expires'   => null === $session ? 0 : $session['expires'],
			'plugins'   => $plugins,
			'pause_url' => add_query_arg( self::PAUSE_ARG, '1', admin_url() ),
			'exit_url'  => self::action_url( 'exit' ),
		);
	}

	/**
	 * Toolbar: the way to the page, and while plugins are off for this browser, the way out.
	 *
	 * @param WP_Admin_Bar $bar Toolbar.
	 */
	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( self::is_supported() ) {
			$bar->add_node(
				array(
					'id'     => SITEPULSE_PREFIX . '_troubleshoot',
					'parent' => SITEPULSE_PREFIX,
					'title'  => esc_html__( 'Plugin troubleshooting', 'sitepulse' ),
					'href'   => self::view_url(),
					'meta'   => array( 'title' => __( 'Turn plugins off for yourself only, to find the one behind a problem', 'sitepulse' ) ),
				)
			);
		}

		$off = count( self::disabled_plugins() );
		if ( $off ) {
			$bar->add_node(
				array(
					'id'    => 'sitepulse_troubleshoot_exit',
					/* translators: %d: number of plugins */
					'title' => esc_html( sprintf( _n( 'Troubleshooting: %d plugin is off for you. Exit', 'Troubleshooting: %d plugins are off for you. Exit', $off, 'sitepulse' ), $off ) ),
					'href'  => self::action_url( 'exit' ),
					'meta'  => array( 'title' => __( 'Load every plugin for you again', 'sitepulse' ) ),
				)
			);
		}
	}

	/**
	 * Notice on admin screens while plugins are off for this browser.
	 */
	public static function admin_notice() {
		$off = count( self::disabled_plugins() );
		if ( ! $off || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			/* translators: %d: number of plugins */
			esc_html( sprintf( _n( 'SitePulse troubleshooting is on: %d plugin is turned off for you only. Everyone else gets the full site.', 'SitePulse troubleshooting is on: %d plugins are turned off for you only. Everyone else gets the full site.', $off, 'sitepulse' ), $off ) ),
			esc_url( self::action_url( 'exit' ) ),
			esc_html__( 'Exit troubleshooting', 'sitepulse' )
		);
	}

	/**
	 * Plugins screen: turn a plugin off or back on for yourself, and no "Deactivate" for a plugin that did not load.
	 *
	 * @param mixed  $actions The plugin's row links.
	 * @param string $plugin  Plugin file.
	 * @return mixed
	 */
	public static function plugin_links( $actions, $plugin ) {
		if ( ! is_array( $actions ) || ! current_user_can( 'manage_options' ) ) {
			return $actions;
		}

		$can_deactivate = ! empty( $actions['deactivate'] );
		if ( isset( self::$hidden[ $plugin ] ) ) {
			// It did not load for this request, so WordPress could not run its clean-up.
			unset( $actions['deactivate'] );
		}

		if ( in_array( $plugin, self::disabled_plugins(), true ) ) {
			$actions['sitepulse_troubleshoot'] = self::toggle_link( $plugin, __( 'Turn back on for me', 'sitepulse' ) );
		} elseif ( $can_deactivate && is_array( get_option( self::HELPER_OPTION ) ) && in_array( $plugin, self::manageable_plugins(), true ) ) {
			$actions['sitepulse_troubleshoot'] = self::toggle_link( $plugin, __( 'Turn off for me only', 'sitepulse' ) );
		}

		return $actions;
	}

	/**
	 * Row link that turns one plugin off or back on for this browser.
	 *
	 * @param string $plugin Plugin file.
	 * @param string $label  Link text.
	 * @return string
	 */
	private static function toggle_link( $plugin, $label ) {
		return '<a href="' . esc_url( self::action_url( 'toggle', array( 'plugin' => $plugin ) ) ) . '">' . esc_html( $label ) . '</a>';
	}
}
