<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/connection.php';   // NEW
require_once __DIR__ . '/config.php';

use PhpAmqpLib\Message\AMQPMessage;

function publish_to_rabbitmq($queue, $payload_json)
{
    try {
<<<<<<< HEAD
        //r configured RabbitMQ constants
        $connection = new AMQPStreamConnection(
            RABBIT_IP,
            RABBIT_PORT,
            RABBIT_USER,
            RABBIT_PASS,
            RABBIT_VHOST
        );
        $channel = $connection->channel();

        //equeue exists
        $channel->queue_declare($queue, false, true, false, false);

        //  Publish with proper content type for JSON
=======
        // Connect to cluster
        $connection = create_rabbit_connection();
        $channel = $connection->channel();

        // Declare quorum queue
        declare_quorum_queue($channel, $queue);

        // Publish message
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
        $msg = new AMQPMessage($payload_json, [
            'content_type' => 'application/json',
            'delivery_mode' => 2,
        ]);

        $channel->basic_publish($msg, '', $queue);

<<<<<<< HEAD
        //n close
=======
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
        $channel->close();
        $connection->close();

        return true;

    } catch (Exception $e) {
        error_log("RabbitMQ error: " . $e->getMessage());
        return false;
    }
}
?>
