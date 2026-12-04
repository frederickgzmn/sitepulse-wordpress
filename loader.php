<?php
/**
 * Plugin Name:       SitePulse - Performance Monitor and AI Diagnostics
 * Description:       SitePulse gives you real-time insights into your WordPress site’s performance, slow queries, and bottlenecks - so you can keep your site fast, healthy, and optimized.
 * Version:           1.5.2
 * Author:            Frederic Guzman
 * Author URI:        https://www.nilbug.com
 * Text Domain:       sitepulse
 * Domain Path:       /languages
 * License:           GPL-2.0+
 *
 */

// Prevent to access the file from outside of WordPress
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// SitePulse stays off while the discontinued SitePulse Pro plugin is active: both carry the same classes.
if ( defined( 'SITEPULSE_PRO_IS_ACTIVE' ) && true === SITEPULSE_PRO_IS_ACTIVE ) {
	// Tell the administrator what replaces SitePulse Pro and what to do.
	add_action( 'admin_notices', function() {
		?>
		<div class="notice notice-error">
			<p>
				<?php esc_html_e( 'The SitePulse Pro plugin is discontinued, and SitePulse stays off while it is active. SitePulse Pro is now the dashboard at sitepulse.me, which works with this plugin: deactivate and delete SitePulse Pro to go on with SitePulse.', 'sitepulse' ); ?>
				<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Open Plugins', 'sitepulse' ); ?></a>
			</p>
		</div>
		<?php
	} );

	return;
}

// SitePulse defines. He.
define( 'SITEPULSE_PLUGIN_FILE', __FILE__ );
if ( ! defined( 'SITEPULSE_DEBUG' ) ) {
	define( 'SITEPULSE_DEBUG', false );
}

if ( ! defined( 'SITEPULSE_STRESS_MODE' ) ) {
	define( 'SITEPULSE_STRESS_MODE', false );
}

define( 'SITEPULSE_VERSION',               '1.5.2' );
define( 'SITEPULSE_NAME',                  'SitePulse' );
define( 'SITEPULSE_SLUG',                  'sitepulse' );
define( 'SITEPULSE_PREFIX',                'wpsp' );
define( 'SITEPULSE_PREFIX_SEPARATOR',		 '_' );
define( 'SITEPULSE_PATH',                  plugin_dir_path( __FILE__ ) . '/' );
define( 'SITEPULSE_TEXT_DOMAIN_PATH',      SITEPULSE_PATH . 'languages/' . '/' );
define( 'SITEPULSE_CLASS_PATH',            SITEPULSE_PATH . 'class/' );
define( 'SITEPULSE_URL',        		   plugin_dir_url( __FILE__ ) );
define( 'SITEPULSE_ADMIN_ASSETS_URL',      SITEPULSE_URL . 'assets/' );
define( 'SITEPULSE_ADMIN_ASSETS_PATH',     SITEPULSE_PATH . 'assets/' );
define( 'SITEPULSE_ADMIN_ASSETS_JS_URL',   SITEPULSE_ADMIN_ASSETS_URL . 'js/' );
define( 'SITEPULSE_ADMIN_ASSETS_JS_PATH',  SITEPULSE_ADMIN_ASSETS_PATH . 'js/' );
define( 'SITEPULSE_ADMIN_ASSETS_CSS_URL',  SITEPULSE_ADMIN_ASSETS_URL . 'css/' );
define( 'SITEPULSE_ADMIN_ASSETS_CSS_PATH', SITEPULSE_ADMIN_ASSETS_PATH . 'css/' );
define( 'SITEPULSE_ADMIN_ASSETS_IMG_URL',  SITEPULSE_ADMIN_ASSETS_URL . 'img/' );

// Plugin settings
define( 'SITEPULSE_SETTINGS_PROFILER_INACTIVE_AFTER_SECONDS',  60 ); // 60 seconds


// Addons Constants
// Profiler constants
define( 'SITEPULSE_PROFILER_KEY',           	 'sitepulse_profiler_stats' );
define( 'SITEPULSE_PROFILER_ENABLED',          'sitepulse_profiler_enabled' );
define( 'SITEPULSE_PROFILER_CURRENT_TIME',     'sitepulse_profiler_current_time' );
define( 'SITEPULSE_PROFILER_SLUG',     		 'resource_load' );

