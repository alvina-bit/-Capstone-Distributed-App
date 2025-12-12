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
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    echo "[+] Connected to MariaDB successfully.\n";
} catch (PDOException $e) {
    echo "[!] DB connection failed: " . $e->getMessage() . "\n";
    exit(1);
}

// ---- RabbitMQ Setup ----
$channel = $connection->channel();

// Incoming queue for reset-password requests
$queueIn = 'reset_password_queue';

// Outgoing queue for response messages
$queueOut = 'reset_password_response_queue';

$channel->queue_declare($queueIn,  false, true, false, false);
$channel->queue_declare($queueOut, false, true, false, false);

// Callback when a reset-password message is received
$callback = function (AMQPMessage $msg) use ($pdo, $channel, $queueOut) {
    $body = $msg->getBody();
    echo "[x] Received reset-password request: {$body}\n";

    $d = json_decode($body, true);

    $login       = $d['login'] ?? null; // email or username
    $newPassword = $d['new_password'] ?? null;

    if (!$login || !$newPassword) {
        $resp = [
            "status"  => "error",
            "message" => "Missing login or new_password."
        ];
        $channel->basic_publish(
            new AMQPMessage(json_encode($resp), ['content_type' => 'application/json']),
            '',
            $queueOut
        );
        echo "[!] Invalid payload, response sent.\n";
        return;
    }

    try {
        // Verify user exists
        $stmt = $pdo->prepare("SELECT id, username, email FROM login_info WHERE username = :login OR email = :login LIMIT 1");
        $stmt->execute(['login' => $login]);
        $userRow = $stmt->fetch();

        if (!$userRow) {
            $resp = [
                "status"  => "error",
                "message" => "User not found."
            ];
            $channel->basic_publish(
                new AMQPMessage(json_encode($resp), ['content_type' => 'application/json']),
                '',
                $queueOut
            );
            echo "[!] User not found: {$login}. Response sent.\n";
            return;
        }

        $userId = (int)$userRow['id'];

        // Hash password (bcrypt)
        $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);

        // Update password
        $upd = $pdo->prepare("UPDATE login_info SET password = :password, updated_at = NOW() WHERE id = :id");
        $upd->execute([
            'password' => $hashedPassword,
            'id'       => $userId
        ]);

        if ($upd->rowCount() < 1) {
            $resp = [
                "status"  => "error",
                "message" => "Password update failed."
            ];
            $channel->basic_publish(
                new AMQPMessage(json_encode($resp), ['content_type' => 'application/json']),
                '',
                $queueOut
            );
            echo "[!] Password update failed for user id={$userId}. Response sent.\n";
            return;
        }

        $resp = [
            "status"  => "success",
            "message" => "Password updated successfully.",
            "user_id" => $userId
        ];

        // Send response to RabbitMQ
        $channel->basic_publish(
            new AMQPMessage(json_encode($resp), ['content_type' => 'application/json']),
            '',
            $queueOut
        );

        echo "[+] Password updated successfully for user id={$userId}. Response sent.\n";

    } catch (Exception $e) {
        $resp = [
            "status"  => "error",
            "message" => "Server error: " . $e->getMessage()
        ];
        $channel->basic_publish(
            new AMQPMessage(json_encode($resp), ['content_type' => 'application/json']),
            '',
            $queueOut
        );
        echo "[!] Exception: " . $e->getMessage() . ". Response sent.\n";
    }
};

// Start consuming
$channel->basic_consume($queueIn, '', false, true, false, false, $callback);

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
