<?php

// Database Login Consumer (RabbitMQ cluster + quorum queues)

require_once __DIR__ . '/../vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;

// DB (PostgreSQL)
$dsn  = 'pgsql:host=127.0.0.1;port=5432;dbname=wtf_app';
$user = 'wtf_user';
$pass = 'wtf_pass';

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "Connected to PostgreSQL (wtf_app)\n";
} catch (PDOException $e) {
    die("PostgreSQL connection failed: " . $e->getMessage() . "\n");
}

/**
 * Try to connect to RabbitMQ cluster, preferring rmq1 then rmq2 then rmq3.
 *
 * @return AMQPStreamConnection
 */
function connectRabbitCluster(): AMQPStreamConnection
{
    $hosts = [
        '34.130.143.24',  // rmq1 (primary)
        '34.130.44.170',  // rmq2
        '34.130.153.106', // rmq3
    ];

    $username = 'hayk';
    $password = 'it490';
    $port     = 5672;

    $lastException = null;

    foreach ($hosts as $host) {
        try {
            echo "Trying to connect to RabbitMQ at {$host}:{$port}...\n";
            $conn = new AMQPStreamConnection($host, $port, $username, $password);
            echo "Connected to RabbitMQ node {$host}\n";
            return $conn;
        } catch (Exception $e) {
            echo "Failed to connect to {$host}: {$e->getMessage()}\n";
            $lastException = $e;
        }
    }

    // If we got here, all nodes failed
    if ($lastException) {
        throw $lastException;
    }

    throw new Exception("Unable to connect to any RabbitMQ node.");
}

// RabbitMQ connection
try {
    $connection = connectRabbitCluster();
    $channel    = $connection->channel();
} catch (Exception $e) {
    die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

$queueIn  = 'Login_backend_to_database';
$queueOut = 'Login_database_to_backend';

// Declare quorum queues
$quorumArgs = new AMQPTable([
    'x-queue-type' => 'quorum',
]);

// Quorum queues must be durable, non-exclusive, non-auto-delete
$channel->queue_declare($queueIn,  false, true, false, false, false, $quorumArgs);
$channel->queue_declare($queueOut, false, true, false, false, false, $quorumArgs);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
    echo "[x] Received message from backend: {$msg->body}\n";
    $data = json_decode($msg->body, true) ?: [];

    $login    = $data['login'] ?? $data['email'] ?? $data['username'] ?? null;
    $password = $data['password'] ?? null;

    if (!$login || !$password) {
        $resp = ['ok' => false, 'error' => 'Missing login or password'];
    } else {
        try {
            $sql = "
                SELECT id, first_name, last_name, email, username
                FROM login_info
                WHERE (email = :login OR username = :login)
                  AND password = :password
                LIMIT 1
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':login'    => $login,
                ':password' => $password,
            ]);
            $row = $stmt->fetch();

            if ($row) {
                echo "[✓] Auth success for {$row['username']}\n";
                $resp = ['ok' => true, 'user' => $row];
            } else {
                echo "[!] Auth failed for $login\n";
                $resp = ['ok' => false, 'error' => 'Invalid credentials'];
            }
        } catch (PDOException $e) {
            $resp = ['ok' => false, 'error' => 'DB error: ' . $e->getMessage()];
        }
    }

    $out = new AMQPMessage(json_encode($resp));
    $channel->basic_publish($out, '', $queueOut);
    echo "[x] Sent response to backend queue\n";
};

$channel->basic_consume($queueIn, '', false, true, false, false, $callback);

echo "[*] Waiting for DB requests on {$queueIn}. Press CTRL+C to exit\n";

while ($channel->is_consuming()) {
    try {
        $channel->wait();
    } catch (Exception $e) {
        echo "Error while consuming: " . $e->getMessage() . "\n";
    }
}

$channel->close();
$connection->close();