// CURL/API constants
define( 'SITEPULSE_CURL_API_KEY',               'sitepulse_curl_api_events' );
define( 'SITEPULSE_CURL_API_ENABLED',       	  'sitepulse_curl_api_enabled' );
define( 'SITEPULSE_CURL_API_SLUG',          	  'curl_api' );
define( 'SITEPULSE_CURL_API_DEFAULT_THRESHOLD', 1 );

// wp-admin reachability: the last check, and the one before it that found the opposite
define( 'SITEPULSE_ADMIN_ACCESS_OPTION',        'sitepulse_admin_access' );

// Load error handler FIRST to catch any errors during plugin loading
require_once SITEPULSE_CLASS_PATH . 'error_handler.php';

// Move SitePulse to first position in the active plugins list
function sitepulse_move_to_first_position(): void {
	if ( sitepulse_is_first_plugin() ) {
		return;
	}

	$sitepulse = plugin_basename( SITEPULSE_PLUGIN_FILE );
	$plugins   = (array) get_option( 'active_plugins', array() );
	$position  = array_search( $sitepulse, $plugins, true );

	if ( false === $position || 0 === $position ) {
		return;
	}
	unset( $plugins[ $position] );
	$plugins = array_values( $plugins );
	array_unshift( $plugins, $sitepulse );

	update_option( 'active_plugins', $plugins );
}

/**
 * Detect another plugin displacing SitePulse from position zero.
 *
 * @return string|null Plugin currently occupying position zero, or null.
 */
function sitepulse_detect_first_position_conflict(): ?string {
    $sitepulse = plugin_basename( SITEPULSE_PLUGIN_FILE );
    $plugins   = array_values(
        (array) get_option( 'active_plugins', array() )
    );

    $position = array_search( $sitepulse, $plugins, true );

    if ( false === $position || 0 === $position ) {
        return null;
    }

    return $plugins[0] ?? null;
}

// Conflict detector between SitePulse and other plugins
define( 'SITEPULSE_CONFLICTING_PLUGIN', sitepulse_detect_first_position_conflict() );

/**
 * Move SitePulse to the first position in an active-plugins value.
 *
 * This is intentionally in-memory only; the active_plugins option is never
 * updated from this callback.
 *
 * @param mixed $plugins Active plugin basenames.
 * @return mixed
 */
function sitepulse_reorder_active_plugins_for_conflict( $pre_option ) {
	$plugins = $pre_option;

	if ( ! is_array( $plugins ) ) {
		$all_options = wp_load_alloptions();
		$plugins     = $all_options['active_plugins'] ?? $pre_option;
	}

	if ( ! is_array( $plugins ) ) {
		return $pre_option;
	}

	$sitepulse = plugin_basename( SITEPULSE_PLUGIN_FILE );
	$position  = array_search( $sitepulse, $plugins, true );

	if ( false !== $position && 0 !== $position ) {
		unset( $plugins[ $position ] );
		array_unshift( $plugins, $sitepulse );
	}

	return array_values( $plugins );
}

if ( null !== SITEPULSE_CONFLICTING_PLUGIN ) {
	add_filter( 'pre_option_active_plugins', 'sitepulse_reorder_active_plugins_for_conflict' );
}

// Check if SitePulse is the first plugin in the active plugins list
function sitepulse_is_first_plugin(): bool {
    $sitepulse = plugin_basename( SITEPULSE_PLUGIN_FILE );
    $plugins   = (array) get_option( 'active_plugins', array() );

    return isset( $plugins[0] ) && $plugins[0] === $sitepulse;
}

// Runs after WordPress has saved the activation list.
add_action( 'activated_plugin', 'sitepulse_move_to_first_position', PHP_INT_MAX );

// Initialize error handler immediately after loading (before other plugins)
if ( class_exists( 'Sitepulse_Error_Handler' ) ) {
	Sitepulse_Error_Handler::init();
}

// Load utility classes (shared helpers)
require_once SITEPULSE_CLASS_PATH . 'utils.php';
require_once SITEPULSE_CLASS_PATH . 'page_tracker.php';

// Load profiler class
require_once SITEPULSE_CLASS_PATH . 'profiler.php';
require_once SITEPULSE_CLASS_PATH . 'curloader.php';
require_once SITEPULSE_CLASS_PATH . 'plugin_profiler.php';
require_once SITEPULSE_PATH . 'inc/api_backend.php';
require_once SITEPULSE_CLASS_PATH . '/setup.php';
require_once SITEPULSE_CLASS_PATH . '/plugin.php';
require_once SITEPULSE_CLASS_PATH . 'onboarding.php';
require_once SITEPULSE_CLASS_PATH . 'whitelabel_service.php';
require_once SITEPULSE_CLASS_PATH . 'page_analysis.php';
require_once SITEPULSE_CLASS_PATH . 'monitoring.php';
require_once SITEPULSE_CLASS_PATH . 'getting_started.php';

