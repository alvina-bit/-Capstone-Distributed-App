<?php
// producer_q5.php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config_q5.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

// CLI usage: php producer_q5.php Login_backend_to_database_q5 "Hello quorum!"
$queueName = $argv[1] ?? 'Login_backend_to_database_q5';
$body      = $argv[2] ?? 'Hello from quorum producer (q5)!';

$connection = new AMQPStreamConnection(
    RMQ_HOST,
    RMQ_PORT,
    RMQ_USER,
    RMQ_PASS,
    RMQ_VHOST
);

$channel = $connection->channel();

// Declare the quorum queue (idempotent).
// It will match the existing definition if you already created it with x-queue-type=quorum.
$channel->queue_declare(
    $queueName,
    false,  // passive
    true,   // durable
    false,  // exclusive
    false,  // auto_delete
    false,  // nowait
    [
	'x-queue-type' => ['S', 'quorum'],
	'x-quorum-initial-group-size' => ['I', 5]
	]   // quorum marker
);

$payload = [
    'msg'       => $body,
    'sent_at'   => date('c'),
    'queue'     => $queueName,
    'hop'       => 0
];

$msg = new AMQPMessage(
	    json_encode($payload),
    ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
);

$channel->basic_publish($msg, '', $queueName);

echo " [x] Sent message to {$queueName}: {$body}\n";

$channel->close();
$connection->close();
