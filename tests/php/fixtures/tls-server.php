<?php
/**
 * Answers one secure connection on this machine with a self-signed certificate for the name
 * given as the first argument, and prints the address it listens on.
 */
$key = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
$request = openssl_csr_new(array('commonName' => $argv[1]), $key, array('digest_alg' => 'sha256'));
$certificate = openssl_csr_sign($request, null, $key, 1, array('digest_alg' => 'sha256'));
openssl_x509_export($certificate, $certificate_pem);
openssl_pkey_export($key, $key_pem);
$file = tempnam(sys_get_temp_dir(), 'sitepulse-tls-');
file_put_contents($file, $certificate_pem . $key_pem);
$server = stream_socket_server('ssl://127.0.0.1:0', $error_code, $error_message, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, stream_context_create(array('ssl' => array('local_cert' => $file))));
if (!$server) { unlink($file); fwrite(STDERR, $error_message); exit(1); }
echo stream_socket_get_name($server, false), "\n";
$connection = @stream_socket_accept($server, 30);
if ($connection) { fclose($connection); }
fclose($server);
unlink($file);