// Constant for pro detection - set early for performance
// This is checked by core to conditionally load/skip widgets when pro is active
if ( ! defined( 'SITEPULSE_PRO_IS_ACTIVE' ) ) {
	define( 'SITEPULSE_PRO_IS_ACTIVE', Sitepulse_Setup::is_pro_active() );
}

require_once SITEPULSE_CLASS_PATH . 'easy_mode.php';

// Only load api_service, cron_manager, and cron_fallback when pro is not active.
require_once SITEPULSE_CLASS_PATH . 'api_service.php';
// While the site registers without its license, the SitePulse API opens the site to check that
// the request was its own: answer that check before anything else loads.
Sitepulse_Api_Service::serve_registration_proof();
require_once SITEPULSE_PATH . 'inc/cron_manager.php';
// Cron fallback runner — catches stale cron tasks and executes them non-blocking.
require_once SITEPULSE_PATH . 'inc/cron_fallback.php';

// Load AI diagnostic cron manager (works with both free and pro)
require_once SITEPULSE_PATH . 'inc/ai_diagnostic_cron.php';

// Remote management of backups and updates from the SitePulse dashboard.
require_once SITEPULSE_CLASS_PATH . 'remote_client.php';
require_once SITEPULSE_CLASS_PATH . 'remote_backups.php';
require_once SITEPULSE_CLASS_PATH . 'remote_inventory.php';
require_once SITEPULSE_CLASS_PATH . 'remote_events.php';
require_once SITEPULSE_CLASS_PATH . 'remote_health.php';
require_once SITEPULSE_CLASS_PATH . 'remote_activity.php';
require_once SITEPULSE_CLASS_PATH . 'remote_updates.php';
require_once SITEPULSE_CLASS_PATH . 'remote_recovery.php';
require_once SITEPULSE_CLASS_PATH . 'remote_management.php';
// Whether the site's own server can reach its wp-admin.
require_once SITEPULSE_CLASS_PATH . 'admin_access.php';
require_once SITEPULSE_CLASS_PATH . 'ssl_health.php';
// The slowest hooks and external requests of each day, for 30 days.
require_once SITEPULSE_CLASS_PATH . 'performance_history.php';
// Turn plugins off for one administrator's own browser session, to find the one behind a problem.
require_once SITEPULSE_CLASS_PATH . 'plugin_troubleshoot.php';
// Slow and repeated database queries, while an administrator has turned the monitor on.
require_once SITEPULSE_CLASS_PATH . 'sql_monitor.php';
// Plugins an administrator does not allow to be installed on this site.
require_once SITEPULSE_CLASS_PATH . 'plugin_blocklist.php';

class Sitepulse_Loader {
	/**
	 * Version of the stored data layout; raise it when an update needs to migrate data.
	 */
	const SCHEMA_VERSION = 2;

	// Constructor
	public function __construct() {

		// Nothing to do if autosave.
		if ( defined( 'DOING_AUTOSAVE' ) ) {
			return;
		}

		// Detect Page Analysis requests first: they switch the profilers into single-request mode.
		Sitepulse_Page_Tracker::init();

		if ( class_exists( 'Sitepulse_Profiler' ) ) {
			Sitepulse_Profiler::init();
		}

		if ( class_exists( 'Sitepulse_CurLoader' ) ) {
			Sitepulse_CurLoader::init();
		}

		if ( class_exists( 'Sitepulse_Plugin_Profiler' ) ) {
			Sitepulse_Plugin_Profiler::init();
		}

		// Error handler is already initialized at the top of loader.php (before this constructor)

		add_action( 'init', [ $this, 'load_plugin_textdomain' ] );
		self::init();
	}

