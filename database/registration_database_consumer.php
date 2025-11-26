<?php

// Database Registration Consumer

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';
use PhpAmqpLib\Message\AMQPMessage;

// Database (PostgreSQL)
$dsn  = 'pgsql:host=127.0.0.1;port=5432;dbname=wtf_app';
$user = 'wtf_user';
$pass = 'wtf_pass';

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "Connected to PostgreSQL (wtf_app)\n";
} catch (PDOException $e) {
    die("PostgreSQL connection failed: " . $e->getMessage() . "\n");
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
            $sql = "
                INSERT INTO login_info (first_name, last_name, dob, email, username, password)
                VALUES (:first_name, :last_name, :dob::date, :email, :username, :password)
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
            $sqlState = $e->getCode();
            if ($sqlState === '23505') {
                $which = (str_contains($e->getMessage(), 'uq_login_info_email')) ? 'email' : 'username';
                $resp  = ['ok' => false, 'error' => "Duplicate $which"];
            } elseif ($sqlState === '23514') {
                $resp = ['ok' => false, 'error' => 'Check constraint failed (DOB must be 13+ years, etc.)'];
            } else {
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
