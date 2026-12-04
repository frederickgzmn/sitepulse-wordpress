<?php
/**
 * The toolbar (admin bar) functionality of the plugin, shown on the front end
 * and in the admin for administrators:
 * - live load time and event counts
 * - "Analyze this page" for any front-end URL
 * - pause / resume monitoring
 * - whether the site's own server can reach its wp-admin
 * - the last PHP errors of the site
 */
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
class Sitepulse_Frontend {
	private $plugin;

	public function __construct($instance) {
		$this->plugin = $instance;

		// Register admin bar node on both admin and front-end (method checks capabilities)
		add_action('admin_bar_menu', [&$this, 'admin_bar_node'], 90);
	}

    public static function admin_bar_node($wp_admin_bar) {
        if ( ! current_user_can('manage_options' ) ) return;

        $stats = Sitepulse_Profiler::get_stored_stats();
        $sitepulse_stats_count = count( $stats );
        $count = count( Sitepulse_CurLoader::get_events() );
        $paused = Sitepulse_Monitoring::is_paused();
        $access = Sitepulse_Admin_Access::view();

        $left_icon = '<span class="wshp-left-icon" aria-hidden="true">'
            . '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="3" width="18" height="18" rx="4" fill="transparent"/><path d="M4 12h4l2-5 3 10 2-6h5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>'
            . '</span>';

        $time_load = $time_load_in_ms = self::get_current_load_time();

        // $time_load seconds, minutes or hours formatting can be added here if needed
        $time_format_siteload = 'ms';
        if ( $time_load >= 3600000 ) {
            $time_load /= 3600000;
            $time_format_siteload = 'hr';
        } elseif ( $time_load >= 60000 ) {
            $time_load /= 60000;
            $time_format_siteload = 'min';
        } elseif ( $time_load >= 1000 ) {
            $time_load /= 1000;
            $time_format_siteload = 's';
        }

        // Telemetry
        if ( $time_load_in_ms ) {
            if ( $time_load_in_ms < 1000 ) {
                $time_load = '<span class="wshp-site-load-time green" aria-hidden="true"> ' . __('Load Time', 'sitepulse') . ': ' . number_format($time_load, 1) . ' ' . $time_format_siteload . '</span>';
            } elseif ( $time_load_in_ms >= 1000 && $time_load_in_ms < 3000 ) {
                $time_load = '<span class="wshp-site-load-time yellow" aria-hidden="true"> ' . __('Load Time', 'sitepulse') . ': ' . number_format($time_load, 1) . ' ' . $time_format_siteload . '</span>';
            } else {
                $time_load = '<span class="wshp-site-load-time red" aria-hidden="true"> ' . __('Load Time', 'sitepulse') . ': ' . number_format($time_load, 1) . ' ' . $time_format_siteload . '</span>';
            }
        }

        $badge = $count ? '<span class="wshp-count wpsp-stats" aria-hidden="true">API: ' . intval($count) . '</span>' : '';
        $badge .= $sitepulse_stats_count ? '<span class="wshp-count" aria-hidden="true">Load: ' . intval($sitepulse_stats_count) . '</span>' : '';
        $badge .= $time_load ? $time_load : '';
        $badge .= $paused ? '<span class="wshp-paused">' . esc_html__( 'Paused', 'sitepulse' ) . '</span>' : '';
        // Only a problem shows in the toolbar itself; the menu always says.
        $badge .= 'danger' === $access['tone'] ? '<span class="wshp-wp-admin-down">' . esc_html__( 'wp-admin unreachable', 'sitepulse' ) . '</span>' : '';

        $title_html = '<span class="wshp-pill">'
            . $left_icon
            . '<span class="wshp-label">SitePulse ' . $badge . '</span>'
            . '</span>';

        $wp_admin_bar->add_node([
            'id'    => SITEPULSE_PREFIX,
            'title' => $title_html,
            'href'  => admin_url('admin.php?page=' . SITEPULSE_PREFIX . SITEPULSE_PREFIX_SEPARATOR . SITEPULSE_SLUG),
            'meta'  => false,
        ]);

		$wp_admin_bar->add_node([
			'id'     => SITEPULSE_PREFIX . '_dashboard',
			'title'  => __('Dashboard', 'sitepulse'),
			'parent' => SITEPULSE_PREFIX,
			'href'   => admin_url('admin.php?page=' . SITEPULSE_PREFIX . SITEPULSE_PREFIX_SEPARATOR . SITEPULSE_SLUG),
			'meta'   => false,
		]);

        // Every front-end URL can be analyzed: pages, posts, products, archives, search results.
        $wp_admin_bar->add_node([
            'id'     => SITEPULSE_PREFIX . '_analyze_page',
            'title'  => is_admin() ? __( 'Analyze a page', 'sitepulse' ) : __( 'Analyze this page', 'sitepulse' ),
            'parent' => SITEPULSE_PREFIX,
            'href'   => is_admin() ? Sitepulse_Page_Analysis::admin_link() : Sitepulse_Page_Analysis::admin_link( self::current_url(), true ),
            'meta'   => [
                'class' => 'wshp-analyze',
                'title' => __( 'See exactly what makes this page slow', 'sitepulse' ),
            ],
        ]);

        $wp_admin_bar->add_node([
            'id'     => SITEPULSE_PREFIX . '_monitoring',
            'title'  => $paused ? __( 'Resume monitoring', 'sitepulse' ) : __( 'Pause monitoring', 'sitepulse' ),
            'parent' => SITEPULSE_PREFIX,
            'href'   => Sitepulse_Monitoring::toggle_url(),
            'meta'   => [
                'title' => $paused
                    ? __( 'Start collecting performance data again', 'sitepulse' )
                    : __( 'Stop collecting performance data without deactivating SitePulse. Settings and history are kept.', 'sitepulse' ),
            ],
        ]);

        $wp_admin_bar->add_node([
            'id'     => SITEPULSE_PREFIX . '_wp_admin',
            /* translators: %s: Reachable, Not reachable or Not checked yet */
            'title'  => esc_html( sprintf( __( 'wp-admin: %s', 'sitepulse' ), $access['label'] ) ),
            'parent' => SITEPULSE_PREFIX,
            'href'   => Sitepulse_Admin_Access::page_url(),
            'meta'   => [
                'class' => 'wshp-wp-admin wshp-wp-admin-' . $access['tone'],
                'title' => $access['detail'],
            ],
        ]);

        self::error_nodes( $wp_admin_bar );
    }

