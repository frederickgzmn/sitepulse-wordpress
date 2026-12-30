<?php
/**
 * Remote management: installing and activating a backup plugin from the SitePulse dashboard.
 *
 * The dashboard names one of two plugins, UpdraftPlus or BackWPup, and nothing else: no address,
 * no file and no version. The package is the one WordPress.org offers for that plugin, installed
 * by WordPress's own upgrader as from the Plugins screen. The site's pages are checked before and
 * after the activation, and a plugin that breaks one is deactivated again.
 *
 * @package SitePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs install_backup_plugin commands as a WordPress cron job.
 */
class Sitepulse_Remote_Install {

	/** Commands handled here. */
	const COMMANDS = array( 'install_backup_plugin' );

	/**
	 * The backup plugins the dashboard may install: their WordPress.org slug, main file and name.
	 * The list is fixed here, so no request can make the site install anything else.
	 */
	const PLUGINS = array(
		'updraftplus' => array(
			'slug' => 'updraftplus',
			'file' => 'updraftplus/updraftplus.php',
			'name' => 'UpdraftPlus',
		),
		'backwpup'    => array(
			'slug' => 'backwpup',
			'file' => 'backwpup/backwpup.php',
			'name' => 'BackWPup',
		),
	);

	/** Cron hook that runs the installation. */
	const JOB_HOOK = 'sitepulse_remote_install_job';

	/** Option holding the installation being run. */
	const JOB_OPTION = 'sitepulse_remote_install_job';

	/** Transient held while a request runs the installation. */
	const LOCK = 'sitepulse_remote_install_lock';

	/** Seconds before a request that found the installation locked looks again. */
	const RETRY_SECONDS = 60;

	/** Seconds a request may take to install and activate the plugin. */
	const TIME_LIMIT = 600;

	/** Seconds after its receipt within which an installation may still start. */
	const START_SECONDS = 3600;

	/** Where WordPress.org keeps the packages of its plugins. */
	const PACKAGES = 'https://downloads.wordpress.org/plugin/';

	/** Longest text of a problem reported to the dashboard. */
	const MESSAGE_LENGTH = 300;

	/**
	 * Run the installation in cron, and keep it scheduled.
	 */
	public static function init() {
		add_action( self::JOB_HOOK, array( __CLASS__, 'run_job' ) );

		if ( ( is_admin() || wp_doing_cron() ) && self::running() && ! wp_next_scheduled( self::JOB_HOOK ) ) {
			self::schedule( 0 );
		}
	}

	/**
	 * Start a command; it is answered when it is done.
	 *
	 * @param string $id   Command id.
	 * @param array  $args Command arguments: provider.
	 * @return array|null status, result and error for the API; null while it runs.
	 */
	public static function run_command( $id, array $args ) {
		$provider = $args['provider'] ?? null;
		if ( ! is_string( $provider ) || ! isset( self::PLUGINS[ $provider ] ) ) {
			return self::failed( 'invalid_arguments' );
		}
		// An earlier installation that WP-Cron never started is over: it is answered now, and
		// does not stand in the way of this one.
		$earlier = self::job();
		if ( null !== $earlier && self::never_started( $earlier ) ) {
			self::finish( $earlier, self::failed( 'expired' ) );
		}
		if ( self::running() || Sitepulse_Remote_Updates::running() || Sitepulse_Remote_Recovery::running() ) {
			return self::failed( 'update_running' );
		}
		// One backup plugin is enough: a second one would back the site up twice.
		foreach ( Sitepulse_Remote_Backups::providers() as $active ) {
			if ( $active['supported'] && $active['id'] !== $provider ) {
				return self::failed( 'backup_plugin_active' );
			}
		}

		Sitepulse_Remote_Updates::load_admin_api();
		if ( ! wp_is_file_mod_allowed( 'sitepulse_remote_updates' ) || 'direct' !== get_filesystem_method() ) {
			return self::failed( 'cannot_update' );
		}
		if ( ! Sitepulse_Remote_Updates::enough_disk() ) {
			return self::failed( 'not_enough_disk' );
		}

		self::save_job(
			array(
				'command'     => $id,
				'provider'    => $provider,
				'args'        => array( 'provider' => $provider ),
				'phase'       => 'waiting',
				'file'        => '',
				'installed'   => false,
				'since'       => 0,
				'baseline'    => array(),
				'received_at' => time(),
			)
		);
		self::schedule( 0 );

		return null;
	}

