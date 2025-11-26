<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

function publish_to_rabbitmq($queue, $payload_json) {
    try {
        // Create connection with configured RabbitMQ constants
        $connection = new AMQPStreamConnection(
            RABBIT_IP,
            RABBIT_PORT,
            RABBIT_USER,
            RABBIT_PASS,
            RABBIT_VHOST
        );
        $channel = $connection->channel();

        // Ensure the queue exists
        $channel->queue_declare($queue, false, true, false, false);

        // Publish with proper content type for JSON
        $msg = new AMQPMessage($payload_json, [
            'content_type' => 'application/json',
            'delivery_mode' => 2  // persistent messages
        ]);

        $channel->basic_publish($msg, '', $queue);

        // Close connection
        $channel->close();
        $connection->close();

        return true;
    } catch (Exception $e) {
        error_log("RabbitMQ error: " . $e->getMessage());
        return false;
    }
}

/* ---------------------------------------------------------
   NEW FUNCTION FOR EVENTS API — ADD BELOW THIS LINE ONLY
----------------------------------------------------------*/

// Helper to publish Events search requests
function publish_events_request($data_array) {
    // Encode array → JSON
    $payload_json = json_encode($data_array);

    // Send message to backend1 event queue
    return publish_to_rabbitmq("Events_frontend_to_backend", $payload_json);
}

?>