	/**
	 * Initialize the plugin
	 */
	private function init() {
		// Allow pro version or other extensions to initialize before core plugin
		do_action( 'sitepulse_before_init' );
		
		new Sitepulse_Plugin();

		// Initialize onboarding
		Sitepulse_Onboarding::getInstance();

		// Pause/resume monitoring from the toolbar
		Sitepulse_Monitoring::init();

		// Backups and updates managed from the SitePulse dashboard
		Sitepulse_Remote_Management::init();

		// Hourly check that the site's own server can reach its wp-admin
		Sitepulse_Admin_Access::init();

		// Whether this server accepts the certificate of the site's own address, checked after an administrator's page
		Sitepulse_SSL_Health::init();

		// Once an hour, note the day's slowest hooks and external requests
		Sitepulse_Performance_History::init();

		// Plugin troubleshooting for the administrator's own session
		Sitepulse_Plugin_Troubleshoot::init();

		// Database Queries monitor: off until an administrator turns it on
		Sitepulse_Sql_Monitor::init();

		// Plugin blocklist: WordPress refuses to install the plugins an administrator listed
		Sitepulse_Plugin_Blocklist::init();

		// Initialize Easy Mode (toggleable dashboard experience)
		if ( class_exists( 'Sitepulse_Easy_Mode' ) ) {
			Sitepulse_Easy_Mode::init();
		}

		// Error handler is already initialized in constructor (moved earlier for better error catching)

		register_activation_hook(SITEPULSE_PLUGIN_FILE, [ $this, 'activate']);
		register_deactivation_hook(SITEPULSE_PLUGIN_FILE, [ $this, 'deactivate']);
		// Admin dismissable notice when trackers are disabled
		add_action( 'admin_notices', [ $this, 'admin_notice_trackers_disabled' ] );
		// Admin notice for onboarding
		add_action( 'admin_notices', [ $this, 'admin_notice_onboarding' ] );
		// Migrate stored data after updates
		add_action( 'admin_init', [ $this, 'maybe_upgrade' ] );
		
		// Allow pro version or other extensions to hook after initialization
		do_action( 'sitepulse_after_init' );
	}

	/**
	 * Initialize internationalization (i18n) for this plugin.
	 * For testing change your WordPress language to the translated one
	 * in the WordPress Admin, under Settings/General/Site Language
	 *
	 * Resources:
	 * http://codex.wordpress.org/I18n_for_WordPress_Developers
	 */
	function load_plugin_textdomain() {
		$mo_file = rtrim( SITEPULSE_TEXT_DOMAIN_PATH, '/' ) . '/' . SITEPULSE_SLUG . '-' . get_locale() . '.mo';
		load_textdomain( 'sitepulse', $mo_file );
		// Deprecated.
		// load_plugin_textdomain('sitepulse', false, SITEPULSE_TEXT_DOMAIN_PATH . '/'); 
	}

	/**
	 * Deactivates the plugin and cleans up scheduled cron jobs.
	 */
	public function deactivate() {
		// Unschedule site status reports
		if ( class_exists( 'Sitepulse_Cron_Manager' ) ) {
			Sitepulse_Cron_Manager::unschedule_daily_api_request();
		}

		// Clean up fallback cron hooks (legacy and current).
		$fallback_hooks = array(
			'sitepulse_fallback_cron_check',
			'sitepulse_cron_fallback_immediate',
		);
		foreach ( $fallback_hooks as $hook ) {
			$ts = wp_next_scheduled( $hook );
			if ( $ts ) {
				wp_unschedule_event( $ts, $hook );
			}
		}

		// Unschedule AI diagnostic cron job
		if ( class_exists( 'Sitepulse_AI_Diagnostic_Cron' ) ) {
			Sitepulse_AI_Diagnostic_Cron::unschedule();
		}

		// Stop checking in with the SitePulse dashboard and running its updates
		Sitepulse_Remote_Management::unschedule();
		Sitepulse_Remote_Updates::unschedule();
		Sitepulse_Remote_Recovery::unschedule();

		// Stop checking that wp-admin can be reached
		Sitepulse_Admin_Access::unschedule();
	}

	/**
	 * Activates the plugin enable the trackers.
	 */
	public function activate() {
		update_option( SITEPULSE_PROFILER_ENABLED, true );
		update_option( SITEPULSE_CURL_API_ENABLED, true );
		update_option( 'sitepulse_plugins_profiler_enabled', true );
		delete_option( Sitepulse_Monitoring::PAUSED_OPTION );
		$this->upgrade_data();
		
		// Set transient to trigger onboarding redirect
		set_transient( 'sitepulse_activation_redirect', true, 30 );

		// Schedule site status reports every six hours
		if ( class_exists( 'Sitepulse_Cron_Manager' ) ) {
			Sitepulse_Cron_Manager::schedule_daily_api_request();
		}
	}

