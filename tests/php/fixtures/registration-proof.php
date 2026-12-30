<?php
/** A front-end request while a registration may be in flight: the first thing the loader asks. */
$input = json_decode($argv[1], true);
$root = dirname(__DIR__, 3);
require $root . '/vendor/autoload.php';
require $root . '/tests/php/bootstrap.php';
require_once $root . '/tests/php/Support/Database.php';
$GLOBALS['wpdb'] = new Sitepulse_Test_Options_Table();
if (isset($input['token'])) { update_option('sitepulse_registration_proof', array('token' => $input['token'], 'expires' => time() + ($input['expires_in'] ?? 900)), false); }
if (!empty($input['asked'])) { $_GET['sitepulse_registration_proof'] = '1'; }
Sitepulse_Api_Service::serve_registration_proof();
echo defined('DONOTCACHEPAGE') && DONOTCACHEPAGE ? 'the page, kept out of page caches' : 'the page';
