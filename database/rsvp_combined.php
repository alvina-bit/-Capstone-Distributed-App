<?php

// rsvp_combined.php
// One file that can BOTH consume (DB worker) and produce (backend sender)
//
// Usage:
//   php rsvp_combined.php consumer
//   php rsvp_combined.php send <event_id> <user_id>

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';

use PhpAmqpLib\Message\AMQPMessage;

// -----------------------------------------------------------------------------
// SHARED CONFIG
// -----------------------------------------------------------------------------
const RSVP_QUEUE_IN  = 'RSVP_backend_to_database_q5';
const RSVP_QUEUE_OUT = 'RSVP_database_to_backend_q5';

// -----------------------------------------------------------------------------
// DB CONNECTION HELPER
// -----------------------------------------------------------------------------
function get_pdo(): PDO
{
    // Adjust credentials to match your actual setup
    $dsn  = 'mysql:host=127.0.0.1;port=3306;dbname=wtf_app;charset=utf8mb4';
    $user = 'wtf_user';
    $pass = 'wtf_pass';

    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

// -----------------------------------------------------------------------------
// RABBITMQ CONNECTION HELPER
// -----------------------------------------------------------------------------
function get_rabbit_channel(): array
{
    // create_rabbit_connection() and declare_quorum_queue()
    // are assumed to be defined in connection.php (same as your other files).
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();

    declare_quorum_queue($channel, RSVP_QUEUE_IN);
    declare_quorum_queue($channel, RSVP_QUEUE_OUT);

    return [$connection, $channel];
}

// -----------------------------------------------------------------------------
// CONSUMER: listens on RSVP_BACKEND_TO_DATABASE_Q5 and writes to DB
// -----------------------------------------------------------------------------
function run_rsvp_consumer(): void
{
    echo "[RSVP-DB] Starting consumer...\n";

    // DB
    try {
        $pdo = get_pdo();
        echo "[RSVP-DB] Connected to MySQL/MariaDB\n";
    } catch (PDOException $e) {
        die("[RSVP-DB] DB connection failed: " . $e->getMessage() . "\n");
    }

    // RabbitMQ
    try {
        [$connection, $channel] = get_rabbit_channel();
        echo "[RSVP-DB] Connected to RabbitMQ\n";
    } catch (Exception $e) {
        die("[RSVP-DB] RabbitMQ connection failed: " . $e->getMessage() . "\n");
    }

    $callback = function ($msg) use ($pdo, $channel) {
        echo "[RSVP-DB] Received message: {$msg->body}\n";

        $data = json_decode($msg->body, true);
        if (!is_array($data)) {
            echo "[RSVP-DB] ERROR: Invalid JSON payload.\n";
            $resp = [
                'ok'    => false,
                'error' => 'Invalid JSON payload',
            ];
            send_rsvp_response($channel, $resp);
            return;
        }

        $action = $data['action'] ?? '';

        // ======================================================
        // ACTION: rsvp_event  (insert/update event_rsvps row)
        // with age restriction check based on events.age_restriction
        // and login_info.dob
        // ======================================================
        if ($action === 'rsvp_event') {
            $eventId = isset($data['event_id']) ? (int) $data['event_id'] : 0;
            $userId  = isset($data['user_id'])  ? (int) $data['user_id']  : 0;

            echo "[RSVP-DB] ACTION=rsvp_event, event_id={$eventId}, user_id={$userId}\n";

            if ($eventId <= 0 || $userId <= 0) {
                echo "[RSVP-DB] ERROR: Missing or invalid event_id or user_id.\n";
                $resp = [
                    'ok'    => false,
                    'error' => 'Missing or invalid event_id or user_id',
                ];
                send_rsvp_response($channel, $resp);
                return;
            }

            try {
                // Load event (including age_restriction, event_date) and user (dob)
                $sqlInfo = "
                    SELECT
                        e.age_restriction,
                        e.event_date,
                        li.dob
                    FROM events e
                    JOIN login_info li ON li.id = :user_id
                    WHERE e.id = :event_id
                    LIMIT 1
                ";
                $stmtInfo = $pdo->prepare($sqlInfo);
                $stmtInfo->execute([
                    ':event_id' => $eventId,
                    ':user_id'  => $userId,
                ]);
                $row = $stmtInfo->fetch();

                if (!$row) {
                    echo "[RSVP-DB] ERROR: Event or user not found.\n";
                    $resp = [
                        'ok'    => false,
                        'error' => 'Event or user not found',
                    ];
                    send_rsvp_response($channel, $resp);
                    return;
                }

                $ageRestriction = $row['age_restriction'] ?? 'All';
                $eventDateStr   = $row['event_date'] ?? null;
                $dobStr         = $row['dob'] ?? null;

                echo "[RSVP-DB] Event age_restriction='{$ageRestriction}', event_date='{$eventDateStr}', user_dob='{$dobStr}'\n";

                if (!$dobStr) {
                    echo "[RSVP-DB] ERROR: User DOB is missing.\n";
                    $resp = [
                        'ok'    => false,
                        'error' => 'User does not have a valid date of birth on file',
                    ];
                    send_rsvp_response($channel, $resp);
                    return;
                }

                // Calculate age at the time of the event (or today if event_date is NULL)
                $dob = new DateTime($dobStr);
                if ($eventDateStr) {
                    $refDate = new DateTime($eventDateStr);
                } else {
                    $refDate = new DateTime(); // fallback: now
                }
                $age = $dob->diff($refDate)->y;

                echo "[RSVP-DB] Calculated user age at reference date: {$age}\n";

                // --------------------------------------------------
                // Enforce age restriction
                // --------------------------------------------------
                // All  → everyone can RSVP
                // 18+  → user age must be >= 18
                // 21+  → user age must be >= 21
                if ($ageRestriction === '18+' && $age < 18) {
                    echo "[RSVP-DB] AGE CHECK FAILED: user age {$age} < 18 for '18+' event.\n";
                    $resp = [
                        'ok'                 => false,
                        'error'              => 'User does not meet the minimum age requirement of 18+ for this event',
                        'age'                => $age,
                        'age_restriction'    => $ageRestriction,
                        'event_id'           => $eventId,
                        'user_id'            => $userId,
                    ];
                    send_rsvp_response($channel, $resp);
                    return;
                }

                if ($ageRestriction === '21+' && $age < 21) {
                    echo "[RSVP-DB] AGE CHECK FAILED: user age {$age} < 21 for '21+' event.\n";
                    $resp = [
                        'ok'                 => false,
                        'error'              => 'User does not meet the minimum age requirement of 21+ for this event',
                        'age'                => $age,
                        'age_restriction'    => $ageRestriction,
                        'event_id'           => $eventId,
                        'user_id'            => $userId,
                    ];
                    send_rsvp_response($channel, $resp);
                    return;
                }

                echo "[RSVP-DB] AGE CHECK PASSED for user_id={$userId} on event_id={$eventId} (restriction={$ageRestriction}).\n";

                // Passed age check: upsert RSVP
                $sql = "
                    INSERT INTO event_rsvps (event_id, user_id)
                    VALUES (:event_id, :user_id)
                    ON DUPLICATE KEY UPDATE
                        rsvp_updated_at = CURRENT_TIMESTAMP
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':event_id' => $eventId,
                    ':user_id'  => $userId,
                ]);

                $resp = [
                    'ok'              => true,
                    'action'          => 'rsvp_event',
                    'event_id'        => $eventId,
                    'user_id'         => $userId,
                    'age'             => $age,
                    'age_restriction' => $ageRestriction,
                    'message'         => 'RSVP stored successfully',
                ];

                echo "[RSVP-DB] RSVP stored/updated successfully for event_id={$eventId}, user_id={$userId}.\n";

            } catch (PDOException $e) {
                echo "[RSVP-DB] DB ERROR while saving RSVP: " . $e->getMessage() . "\n";
                $resp = [
                    'ok'    => false,
                    'error' => 'Database error while saving RSVP',
                    'detail'=> $e->getMessage(),
                ];
            }

            send_rsvp_response($channel, $resp);
            return;
        }

        // Unknown action
        echo "[RSVP-DB] UNKNOWN ACTION RECEIVED: {$action}\n";
        $resp = [
            'ok'    => false,
            'error' => 'Unknown action: ' . $action,
        ];
        send_rsvp_response($channel, $resp);
    };

    $channel->basic_consume(
        RSVP_QUEUE_IN,
        '',
        false,  // no_local
        true,   // no_ack
        false,  // exclusive
        false,  // nowait
        $callback
    );

    echo "[RSVP-DB] Waiting for messages on " . RSVP_QUEUE_IN . " (CTRL+C to stop)\n";

    while ($channel->is_consuming()) {
        try {
            $channel->wait();
        } catch (Exception $e) {
            echo "[RSVP-DB] ERROR while consuming: " . $e->getMessage() . "\n";
        }
    }

    $channel->close();
    $connection->close();
}