	/**
	 * Bring stored data up to date after an update; updates do not run the activation hook.
	 */
	public function maybe_upgrade() {
		if ( (int) get_option( 'sitepulse_schema_version', 0 ) < self::SCHEMA_VERSION ) {
			$this->upgrade_data();
		}
	}

	/**
	 * Remove state of the retired single-page tracking mode, repair the stored
	 * External Requests switch and record the schema version.
	 */
	public function upgrade_data() {
		foreach ( array( 'sitepulse_report_mode_active', 'sitepulse_pageloadhttp_curlstatus', 'sitepulse_pageloadhttp_loadstatus', 'sitepulse_current_tracked_pageid' ) as $legacy_option ) {
			delete_option( $legacy_option );
		}
		delete_transient( 'sitepulse_load_single_page_list' );
		delete_transient( 'sitepulse_single_page_list' );

		// Earlier versions saved a switched-off External Requests tracker as the string "disabled", which reads as on.
		if ( 'disabled' === get_option( SITEPULSE_CURL_API_ENABLED ) ) {
			update_option( SITEPULSE_CURL_API_ENABLED, false, false );
		}

		update_option( 'sitepulse_schema_version', self::SCHEMA_VERSION );
	}

	// Admin dismissable notice when trackers are disabled
	public function admin_notice_trackers_disabled() {
		$profiler_enabled = ( get_option( SITEPULSE_PROFILER_ENABLED ) == '1' );
		$curl_enabled     = ( get_option( SITEPULSE_CURL_API_ENABLED ) == '1' );

		if ( $profiler_enabled && $curl_enabled ) {
			return;
		}

		// check if notice was dismissed
		$dismissed = get_user_meta( get_current_user_id(), 'sitepulse_trackers_disabled_notice_dismissed', true );
		if ( $dismissed ) {
			return;
		}

		if ( Sitepulse_Monitoring::is_paused() ) {
			printf(
				'<div id="sitepulse-trackers-disabled-notice" class="notice notice-info is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'SitePulse monitoring is paused, so no performance data is being collected. Your settings and history are kept.', 'sitepulse' ),
				esc_url( Sitepulse_Monitoring::toggle_url() ),
				esc_html__( 'Resume monitoring', 'sitepulse' )
			);
			return;
		}

		$class = 'notice notice-warning is-dismissible';
		if ( ! $profiler_enabled && ! $curl_enabled ) {
			$message = esc_html__( 'SitePulse monitoring is paused. Both the Performance Monitor and External Requests tracker are disabled. Please enable them in the SitePulse dashboard to start tracking performance.', 'sitepulse' );
		} elseif ( ! $profiler_enabled ) {
			$message = esc_html__( 'SitePulse Performance Monitor is disabled. Please enable it in the SitePulse dashboard to start tracking performance.', 'sitepulse' );
		} else {
			$message = esc_html__( 'SitePulse External Requests tracker is disabled. Please enable it in the SitePulse dashboard to start tracking external connections.', 'sitepulse' );
		}

		printf( '<div id="sitepulse-trackers-disabled-notice" class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) ); 
	}

	/**
	 * Admin notice to run onboarding wizard
	 */
	public function admin_notice_onboarding() {
		// Only show on SitePulse pages
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, 'sitepulse' ) === false ) {
			return;
		}

		$onboarding = Sitepulse_Onboarding::getInstance();
		
		// Don't show if completed
		if ( $onboarding->is_onboarding_completed() ) {
			return;
		}

		// Only show if dismissed
		if ( ! $onboarding->is_onboarding_dismissed() ) {
			return;
		}

		// check if notice was dismissed
		$dismissed = get_user_meta( get_current_user_id(), 'sitepulse_onboarding_notice_dismissed', true );
		if ( $dismissed ) {
			return;
		}

		$class = 'notice notice-info is-dismissible';
		$onboarding_url = admin_url( 'admin.php?page=wpsp_sitepulse_onboarding' );
		$message = sprintf(
			/* translators: %s: URL to onboarding page */
			esc_html__( 'Want to get started with SitePulse? Run the %s to configure the plugin.', 'sitepulse' ),
			'<a href="' . esc_url( $onboarding_url ) . '">' . esc_html__( 'setup wizard', 'sitepulse' ) . '</a>'
		);

		printf( '<div id="sitepulse-onboarding-notice" class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), wp_kses_post( $message ) ); 
	}
}

$sitepulse_loader = new Sitepulse_Loader();