	/**
	 * Run the installation, once: a request that ended before it finished is not run again.
	 */
	public static function run_job() {
		$job = self::job();
		if ( null === $job ) {
			return;
		}
		// Another request is running it.
		if ( get_transient( self::LOCK ) ) {
			self::schedule( self::RETRY_SECONDS );
			return;
		}
		Sitepulse_Remote_Updates::load_admin_api();
		if ( 'waiting' !== $job['phase'] ) {
			self::resume( $job );
			return;
		}
		if ( self::never_started( $job ) ) {
			self::finish( $job, self::failed( 'expired' ) );
			return;
		}
		if ( Sitepulse_Remote_Management::is_blocked() ) {
			self::finish( $job, self::failed( 'blocked' ) );
			return;
		}

		self::report_start( $job );
		self::finish(
			$job,
			self::locked(
				static function () use ( $job ) {
					return self::install_and_activate( $job );
				}
			)
		);
	}

	/**
	 * Run a part of the installation as the only request that does.
	 *
	 * A PHP time limit or crash can end the request while the plugin is installed, activated or
	 * checked. WordPress still runs its shutdown actions then: they free the installation for
	 * the next request, which goes on from what this one saved and answers.
	 *
	 * @param callable $part What to run.
	 * @return array The command's outcome.
	 */
	private static function locked( callable $part ) {
		set_transient( self::LOCK, 1, self::TIME_LIMIT );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( self::TIME_LIMIT );
		}
		$ending = static function () {
			delete_transient( self::LOCK );
		};
		add_action( 'shutdown', $ending, 1 );
		try {
			return $part();
		} finally {
			remove_action( 'shutdown', $ending, 1 );
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Go on with an installation whose request ended before it answered, without installing or
	 * activating anything again. A plugin that request activated is checked now, once, as it
	 * would have been: some plugins end the request that activates them, to show a welcome page.
	 *
	 * @param array $job The installation.
	 */
	private static function resume( array $job ) {
		$file = $job['file'];
		if ( 'activating' !== $job['phase'] || '' === $file || ! is_plugin_active( $file ) ) {
			self::finish( $job, self::interrupted( $job ) );
			return;
		}

		// A request that ends during this check too is not given a third try.
		$job['phase'] = 'checking';
		self::save_job( $job );
		self::finish(
			$job,
			self::locked(
				static function () use ( $job, $file ) {
					return self::check( $job, $file, (array) $job['baseline'] );
				}
			)
		);
	}

	/**
	 * @return bool Whether an installation is being run. One that could not start in time is not:
	 *              on a site whose WP-Cron does not run, it would hold up every later update.
	 */
	public static function running() {
		$job = self::job();

		return null !== $job && ! self::never_started( $job );
	}

	/**
	 * @param array $job The installation.
	 * @return bool Whether it waited too long for WP-Cron to start it; run_job() answers it as expired.
	 */
	private static function never_started( array $job ) {
		return 'waiting' === $job['phase'] && time() - (int) $job['received_at'] > self::START_SECONDS;
	}

	/**
	 * Stop running an installation; the plugin is being deactivated.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::JOB_HOOK );
	}

	/**
	 * @param string $provider updraftplus or backwpup.
	 * @return string The plugin's name; the id itself for another plugin.
	 */
	public static function name( $provider ) {
		return self::PLUGINS[ $provider ]['name'] ?? $provider;
	}

	/**
	 * Check the site, install the plugin when it is not there, activate it and check the site
	 * again. Nothing is installed on a site whose pages already fail or cannot be checked.
	 *
	 * @param array $job The installation.
	 * @return array The command's outcome.
	 */
	private static function install_and_activate( array $job ) {
		$provider = $job['provider'];
		$file     = self::installed_file( $provider );
		if ( '' !== $file && is_plugin_active( $file ) ) {
			return self::done( $provider, $file, false, false );
		}
		// An inactive copy SitePulse could not back the site up with is not turned on: its
		// administrator updates or deletes it first.
		if ( '' !== $file ) {
			$copy = self::details( $provider, $file, false, false );
			if ( ! $copy['supported'] ) {
				return self::failed( 'outdated_copy', $copy );
			}
		}

		$baseline = Sitepulse_Remote_Health::check();
		$unusable = Sitepulse_Remote_Health::baseline_error( $baseline );
		if ( null !== $unusable ) {
			// Which pages, and how they failed: a site in maintenance mode answers 503, for one.
			return self::failed(
				$unusable,
				array(
					'provider' => $provider,
					'problems' => array_slice( Sitepulse_Remote_Health::problems( array(), $baseline ), 0, 5 ),
				)
			);
		}

		if ( '' === $file ) {
			$package = self::package( $provider );
			if ( is_string( $package ) ) {
				return self::failed( $package );
			}
			$job['phase'] = 'installing';
			self::save_job( $job );

			$message = self::install( $package['link'] );
			$file    = self::installed_file( $provider );
			if ( null !== $message || '' === $file ) {
				return self::failed( 'install_failed', array( 'provider' => $provider ) + self::message( (string) $message ) );
			}
			$job['installed'] = true;
		}

		$job['phase']    = 'activating';
		$job['file']     = $file;
		$job['since']    = (int) current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- SitePulse's error log stores this time.
		$job['baseline'] = $baseline;
		self::save_job( $job );

		$message = self::activate( $file );
		if ( ! is_plugin_active( $file ) ) {
			return self::failed( 'activation_failed', self::details( $provider, $file, $job['installed'], false ) + self::message( (string) $message ) );
		}

		return self::check( $job, $file, $baseline );
	}

	/**
	 * Load the site's pages again now that the plugin is active, and deactivate it when one of
	 * them broke or the plugin's code logged a fatal error.
	 *
	 * @param array  $job      The installation.
	 * @param string $file     Plugin file.
	 * @param array  $baseline The pages as they were before the plugin was activated.
	 * @return array The command's outcome.
	 */
	private static function check( array $job, $file, array $baseline ) {
		sleep( (int) apply_filters( 'sitepulse_remote_health_check_delay', Sitepulse_Remote_Updates::HEALTH_CHECK_DELAY ) );
		$problems = Sitepulse_Remote_Health::problems( $baseline, Sitepulse_Remote_Health::check() );
		if ( ! $problems ) {
			// Fatal errors in the plugin's code that the checked pages did not show.
			$problems = Sitepulse_Remote_Health::logged_fatal_errors( WP_PLUGIN_DIR . '/' . dirname( $file ) . '/', (int) $job['since'] );
		}
		if ( $problems ) {
			deactivate_plugins( $file );
			return self::failed( 'health_check_failed', self::details( $job['provider'], $file, $job['installed'], is_plugin_active( $file ) ) + array( 'problems' => array_slice( $problems, 0, 5 ) ) );
		}

		return self::done( $job['provider'], $file, $job['installed'], true );
	}

	/**
	 * A request that installed or activated the plugin ended before it answered, and nothing is
	 * left to go on with. A plugin that is active and could not be checked is deactivated again;
	 * installed files stay, inactive.
	 *
	 * @param array $job The installation.
	 * @return array The command's outcome.
	 */
	private static function interrupted( array $job ) {
		$provider = $job['provider'];
		$file     = '' !== $job['file'] ? $job['file'] : self::installed_file( $provider );
		if ( '' === $file ) {
			return self::failed( 'interrupted', array( 'provider' => $provider ) );
		}

		$installed = $job['installed'] || 'installing' === $job['phase'];
		if ( 'activating' !== $job['phase'] ) {
			// Active, and its check ended a request twice: it is not left on without one.
			if ( 'checking' === $job['phase'] && is_plugin_active( $file ) ) {
				deactivate_plugins( $file );
			}
			return self::failed( 'interrupted', self::details( $provider, $file, $installed, is_plugin_active( $file ) ) );
		}

		// The activation ended the request before WordPress recorded the plugin as active: a PHP
		// fatal error in the plugin, which SitePulse's error log may have.
		$errors = Sitepulse_Remote_Health::logged_fatal_errors( WP_PLUGIN_DIR . '/' . dirname( $file ) . '/', (int) $job['since'] );

		return self::failed( 'activation_failed', self::details( $provider, $file, $installed, false ) + self::message( (string) ( $errors[0] ?? '' ) ) );
	}

	/**
	 * The plugin's package at WordPress.org, as WordPress's own "Add Plugin" screen asks for it.
	 *
	 * @param string $provider updraftplus or backwpup.
	 * @return array|string link and version; or the error: no_package, requirements or unsupported_version.
	 */
	private static function package( $provider ) {
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$slug = self::PLUGINS[ $provider ]['slug'];
		$info = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array(
					'sections' => false,
					'reviews'  => false,
					'banners'  => false,
					'icons'    => false,
				),
			)
		);
		$info = is_object( $info ) && ! is_wp_error( $info ) ? (array) $info : array();
		$link = (string) ( $info['download_link'] ?? '' );
		// Only WordPress.org's own package of this very plugin, whatever answered the request.
		if ( 1 !== preg_match( '#^' . preg_quote( self::PACKAGES . $slug, '#' ) . '(\.[0-9A-Za-z._+-]{1,64})?\.zip$#', $link ) ) {
			return 'no_package';
		}
		if ( ( ! empty( $info['requires_php'] ) && version_compare( PHP_VERSION, (string) $info['requires_php'], '<' ) )
			|| ( ! empty( $info['requires'] ) && version_compare( (string) get_bloginfo( 'version' ), (string) $info['requires'], '<' ) ) ) {
			return 'requirements';
		}
		// A version SitePulse could not back the site up with is not installed.
		$version = (string) ( $info['version'] ?? '' );
		if ( '' !== $version && ! Sitepulse_Remote_Backups::supports( $provider, $version ) ) {
			return 'unsupported_version';
		}

