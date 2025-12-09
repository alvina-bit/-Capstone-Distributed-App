<?php

// event_ratings_combined.php
// One file that can BOTH consume (DB worker) and produce (backend sender)
//
// Usage (CLI):
//   php event_ratings_combined.php consumer
//   php event_ratings_combined.php send <event_id> <user_id> <rating 1-5> [comment]

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/connection.php';

use PhpAmqpLib\Message\AMQPMessage;

// -----------------------------------------------------------------------------
// SHARED CONFIG
// -----------------------------------------------------------------------------
const RATINGS_QUEUE_IN  = 'Ratings_backend_to_database_q5';
const RATINGS_QUEUE_OUT = 'Ratings_database_to_backend_q5';

// -----------------------------------------------------------------------------
// DB CONNECTION HELPER
// -----------------------------------------------------------------------------
function get_pdo_ratings(): PDO
{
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
function get_ratings_rabbit_channel(): array
{
    // create_rabbit_connection() and declare_quorum_queue()
    // are assumed to be defined in connection.php (same pattern as other files).
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();

    declare_quorum_queue($channel, RATINGS_QUEUE_IN);
    declare_quorum_queue($channel, RATINGS_QUEUE_OUT);

    return [$connection, $channel];
}

// -----------------------------------------------------------------------------
// CONSUMER: listens on RATINGS_QUEUE_IN and writes to DB
// -----------------------------------------------------------------------------
function run_ratings_consumer(): void
{
    echo "[RATINGS-DB] Starting consumer...\n";

    // DB
    try {
        $pdo = get_pdo_ratings();
        echo "[RATINGS-DB] Connected to MySQL/MariaDB\n";
    } catch (PDOException $e) {
        die("[RATINGS-DB] DB connection failed: " . $e->getMessage() . "\n");
    }

    // RabbitMQ
    try {
        [$connection, $channel] = get_ratings_rabbit_channel();
        echo "[RATINGS-DB] Connected to RabbitMQ\n";
    } catch (Exception $e) {
        die("[RATINGS-DB] RabbitMQ connection failed: " . $e->getMessage() . "\n");
    }

    $callback = function ($msg) use ($pdo, $channel) {
        echo "[RATINGS-DB] Received message: {$msg->body}\n";

        $data = json_decode($msg->body, true);
        if (!is_array($data)) {
            echo "[RATINGS-DB] ERROR: Could not decode JSON.\n";
            $resp = [
                'ok'    => false,
                'error' => 'Invalid JSON payload',
            ];
            send_ratings_response($channel, $resp);
            return;
        }

        $action = $data['action'] ?? '';

        // ======================================================
        // ACTION: rate_event
        //   - Upsert into event_ratings
        //   - Recalculate and update events.average_rating
        // ======================================================
        if ($action === 'rate_event') {
            $eventId = isset($data['event_id']) ? (int)$data['event_id'] : 0;
            $userId  = isset($data['user_id'])  ? (int)$data['user_id']  : 0;
            $rating  = isset($data['rating'])   ? (int)$data['rating']   : 0;
            $comment = isset($data['comment'])  ? trim((string)$data['comment']) : '';

            echo "[RATINGS-DB] ACTION=rate_event, event_id={$eventId}, user_id={$userId}, rating={$rating}\n";

            // Basic validation
            if ($eventId <= 0 || $userId <= 0) {
                echo "[RATINGS-DB] ERROR: Missing or invalid event_id or user_id.\n";
                $resp = [
                    'ok'    => false,
                    'error' => 'Missing or invalid event_id or user_id',
                ];
                send_ratings_response($channel, $resp);
                return;
            }

            if ($rating < 1 || $rating > 5) {
                echo "[RATINGS-DB] ERROR: Invalid rating value ({$rating}). Must be 1–5.\n";
                $resp = [
                    'ok'     => false,
                    'error'  => 'Rating must be an integer between 1 and 5',
                    'rating' => $rating,
                ];
                send_ratings_response($channel, $resp);
                return;
            }

            try {
                // Make sure event and user exist
                $sqlCheck = "
                    SELECT
                        e.id   AS event_id,
                        l.id   AS user_id
                    FROM events e
                    JOIN login_info l ON l.id = :user_id
                    WHERE e.id = :event_id
                    LIMIT 1
                ";
                $stmtCheck = $pdo->prepare($sqlCheck);
                $stmtCheck->execute([
                    ':event_id' => $eventId,
                    ':user_id'  => $userId,
                ]);
                $rowCheck = $stmtCheck->fetch();

                if (!$rowCheck) {
                    echo "[RATINGS-DB] ERROR: Event or user not found.\n";
                    $resp = [
                        'ok'        => false,
                        'error'     => 'Event or user not found',
                        'event_id'  => $eventId,
                        'user_id'   => $userId,
                    ];
                    send_ratings_response($channel, $resp);
                    return;
                }

                $pdo->beginTransaction();

                // Upsert rating
                $sqlRating = "
                    INSERT INTO event_ratings (event_id, user_id, rating, comment)
                    VALUES (:event_id, :user_id, :rating, :comment)
                    ON DUPLICATE KEY UPDATE
                        rating     = VALUES(rating),
                        comment    = VALUES(comment),
                        updated_at = CURRENT_TIMESTAMP
                ";
                $stmtRating = $pdo->prepare($sqlRating);
                $stmtRating->execute([
                    ':event_id' => $eventId,
                    ':user_id'  => $userId,
                    ':rating'   => $rating,
                    ':comment'  => $comment,
                ]);

                // Recalculate average rating for the event
                $sqlAvg = "
                    SELECT AVG(rating) AS avg_rating
                    FROM event_ratings
                    WHERE event_id = :event_id
                ";
                $stmtAvg = $pdo->prepare($sqlAvg);
                $stmtAvg->execute([':event_id' => $eventId]);
                $avgRow = $stmtAvg->fetch();
                $avgRating = $avgRow && $avgRow['avg_rating'] !== null
                    ? (float)$avgRow['avg_rating']
                    : null;

                // Update events.average_rating
                $sqlUpdateEvent = "
                    UPDATE events
                    SET average_rating = :avg_rating
                    WHERE id = :event_id
                ";
                $stmtUpdateEvent = $pdo->prepare($sqlUpdateEvent);
                $stmtUpdateEvent->execute([
                    ':avg_rating' => $avgRating,
                    ':event_id'   => $eventId,
                ]);

                $pdo->commit();

                echo "[RATINGS-DB] Rating stored/updated. New average for event {$eventId} = {$avgRating}\n";

                $resp = [
                    'ok'             => true,
                    'message'        => 'Rating stored successfully',
                    'event_id'       => $eventId,
                    'user_id'        => $userId,
                    'rating'         => $rating,
                    'average_rating' => $avgRating,
                ];
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                echo "[RATINGS-DB] DB ERROR while saving rating: " . $e->getMessage() . "\n";
                $resp = [
                    'ok'    => false,
                    'error' => 'Database error while saving rating',
                    'detail'=> $e->getMessage(),
                ];
            }

            send_ratings_response($channel, $resp);
            return;
        }

        // Unknown action
        echo "[RATINGS-DB] ERROR: Unknown action '{$action}'.\n";
        $resp = [
            'ok'    => false,
            'error' => "Unknown action '{$action}'",
        ];
        send_ratings_response($channel, $resp);
    };

    $channel->basic_consume(
        RATINGS_QUEUE_IN,
        '',
        false,  // no_local
        true,   // no_ack (auto-ack)
        false,  // exclusive
        false,  // nowait
        $callback
    );

    echo "[RATINGS-DB] Waiting for messages on " . RATINGS_QUEUE_IN . " (CTRL+C to stop)\n";

    while ($channel->is_consuming()) {
        try {
            $channel->wait();
        } catch (\PhpAmqpLib\Exception\AMQPTimeoutException $e) {
            echo "[RATINGS-DB] Timeout while waiting for messages: " . $e->getMessage() . "\n";
        } catch (Exception $e) {
            echo "[RATINGS-DB] Error while consuming: " . $e->getMessage() . "\n";
        }
    }

    $channel->close();
    $connection->close();
    echo "[RATINGS-DB] Consumer stopped.\n";
}

// -----------------------------------------------------------------------------
// PRODUCER: send a rating message and wait for a response
// -----------------------------------------------------------------------------
function send_rating_event(int $eventId, int $userId, int $rating, string $comment = ''): ?array
{
    echo "[RATINGS-PRODUCER] Sending rating for event_id={$eventId}, user_id={$userId}, rating={$rating}\n";

    try {
        [$connection, $channel] = get_ratings_rabbit_channel();
        echo "[RATINGS-PRODUCER] Connected to RabbitMQ\n";
    } catch (Exception $e) {
        echo "[RATINGS-PRODUCER] RabbitMQ connection failed: " . $e->getMessage() . "\n";
        return null;
    }

    $payload = [
        'action'   => 'rate_event',
        'event_id' => $eventId,
        'user_id'  => $userId,
        'rating'   => $rating,
        'comment'  => $comment,
    ];

    $msg = new AMQPMessage(
        json_encode($payload),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    // Publish to the DB consumer queue
    $channel->basic_publish($msg, '', RATINGS_QUEUE_IN);
    echo "[RATINGS-PRODUCER] Published rating message to " . RATINGS_QUEUE_IN . "\n";

    // ---- Wait for a single response from RATINGS_QUEUE_OUT ------------------
    $response    = null;
    $consumerTag = 'ratings_producer_' . uniqid('', true);

    $callback = function ($msg) use (&$response) {
        echo "[RATINGS-PRODUCER] Received response: {$msg->body}\n";
        $response = json_decode($msg->body, true);
    };

    $channel->basic_consume(
        RATINGS_QUEUE_OUT,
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
            echo "[RATINGS-PRODUCER] Timeout waiting for response\n";
            break;
        } catch (Exception $e) {
            echo "[RATINGS-PRODUCER] Error while waiting for response: " . $e->getMessage() . "\n";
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

    echo "[RATINGS-PRODUCER] Final response:\n";
    var_dump($response);

    return $response;
}

// -----------------------------------------------------------------------------
// SHARED HELPER: send response from consumer back to backend queue
// -----------------------------------------------------------------------------
function send_ratings_response($channel, array $resp): void
{
    $outMsg = new AMQPMessage(
        json_encode($resp),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    $channel->basic_publish($outMsg, '', RATINGS_QUEUE_OUT);
    echo "[RATINGS-DB → Backend] Sent response to " . RATINGS_QUEUE_OUT . "\n";
}

// -----------------------------------------------------------------------------
// CLI ENTRYPOINT
// -----------------------------------------------------------------------------
if (PHP_SAPI === 'cli') {
    $mode = $argv[1] ?? '';

    if ($mode === 'consumer') {
        run_ratings_consumer();
        exit(0);
    }

    if ($mode === 'send') {
        if (count($argv) < 5) {
            echo "Usage:\n";
            echo "  php event_ratings_combined.php send <event_id> <user_id> <rating 1-5> [comment]\n";
            exit(1);
        }

        $eventId = (int)$argv[2];
        $userId  = (int)$argv[3];
        $rating  = (int)$argv[4];
        $comment = $argv[5] ?? '';

        send_rating_event($eventId, $userId, $rating, $comment);
        exit(0);
    }

    // Default / help
    echo "Usage:\n";
    echo "  php event_ratings_combined.php consumer\n";
    echo "  php event_ratings_combined.php send <event_id> <user_id> <rating 1-5> [comment]\n";
    exit(0);
}

?>
