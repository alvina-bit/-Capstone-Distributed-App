<?php

// Database Registration Consumer (RabbitMQ cluster + quorum queues)

require_once __DIR__ . '/../vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;

// Database (PostgreSQL)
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
 * @throws Exception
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

    if ($lastException) {
        throw $lastException;
    }

    throw new Exception("Unable to connect to any RabbitMQ node.");
}

// RabbitMQ
try {
    $connection = connectRabbitCluster();
    $channel    = $connection->channel();
} catch (Exception $e) {
    die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

$queueIn  = 'Registration_backend_to_database';
$queueOut = 'Registration_database_to_backend';

// Declare quorum queues
$quorumArgs = new AMQPTable([
    'x-queue-type' => 'quorum',
]);

// Quorum queues must be durable, non-exclusive, non-auto-delete
$channel->queue_declare($queueIn,  false, true, false, false, false, $quorumArgs);
$channel->queue_declare($queueOut, false, true, false, false, false, $quorumArgs);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
    echo "[x] Received message from backend: {$msg->body}\n";
    $d = json_decode($msg->body, true) ?: [];

    $required = ['first_name', 'last_name', 'dob', 'email', 'username', 'password'];
    $missing = array_values(array_diff(
        $required,
        array_keys(array_filter($d, fn($v) => $v !== null && $v !== ''))
    ));

    if ($missing) {
        $resp = ['ok' => false, 'error' => 'Missing fields: ' . implode(', ', $missing)];
    } else {
        try {
            $sql = "
                INSERT INTO login_info (first_name, last_name, dob, email, username, password)
                VALUES (:first_name, :last_name, :dob::date, :email, :username, :password)
                RETURNING id, email, username, created_at
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':first_name' => $d['first_name'],
                ':last_name'  => $d['last_name'],
                ':dob'        => $d['dob'],
                ':email'      => $d['email'],
                ':username'   => $d['username'],
                ':password'   => $d['password'],
            ]);
            $row = $stmt->fetch();
            echo "[✓] Inserted user {$row['username']} ({$row['email']})\n";
            $resp = ['ok' => true, 'user' => $row];
        } catch (PDOException $e) {
            $sqlState = $e->getCode();
            if ($sqlState === '23505') {
                $which = (str_contains($e->getMessage(), 'uq_login_info_email')) ? 'email' : 'username';
                $resp = ['ok' => false, 'error' => "Duplicate $which"];
            } elseif ($sqlState === '23514') {
                $resp = ['ok' => false, 'error' => 'Check constraint failed (DOB must be 13+ years, etc.)'];
            } else {
                $resp = ['ok' => false, 'error' => 'DB error: ' . $e->getMessage()];
            }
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