		return array(
			'link'    => $link,
			'version' => $version,
		);
	}

	/**
	 * Install a package with WordPress's own upgrader, which never replaces a plugin that is there.
	 *
	 * @param string $package The package's address at WordPress.org.
	 * @return string|null Why it failed; null when WordPress installed it.
	 */
	private static function install( $package ) {
		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		// SitePulse reports the new plugin itself, as the command's result.
		Sitepulse_Remote_Events::$updating = true;
		try {
			$outcome = $upgrader->install( $package );
		} finally {
			Sitepulse_Remote_Events::$updating = false;
		}
		wp_clean_plugins_cache();
		if ( true === $outcome ) {
			return null;
		}
		if ( is_wp_error( $outcome ) ) {
			return $outcome->get_error_message();
		}
		// WordPress gives the reason to its skin: the error of the installation, or the last thing
		// it said, as "Download failed." with the server's answer.
		if ( is_wp_error( $skin->result ) ) {
			return $skin->result->get_error_message();
		}
		$said = $skin->get_upgrade_messages();

		return $said ? (string) end( $said ) : '';
	}

	/**
	 * Activate a plugin the way the Plugins screen does, with its activation code. WordPress
	 * loads the plugin first and records it as active only when that did not fail.
	 *
	 * @param string $file Plugin file.
	 * @return string|null What went wrong, if anything; the plugin may be active all the same.
	 */
	private static function activate( $file ) {
		$buffers = ob_get_level();
		try {
			$outcome = activate_plugin( $file );
		} catch ( Throwable $error ) {
			$outcome = new WP_Error( 'plugin_error', $error->getMessage() );
		}
		// WordPress buffers what the plugin prints while it is loaded; an error leaves that open.
		while ( ob_get_level() > $buffers ) {
			ob_end_clean();
		}

		return is_wp_error( $outcome ) ? $outcome->get_error_message() : null;
	}

	/**
	 * The plugin's main file when it is installed: in its usual folder, or in another one, as
	 * a copy uploaded by hand or a premium edition is.
	 *
	 * @param string $provider updraftplus or backwpup.
	 * @return string Plugin file; empty when the plugin is not installed.
	 */
	private static function installed_file( $provider ) {
		$usual = self::PLUGINS[ $provider ]['file'];
		wp_cache_delete( 'plugins', 'plugins' );
		$files = array_keys( get_plugins() );
		if ( in_array( $usual, $files, true ) ) {
			return $usual;
		}
		foreach ( $files as $file ) {
			if ( basename( $usual ) === basename( (string) $file ) && '.' !== dirname( (string) $file ) ) {
				return (string) $file;
			}
		}

		return '';
	}

	/**
	 * @param string $provider  updraftplus or backwpup.
	 * @param string $file      Plugin file.
	 * @param bool   $installed Whether this command installed the plugin.
	 * @param bool   $active    Whether the plugin is active now.
	 * @return array What the dashboard is told about the plugin.
	 */
	private static function details( $provider, $file, $installed, $active ) {
		$version = Sitepulse_Remote_Events::installed_version( 'plugin', $file );

		return array(
			'provider'  => $provider,
			'file'      => $file,
			'version'   => '' === $version ? null : $version,
			'supported' => '' !== $version && Sitepulse_Remote_Backups::supports( $provider, $version ),
			'installed' => (bool) $installed,
			'active'    => (bool) $active,
		);
	}

	/**
	 * @param string $provider  updraftplus or backwpup.
	 * @param string $file      Plugin file.
	 * @param bool   $installed Whether this command installed the plugin.
	 * @param bool   $activated Whether this command activated it.
	 * @return array A command that is done: the plugin is active.
	 */
	private static function done( $provider, $file, $installed, $activated ) {
		return Sitepulse_Remote_Management::command_result( 'done', self::details( $provider, $file, $installed, true ) + array( 'activated' => (bool) $activated ), null );
	}

	/**
	 * @param string $text A message of WordPress or of the plugin.
	 * @return array message: its first line, without markup; nothing for an empty text.
	 */
	private static function message( $text ) {
		$text = trim( wp_strip_all_tags( Sitepulse_Remote_Health::first_line( $text ) ) );

		return '' === $text ? array() : array( 'message' => substr( $text, 0, self::MESSAGE_LENGTH ) );
	}

	/**
	 * Tell the dashboard the installation is under way; its result says the rest.
	 *
	 * @param array $job The installation.
	 */
	private static function report_start( array $job ) {
		$client = Sitepulse_Remote_Management::client();
		if ( null === $client ) {
			return;
		}

		$client->post(
			'command-progress',
			array(
				'id'       => $job['command'],
				'progress' => array(
					'phase'   => 'installing',
					'percent' => null,
					'backup'  => null,
					'done'    => 0,
					'total'   => 1,
					'item'    => self::PLUGINS[ $job['provider'] ]['file'],
				),
			)
		);
	}

	/**
	 * Answer the command.
	 *
	 * @param array $job    The installation.
	 * @param array $result Its outcome.
	 */
	private static function finish( array $job, array $result ) {
		delete_option( self::JOB_OPTION );
		self::unschedule();
		wp_clean_plugins_cache();

		Sitepulse_Remote_Management::finish_command( $job['command'], self::COMMANDS[0], $job['args'], $result );
	}

	/**
	 * @param string     $error  Error code.
	 * @param array|null $result Details for the dashboard.
	 * @return array A failed command.
	 */
	private static function failed( $error, $result = null ) {
		return Sitepulse_Remote_Management::command_result( 'failed', $result, $error );
	}

	/**
	 * @return array|null The installation being run.
	 */
	private static function job() {
		$job = get_option( self::JOB_OPTION, null );
		return is_array( $job ) && isset( $job['command'], $job['provider'], $job['args'], $job['phase'], $job['file'], $job['installed'], $job['since'], $job['baseline'], $job['received_at'], self::PLUGINS[ $job['provider'] ] ) ? $job : null;
	}

	/**
	 * @param array $job The installation.
	 */
	private static function save_job( array $job ) {
		update_option( self::JOB_OPTION, $job, false );
	}

	/**
	 * @param int $seconds Seconds until a request runs the installation.
	 */
	private static function schedule( $seconds ) {
		wp_clear_scheduled_hook( self::JOB_HOOK );
		wp_schedule_single_event( time() + $seconds, self::JOB_HOOK );
	}
}
