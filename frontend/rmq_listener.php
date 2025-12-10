<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/config.php';

$queues = [
    'Registration_backend_to_frontend_q5',
    'Login_backend_to_frontend_q5',
    'ResetPass_backend_to_frontend_q5',
    'Username_backend_to_frontend_q5',
    'Events_backend_to_frontend_q5',
    'RSVP_backend_to_frontend_q5',
    'Ratings_backend_to_frontend_q5'
];

try {
    $connection = create_rabbit_connection();
    $channel = $connection->channel();

    foreach ($queues as $q) {
        declare_quorum_queue($channel, $q);

        $channel->basic_consume($q, '', false, false, false, false, function ($msg) use ($q) {
            $body = $msg->body;
            echo "[$q] Received: $body\n";
            $msg->ack();

            file_put_contents(
                __DIR__ . '/frontend_messages.log',
                date('Y-m-d H:i:s') . " ($q) $body\n",
                FILE_APPEND
            );
        });
    }

    echo "[*] Listening for frontend messages...\n";

    while ($channel->is_consuming()) {
        $channel->wait();
    }

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
?>
