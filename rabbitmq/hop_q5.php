<?php
// hop_q5.php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config_q5.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

// CLI usage example:
// php hop_q5.php Login_backend_to_database_q5 Login_backend_to_frontend_q5

$sourceQueue = $argv[1] ?? 'Login_backend_to_database_q5';
$targetQueue = $argv[2] ?? 'Login_backend_to_frontend_q5';

$connection = new AMQPStreamConnection(
    RMQ_HOST,
    RMQ_PORT,
    RMQ_USER,
    RMQ_PASS,
    RMQ_VHOST
);
$channel = $connection->channel();

echo " [*] Hop worker listening on {$sourceQueue}, forwarding to {$targetQueue}\n";

// Ensure both queues exist and are quorum
foreach ([$sourceQueue, $targetQueue] as $q) {
    $channel->queue_declare(
        $q,
        false,  // passive
        true,   // durable
        false,  // exclusive
        false,  // auto_delete
        false,  // nowait
        [
		'x-queue-type' => ['S', 'quorum'],
		'x-quorum-initial-group-size' => ['I', 5]
	]
    );
}

// Optional prefetch for stricter QoS
$channel->basic_qos(null, 1, null);

$callback = function (AMQPMessage $msg) use ($channel, $targetQueue) {

    $payload = json_decode($msg->getBody(), true);
    if (!is_array($payload)) {
        $payload = ['raw' => $msg->getBody()];
    }

    $payload['hop'] = ($payload['hop'] ?? 0) + 1;
    $payload['from_queue'] = $payload['queue'] ?? 'unknown';
    $payload['queue'] = $targetQueue;
    $payload['processed_at'] = date('c');

    echo " [x] Received on {$payload['from_queue']} (hop {$payload['hop']}): "
       . ($payload['msg'] ?? '[no msg]') . "\n";

    // Forward to next queue
    $forwardMsg = new AMQPMessage(
        json_encode($payload),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    $channel->basic_publish($forwardMsg, '', $targetQueue);
    echo " [>] Forwarded to {$targetQueue}\n";

    // Ack original
    $msg->ack();
};

$channel->basic_consume(
    $sourceQueue,
    '',
    false, // no_local
    false, // no_ack (we want manual ack)
    false, // exclusive
    false, // nowait
    $callback
);

while ($channel->is_consuming()) {
    $channel->wait();
}
