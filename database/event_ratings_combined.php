<?php

// event_ratings_combined.php
// One file that can BOTH consume (DB worker) and produce (backend sender)
//
// Usage:
//   php event_ratings_combined.php consumer
//   php event_ratings_combined.php send_rating <event_id> <user_id> <rating> [comment]
//   php event_ratings_combined.php get_user_ratings <user_id>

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
function ratings_get_pdo(): PDO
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
function ratings_get_rabbit_channel(): array
{
    // create_rabbit_connection() and declare_quorum_queue()
    // must be defined in connection.php (same as your other consumers).
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();

    declare_quorum_queue($channel, RATINGS_QUEUE_IN);
    declare_quorum_queue($channel, RATINGS_QUEUE_OUT);

    return [$connection, $channel];
}

// -----------------------------------------------------------------------------
// CONSUMER: listens on RATINGS_QUEUE_IN and works with DB
// -----------------------------------------------------------------------------
function run_ratings_consumer(): void
{
    echo "[RATINGS-DB] Starting consumer...\n";

    // DB
    try {
        $pdo = ratings_get_pdo();
        echo "[RATINGS-DB] Connected to MySQL/MariaDB\n";
    } catch (PDOException $e) {
        die("[RATINGS-DB] DB connection failed: " . $e->getMessage() . "\n");
    }

    // RabbitMQ
    try {
        [$connection, $channel] = ratings_get_rabbit_channel();
        echo "[RATINGS-DB] Connected to RabbitMQ\n";
    } catch (Exception $e) {
        die("[RATINGS-DB] RabbitMQ connection failed: " . $e->getMessage() . "\n");
    }

    $callback = function ($msg) use ($pdo, $channel) {
        echo "[RATINGS-DB] Received message: {$msg->body}\n";

        $data = json_decode($msg->body, true);
        if (!is_array($data)) {
            echo "[RATINGS-DB] ERROR: Invalid JSON payload.\n";
            $resp = [
                'ok'    => false,
                'error' => 'Invalid JSON payload',
            ];
            send_ratings_response($channel, $resp);
            return;
        }

        $action = $data['action'] ?? '';

        // ======================================================
        // ACTION: submit_rating
        //   Payload:
        //     {
        //       "action": "submit_rating",
        //       "event_id": 123,
        //       "user_id": 30,
        //       "rating": 4,
        //       "comment": "optional comment"
        //     }
        //
        //   Assumes table `event_ratings` with at least:
        //     id (PK, auto inc), event_id, user_id, rating, comment,
        //     created_at, updated_at
        //   and UNIQUE(event_id, user_id) so we can upsert.
        // ======================================================
        if ($action === 'submit_rating') {
            $eventId = isset($data['event_id']) ? (int)$data['event_id'] : 0;
            $userId  = isset($data['user_id'])  ? (int)$data['user_id']  : 0;
            $rating  = isset($data['rating'])   ? (int)$data['rating']   : 0;
            $comment = $data['comment'] ?? '';

            echo "[RATINGS-DB] ACTION=submit_rating, event_id={$eventId}, user_id={$userId}, rating={$rating}\n";

            if ($eventId <= 0 || $userId <= 0) {
                echo "[RATINGS-DB] ERROR: Invalid event_id or user_id.\n";
                $resp = [
                    'ok'    => false,
                    'error' => 'Invalid event_id or user_id',
                ];
                send_ratings_response($channel, $resp);
                return;
            }

            if ($rating < 1 || $rating > 5) {
                echo "[RATINGS-DB] ERROR: Rating out of range (must be 1–5).\n";
                $resp = [
                    'ok'    => false,
                    'error' => 'Rating must be between 1 and 5',
                ];
                send_ratings_response($channel, $resp);
                return;
            }

            try {
                $sql = "
                    INSERT INTO event_ratings (event_id, user_id, rating, comment, created_at, updated_at)
                    VALUES (:event_id, :user_id, :rating, :comment, NOW(), NOW())
                    ON DUPLICATE KEY UPDATE
                        rating     = VALUES(rating),
                        comment    = VALUES(comment),
                        updated_at = NOW()
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':event_id' => $eventId,
                    ':user_id'  => $userId,
                    ':rating'   => $rating,
                    ':comment'  => $comment,
                ]);

                echo "[RATINGS-DB] Rating stored for event_id={$eventId}, user_id={$userId}.\n";

                $resp = [
                    'ok'       => true,
                    'action'   => 'submit_rating',
                    'event_id' => $eventId,
                    'user_id'  => $userId,
                    'rating'   => $rating,
                    'comment'  => $comment,
                    'message'  => 'Rating stored successfully',
                ];
            } catch (PDOException $e) {
                echo "[RATINGS-DB] DB ERROR in submit_rating: " . $e->getMessage() . "\n";
                $resp = [
                    'ok'    => false,
                    'error' => 'Database error in submit_rating',
                    'detail'=> $e->getMessage(),
                ];
            }

            send_ratings_response($channel, $resp);
            return;
        }

        // ======================================================
        // ACTION: get_user_ratings
        //   Payload:
        //     {
        //       "action": "get_user_ratings",
        //       "user_id": 30
        //     }
        //
        //   Returns all ratings for the given user.
        // ======================================================
        if ($action === 'get_user_ratings') {
            $userId = isset($data['user_id']) ? (int)$data['user_id'] : 0;

            echo "[RATINGS-DB] ACTION=get_user_ratings, user_id={$userId}\n";

            if ($userId <= 0) {
                echo "[RATINGS-DB] ERROR: Invalid user_id.\n";
                $resp = [
                    'ok'    => false,
                    'error' => 'Invalid user_id',
                ];
                send_ratings_response($channel, $resp);
                return;
            }

            try {
                // Adjust table/columns if your schema is different
                $sql = "
                    SELECT *
                    FROM event_ratings
                    WHERE user_id = :user_id
                    ORDER BY created_at DESC
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':user_id' => $userId]);
                $rows = $stmt->fetchAll();

                $count = count($rows);
                echo "[RATINGS-DB] Found {$count} rating(s) for user_id={$userId}.\n";

                $resp = [
                    'ok'       => true,
                    'action'   => 'get_user_ratings',
                    'user_id'  => $userId,
                    'ratings'  => $rows,
                    'count'    => $count,
                ];
            } catch (PDOException $e) {
                echo "[RATINGS-DB] DB ERROR in get_user_ratings: " . $e->getMessage() . "\n";
                $resp = [
                    'ok'    => false,
                    'error' => 'Database error in get_user_ratings',
                    'detail'=> $e->getMessage(),
                ];
            }

            send_ratings_response($channel, $resp);
            return;
        }

        // ======================================================
        // UNKNOWN ACTION
        // ======================================================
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
        true,   // no_ack
        false,  // exclusive
        false,  // nowait
        $callback
    );

    echo "[RATINGS-DB] Waiting for messages on " . RATINGS_QUEUE_IN . " (CTRL+C to stop)\n";

    while ($channel->is_consuming()) {
        try {
            $channel->wait();
        } catch (Exception $e) {
            echo "[RATINGS-DB] ERROR while consuming: " . $e->getMessage() . "\n";
        }
    }

    $channel->close();
    $connection->close();
}

