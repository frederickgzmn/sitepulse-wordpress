<?php
/**
 * Plugin blocklist: the plugins an administrator does not allow to be installed on this site.
 *
 * A plugin is blocked by its exact slug, or by a term: every word of the term is found in the
 * plugin's slug, or every word in its name ("file manager" blocks wp-file-manager and "Advanced
 * File Manager", and not a plugin that only has "file" in its name). The list, and the message
 * shown for a blocked plugin, are edited under SitePulse Settings.
 *
 * WordPress itself refuses the installation. Every way of installing a plugin (the Add Plugins
 * screen, an uploaded zip file, the REST API, WP-CLI, another plugin) unpacks the package and
 * asks the upgrader_source_selection filter before it copies anything into the plugins folder,
 * and a blocked package is turned away there. The Add Plugins screen also gets its answer before
 * anything is downloaded, and shows a disabled button and the message on a blocked plugin's card.
 *
 * Only new installations are refused. A plugin that is already installed stays as it is: it can
 * be activated, updated, rolled back and replaced by an uploaded zip file. SitePulse itself is
 * never blocked.
 *
 * The list stays in this site's database and is not sent anywhere. The option name and the stored
 * format are those of the discontinued SitePulse Pro plugin, so a site that moves from it keeps
 * its blocklist.
 *
 * @package SitePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Sitepulse_Plugin_Blocklist
 */
class Sitepulse_Plugin_Blocklist {

	/**
	 * Option with the blocklist: 'terms' and 'exact' (lists of lowercase strings) and 'message'.
	 *
	 * @var string
	 */
	const OPTION = 'sitepulse_pro_plugin_blocklist';

	/**
	 * admin-post action and nonce action of the settings form.
	 *
	 * @var string
	 */
	const ACTION = 'sitepulse_plugin_blocklist';

	/**
	 * Error code of a refused installation.
	 *
	 * @var string
	 */
	const ERROR_CODE = 'sitepulse_plugin_blocked';

	/**
	 * Longest message kept, in characters.
	 *
	 * @var int
	 */
	const MAX_MESSAGE_LENGTH = 255;

	/**
	 * SitePulse's own slug and text domain.
	 *
	 * @var string
	 */
	const OWN_SLUG = 'sitepulse';