// -----------------------------------------------------------------------------
// PRODUCER: send RSVP request and wait for a single response
// -----------------------------------------------------------------------------
function send_rsvp_event(int $eventId, int $userId): ?array
{
    echo "[RSVP-PRODUCER] Sending RSVP for event_id={$eventId}, user_id={$userId}\n";

    try {
        [$connection, $channel] = get_rabbit_channel();
        echo "[RSVP-PRODUCER] Connected to RabbitMQ\n";
    } catch (Exception $e) {
        echo "[RSVP-PRODUCER] RabbitMQ connection failed: " . $e->getMessage() . "\n";
        return null;
    }

    $payload = [
        'action'   => 'rsvp_event',
        'event_id' => $eventId,
        'user_id'  => $userId,
    ];

    $msg = new AMQPMessage(
        json_encode($payload),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    // Publish to the DB consumer queue
    $channel->basic_publish($msg, '', RSVP_QUEUE_IN);
    echo "[RSVP-PRODUCER] Published RSVP message to " . RSVP_QUEUE_IN . "\n";

    // ---- Wait for a single response from RSVP_QUEUE_OUT ---------------------
    $response    = null;
    $consumerTag = 'rsvp_producer_' . uniqid('', true);

    $callback = function ($msg) use (&$response) {
        echo "[RSVP-PRODUCER] Received response: {$msg->body}\n";
        $response = json_decode($msg->body, true);
    };

    $channel->basic_consume(
        RSVP_QUEUE_OUT,
        $consumerTag,
        false,
        true,
        false,
        false,
        $callback
    );

    while ($response === null && $channel->is_consuming()) {
        try {
            $channel->wait(null, false, 5);
        } catch (\PhpAmqpLib\Exception\AMQPTimeoutException $e) {
            echo "[RSVP-PRODUCER] Timeout waiting for response\n";
            break;
        } catch (Exception $e) {
            echo "[RSVP-PRODUCER] Error while waiting for response: " . $e->getMessage() . "\n";
            break;
        }
    }

    try {
        $channel->basic_cancel($consumerTag);
    } catch (Exception $e) {
        // ignore
    }

    $channel->close();
    $connection->close();

    echo "[RSVP-PRODUCER] Final response:\n";
    var_dump($response);

    return $response;
}

// -----------------------------------------------------------------------------
// SHARED HELPER: send response from consumer back to backend queue
// -----------------------------------------------------------------------------
function send_rsvp_response($channel, array $resp): void
{
    $outMsg = new AMQPMessage(
        json_encode($resp),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    $channel->basic_publish($outMsg, '', RSVP_QUEUE_OUT);
    echo "[RSVP-DB → Backend] Sent response to " . RSVP_QUEUE_OUT . "\n";
}

// -----------------------------------------------------------------------------
// CLI ENTRYPOINT
// -----------------------------------------------------------------------------
if (PHP_SAPI === 'cli') {
    $mode = $argv[1] ?? '';

    if ($mode === 'consumer') {
        run_rsvp_consumer();
        exit(0);
    }

    if ($mode === 'send') {
        if (!isset($argv[2], $argv[3])) {
            fwrite(STDERR, "Usage: php rsvp_combined.php send <event_id> <user_id>\n");
            exit(1);
        }

        $eventId = (int)$argv[2];
        $userId  = (int)$argv[3];

        send_rsvp_event($eventId, $userId);
        exit(0);
    }

    // Default / help
    echo "Usage:\n";
    echo "  php rsvp_combined.php consumer\n";
    echo "  php rsvp_combined.php send <event_id> <user_id>\n";
    exit(0);
}

?>
