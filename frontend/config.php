<?php
$env = parse_ini_file(__DIR__ . '/ips.env', false, INI_SCANNER_RAW);

define('RABBIT_IP',    trim($env['RABBIT_IP']));
define('RABBIT_USER',  trim($env['RABBIT_USER']));
define('RABBIT_PASS',  trim($env['RABBIT_PASS']));
define('DB_IP',        trim($env['DB_IP']));
define('FRONTEND_IP',  trim($env['FRONTEND_IP']));
define('BACKEND1_IP',  trim($env['BACKEND1_IP']));
define('BACKEND2_IP',  trim($env['BACKEND2_IP']));

define('RABBIT_PORT', 5672);
define('RABBIT_VHOST', '/');
?>
