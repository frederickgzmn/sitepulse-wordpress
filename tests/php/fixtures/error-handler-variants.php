<?php
$input = json_decode($argv[1], true);
$root = dirname(__DIR__, 3);
if ($input['mode'] === 'guard') { require $root . '/class/error_handler.php'; echo 'unexpected access'; exit(1); }
if ($input['mode'] === 'before_wp_mail') {
    // The harness deletes its WordPress folder in the first shutdown function. This mode reads
    // wp-includes/pluggable.php in a later one, so it brings a folder that lasts until the last.
    define('ABSPATH', sys_get_temp_dir() . '/sitepulse-before-wp-mail-' . getmypid() . '-' . bin2hex(random_bytes(6)) . '/');
    mkdir(ABSPATH . 'wp-includes', 0777, true);
}
$GLOBALS['sitepulse_test_autoload_exclusions'] = $input['exclude_classes'] ?? array();
$GLOBALS['sitepulse_test_omitted_wp_functions'] = $input['exclude_functions'] ?? array();
require $root . '/vendor/autoload.php';
require $root . '/tests/php/bootstrap.php';
Sitepulse_Error_Handler::set_recovery_email('recovery@example.test');
if ($input['mode'] === 'previous_handlers') {
    $GLOBALS['previous_errors'] = array(); $GLOBALS['previous_exceptions'] = array();
    set_error_handler(static function ($code, $message, $file, $line) { $GLOBALS['previous_errors'][] = compact('code', 'message', 'file', 'line'); return false; });
    set_exception_handler(static function ($exception) { $GLOBALS['previous_exceptions'][] = $exception->getMessage(); });
    Sitepulse_Error_Handler::init(); Sitepulse_Error_Handler::init();
    Sitepulse_Error_Handler::handle_error(E_WARNING, 'Chained warning', __FILE__, 15);
    Sitepulse_Error_Handler::handle_exception(new RuntimeException('Chained exception'));
    echo json_encode(array('errors' => $GLOBALS['previous_errors'], 'exceptions' => $GLOBALS['previous_exceptions'], 'mail' => Sitepulse_Test_WP::$mail, 'hooks' => array('wp_fatal_error_handler_enabled' => has_filter('wp_fatal_error_handler_enabled'), 'wp_fatal_error_handler_email' => has_filter('wp_fatal_error_handler_email'), 'wp_mail' => has_filter('wp_mail'))));
    restore_error_handler(); restore_exception_handler();
} elseif ($input['mode'] === 'fatal_shutdown') {
    ini_set('display_errors', '0'); ini_set('log_errors', '0');
    Sitepulse_Error_Handler::init();
    register_shutdown_function(static function () { echo json_encode(array('log' => get_option('sitepulse_error_log'), 'mail' => Sitepulse_Test_WP::$mail)); });
    $file = ABSPATH . 'fatal-fixture.php';
    file_put_contents($file, '<?php function sitepulse_duplicate_function() {} function sitepulse_duplicate_function() {}');
    require $file;
} elseif ($input['mode'] === 'scraping_exception') {
    ini_set('display_errors', '0'); ini_set('log_errors', '0');
    define('WP_SANDBOX_SCRAPING', true);
    Sitepulse_Error_Handler::init();
    register_shutdown_function(static function () { echo json_encode(array('last' => error_get_last(), 'log' => get_option('sitepulse_error_log'), 'mail' => Sitepulse_Test_WP::$mail)); });
    throw new Error('Call to undefined function sitepulse_removed_function()');
} elseif ($input['mode'] === 'uncaught_exception') {
    ini_set('display_errors', '0'); ini_set('log_errors', '0');
    Sitepulse_Error_Handler::init();
    register_shutdown_function(static function () { echo json_encode(array('last' => error_get_last(), 'log' => get_option('sitepulse_error_log'), 'mail' => Sitepulse_Test_WP::$mail)); });
    throw new Error('Call to undefined function sitepulse_removed_function()');
} elseif ($input['mode'] === 'uncaught_parse_error') {
    ini_set('display_errors', '0'); ini_set('log_errors', '0');
    Sitepulse_Error_Handler::init();
    $file = ABSPATH . 'parse-fixture.php';
    register_shutdown_function(static function () use ($file) { echo json_encode(array('last' => error_get_last(), 'file' => $file, 'log' => get_option('sitepulse_error_log'), 'mail' => Sitepulse_Test_WP::$mail)); });
    file_put_contents($file, '<?php this is not php');
    include $file;
} elseif ($input['mode'] === 'scraping_parse_error') {
    ini_set('display_errors', '0'); ini_set('log_errors', '0');
    define('WP_SANDBOX_SCRAPING', true);
    Sitepulse_Error_Handler::init();
    $file = ABSPATH . 'scrape-parse-fixture.php';
    register_shutdown_function(static function () use ($file) { echo json_encode(array('last' => error_get_last(), 'file' => $file, 'log' => get_option('sitepulse_error_log'), 'mail' => Sitepulse_Test_WP::$mail)); });
    file_put_contents($file, '<?php this is not php');
    include $file;
} elseif ($input['mode'] === 'earlier_handler_rethrows') {
    ini_set('display_errors', '0'); ini_set('log_errors', '0');
    set_exception_handler(static function ($exception) { throw $exception; });
    Sitepulse_Error_Handler::init();
    register_shutdown_function(static function () { echo json_encode(array('last' => error_get_last(), 'log' => get_option('sitepulse_error_log'), 'mail' => Sitepulse_Test_WP::$mail)); });
    throw new RuntimeException('Given back');
} elseif ($input['mode'] === 'before_wp_mail') {
    // A plugin breaks while WordPress loads the plugins: wp_mail() does not exist yet (the test left
    // it out), and the site's wp-includes/pluggable.php would define it.
    ini_set('display_errors', '0'); ini_set('log_errors', '0');
    $pluggable = ABSPATH . WPINC . '/pluggable.php';
    if (empty($input['no_pluggable'])) {
        file_put_contents($pluggable, '<?php function wp_mail($to, $subject, $message, $headers = "", $attachments = array()) { if (!empty($GLOBALS["sitepulse_mail_throws"])) { throw new Error("A mail plugin is only half loaded"); } $mail = compact("to", "subject", "message", "headers", "attachments"); $pre = apply_filters("pre_wp_mail", null, $mail); if (null !== $pre) { return $pre; } Sitepulse_Test_WP::$mail[] = $mail; return true; }');
    }
    $GLOBALS['sitepulse_mail_throws'] = !empty($input['mail_throws']);
    if (!empty($input['paused'])) { update_option('sitepulse_schema_version', 3); update_option('sitepulse_settings', array('email_blocking_enabled' => true)); }
    if (!empty($input['cooldown'])) { update_option('sitepulse_last_error_notification', current_time('timestamp') - 60); }
    if (!empty($input['scraping'])) { define('WP_SANDBOX_SCRAPING', true); }
    Sitepulse_Error_Handler::init();
    register_shutdown_function(static function () {
        foreach (array_merge(glob(ABSPATH . 'wp-includes/*') ?: array(), glob(ABSPATH . '*.php') ?: array()) as $file) { unlink($file); }
        rmdir(ABSPATH . 'wp-includes'); rmdir(ABSPATH);
        echo json_encode(array('last' => error_get_last(), 'log' => get_option('sitepulse_error_log'), 'mail' => Sitepulse_Test_WP::$mail, 'wp_mail_loaded' => function_exists('wp_mail'), 'paused' => has_filter('pre_wp_mail'), 'notified_at' => get_option('sitepulse_last_error_notification', 0), 'now' => current_time('timestamp')));
    });
    if ($input['error'] === 'compile') {
        $file = ABSPATH . 'fatal-fixture.php';
        file_put_contents($file, '<?php function sitepulse_duplicate_function() {} function sitepulse_duplicate_function() {}');
        require $file;
    } elseif ($input['error'] === 'exception') {
        throw new Error('Call to undefined function sitepulse_removed_function()');
    } elseif ($input['error'] === 'last_error') {
        // What SitePulse's shutdown function does after an error that waits, when PHP reports this message
        // as the last error. Running out of memory for real does not work here: the command line of PHP
        // 7.4 and 8.1 then ends at once, without calling any shutdown function.
        Sitepulse_Error_Handler::handle_error(E_USER_ERROR, $input['message'], __FILE__, 10);
        $send = Closure::bind(static function ($error) { self::send_deferred_notification($error); }, null, Sitepulse_Error_Handler::class);
        $send(array('type' => E_ERROR, 'message' => $input['message'], 'file' => __FILE__, 'line' => 10));
        exit(255);
    } elseif ($input['error'] === 'two_errors') {
        Sitepulse_Error_Handler::handle_error(E_USER_ERROR, 'First error of the request', __FILE__, 10);
        throw new Error('Second error of the request');
    } elseif ($input['error'] === 'wordpress_loaded_wp_mail') {
        // WordPress's own fatal error handler loads pluggable.php for its recovery email, before SitePulse's shutdown function runs.
        Sitepulse_Error_Handler::handle_error(E_USER_ERROR, 'Reported before wp_mail() existed', __FILE__, 10);
        require $pluggable;
    }
} elseif ($input['mode'] === 'shutdown_without_error') {
    error_clear_last(); Sitepulse_Error_Handler::handle_shutdown(); echo json_encode(array('log' => get_option('sitepulse_error_log'), 'mail' => Sitepulse_Test_WP::$mail));
}
