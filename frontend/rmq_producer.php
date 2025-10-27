<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

function publish_to_rabbitmq($queue, $payload_json) {
    try {
        $connection = new AMQPStreamConnection(
            RABBIT_IP,
            5672,
            RABBIT_USER,
            RABBIT_PASS
        );
        $channel = $connection->channel();
        $channel->queue_declare($queue, false, true, false, false);

        $msg = new AMQPMessage($payload_json, ['delivery_mode' => 2]);
        $channel->basic_publish($msg, '', $queue);

        $channel->close();
        $connection->close();
        return true;
    } catch (Exception $e) {
        error_log("RabbitMQ error: " . $e->getMessage());
        return false;
    }
}
?>

