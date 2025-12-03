<?php

// Database Reset Password Consumer (MySQL / MariaDB)

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';
use PhpAmqpLib\Message\AMQPMessage;

// Database (MySQL / MariaDB)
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

// RabbitMQ via clustered helper
try {
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();
    echo "RabbitMQ connection established via helper\n";
} catch (Exception $e) {
    die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

// Adjust queue names if your original file used slightly different ones
$queueIn  = 'ResetPassword_backend_to_database_q5';
$queueOut = 'ResetPassword_database_to_backend_q5';

// Declare quorum queues instead of classic queues
declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
    echo "[x] Received reset-password request from backend: {$msg->body}\n";
    $d = json_decode($msg->body, true) ?: [];

    $login          = $d['login']           ?? null; // email or username
    $newPassword    = $d['new_password']    ?? null;
    $currentPassword = $d['current_password'] ?? null; // optional (may be null for "forgot password" flow)

    if ($login === null || $login === '' || $newPassword === null || $newPassword === '') {
        $resp = ['ok' => false, 'error' => 'Missing login or new_password'];
    } else {
        try {
            // Build the UPDATE depending on whether current_password was supplied
            if ($currentPassword !== null && $currentPassword !== '') {
                // Require correct current password
                $sql = "
                    UPDATE login_info
                    SET password = :new_password
                    WHERE (email = :login OR username = :login)
                      AND password = :current_password
                ";
                $params = [
                    ':new_password'     => $newPassword,
                    ':login'            => $login,
                    ':current_password' => $currentPassword,
                ];
            } else {
                // No current password check (e.g. password reset with a token already validated by backend)
                $sql = "
                    UPDATE login_info
                    SET password = :new_password
                    WHERE email = :login OR username = :login
                ";
                $params = [
                    ':new_password' => $newPassword,
                    ':login'        => $login,
                ];
            }

            // Execute the update
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            // If at least one row was updated, fetch the user for confirmation
            if ($stmt->rowCount() > 0) {
                $sql = "
                    SELECT id, email, username, updated_at
                    FROM login_info
                    WHERE email = :login OR username = :login
                    LIMIT 1
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':login' => $login]);
                $row = $stmt->fetch();
            } else {
                $row = false;
            }

            if ($row) {
                echo "[✓] Password updated for {$row['username']} ({$row['email']})\n";
                $resp = ['ok' => true, 'user' => $row];
            } else {
                echo "[!] Password update failed for '{$login}'\n";
                $resp = ['ok' => false, 'error' => 'Update failed (invalid user or current password)'];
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
}

$channel->close();
$connection->close();
