<?php

// Database Registration Consumer

require_once __DIR__ . '/../vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

// Database (PostgreSQL)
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
 * Order should be:
 *   rmq1 (primary) -> rmq2 -> rmq3
 */
function connectRabbitMqCluster(): array {
  // Cluster node IPs in priority order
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

      // You can tweak timeouts / heartbeat here if needed
      $connection = new AMQPStreamConnection(
        $host,
        $port,
        $user,
        $password
      );

      $channel = $connection->channel();
      echo "Connected to RabbitMQ node {$host}\n";

      // Return both so caller can use them
      return [$connection, $channel];
    } catch (Exception $e) {
      echo "Failed to connect to {$host}: {$e->getMessage()}\n";
      // Try next node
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

$queueIn  = 'Registration_backend_to_database';
$queueOut = 'Registration_database_to_backend';

// Queues
$channel->queue_declare($queueIn,  false, true, false, false);
$channel->queue_declare($queueOut, false, true, false, false);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
  echo "[x] Received message from backend: {$msg->body}\n";
  $d = json_decode($msg->body, true) ?: [];

  $required = ['first_name','last_name','dob','email','username','password'];
  $missing = array_values(array_diff($required, array_keys(array_filter($d, fn($v) => $v !== null && $v !== ''))));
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
    // Optional: you could break here and call connectRabbitMqCluster()
    // again to implement auto-reconnect / failover at runtime.
  }
}

$channel->close();
$connection->close();
