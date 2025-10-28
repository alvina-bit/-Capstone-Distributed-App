<?php
require_once __DIR__ . '/../vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

// ====== DB (PostgreSQL) ======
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

// ====== RabbitMQ ======
try {
  echo "Connecting to RabbitMQ at 34.130.27.222...\n";
  $connection = new AMQPStreamConnection('34.130.27.222', 5672, 'hayk', 'it490');
  $channel = $connection->channel();
  echo "Connected to RabbitMQ\n";
} catch (Exception $e) {
  die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

$queueIn  = 'login_backend_to_database';
$queueOut = 'login_database_to_backend';

// Declare queues (idempotent)
$channel->queue_declare($queueIn,  false, true, false, false);
$channel->queue_declare($queueOut, false, true, false, false);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
  echo "[x] Received message from backend: {$msg->body}\n";
  $data = json_decode($msg->body, true) ?: [];

  // Accept login as email or username; expect password
  $login    = $data['login'] ?? $data['email'] ?? $data['username'] ?? null;
  $password = $data['password'] ?? null;

  if (!$login || !$password) {
    $resp = ['ok' => false, 'error' => 'Missing login or password'];
  } else {
    try {
      // CITEXT makes = case-insensitive for email/username
      $sql = "
        SELECT id, first_name, last_name, email, username
        FROM login_info
        WHERE (email = :login OR username = :login)
          AND password_hash = crypt(:password, password_hash)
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

// auto-ack (same as your original)
$channel->basic_consume($queueIn, '', false, true, false, false, $callback);

echo "[*] Waiting for DB requests on {$queueIn}. Press CTRL+C to exit\n";
while ($channel->is_consuming()) {
  try { $channel->wait(); }
  catch (Exception $e) { echo "Error while consuming: " . $e->getMessage() . "\n"; }
}

$channel->close();
$connection->close();