// -----------------------------------------------------------------------------
// PRODUCER HELPERS (optional, for CLI testing or backend reuse)
// -----------------------------------------------------------------------------

/**
 * Send a submit_rating request.
 */
function send_submit_rating(int $eventId, int $userId, int $rating, string $comment = ''): ?array
{
    echo "[RATINGS-PRODUCER] Sending submit_rating: event_id={$eventId}, user_id={$userId}, rating={$rating}\n";

    try {
        [$connection, $channel] = ratings_get_rabbit_channel();
        echo "[RATINGS-PRODUCER] Connected to RabbitMQ\n";
    } catch (Exception $e) {
        echo "[RATINGS-PRODUCER] RabbitMQ connection failed: " . $e->getMessage() . "\n";
        return null;
    }

    $payload = [
        'action'   => 'submit_rating',
        'event_id' => $eventId,
        'user_id'  => $userId,
        'rating'   => $rating,
        'comment'  => $comment,
    ];

    $msg = new AMQPMessage(
        json_encode($payload),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    $channel->basic_publish($msg, '', RATINGS_QUEUE_IN);
    echo "[RATINGS-PRODUCER] Published submit_rating to " . RATINGS_QUEUE_IN . "\n";

    // Wait for single response
    $response    = null;
    $consumerTag = 'ratings_producer_submit_' . uniqid('', true);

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

/**
 * Send a get_user_ratings request.
 */
function send_get_user_ratings(int $userId): ?array
{
    echo "[RATINGS-PRODUCER] Sending get_user_ratings: user_id={$userId}\n";

    try {
        [$connection, $channel] = ratings_get_rabbit_channel();
        echo "[RATINGS-PRODUCER] Connected to RabbitMQ\n";
    } catch (Exception $e) {
        echo "[RATINGS-PRODUCER] RabbitMQ connection failed: " . $e->getMessage() . "\n";
        return null;
    }

    $payload = [
        'action'  => 'get_user_ratings',
        'user_id' => $userId,
    ];

    $msg = new AMQPMessage(
        json_encode($payload),
        ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
    );

    $channel->basic_publish($msg, '', RATINGS_QUEUE_IN);
    echo "[RATINGS-PRODUCER] Published get_user_ratings to " . RATINGS_QUEUE_IN . "\n";

    $response    = null;
    $consumerTag = 'ratings_producer_get_user_' . uniqid('', true);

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

    if ($mode === 'send_rating') {
        if (!isset($argv[2], $argv[3], $argv[4])) {
            fwrite(STDERR, "Usage: php event_ratings_combined.php send_rating <event_id> <user_id> <rating> [comment]\n");
            exit(1);
        }
        $eventId = (int)$argv[2];
        $userId  = (int)$argv[3];
        $rating  = (int)$argv[4];
        $comment = $argv[5] ?? '';

        send_submit_rating($eventId, $userId, $rating, $comment);
        exit(0);
    }

    if ($mode === 'get_user_ratings') {
        if (!isset($argv[2])) {
            fwrite(STDERR, "Usage: php event_ratings_combined.php get_user_ratings <user_id>\n");
            exit(1);
        }
        $userId = (int)$argv[2];
        send_get_user_ratings($userId);
        exit(0);
    }

    // Default / help
    echo "Usage:\n";
    echo "  php event_ratings_combined.php consumer\n";
    echo "  php event_ratings_combined.php send_rating <event_id> <user_id> <rating> [comment]\n";
    echo "  php event_ratings_combined.php get_user_ratings <user_id>\n";
    exit(0);
}

?>
