**consumer.php**

`<?php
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

echo "Waiting...\n";

$channel->basic_consume('Login_backend_to_database_q5', '', false, false, false, false, function($msg) {
    echo "Received: " . $msg->body . "\n";
    $msg->ack();
});

while ($channel->is_consuming()) {
    $channel->wait();
}`
