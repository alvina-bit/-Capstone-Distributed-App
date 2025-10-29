<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

function publish_to_rabbitmq($queue, $payload_json) {
    try {
        // ✅ Use your configured RabbitMQ constants
        $connection = new AMQPStreamConnection(
            RABBIT_IP,
            RABBIT_PORT,
            RABBIT_USER,
            RABBIT_PASS,
            RABBIT_VHOST
        );
        $channel = $connection->channel();

        // ✅ Ensure queue exists
        $channel->queue_declare($queue, false, true, false, false);

        // ✅ Publish with proper content type for JSON
        $msg = new AMQPMessage($payload_json, [
            'content_type' => 'application/json',
            'delivery_mode' => 2  // persistent messages
        ]);

        $channel->basic_publish($msg, '', $queue);

        // ✅ Clean close
        $channel->close();
        $connection->close();

        return true;
    } catch (Exception $e) {
        error_log("RabbitMQ error: " . $e->getMessage());
        return false;
    }
}
?>

