<?php
// rpc_send.php
// Lightweight helper used by all frontend PHP pages to publish to RabbitMQ.

require_once __DIR__ . '/rmq_producer.php';

/**
 * Sends JSON data to the specified RabbitMQ queue.
 * Example:
 *   send_to_queue("Registration_frontend_to_backend", $formData);
 */
function send_to_queue($queue, $data) {
    $payload = json_encode($data);

    // Publish the message
    $success = publish_to_rabbitmq($queue, $payload);

    if (!$success) {
        error_log("❌ Failed to publish message to queue: $queue");
    } else {
        error_log("✅ Message sent to queue: $queue");
    }
}
?>


