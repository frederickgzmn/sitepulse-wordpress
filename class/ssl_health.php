<?php
/**
 * Whether this server accepts the certificate it is given when the site connects to its own
 * HTTPS address, and whether it can verify the certificate of a server outside.
 *
 * On some servers (shared hosting behind NAT, a control panel's default virtual host) a request
 * the site sends to itself is answered with another host's certificate. Visitors get the right
 * one, so nothing looks wrong, but every request to the site's own address that verifies the
 * certificate fails. WordPress's own scheduled tasks do not verify it; plugins that call the
 * site with the default settings do.
 *
 * The check runs on this server and its result stays here: it is not sent to SitePulse.
 *
 * @package SitePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sitepulse_SSL_Health {

	/** Transient that holds the last result. */
	const TRANSIENT_KEY = 'sitepulse_ssl_health';

	/** A result is kept for 6 hours. */
	const CACHE_TTL = 21600;

	/** A check that could not tell (the site did not answer, a name did not resolve) runs again after an hour. */
	const RETRY_TTL = 3600;

	/** Transient that keeps two administrator pages from checking at the same time. */
	const LOCK = 'sitepulse_ssl_health_lock';

	/** Seconds each of the three connections may take. */
	const TIMEOUT = 10;

	/** admin-post.php action of the Check now link. */
	const ACTION = 'sitepulse_ssl_health_check';

	/** The outside server whose certificate is verified: the one WordPress itself asks for updates. */
	const OUTSIDE_URL = 'https://api.wordpress.org/';

	/** Longest stored error message, in characters. */
	const MESSAGE_LENGTH = 200;

	/**
	 * Check after an administrator's wp-admin page, and when the Check now link is followed.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'check_when_due' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_check' ) );
	}

	/**
	 * When no result is stored, check once this wp-admin page is sent. WP-Cron is not used: on a
	 * server with this problem the site's requests to itself are what may not work.
	 */
	public static function check_when_due() {
		if ( wp_doing_ajax() || wp_doing_cron() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( false !== get_transient( self::TRANSIENT_KEY ) || get_transient( self::LOCK ) ) {
			return;
		}

		// Long enough for the three connections; a check that dies holds it no longer.
		set_transient( self::LOCK, 1, 3 * self::TIMEOUT );
		add_action( 'shutdown', array( __CLASS__, 'check_after_response' ) );
	}

	/**
	 * Check once the page is sent, so the administrator does not wait for it.
	 */
	public static function check_after_response() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		// The Check now link may have checked in this same request.
		if ( false === get_transient( self::TRANSIENT_KEY ) ) {
			self::check();
		}
	}

	/**
	 * The Check now link: check, and go back to the page that shows the result.
	 */
	public static function handle_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitepulse' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );
		self::check();

		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Check now and store the result.
	 *
	 * @return array The result, see run_check().
	 */
	public static function check() {
		$result = self::run_check();

		set_transient( self::TRANSIENT_KEY, $result, self::could_tell( $result ) ? self::CACHE_TTL : self::RETRY_TTL );
		delete_transient( self::LOCK );

		return $result;
	}

	/**
	 * @return array|false The stored result, see run_check(); false before the first check.
	 */
	public static function get_cached_result() {
		$result = get_transient( self::TRANSIENT_KEY );

		return is_array( $result ) ? $result : false;
	}

	/**
	 * Connect to the site's own address and to an outside server, verifying their certificates.
	 *
	 * @return array {
	 *     @type bool        $is_https            Whether the site's address uses HTTPS. When it does not, nothing is requested from it.
	 *     @type bool        $loopback_ok         False when the request to the site's own address failed on its certificate or on the secure connection.
	 *     @type string|null $loopback_error      The error's own words when that request failed for any reason.
	 *     @type string|null $loopback_error_type cn_mismatch, cert_expired, cert_untrusted, handshake, unknown_ssl, or not_ssl
	 *                                            (no answer in time, a name that does not resolve: the check could not tell).
	 *     @type string|null $loopback_cert_cn    A name of the certificate the server was given, when the request failed on it.
	 *     @type string      $expected_domain     The host of the site's address.
	 *     @type bool        $cn_mismatch         Whether that certificate is for other hosts than the site's.
	 *     @type bool        $external_ok         False when the outside server's certificate could not be verified.
	 *     @type string|null $external_error      The error's own words when that request failed for any reason.
	 *     @type string|null $external_error_type As loopback_error_type.
	 *     @type int         $checked_at          Unix time of the check.
	 * }
	 */
	public static function run_check() {
		$url    = site_url( '/' );
		$parts  = wp_parse_url( $url );
		$host   = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		$result = array(
			'is_https'            => isset( $parts['scheme'] ) && 'https' === strtolower( $parts['scheme'] ),
			'loopback_ok'         => true,
			'loopback_error'      => null,
			'loopback_error_type' => null,
			'loopback_cert_cn'    => null,
			'expected_domain'     => $host,
			'cn_mismatch'         => false,
			'external_ok'         => true,
			'external_error'      => null,
			'external_error_type' => null,
			'checked_at'          => time(),
		);

		$loopback = $result['is_https'] ? self::request( $url ) : null;
		if ( is_wp_error( $loopback ) ) {
			$type  = self::classify( $loopback->get_error_message() );
			$names = 'not_ssl' === $type ? array() : self::certificate_names( $host, isset( $parts['port'] ) ? (int) $parts['port'] : 443 );

			$result['loopback_ok']         = 'not_ssl' === $type;
			$result['loopback_error']      = self::shorten( $loopback->get_error_message() );
			$result['loopback_error_type'] = $type;
			$result['loopback_cert_cn']    = $names ? $names[0] : null;
			$result['cn_mismatch']         = $names && ! self::names_cover( $names, $host );
		}

		$outside = self::request( self::OUTSIDE_URL );
		if ( is_wp_error( $outside ) ) {
			$type = self::classify( $outside->get_error_message() );

			$result['external_ok']         = 'not_ssl' === $type;
			$result['external_error']      = self::shorten( $outside->get_error_message() );
			$result['external_error_type'] = $type;
		}

		return $result;
	}

	/**
	 * @return string The plugin page that shows the result: Site Information on the Simple
	 *                dashboard, the settings on the Advanced one.
	 */
	public static function page_url() {
		return admin_url( Sitepulse_Easy_Mode::is_enabled() ? 'admin.php?page=wpsp_sitepulse&sp_view=system#sitepulse-ssl-health' : 'admin.php?page=wpsp_sitepulse_settings#sitepulse-ssl-health' );
	}

	/**
	 * Show the result and the Check now link.
	 *
	 * @param string $context easy for the Simple dashboard, advanced otherwise.
	 */
	public static function render( $context = 'advanced' ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$sp_ssl_health = self::view();
		include SITEPULSE_PATH . ( 'easy' === $context ? 'templates/easy/partials/ssl-health.php' : 'templates/backend/ssl_health.php' );
	}

	/**
	 * What the plugin's pages show.
	 *
	 * @return array rows (one for the site's own address, one for outside servers, each with a
	 *               title, the label and tone (success, danger or neutral) of its badge, detail
	 *               (the result in plain words) and message (the error's own words, or empty)),
	 *               note (when it was checked) and url (the Check now link).
	 */
	public static function view() {
		$result = self::get_cached_result();
		$view   = array(
			'rows' => array(),
			'note' => __( 'Not checked yet. SitePulse checks after an administrator opens a wp-admin page, and again 6 hours later.', 'sitepulse' ),
			'url'  => wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION ),
		);
		if ( false === $result ) {
			return $view;
		}

		$view['rows'] = array( self::own_address_row( $result ), self::outside_row( $result ) );
		/* translators: %s: human-readable time difference */
		$view['note'] = sprintf( __( 'Checked %s ago.', 'sitepulse' ), human_time_diff( isset( $result['checked_at'] ) ? (int) $result['checked_at'] : time(), time() ) );

		return $view;
	}

	/**
	 * @param array $result A stored result.
	 * @return array What the pages show about the site's own address.
	 */
	private static function own_address_row( array $result ) {
		$row  = array(
			'title'   => __( 'To this site', 'sitepulse' ),
			'label'   => __( 'Trusted', 'sitepulse' ),
			'tone'    => 'success',
			'detail'  => __( 'This server accepts the certificate it is given when the site connects to its own address.', 'sitepulse' ),
			'message' => '',
		);
		$host = isset( $result['expected_domain'] ) ? (string) $result['expected_domain'] : '';

		if ( isset( $result['is_https'] ) && ! $result['is_https'] ) {
			$row['label']  = __( 'No HTTPS', 'sitepulse' );
			$row['tone']   = 'neutral';
			$row['detail'] = __( 'The address of this site does not use HTTPS, so there is no certificate to check.', 'sitepulse' );
		} elseif ( ! empty( $result['cn_mismatch'] ) ) {
			$row['label']  = __( 'Wrong certificate', 'sitepulse' );
			$row['tone']   = 'danger';
			$row['detail'] = sprintf(
				/* translators: 1: host name of the certificate the server was given, 2: host name of the site */
				__( 'When this site connects to its own address, the server is given the certificate of %1$s instead of the one of %2$s. Visitors get the right certificate. Requests the site sends to itself fail when they verify it. Ask your host to make %2$s lead to this site on the server itself, for example in its /etc/hosts file.', 'sitepulse' ),
				isset( $result['loopback_cert_cn'] ) ? (string) $result['loopback_cert_cn'] : '',
				$host
			);
		} elseif ( isset( $result['loopback_ok'] ) && ! $result['loopback_ok'] ) {
			$row['label']  = __( 'Not trusted', 'sitepulse' );
			$row['tone']   = 'danger';
			$row['detail'] = __( 'This server does not accept the certificate it is given when the site connects to its own address. Requests the site sends to itself fail when they verify it. That is expected with a self-signed certificate; otherwise ask your host to check the certificate the server uses for this site.', 'sitepulse' );
		} elseif ( ! empty( $result['loopback_error'] ) ) {
			$row['label']  = __( 'Could not check', 'sitepulse' );
			$row['tone']   = 'neutral';
			$row['detail'] = __( 'The site did not answer its own server, so the certificate could not be checked. The wp-admin check says whether this server reaches the site at all.', 'sitepulse' );
		}
		if ( ! empty( $result['loopback_error'] ) ) {
			$row['message'] = (string) $result['loopback_error'];
		}

		return $row;
	}

	/**
	 * @param array $result A stored result.
	 * @return array What the pages show about connections to outside servers.
	 */
	private static function outside_row( array $result ) {
		$row = array(
			'title'   => __( 'To other servers', 'sitepulse' ),
			'label'   => __( 'Working', 'sitepulse' ),
			'tone'    => 'success',
			'detail'  => __( 'This server verified the certificate of api.wordpress.org.', 'sitepulse' ),
			'message' => '',
		);

		if ( isset( $result['external_ok'] ) && ! $result['external_ok'] ) {
			$row['label']  = __( 'Failing', 'sitepulse' );
			$row['tone']   = 'danger';
			$row['detail'] = __( 'This server could not verify the certificate of api.wordpress.org. Updates and other secure connections to outside services may fail. Common causes are an outdated WordPress, outdated OpenSSL or cURL on the server, or a proxy that replaces certificates.', 'sitepulse' );
		} elseif ( ! empty( $result['external_error'] ) ) {
			$row['label']  = __( 'Could not check', 'sitepulse' );
			$row['tone']   = 'neutral';
			$row['detail'] = __( 'api.wordpress.org did not answer, so the check could not tell whether this server verifies certificates of outside servers.', 'sitepulse' );
		}
		if ( ! empty( $result['external_error'] ) ) {
			$row['message'] = (string) $result['external_error'];
		}

		return $row;
	}

	/**
	 * @param array $result A result.
	 * @return bool False when a request failed for a reason that says nothing about certificates.
	 */
	private static function could_tell( array $result ) {
		return 'not_ssl' !== $result['loopback_error_type'] && 'not_ssl' !== $result['external_error_type'];
	}

	/**
	 * Ask for the headers of a page, verifying the certificate.
	 *
	 * @param string $url The address.
	 * @return array|WP_Error
	 */
	private static function request( $url ) {
		return wp_remote_head(
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'sslverify'   => true,
			)
		);
	}

	/**
	 * What kind of failure a transport error message describes.
	 *
	 * @param string $message The error message of the HTTP API.
	 * @return string See loopback_error_type in run_check().
	 */
	private static function classify( $message ) {
		$message = strtolower( $message );
		$kinds   = array(
			// Said first: "SSL connection timeout" is a timeout.
			'not_ssl'        => array( 'curl error 28:', 'timed out', 'timeout', 'curl error 6:', 'could not resolve', 'curl error 7:' ),
			'cn_mismatch'    => array( 'subject name matches', 'does not match target host', 'hostname mismatch', 'curl error 51:' ),
			'cert_expired'   => array( 'certificate has expired', 'certificate expired' ),
			'cert_untrusted' => array( 'ssl certificate problem', 'certificate verify failed', 'unable to get local issuer certificate', 'self signed certificate', 'self-signed certificate', 'curl error 60:' ),
			'handshake'      => array( 'ssl connect error', 'handshake', 'curl error 35:' ),
			'unknown_ssl'    => array( 'ssl', 'tls', 'certificate' ),
		);

		foreach ( $kinds as $kind => $words ) {
			foreach ( $words as $word ) {
				if ( false !== strpos( $message, $word ) ) {
					return $kind;
				}
			}
		}

		return 'not_ssl';
	}

	/**
	 * The host names of the certificate this server is given at an address, without verifying it.
	 *
	 * @param string $host The host to connect to.
	 * @param int    $port Its HTTPS port.
	 * @return string[] Lower-case names, the first one for display; empty when it could not be read.
	 */
	private static function certificate_names( $host, $port ) {
		$usable = function_exists( 'stream_socket_client' ) && function_exists( 'stream_context_create' ) && function_exists( 'openssl_x509_parse' );
		// The certificate is read whatever it is: that it is the wrong one is what this looks for.
		$context = $usable ? stream_context_create( array( 'ssl' => array( 'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false ) ) ) : null;
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a connection that fails is a result, not an error to show.
		$socket = $usable ? @stream_socket_client( 'ssl://' . $host . ':' . $port, $error_code, $error_message, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context ) : false;
		if ( ! $socket ) {
			return array();
		}

		$params = stream_context_get_params( $socket );
		fclose( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a network connection, not a file.

		return self::names( isset( $params['options']['ssl']['peer_certificate'] ) ? openssl_x509_parse( $params['options']['ssl']['peer_certificate'] ) : false );
	}

	/**
	 * @param array|false $certificate A certificate as openssl_x509_parse() gives it.
	 * @return string[] Its host names in lower case: the common name, then the alternative names.
	 */
	private static function names( $certificate ) {
		$names = array();
		if ( isset( $certificate['subject']['CN'] ) && is_string( $certificate['subject']['CN'] ) ) {
			$names[] = $certificate['subject']['CN'];
		}

		$alternatives = isset( $certificate['extensions']['subjectAltName'] ) ? (string) $certificate['extensions']['subjectAltName'] : '';
		foreach ( explode( ',', $alternatives ) as $alternative ) {
			$pair = array_map( 'trim', explode( ':', $alternative, 2 ) );
			if ( isset( $pair[1] ) && in_array( strtolower( $pair[0] ), array( 'dns', 'ip address' ), true ) ) {
				$names[] = $pair[1];
			}
		}

		return array_values( array_unique( array_filter( array_map( 'strtolower', $names ) ) ) );
	}

	/**
	 * Whether one of a certificate's names is the host's: the same name, or a wildcard for
	 * exactly one more label (*.example.com covers shop.example.com, not example.com).
	 *
	 * @param string[] $names Lower-case names of a certificate.
	 * @param string   $host  Lower-case host name.
	 * @return bool
	 */
	private static function names_cover( array $names, $host ) {
		$dot    = strpos( $host, '.' );
		$parent = false === $dot ? '' : '*' . substr( $host, $dot );

		return in_array( $host, $names, true ) || ( '' !== $parent && in_array( $parent, $names, true ) );
	}

	/**
	 * @param string $message An error message.
	 * @return string Its first 200 characters.
	 */
	private static function shorten( $message ) {
		return mb_substr( trim( $message ), 0, self::MESSAGE_LENGTH );
	}
}
