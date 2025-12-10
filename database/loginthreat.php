<?php

// Database Login Threat Consumer (MySQL / MariaDB)

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';
use PhpAmqpLib\Message\AMQPMessage;

// DB (MySQL / MariaDB)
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

// RabbitMQ (via clustered connection helper)
try {
    $connection = create_rabbit_connection();   // uses rmq1–rmq5 cluster logic
    $channel    = $connection->channel();
    echo "RabbitMQ connection established via helper\n";
} catch (Exception $e) {
    die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

$queueIn  = 'Login_backend_to_database_q5';
$queueOut = 'Login_database_to_backend_q5';

// Declare quorum queues
declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
    echo "[x] Received message from backend: {$msg->body}\n";
    $data = json_decode($msg->body, true) ?: [];

    // Extract client IP
    $client_ip = $data['client_ip'] ?? 'UNKNOWN_IP';

    $login    = $data['login'] ?? $data['email'] ?? $data['username'] ?? null;
    $password = $data['password'] ?? null;  // plain text from client

    if (!$login || !$password) {
        $resp = ['ok' => false, 'error' => 'Missing login or password'];
    } else {
        try {
            // Fetch user by email/username only; verify password using bcrypt hash
            $sql = "
                SELECT id, first_name, last_name, email, username, password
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
                echo "[✓] Successful login for {$row['username']} ({$row['email']}) from IP $client_ip\n";

                // Never send hash back
                unset($row['password']);

                $resp = [
                    'ok'   => true,
                    'user' => $row,
                ];
            } else {
                echo "[!] Invalid login attempt for '{$login}' from IP $client_ip\n";
                $resp = ['ok' => false, 'error' => 'Invalid credentials'];
            }
        } catch (PDOException $e) {
            $resp = ['ok' => false, 'error' => 'DB error: ' . $e->getMessage()];
        }
    }

    // Include IP in response so backend2 can log it
    $resp['client_ip'] = $client_ip;

    $out = new AMQPMessage(
        json_encode($resp),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    $channel->basic_publish($out, '', $queueOut);
    echo "[x] Sent response to backend2 with IP: $client_ip\n";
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

echo "[*] Waiting for DB login requests on {$queueIn}. Press CTRL+C to exit\n";
while ($channel->is_consuming()) {
    try {
        $channel->wait();
    } catch (Exception $e) {
        echo "Error while consuming: " . $e->getMessage() . "\n";
    }
}

$channel->close();
$connection->close();
