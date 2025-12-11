<?php
require_once __DIR__ . '/connection.php';

$connection = createRabbitConnection();
$channel = $connection->channel();

$channel->queue_declare(
    'Login_backend_to_database_q5',
    false,
    true,
    false,
    false,
    false,
    new \PhpAmqpLib\Wire\AMQPTable([
        'x-queue-type' => 'quorum',
        'x-quorum-initial-group-size' => 5
    ])
);

$msg = new \PhpAmqpLib\Message\AMQPMessage('hello world', [
    'delivery_mode' => 2
]);

$channel->basic_publish($msg, '', 'Login_backend_to_database_q5');
echo "Sent message\n";

$channel->close();
$connection->close();
