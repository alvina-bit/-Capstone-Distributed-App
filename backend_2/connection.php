**connection.php**

`<?php
require_once __DIR__ . '/vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;

function createRabbitConnection(): AMQPStreamConnection {
    $hosts = [
        ['host' => 'rmq1', 'port' => 5672, 'user' => 'hayk', 'password' => 'it490', 'vhost' => '/'],
        ['host' => 'rmq2', 'port' => 5672, 'user' => 'hayk', 'password' => 'it490', 'vhost' => '/'],
        ['host' => 'rmq3', 'port' => 5672, 'user' => 'hayk', 'password' => 'it490', 'vhost' => '/'],
        ['host' => 'rmq4', 'port' => 5672, 'user' => 'hayk', 'password' => 'it490', 'vhost' => '/'],
        ['host' => 'rmq5', 'port' => 5672, 'user' => 'hayk', 'password' => 'it490', 'vhost' => '/'],
    ];

    $options = [
        'connection_timeout'  => 3.0,
        'read_write_timeout'  => 3.0,
        'heartbeat'           => 30,
        'retry_attempts'      => 10,
        'retry_interval'      => 2,
    ];

    return AMQPStreamConnection::create_connection($hosts, $options);
}`
