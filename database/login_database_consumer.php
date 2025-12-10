<?php
<<<<<<< HEAD

// Database Login Consumer

require_once __DIR__ . '/../vendor/autoload.php';
=======
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c

// Database Login Consumer (MySQL / MariaDB)

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';
use PhpAmqpLib\Message\AMQPMessage;

<<<<<<< HEAD
// DB (PostgreSQL)
$dsn  = 'pgsql:host=127.0.0.1;port=5432;dbname=wtf_app';
=======
// DB (MySQL / MariaDB)
$dsn  = 'mysql:host=127.0.0.1;port=3306;dbname=wtf_app;charset=utf8mb4';
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
$user = 'wtf_user';
$pass = 'wtf_pass';

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "Connected to MySQL (wtf_app)\n";
} catch (PDOException $e) {
    die("MySQL connection failed: " . $e->getMessage() . "\n");
}

<<<<<<< HEAD
// RabbitMQ
try {
  echo "Connecting to RabbitMQ at 34.130.44.170...\n";
  $connection = new AMQPStreamConnection('34.130.44.170', 5672, 'hayk', 'it490');
  $channel = $connection->channel();
  echo "Connected to RabbitMQ\n";
=======
// RabbitMQ via clustered helper
try {
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();
    echo "RabbitMQ connection established via helper\n";
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
} catch (Exception $e) {
    die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

// TODO: if your original queue names differ, change these to match
$queueIn  = 'Login_backend_to_database_q5';
$queueOut = 'Login_database_to_backend_q5';

<<<<<<< HEAD
// Queues
$channel->queue_declare($queueIn,  false, true, false, false);
$channel->queue_declare($queueOut, false, true, false, false);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
  echo "[x] Received message from backend: {$msg->body}\n";
  $data = json_decode($msg->body, true) ?: [];
=======
// Declare quorum queues instead of classic queues
declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
    echo "[x] Received login request from backend: {$msg->body}\n";
    $d = json_decode($msg->body, true) ?: [];
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c

    $login    = $d['login']    ?? null;  // email or username
    $password = $d['password'] ?? null;  // plain-text password from client

<<<<<<< HEAD
  if (!$login || !$password) {
    $resp = ['ok' => false, 'error' => 'Missing login or password'];
  } else {
    try {
      $sql = "
        SELECT id, first_name, last_name, email, username
        FROM login_info
        WHERE (email = :login OR username = :login)
          AND password_hash = :password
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
=======
    if ($login === null || $login === '' || $password === null || $password === '') {
        $resp = ['ok' => false, 'error' => 'Missing login or password'];
    } else {
        try {
            // Fetch user by email/username only; password is checked with password_verify (bcrypt)
            $sql = "
                SELECT id, email, username, password, created_at
                FROM login_info
                WHERE (email = :login OR username = :login)
                LIMIT 1
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':login' => $login,
            ]);
            $row = $stmt->fetch();

            if ($row && password_verify($password, $row['password'])) {
                echo "[✓] Successful login for {$row['username']} ({$row['email']})\n";

                // Never send hashed password back to the backend
                unset($row['password']);

                $resp = ['ok' => true, 'user' => $row];
            } else {
                echo "[!] Invalid login attempt for '{$login}'\n";
                $resp = ['ok' => false, 'error' => 'Invalid credentials'];
            }
        } catch (PDOException $e) {
            $resp = ['ok' => false, 'error' => 'DB error: ' . $e->getMessage()];
        }
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
    }

    // Make message persistent for durable quorum queue
    $out = new AMQPMessage(
        json_encode($resp),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    $channel->basic_publish($out, '', $queueOut);
    echo "[x] Sent login response to backend queue\n";
};

$channel->basic_consume(
    $queueIn,
    '',
    false,
    true,
    false,
    false,
    $callback
);

<<<<<<< HEAD
echo "[*] Waiting for DB requests on {$queueIn}. Press CTRL+C to exit\n";
while ($channel->is_consuming()) {
  try { $channel->wait(); }
  catch (Exception $e) { echo "Error while consuming: " . $e->getMessage() . "\n"; }
=======
echo "[*] Waiting for DB login requests on {$queueIn}. Press CTRL+C to exit\n";
while ($channel->is_consuming()) {
    try {
        $channel->wait();
    } catch (Exception $e) {
        echo "Error while consuming: " . $e->getMessage() . "\n";
    }
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
}

$channel->close();
$connection->close();
