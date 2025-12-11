<?php
// Database Reset Password Consumer (MySQL / MariaDB)

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';

use PhpAmqpLib\Message\AMQPMessage;

// ---- Database (MySQL / MariaDB) ----
$dsn  = 'mysql:host=127.0.0.1;port=3306;dbname=wtf_app;charset=utf8mb4';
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

// ---- RabbitMQ ----
try {
    // Uses helper function from connection.php
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();

    echo "RabbitMQ connection established\n";
} catch (Exception $e) {
    die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

// Queue names (must match backend expectations)
$queueIn  = 'ResetPass_backend_to_database_q5';
$queueOut = 'ResetPass_database_to_backend_q5';

// Declare quorum queues
declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

// ---- Message Handler ----
$callback = function ($msg) use ($pdo, $channel, $queueOut) {
    echo "[x] Received reset-password request: {$msg->body}\n";
    $d = json_decode($msg->body, true) ?: [];

    $login           = $d['login']            ?? null;  // email or username
    $newPassword     = $d['new_password']     ?? null;
    $currentPassword = $d['current_password'] ?? null;  // optional for forgot-password flow

    if (!$login || !$newPassword) {
        $resp = ['ok' => false, 'error' => 'Missing login or new_password'];
    } else {
        try {
            // 1) Look up existing user
            $stmt = $pdo->prepare("
                SELECT id, email, username, password
                FROM login_info
                WHERE email = :login OR username = :login
                LIMIT 1
            ");
            $stmt->execute([':login' => $login]);
            $user = $stmt->fetch();

            if (!$user) {
                echo "[!] User not found: {$login}\n";
                $resp = ['ok' => false, 'error' => 'User not found'];
            } else {

                // 2) If current password given, verify it
                if ($currentPassword !== null && $currentPassword !== '') {
                    if (!password_verify($currentPassword, $user['password'])) {
                        echo "[!] Invalid current password for {$login}\n";
                        $resp = ['ok' => false, 'error' => 'Invalid current password'];
                        goto send_response;
                    }
                }

                // 3) Hash new password
                $newHash = password_hash($newPassword, PASSWORD_BCRYPT);

                // 4) Update password
                $stmt = $pdo->prepare("
                    UPDATE login_info
                    SET password = :password
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':password' => $newHash,
                    ':id'       => $user['id'],
                ]);

                if ($stmt->rowCount() > 0) {
                    // 5) Fetch updated user info
                    $stmt = $pdo->prepare("
                        SELECT id, email, username, updated_at
                        FROM login_info
                        WHERE id = :id
                        LIMIT 1
                    ");
                    $stmt->execute([':id' => $user['id']]);
                    $row = $stmt->fetch();

                    echo "[✓] Password updated for {$row['username']} ({$row['email']})\n";
                    $resp = ['ok' => true, 'user' => $row];
                } else {
                    echo "[!] Password update failed (no rows affected)\n";
                    $resp = ['ok' => false, 'error' => 'Update failed'];
                }
            }
        } catch (PDOException $e) {
            $resp = ['ok' => false, 'error' => 'DB error: ' . $e->getMessage()];
        }
    }

    send_response:
    $out = new AMQPMessage(
        json_encode($resp),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );
    $channel->basic_publish($out, '', $queueOut);

    echo "[x] Response sent to backend\n";
};

// ---- Consumer Loop ----
$channel->basic_consume(
    $queueIn,
    '',
    false,
    true,
    false,
    false,
    $callback
);

echo "[*] Waiting for password reset requests on '{$queueIn}'...\n";

while ($channel->is_consuming()) {
    try {
        $channel->wait();
    } catch (Exception $e) {
        echo "Consumer error: " . $e->getMessage() . "\n";
    }
}

$channel->close();
$connection->close();
