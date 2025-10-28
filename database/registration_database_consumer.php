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

$queueIn  = 'Registration_backend_to_database';
$queueOut = 'Registration_database_to_backend';

// Declare queues (idempotent)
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
        INSERT INTO login_info (first_name, last_name, dob, email, username, password_hash)
        VALUES (:first_name, :last_name, :dob::date, :email, :username, crypt(:password, gen_salt('bf', 12)))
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
      // Handle common constraint errors from PostgreSQL
      $sqlState = $e->getCode();
      if ($sqlState === '23505') { // unique_violation
        $which = (str_contains($e->getMessage(), 'uq_login_info_email')) ? 'email' : 'username';
        $resp = ['ok' => false, 'error' => "Duplicate $which"];
      } elseif ($sqlState === '23514') { // check_violation (e.g., under-13 DOB or bad hash check)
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

// auto-ack (same as your original)
$channel->basic_consume($queueIn, '', false, true, false, false, $callback);

echo "[*] Waiting for DB requests on {$queueIn}. Press CTRL+C to exit\n";
while ($channel->is_consuming()) {
  try { $channel->wait(); }
  catch (Exception $e) { echo "Error while consuming: " . $e->getMessage() . "\n"; }
}

$channel->close();
$connection->close();