	/**
	 * Register the settings form, the refusal of blocked installations and the Add Plugins screen's cards.
	 */
	public static function init() {
		// The discontinued SitePulse Pro plugin enforces the same stored list itself.
		if ( defined( 'SITEPULSE_PRO_IS_ACTIVE' ) && SITEPULSE_PRO_IS_ACTIVE ) {
			return;
		}

		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_save' ) );
		add_action( 'sitepulse_settings_after_form', array( __CLASS__, 'render_settings' ), 20 );

		// The refusal itself: WordPress asks before it copies an unpacked package into the plugins folder.
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'block_package' ), 10, 4 );
		// The Add Plugins screen's two ways of installing get their answer before anything is downloaded.
		add_action( 'admin_action_install-plugin', array( __CLASS__, 'block_repo_install' ) );
		add_action( 'wp_ajax_install-plugin', array( __CLASS__, 'block_ajax_install' ), 0 );

		// What the Add Plugins screen shows on the card of a blocked plugin.
		add_filter( 'plugin_install_action_links', array( __CLASS__, 'mark_card' ), 99, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * The message for a blocked plugin until the administrator writes one.
	 *
	 * @return string
	 */
	public static function default_message() {
		return __( 'This plugin is blocked by the administrator of this site.', 'sitepulse' );
	}

	/**
	 * The stored blocklist. Anything that is not a list of texts is read as empty.
	 *
	 * @return array 'terms' and 'exact' (lists of lowercase strings) and 'message'.
	 */
	public static function get_blocklist() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$list   = array(
			'terms'   => array(),
			'exact'   => array(),
			'message' => self::default_message(),
		);

		foreach ( array( 'terms', 'exact' ) as $kind ) {
			$entries = isset( $stored[ $kind ] ) && is_array( $stored[ $kind ] ) ? $stored[ $kind ] : array();
			foreach ( $entries as $entry ) {
				$entry = is_string( $entry ) ? self::lower( trim( $entry ) ) : '';
				if ( '' !== $entry ) {
					$list[ $kind ][] = $entry;
				}
			}
		}

		if ( isset( $stored['message'] ) && is_string( $stored['message'] ) && '' !== trim( $stored['message'] ) ) {
			$list['message'] = trim( $stored['message'] );
		}

		return $list;
	}

	/**
	 * The message shown for a blocked plugin.
	 *
	 * @return string
	 */
	public static function get_blocked_message() {
		$list = self::get_blocklist();

		return $list['message'];
	}

	/**
	 * Turn what the settings form sent into the stored format.
	 *
	 * @param mixed $input 'terms' and 'exact' as texts with one entry per line or separated by commas, and 'message'.
	 * @return array 'terms', 'exact' and 'message', as stored.
	 */
	public static function sanitize_blocklist( $input ) {
		$input = is_array( $input ) ? $input : array();
		$exact = array();

		foreach ( self::split_list( isset( $input['exact'] ) ? $input['exact'] : '' ) as $slug ) {
			// A slug as WordPress.org writes it. An entry with spaces is a name, not a slug: it is left out, not cut up.
			if ( 1 === preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $slug ) ) {
				$exact[] = $slug;
			}
		}

		$message = isset( $input['message'] ) && is_string( $input['message'] ) ? sanitize_text_field( $input['message'] ) : '';

		return array(
			'terms'   => self::split_list( isset( $input['terms'] ) ? $input['terms'] : '' ),
			'exact'   => $exact,
			'message' => '' !== $message ? mb_substr( $message, 0, self::MAX_MESSAGE_LENGTH ) : self::default_message(),
		);
	}

	/**
	 * The entries of a text with one entry per line or separated by commas, in lowercase and once each.
	 * The words of an entry stay together: "file manager" is one term.
	 *
	 * @param mixed $raw Text from the settings form.
	 * @return string[]
	 */
	private static function split_list( $raw ) {
		$entries = array();

		foreach ( is_string( $raw ) ? (array) preg_split( '/[\r\n,]+/', $raw ) : array() as $entry ) {
			$entry = self::lower( sanitize_text_field( $entry ) );
			if ( '' !== $entry ) {
				$entries[ $entry ] = $entry;
			}
		}

		return array_values( $entries );
	}

	/**
	 * Lowercase, for names in any alphabet where the server can.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	private static function lower( $value ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	/**
	 * Whether WordPress refuses to install this plugin: the blocklist names it, it is not SitePulse and
	 * it is not installed yet.
	 *
	 * @param mixed $slug The plugin's slug: its folder on WordPress.org and in the plugins folder.
	 * @param mixed $name The plugin's name, when it is known.
	 * @return bool
	 */
	public static function is_plugin_blocked( $slug, $name = '' ) {
		$folder = is_string( $slug ) ? trim( $slug ) : '';
		$slug   = self::lower( $folder );
		// WordPress.org writes "&" in a name as "&amp;", which the term "amp" would match.
		$name = is_string( $name ) ? self::lower( trim( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ) ) : '';

		if ( self::is_exempt( $folder ) ) {
			return false;
		}

		$list = self::get_blocklist();
		if ( in_array( $slug, $list['exact'], true ) ) {
			return true;
		}

		foreach ( $list['terms'] as $term ) {
			// Slugs join their words with hyphens, so a term's hyphens, underscores and dots separate words as spaces do.
			$words = preg_split( '/[\s._-]+/u', $term, -1, PREG_SPLIT_NO_EMPTY );
			if ( $words && ( self::has_words( $slug, $words ) || self::has_words( $name, $words ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether every word is found in a text.
	 *
	 * @param string   $text  Lowercase slug or name.
	 * @param string[] $words Lowercase words, none of them empty.
	 * @return bool
	 */
	private static function has_words( $text, array $words ) {
		foreach ( $words as $word ) {
			if ( false === strpos( $text, $word ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the blocklist leaves a plugin alone whatever it lists: SitePulse itself, and a plugin
	 * whose folder is already in the plugins folder (installing it again updates or replaces it).
	 *
	 * @param string $folder The plugin's slug or folder name, as written.
	 * @return bool
	 */
	private static function is_exempt( $folder ) {
		if ( self::OWN_SLUG === self::lower( $folder ) ) {
			return true;
		}

		// One folder name, and nothing that leads out of the plugins folder.
		return 1 === preg_match( '/^[^\/\\\\\x00]+$/', $folder ) && ! in_array( $folder, array( '.', '..' ), true ) && is_dir( WP_PLUGIN_DIR . '/' . $folder );
	}

	/**
	 * Refuse an unpacked plugin package that the blocklist names, before WordPress copies it into the
	 * plugins folder. Updates are let through.
	 *
	 * @param mixed $source        Folder of the unpacked package, or what an earlier filter made of it.
	 * @param mixed $remote_source Folder the package was unpacked into.
	 * @param mixed $upgrader      WordPress's upgrader.
	 * @param mixed $hook_extra    What is being installed: 'action' is 'install' for a new plugin.
	 * @return mixed The source as given, or a WP_Error for a blocked plugin.
	 */
	public static function block_package( $source, $remote_source = '', $upgrader = null, $hook_extra = array() ) {
		if ( ! is_string( $source ) || '' === $source || ! $upgrader instanceof Plugin_Upgrader ) {
			return $source;
		}
		if ( ! is_array( $hook_extra ) || ! isset( $hook_extra['action'] ) || 'install' !== $hook_extra['action'] ) {
			return $source;
		}

		$headers = self::package_headers( $source );
		if ( self::OWN_SLUG === $headers['text_domain'] || ! self::is_plugin_blocked( basename( $source ), $headers['name'] ) ) {
			return $source;
		}

		return new WP_Error( self::ERROR_CODE, self::get_blocked_message() );
	}

	/**
	 * The name and text domain an unpacked package gives in its plugin header.
	 *
	 * @param string $source Folder of the unpacked package.
	 * @return array 'name' and 'text_domain', empty for a package without a plugin header.
	 */
	private static function package_headers( $source ) {
		$files = is_dir( $source ) ? glob( rtrim( $source, '/\\' ) . '/*.php' ) : array();

		foreach ( is_array( $files ) ? $files : array() as $file ) {
			$headers = get_file_data(
				$file,
				array(
					'name'        => 'Plugin Name',
					'text_domain' => 'Text Domain',
				)
			);
			if ( '' !== $headers['name'] ) {
				return $headers;
			}
		}

		return array(
			'name'        => '',
			'text_domain' => '',
		);
	}

	/**
	 * Whether the Add Plugins screen may not install the plugin with this slug. Asked before
	 * WordPress downloads anything; block_package() still checks the package itself.
	 *
	 * @param string $slug Slug from the request.
	 * @return bool
	 */
	private static function refuses_install( $slug ) {
		// WordPress refuses a user who may not install plugins in its own words.
		if ( '' === $slug || ! current_user_can( 'install_plugins' ) ) {
			return false;
		}
		if ( self::is_plugin_blocked( $slug ) ) {
			return true;
		}

		// Terms also apply to the plugin's name, which only WordPress.org knows at this point.
		$list = self::get_blocklist();
		if ( empty( $list['terms'] ) || self::is_exempt( $slug ) ) {
			return false;
		}

		return self::is_plugin_blocked( $slug, self::catalog_name( $slug ) );
	}

	/**
	 * The name WordPress.org gives a plugin, as the Add Plugins screen shows it.
	 *
	 * @param string $slug Plugin slug.
	 * @return string Empty when WordPress.org does not answer or does not know the plugin.
	 */
	private static function catalog_name( $slug ) {
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$plugin = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array( 'sections' => false ),
			)
		);

		return is_object( $plugin ) && ! is_wp_error( $plugin ) && isset( $plugin->name ) && is_string( $plugin->name ) ? $plugin->name : '';
	}

	/**
	 * Stop an installation started with a link (update.php?action=install-plugin), with the message.
	 * WordPress checks the link's nonce right after this; nothing is changed here.
	 */
	public static function block_repo_install() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which plugin the request is about.
		$slug = isset( $_REQUEST['plugin'] ) && is_string( $_REQUEST['plugin'] ) ? sanitize_key( wp_unslash( $_REQUEST['plugin'] ) ) : '';
		if ( ! self::refuses_install( $slug ) ) {
			return;
		}

		wp_die(
			'<h1>' . esc_html__( 'Plugin installation blocked', 'sitepulse' ) . '</h1>' .
			'<p>' . esc_html( self::get_blocked_message() ) . '</p>' .
			'<p><a href="' . esc_url( admin_url( 'plugin-install.php' ) ) . '">' . esc_html__( 'Back to Add Plugins', 'sitepulse' ) . '</a></p>',
			esc_html__( 'Plugin installation blocked', 'sitepulse' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Stop an installation started with the Install Now button, with the message. Runs before
	 * WordPress's own handler and answers in its format, so the card shows why the installation failed.
	 */
	public static function block_ajax_install() {
		// The nonce WordPress's handler checks next; a request without it is left for WordPress to refuse.
		if ( ! check_ajax_referer( 'updates', false, false ) ) {
			return;
		}

		$slug = isset( $_POST['slug'] ) && is_string( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		if ( ! self::refuses_install( $slug ) ) {
			return;
		}

		wp_send_json_error(
			array(
				'install'      => 'plugin',
				'slug'         => $slug,
				'errorCode'    => self::ERROR_CODE,
				'errorMessage' => self::get_blocked_message(),
			)
		);
	}

	/**
	 * On the Add Plugins screen, put a disabled button that carries the message in the place of
	 * Install Now on a blocked plugin's card. The plugin's other links stay.
	 *
	 * @param mixed $links  The card's links, as HTML.
	 * @param mixed $plugin The plugin as WordPress.org describes it: 'slug' and 'name'.
	 * @return mixed
	 */
	public static function mark_card( $links, $plugin ) {
		$plugin = is_object( $plugin ) ? get_object_vars( $plugin ) : $plugin;
		if ( ! is_array( $links ) || ! is_array( $plugin ) || ! isset( $plugin['slug'] ) || ! self::is_plugin_blocked( $plugin['slug'], isset( $plugin['name'] ) ? $plugin['name'] : '' ) ) {
			return $links;
		}

		$message = self::get_blocked_message();
		$kept    = array(
			'<button type="button" class="button button-disabled sitepulse-blocked-button" disabled="disabled" data-sitepulse-blocked="' . esc_attr( $message ) . '" title="' . esc_attr( $message ) . '">' . esc_html__( 'Blocked', 'sitepulse' ) . '</button>',
		);
		foreach ( $links as $link ) {
			if ( ! is_string( $link ) || false === strpos( $link, 'install-now' ) ) {
				$kept[] = $link;
			}
		}

		return $kept;
	}

	/**
	 * Load the style and script of blocked cards on the Add Plugins screen, when something is blocked.
	 *
	 * @param mixed $hook_suffix The wp-admin page being shown.
	 */
	public static function enqueue_assets( $hook_suffix = '' ) {
		if ( 'plugin-install.php' !== $hook_suffix || 0 === self::count_entries() ) {
			return;
		}

		wp_enqueue_style( 'sitepulse-plugin-blocklist', SITEPULSE_ADMIN_ASSETS_CSS_URL . 'plugin-blocklist.css', array(), SITEPULSE_VERSION );
		wp_enqueue_script( 'sitepulse-plugin-blocklist', SITEPULSE_ADMIN_ASSETS_JS_URL . 'plugin-blocklist.js', array(), SITEPULSE_VERSION, true );
	}

	/**
	 * How many terms and exact slugs the blocklist has.
	 *
	 * @return int
	 */
	private static function count_entries() {
		$list = self::get_blocklist();

		return count( $list['terms'] ) + count( $list['exact'] );
	}

	/**
	 * Show the blocklist below the SitePulse settings form.
	 *
	 * @param string $context easy for the Simple dashboard, advanced otherwise.
	 */
	public static function render_settings( $context = 'advanced' ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$sp_blocklist = self::view( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the outcome of saving, shown as a notice.
		include SITEPULSE_PATH . ( 'easy' === $context ? 'templates/easy/partials/plugin-blocklist.php' : 'templates/backend/plugin_blocklist.php' );
	}

	/**
	 * What the settings show.
	 *
	 * @param array $query The request's query arguments: sp_blocklist names the outcome of saving.
	 * @return array 'terms' and 'exact' (one entry per line), 'message', 'max_length', 'count', 'label', 'notice' (null, or 'type' and 'text'), 'action' and 'nonce_action'.
	 */
	public static function view( array $query = array() ) {
		$list    = self::get_blocklist();
		$count   = self::count_entries();
		$code    = isset( $query['sp_blocklist'] ) && is_string( $query['sp_blocklist'] ) ? $query['sp_blocklist'] : '';
		$notices = array(
			'saved'          => array( 'success', __( 'The plugin blocklist was saved.', 'sitepulse' ) ),
			'slugs_left_out' => array( 'warning', __( 'The plugin blocklist was saved without some lines under Exact slugs. A slug has only letters, digits, hyphens and underscores, and no spaces, such as hello-dolly. To block plugins by a word of their name, add the word under Blocked terms.', 'sitepulse' ) ),
		);
		$notice  = null;
		if ( isset( $notices[ $code ] ) ) {
			$notice = array(
				'type' => $notices[ $code ][0],
				'text' => $notices[ $code ][1],
			);
		}
		/* translators: %s: number of terms and slugs on the plugin blocklist */
		$label = $count > 0 ? sprintf( _n( '%s entry', '%s entries', $count, 'sitepulse' ), number_format_i18n( $count ) ) : __( 'Nothing blocked', 'sitepulse' );

		return array(
			'terms'        => implode( "\n", $list['terms'] ),
			'exact'        => implode( "\n", $list['exact'] ),
			'message'      => $list['message'],
			'max_length'   => self::MAX_MESSAGE_LENGTH,
			'count'        => $count,
			'label'        => $label,
			'notice'       => $notice,
			'action'       => admin_url( 'admin-post.php' ),
			'nonce_action' => self::ACTION,
		);
	}

	/**
	 * Save the blocklist from the settings form.
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitepulse' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$input = array();
		foreach ( array( 'terms', 'exact', 'message' ) as $field ) {
			$value           = isset( $_POST[ 'sitepulse_blocklist_' . $field ] ) ? wp_unslash( $_POST[ 'sitepulse_blocklist_' . $field ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_blocklist() cleans each entry.
			$input[ $field ] = is_string( $value ) ? $value : '';
		}

		$list = self::sanitize_blocklist( $input );
		update_option( self::OPTION, $list, false );

		// A line under Exact slugs that is not a slug was left out: say so, instead of looking saved.
		$outcome = count( $list['exact'] ) < count( self::split_list( $input['exact'] ) ) ? 'slugs_left_out' : 'saved';
		$referer = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'sp_blocklist', $outcome, $referer ? $referer : admin_url( 'admin.php?page=wpsp_sitepulse_settings' ) ) . '#sitepulse-plugin-blocklist' );
		exit;
	}
}
