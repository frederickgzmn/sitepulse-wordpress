<?php
/** Follows the Check now link of the certificate check to its end: the handler redirects and stops. */
$root = dirname(__DIR__, 3);
require $root . '/vendor/autoload.php';
require $root . '/tests/php/bootstrap.php';
Sitepulse_Test_WP::$redirect_throws = false;
// An address without HTTPS is not asked for a certificate; only the outside server is requested.
Sitepulse_Test_WP::$home_url = 'http://example.test';
Sitepulse_Test_WP::$http_queue = array(array('response' => array('code' => 200)));
$_REQUEST['_wpnonce'] = 'nonce-' . Sitepulse_SSL_Health::ACTION;
register_shutdown_function(static function () { echo json_encode(array('redirects' => Sitepulse_Test_WP::$redirects, 'result' => Sitepulse_SSL_Health::get_cached_result())); });
Sitepulse_SSL_Health::handle_check();
echo 'unexpected continuation';
