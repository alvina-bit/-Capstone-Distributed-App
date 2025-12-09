<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';

use PhpAmqpLib\Message\AMQPMessage;

// ------------------------------------------------------------
// DATABASE CONNECTION
// ------------------------------------------------------------
$dsn  = 'mysql:host=127.0.0.1;port=3306;dbname=wtf_app;charset=utf8mb4';
$user = 'wtf_user';
$pass = 'wtf_pass';

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "[RSVP-DB] Connected to MySQL\n";
} catch (PDOException $e) {
    die("[RSVP-DB] MySQL connection failed: " . $e->getMessage() . "\n");
}

// ------------------------------------------------------------
// RABBITMQ SETUP
// ------------------------------------------------------------
try {
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();
    echo "[RSVP-DB] Connected to RabbitMQ\n";
} catch (Exception $e) {
    die("[RSVP-DB] RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

$queueIn  = 'RSVP_backend_to_database_q5';
$queueOut = 'RSVP_database_to_backend_q5';

declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

echo "[RSVP-DB] Listening on {$queueIn} ...\n";

// ------------------------------------------------------------
// ENSURE RSVP TABLE EXISTS
// ------------------------------------------------------------
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS event_rsvps (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id INT(11) NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,

            rsvp_created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            rsvp_updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE KEY uniq_event_user (event_id, user_id),

            CONSTRAINT fk_rsvp_event FOREIGN KEY (event_id)
                REFERENCES events(id)
                ON DELETE CASCADE,

            CONSTRAINT fk_rsvp_user FOREIGN KEY (user_id)
                REFERENCES login_info(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "[RSVP-DB] Checked/Created event_rsvps table.\n";
} catch (PDOException $e) {
    die("[RSVP-DB] Failed to verify/create event_rsvps table: " . $e->getMessage() . "\n");
}

// ------------------------------------------------------------
// MAIN CALLBACK
// ------------------------------------------------------------
$callback = function ($msg) use ($pdo, $channel, $queueOut) {

    $data = json_decode($msg->body, true);

    if (!is_array($data)) {
        echo "[RSVP-DB] ERROR: Could not decode JSON.\n";
        return;
    }

    $action = $data['action'] ?? '';

    // ============================================================
    // ACTION: RSVP TO EVENT
    // ============================================================
    if ($action === 'rsvp_event') {

        $eventId = (int)($data['event_id'] ?? 0);
        $userId  = (int)($data['user_id']  ?? 0);

        echo "[RSVP-DB] RSVP EVENT → event_id={$eventId}, user_id={$userId}\n";

        if ($eventId <= 0 || $userId <= 0) {
            $response = [
                'ok'    => false,
                'error' => 'Invalid or missing event_id or user_id'
            ];

            $msgOut = new AMQPMessage(json_encode($response), [
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            ]);

            $channel->basic_publish($msgOut, '', $queueOut);
            echo "[RSVP-DB → Backend2] ERROR: Invalid parameters.\n";
            return;
        }

        try {
            // INSERT – NO DUPLICATE HANDLING → let MySQL throw error
            $sql = "
                INSERT INTO event_rsvps (event_id, user_id)
                VALUES (:event_id, :user_id)
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':event_id' => $eventId,
                ':user_id'  => $userId,
            ]);

            // SUCCESS RESPONSE
            $response = [
                'ok'       => true,
                'message'  => 'RSVP saved successfully',
                'event_id' => $eventId,
                'user_id'  => $userId,
            ];

        } catch (PDOException $e) {

            // DUPLICATE KEY → user already RSVP’d
            if ($e->getCode() == "23000") {
                $response = [
                    'ok'    => false,
                    'error' => 'You have already RSVP’d for this event.'
                ];
            } else {
                $response = [
                    'ok'     => false,
                    'error'  => 'Database error while saving RSVP',
                    'detail' => $e->getMessage(),
                ];
            }
        }

        $msgOut = new AMQPMessage(json_encode($response), [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);

        $channel->basic_publish($msgOut, '', $queueOut);
        echo "[RSVP-DB → Backend2] RSVP processed.\n";

        return;
    }

    // ============================================================
    // ACTION: GET RSVPS FOR EVENT
    // ============================================================
    if ($action === 'get_rsvps_for_event') {

        $eventId = (int)($data['event_id'] ?? 0);
        echo "[RSVP-DB] GET RSVPS → event_id={$eventId}\n";

        try {
            $stmt = $pdo->prepare("
                SELECT er.*, li.first_name, li.last_name, li.email
                FROM event_rsvps er
                JOIN login_info li ON li.id = er.user_id
                WHERE er.event_id = :event_id
            ");

            $stmt->execute([':event_id' => $eventId]);
            $rsvps = $stmt->fetchAll();

            $response = [
                'ok'    => true,
                'rsvps' => $rsvps,
                'count' => count($rsvps),
            ];

        } catch (Exception $e) {
            $response = [
                'ok'    => false,
                'error' => $e->getMessage(),
            ];
        }

        $msgOut = new AMQPMessage(json_encode($response), [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);

        $channel->basic_publish($msgOut, '', $queueOut);
        echo "[RSVP-DB → Backend2] Sent RSVP list.\n";

        return;
    }

    // ============================================================
    // UNKNOWN ACTION
    // ============================================================
    echo "[RSVP-DB] UNKNOWN ACTION RECEIVED: {$action}\n";
};

// ------------------------------------------------------------
// START CONSUMING
// ------------------------------------------------------------
$channel->basic_consume(
    $queueIn,
    '',
    false,
    true,
    false,
    false,
    $callback
);

while ($channel->is_consuming()) {
    try {
        $channel->wait();
    } catch (Exception $e) {
        echo "[RSVP-DB] ERROR: " . $e->getMessage() . "\n";
    }
}

$channel->close();
$connection->close();

?>
