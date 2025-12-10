<?php

<<<<<<< HEAD
// Database Reset Password Consumer

require_once __DIR__ . '/../vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

// Database PostgreSQL
$dsn  = 'pgsql:host=127.0.0.1;port=5432;dbname=wtf_app';
=======
// Database Reset Password Consumer (MySQL / MariaDB)

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';
use PhpAmqpLib\Message\AMQPMessage;

// Database (MySQL / MariaDB)
$dsn  = 'mysql:host=127.0.0.1;port=3306;dbname=wtf_app;charset=utf8mb4';
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
$user = 'wtf_user';
$pass = 'wtf_pass';

try {
<<<<<<< HEAD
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
=======
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "Connected to MySQL (wtf_app)\n";
} catch (PDOException $e) {
    die("MySQL connection failed: " . $e->getMessage() . "\n");
}

// RabbitMQ via clustered helper
try {
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();
    echo "RabbitMQ connection established via helper\n";
} catch (Exception $e) {
    die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

// Adjust queue names if your original file used slightly different ones
$queueIn  = 'ResetPass_backend_to_database_q5';
$queueOut = 'ResetPass_backend_to_database_q5';

// Declare quorum queues instead of classic queues
declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
    echo "[x] Received reset-password request from backend: {$msg->body}\n";
    $d = json_decode($msg->body, true) ?: [];

    $login           = $d['login']            ?? null; // email or username
    $newPassword     = $d['new_password']     ?? null;
    $currentPassword = $d['current_password'] ?? null; // optional (may be null for "forgot password" flow)

    if ($login === null || $login === '' || $newPassword === null || $newPassword === '') {
        $resp = ['ok' => false, 'error' => 'Missing login or new_password'];
    } else {
        try {
            // 1) Look up the user first (to get the stored bcrypt hash)
            $sql = "
                SELECT id, email, username, password
                FROM login_info
                WHERE email = :login OR username = :login
                LIMIT 1
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':login' => $login]);
            $user = $stmt->fetch();

            if (!$user) {
                echo "[!] Password reset: user not found for '{$login}'\n";
                $resp = ['ok' => false, 'error' => 'User not found'];
            } else {
                // 2) If current password provided, verify it using bcrypt
                if ($currentPassword !== null && $currentPassword !== '') {
                    if (!password_verify($currentPassword, $user['password'])) {
                        echo "[!] Password reset: invalid current password for '{$login}'\n";
                        $resp = ['ok' => false, 'error' => 'Invalid current password'];
                    } else {
                        // current password OK, proceed
                        $proceed = true;
                    }
                } else {
                    // No current password check (e.g. token already validated in backend)
                    $proceed = true;
                }

                if (!empty($proceed)) {
                    // 3) Hash the new password with bcrypt
                    $newHash = password_hash($newPassword, PASSWORD_BCRYPT);

                    // 4) Update by user ID
                    $sql = "
                        UPDATE login_info
                        SET password = :password
                        WHERE id = :id
                    ";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':password' => $newHash,
                        ':id'       => $user['id'],
                    ]);

                    // Check if any row was updated
                    if ($stmt->rowCount() > 0) {
                        // 5) Fetch user for confirmation (without password)
                        $sql = "
                            SELECT id, email, username, updated_at
                            FROM login_info
                            WHERE id = :id
                            LIMIT 1
                        ";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([':id' => $user['id']]);
                        $row = $stmt->fetch();
                    } else {
                        $row = false;
                    }

                    if ($row) {
                        echo "[✓] Password updated for {$row['username']} ({$row['email']})\n";
                        $resp = ['ok' => true, 'user' => $row];
                    } else {
                        echo "[!] Password update failed for '{$login}' (no rows affected)\n";
                        $resp = ['ok' => false, 'error' => 'Update failed'];
                    }
                }
            }
        } catch (PDOException $e) {
            $resp = ['ok' => false, 'error' => 'DB error: ' . $e->getMessage()];
        }
    }

    // Make message persistent for durable quorum queue
    $out = new AMQPMessage(
        json_encode($resp),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    $channel->basic_publish($out, '', $queueOut);
    echo "[x] Sent reset-password response to backend queue\n";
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

echo "[*] Waiting for reset-password DB requests on {$queueIn}. Press CTRL+C to exit\n";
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
