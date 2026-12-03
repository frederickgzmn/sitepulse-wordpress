<?php
/** A front-end request while a registration may be in flight: the first thing the loader asks. */
$input = json_decode($argv[1], true);
$root = dirname(__DIR__, 3);
require $root . '/vendor/autoload.php';
require $root . '/tests/php/bootstrap.php';
if (isset($input['token'])) { set_transient('sitepulse_registration_proof', $input['token'], 900); }
if (!empty($input['asked'])) { $_GET['sitepulse_registration_proof'] = '1'; }
Sitepulse_Api_Service::serve_registration_proof();
echo 'the page';
