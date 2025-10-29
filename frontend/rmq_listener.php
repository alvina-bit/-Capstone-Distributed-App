<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;

// ----- Queues to listen to -----
$queues = [
    'Registration_backend_to_frontend',
    'Login_backend_to_frontend',
    'ResetPass_backend_to_frontend',
    'Username_backend_to_frontend'
];

try {
    // ----- Connect to RabbitMQ -----
    $connection = new AMQPStreamConnection(
        RABBIT_IP,
        RABBIT_PORT,
        RABBIT_USER,
        RABBIT_PASS,
        RABBIT_VHOST
    );
    $channel = $connection->channel();

    // ----- Set up each queue -----
    foreach ($queues as $q) {
        $channel->queue_declare($q, false, true, false, false);

        $channel->basic_consume($q, '', false, false, false, false, function ($msg) use ($q) {
            $body = $msg->body;
            echo " [x] ($q) Received: $body\n";
            $msg->ack();

            // Optional: Log to file
            $logFile = __DIR__ . '/frontend_messages.log';
            file_put_contents($logFile, date('Y-m-d H:i:s') . " - ($q) $body\n", FILE_APPEND);
        });
    }

    echo " [*] Listening to all frontend queues:\n";
    foreach ($queues as $q) {
        echo "     - $q\n";
    }
    echo " [*] Waiting for messages... Press CTRL+C to exit.\n\n";

    // ----- Keep the listener running -----
    while ($channel->is_consuming()) {
        $channel->wait();
    }

    $channel->close();
    $connection->close();

} catch (Exception $e) {
    echo " [!] Error: " . $e->getMessage() . "\n";
}
?>

