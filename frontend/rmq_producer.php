<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/connection.php';   // NEW
require_once __DIR__ . '/config.php';

use PhpAmqpLib\Message\AMQPMessage;

function publish_to_rabbitmq($queue, $payload_json)
{
    try {
        // Connect to cluster
        $connection = create_rabbit_connection();
        $channel = $connection->channel();

        // Declare quorum queue
        declare_quorum_queue($channel, $queue);

        // Publish message
        $msg = new AMQPMessage($payload_json, [
            'content_type' => 'application/json',
            'delivery_mode' => 2,
        ]);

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