    /**
     * The errors PHP reported lately, under the SitePulse menu: how many there are and the last
     * three. Nothing is added while the error log is empty.
     *
     * @param WP_Admin_Bar $wp_admin_bar The toolbar.
     */
    private static function error_nodes( $wp_admin_bar ) {
        $errors = Sitepulse_Error_Handler::recent_errors();
        if ( ! $errors ) {
            return;
        }

        $recent = array_slice( $errors, 0, 3 );
        $fatal  = (bool) array_filter( array_column( $recent, 'is_fatal' ) );
        // The page that lists them: Security on the Simple dashboard, the settings on the Advanced one.
        $href   = admin_url( Sitepulse_Easy_Mode::is_enabled() ? 'admin.php?page=wpsp_sitepulse&sp_view=security#sitepulse-error-log' : 'admin.php?page=wpsp_sitepulse_settings#sitepulse-error-log' );

        $wp_admin_bar->add_node([
            'id'     => SITEPULSE_PREFIX . '_errors',
            'title'  => esc_html__( 'Recent errors', 'sitepulse' ) . ' <span class="wshp-error-count' . ( $fatal ? ' wshp-error-count-fatal' : '' ) . '">' . count( $errors ) . '</span>',
            'parent' => SITEPULSE_PREFIX,
            'href'   => $href,
            'meta'   => [
                'title' => __( 'What PHP reported on this site: fatal errors of the last 2 days, other errors of the last hour', 'sitepulse' ),
            ],
        ]);

        foreach ( $recent as $index => $error ) {
            $message = trim( (string) $error['message'] );
            // Entries of earlier versions have a date only.
            $logged  = (int) ( $error['timestamp'] ? $error['timestamp'] : strtotime( (string) $error['date'] ) );

            $wp_admin_bar->add_node([
                'id'     => SITEPULSE_PREFIX . '_error_' . $index,
                'title'  => esc_html( sprintf(
                    /* translators: 1: kind of PHP error, 2: human-readable time difference, 3: start of the error message */
                    __( '%1$s · %2$s ago · %3$s', 'sitepulse' ),
                    $error['type'],
                    human_time_diff( $logged, current_time( 'timestamp' ) ),
                    mb_strlen( $message ) > 60 ? mb_substr( $message, 0, 59 ) . '…' : $message
                ) ),
                'parent' => SITEPULSE_PREFIX . '_errors',
                'href'   => $href,
                'meta'   => [
                    'class' => $error['is_fatal'] ? 'wshp-error wshp-error-fatal' : 'wshp-error',
                    'title' => mb_substr( $message, 0, 300 ),
                ],
            ]);
        }

        $wp_admin_bar->add_node([
            'id'     => SITEPULSE_PREFIX . '_errors_all',
            'title'  => __( 'View all errors', 'sitepulse' ),
            'parent' => SITEPULSE_PREFIX . '_errors',
            'href'   => $href,
            'meta'   => false,
        ]);
    }

    /**
     * Address of the front-end page being viewed, on this site's home host.
     *
     * @return string
     */
    private static function current_url() {
        $home = wp_parse_url( home_url( '/' ) );
        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

        return remove_query_arg(
            Sitepulse_Page_Tracker::QUERY_VAR,
            $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $uri
        );
    }

    /**
     * Get current page load time in milliseconds
     */
    public static function get_current_load_time() {        
        global $timestart;

        if ( ! defined( 'SITEPULSE_SITELOAD_START' ) ) {
            $start = $timestart;
        } else {
            $start = SITEPULSE_SITELOAD_START;
        }

        if ( ! $start ) return null;
        
        return (microtime(true) - $start) * 1000;
    }
}
