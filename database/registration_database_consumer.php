<?php

// Database Registration Consumer (MySQL / MariaDB)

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

$queueIn  = 'Registration_backend_to_database_q5';
$queueOut = 'Registration_database_to_backend_q5';

// Declare quorum queues instead of classic queues
declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

$callback = function ($msg) use ($pdo, $channel, $queueOut) {
    echo "[x] Received message from backend: {$msg->body}\n";
    $d = json_decode($msg->body, true) ?: [];

    $required = ['first_name','last_name','dob','email','username','password'];

    // treat null/'' as missing
    $missing = array_values(
        array_diff(
            $required,
            array_keys(array_filter($d, fn($v) => $v !== null && $v !== ''))
        )
    );

    if ($missing) {
        $resp = ['ok' => false, 'error' => 'Missing fields: ' . implode(', ', $missing)];
    } else {
        try {
            // Hash password with bcrypt before inserting
            $hashedPassword = password_hash($d['password'], PASSWORD_BCRYPT);

            // Insert the user (MySQL / MariaDB)
            $sql = "
                INSERT INTO login_info (first_name, last_name, dob, email, username, password)
                VALUES (:first_name, :last_name, :dob, :email, :username, :password)
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':first_name' => $d['first_name'],
                ':last_name'  => $d['last_name'],
                ':dob'        => $d['dob'],      // 'YYYY-MM-DD'
                ':email'      => $d['email'],
                ':username'   => $d['username'],
                ':password'   => $hashedPassword,
            ]);

            // Fetch the row we just inserted using lastInsertId()
            $userId = $pdo->lastInsertId();

            $sql = "
                SELECT id, email, username, created_at
                FROM login_info
                WHERE id = :id
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch();

            echo "[✓] Inserted user {$row['username']} ({$row['email']})\n";
            $resp = ['ok' => true, 'user' => $row];
        } catch (PDOException $e) {
            $sqlState   = $e->getCode();           // e.g. '23000' for integrity constraint violation
            $errorInfo  = $e->errorInfo ?? [];
            $driverCode = $errorInfo[1] ?? null;   // e.g. 1062 duplicate key, 3819 check constraint (MariaDB)

            // Duplicate key (email / username)
            if ($sqlState === '23000' && $driverCode === 1062) {
                $msg   = $e->getMessage();
                $which = (str_contains($msg, 'uq_login_info_email')) ? 'email' : 'username';
                $resp  = ['ok' => false, 'error' => "Duplicate $which"];
            }
            // Check constraint failure (e.g., age / length checks)
            elseif ($sqlState === '23000' && $driverCode === 3819) {
                $resp = ['ok' => false, 'error' => 'Check constraint failed (DOB must be 13+ years, etc.)'];
            }
            // Generic DB error
            else {
                $resp = ['ok' => false, 'error' => 'DB error: ' . $e->getMessage()];
            }
        }
    }

    // Make message persistent for durable quorum queue
    $out = new AMQPMessage(
        json_encode($resp),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    $channel->basic_publish($out, '', $queueOut);
    echo "[x] Sent response to backend queue\n";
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

echo "[*] Waiting for DB requests on {$queueIn}. Press CTRL+C to exit\n";
while ($channel->is_consuming()) {
    try {
        $channel->wait();
    } catch (Exception $e) {
        echo "Error while consuming: " . $e->getMessage() . "\n";
    }
}

$channel->close();
$connection->close();
