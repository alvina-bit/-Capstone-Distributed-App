<?php
// Database Reset Password Consumer (MySQL / MariaDB)

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';

use PhpAmqpLib\Message\AMQPMessage;

// ---- Database (MySQL / MariaDB) ----
// Prefer env vars if set (helps a lot when running in Docker).
$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: 'wtf_app';
$dbUser = getenv('DB_USER') ?: 'wtf_user';
$dbPass = getenv('DB_PASS') ?: 'wtf_pass';

$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "Connected to MySQL ({$dbName}) at {$dbHost}:{$dbPort}\n";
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

function publish_response($channel, string $queueOut, array $resp): void
{
    $out = new AMQPMessage(
        json_encode($resp),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );
    $channel->basic_publish($out, '', $queueOut);
}

// ---- Message Handler ----
$callback = function ($msg) use ($pdo, $channel, $queueOut) {
    echo "[x] Received reset-password request: {$msg->body}\n";
    $d = json_decode($msg->body, true);
    if (!is_array($d)) $d = [];

    // Support multiple key names from backend
    $login           = $d['login']    ?? $d['email']    ?? $d['username'] ?? null; // email or username
    $newPassword     = $d['new_password']     ?? null;
    $currentPassword = $d['current_password'] ?? null; // optional for change-password flow

    if (!$login || !$newPassword) {
        $resp = ['ok' => false, 'error' => 'Missing login/email/username or new_password'];
        publish_response($channel, $queueOut, $resp);
        echo "[x] Response sent to backend\n";
        return;
    }

    try {
        // 1) Look up existing user (use ONLY the `password` column)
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
            publish_response($channel, $queueOut, $resp);
            echo "[x] Response sent to backend\n";
            return;
        }

        // 2) If current password is provided, verify it
        if ($currentPassword !== null && $currentPassword !== '') {
            if (!password_verify($currentPassword, $user['password'])) {
                echo "[!] Invalid current password for {$login}\n";
                $resp = ['ok' => false, 'error' => 'Invalid current password'];
                publish_response($channel, $queueOut, $resp);
                echo "[x] Response sent to backend\n";
                return;
            }
        }

        // 3) Hash new password
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);

        // 4) Update password (+ updated_at)
        $stmt = $pdo->prepare("
            UPDATE login_info
            SET password = :password, updated_at = NOW()
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([
            ':password' => $newHash,
            ':id'       => $user['id'],
        ]);

        // 5) Verify persisted value (don’t rely only on rowCount())
        $stmt = $pdo->prepare("SELECT id, email, username, password, updated_at FROM login_info WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $user['id']]);
        $row = $stmt->fetch();

        if (!$row || !isset($row['password']) || !password_verify($newPassword, $row['password'])) {
            echo "[!] Password update verification failed for {$login}\n";
            $resp = ['ok' => false, 'error' => 'Update failed'];
            publish_response($channel, $queueOut, $resp);
            echo "[x] Response sent to backend\n";
            return;
        }

        echo "[✓] Password updated for {$row['username']} ({$row['email']})\n";
        $resp = [
            'ok'   => true,
            'user' => [
                'id'         => $row['id'],
                'email'      => $row['email'],
                'username'   => $row['username'],
                'updated_at' => $row['updated_at'],
            ],
        ];
        publish_response($channel, $queueOut, $resp);
        echo "[x] Response sent to backend\n";

    } catch (PDOException $e) {
        $resp = ['ok' => false, 'error' => 'DB error: ' . $e->getMessage()];
        publish_response($channel, $queueOut, $resp);
        echo "[x] Response sent to backend\n";
    } catch (Throwable $e) {
        $resp = ['ok' => false, 'error' => 'Server error: ' . $e->getMessage()];
        publish_response($channel, $queueOut, $resp);
        echo "[x] Response sent to backend\n";
    }
};

// ---- Consumer Loop ----
// no_ack=true here; keep as-is to match your existing behavior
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
