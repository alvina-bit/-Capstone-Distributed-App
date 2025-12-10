<?php

// Database Reset Password Consumer

require_once __DIR__ . '/../vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

// Database PostgreSQL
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

// RabbitMQ
try {
<<<<<<< HEAD
  echo "Connecting to RabbitMQ at 34.130.27.222...\n";
  $connection = new AMQPStreamConnection('34.130.27.222', 5672, 'hayk', 'it490');
=======
  echo "Connecting to RabbitMQ at 34.130.44.170...\n";
  $connection = new AMQPStreamConnection('34.130.44.170', 5672, 'hayk', 'it490');
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
  $channel = $connection->channel();
  echo "Connected to RabbitMQ\n";
} catch (Exception $e) {
  die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

$queueIn  = 'ResetPass_backend_to_database';
$queueOut = 'ResetPass_database_to_backend';

// Queues
$channel->queue_declare($queueIn,  false, true, false, false);
$channel->queue_declare($queueOut, false, true, false, false);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
  echo "[x] Received message from backend: {$msg->body}\n";
  $d = json_decode($msg->body, true) ?: [];

  $login            = $d['login'] ?? $d['email'] ?? $d['username'] ?? null;
  $newPassword      = $d['new_password'] ?? $d['password'] ?? null;
  $currentPassword  = $d['current_password'] ?? null;

  if (!$login || $newPassword === null || $newPassword === '') {
    $resp = ['ok' => false, 'error' => 'Missing login or new_password'];
  } else {
    try {
      if ($currentPassword !== null) {
        $sql = "
          UPDATE login_info
<<<<<<< HEAD
          SET password_hash = :new_password
          WHERE (email = :login OR username = :login)
            AND password_hash = :current_password
=======
          SET password = :new_password
          WHERE (email = :login OR username = :login)
            AND password = :current_password
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
          RETURNING id, email, username, updated_at
        ";
        $params = [
          ':new_password'     => $newPassword,
          ':login'            => $login,
          ':current_password' => $currentPassword,
        ];
      } else {
        $sql = "
          UPDATE login_info
<<<<<<< HEAD
          SET password_hash = :new_password
=======
          SET password = :new_password
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
          WHERE (email = :login OR username = :login)
          RETURNING id, email, username, updated_at
        ";
        $params = [
          ':new_password' => $newPassword,
          ':login'        => $login,
        ];
      }

      $stmt = $pdo->prepare($sql);
      $stmt->execute($params);
      $row = $stmt->fetch();

      if ($row) {
        echo "[✓] Password updated for {$row['username']}\n";
        $resp = ['ok' => true, 'user' => $row];
      } else {
        $resp = ['ok' => false, 'error' => 'Update failed (invalid user or current password)'];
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
  try { $channel->wait(); }
  catch (Exception $e) { echo "Error while consuming: " . $e->getMessage() . "\n"; }
}

$channel->close();
$connection->close();
