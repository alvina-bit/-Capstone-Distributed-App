<?php

// Database Login Consumer

require_once __DIR__ . '/../vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

// DB (PostgreSQL)
$dsn  = 'pgsql:host=127.0.0.1;port=5432;dbname=wtf_app';
$user = 'wtf_user';
$pass = 'wtf_pass';

try {
  $pdo = new PDO($dsn, $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
  echo "Connected to PostgreSQL (wtf_app)\n";
} catch (PDOException $e) {
  die("PostgreSQL connection failed: " . $e->getMessage() . "\n");
}

/**
 * Connect to the first available RabbitMQ node in the cluster.
 *
 * Priority order:
 *   rmq1 (primary) -> rmq2 -> rmq3
 */
function connectRabbitMqCluster(): array {
  $nodes = [
    '34.130.143.24',  // rmq1 - primary
    '34.130.44.170',  // rmq2
    '34.130.153.106', // rmq3
  ];

  $port     = 5672;
  $user     = 'hayk';
  $password = 'it490';

  foreach ($nodes as $host) {
    try {
      echo "Trying RabbitMQ node {$host}:{$port}...\n";

      $connection = new AMQPStreamConnection(
        $host,
        $port,
        $user,
        $password
      );

      $channel = $connection->channel();
      echo "Connected to RabbitMQ node {$host}\n";

      return [$connection, $channel];
    } catch (Exception $e) {
      echo "Failed to connect to {$host}: {$e->getMessage()}\n";
    }
  }

  throw new Exception("RabbitMQ cluster connection failed: all nodes unreachable.");
}

// RabbitMQ connection (cluster-aware)
try {
  [$connection, $channel] = connectRabbitMqCluster();
} catch (Exception $e) {
  die($e->getMessage() . "\n");
}

$queueIn  = 'Login_backend_to_database';
$queueOut = 'Login_database_to_backend';

// Queues
$channel->queue_declare($queueIn,  false, true, false, false);
$channel->queue_declare($queueOut, false, true, false, false);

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
      $stmt->execute([':login' => $login, ':password' => $password]);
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

echo "[*] Waiting for DB login requests on {$queueIn}. Press CTRL+C to exit\n";
while ($channel->is_consuming()) {
  try {
    $channel->wait();
  } catch (Exception $e) {
    echo "Error while consuming: " . $e->getMessage() . "\n";
    // Here you could implement reconnect+failover if you want:
    // break; and then re-call connectRabbitMqCluster(), re-declare queues, etc.
  }
}

$channel->close();
$connection->close();
