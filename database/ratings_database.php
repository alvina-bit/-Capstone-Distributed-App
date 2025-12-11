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
    echo "[Ratings-DB] Connected to MySQL\n";
} catch (PDOException $e) {
    die("[Ratings-DB] MySQL connection failed: " . $e->getMessage() . "\n");
}

// ------------------------------------------------------------
// RABBITMQ SETUP
// ------------------------------------------------------------
try {
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();
    echo "[Ratings-DB] Connected to RabbitMQ\n";
} catch (Exception $e) {
    die("[Ratings-DB] RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

$queueIn  = 'Ratings_backend_to_database_q5';
$queueOut = 'Ratings_database_to_backend_q5';

declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

echo "[Ratings-DB] Listening on {$queueIn} ...\n";

// ------------------------------------------------------------
// MAIN CALLBACK
// ------------------------------------------------------------
$callback = function ($msg) use ($pdo, $channel, $queueOut) {

    $data = json_decode($msg->body, true);

    if (!is_array($data)) {
        echo "[Ratings-DB] ERROR: Could not decode JSON.\n";
        return;
    }

    $action = $data['action'] ?? '';


    // ============================================================
    // ACTION: SUBMIT RATING
    // ============================================================
    if ($action === 'submit_rating') {

        echo "[Ratings-DB] SUBMIT RATING received.\n";

        $eventId = intval($data['event_id'] ?? 0);
        $userId  = intval($data['user_id']  ?? 0);
        $rating  = intval($data['rating']   ?? 0);
        $comment = trim($data['comment']    ?? '');

        if ($eventId <= 0 || $userId <= 0 || $rating < 1 || $rating > 5) {

            echo "[Ratings-DB] Invalid rating payload.\n";

            $response = [
                'ok'       => false,
                'error'    => 'Invalid rating data',
                'event_id' => $eventId,
                'user_id'  => $userId,
            ];

        } else {

            $sql = "INSERT INTO event_ratings (event_id, user_id, rating, comment)
                    VALUES (:event_id, :user_id, :rating, :comment)
                    ON DUPLICATE KEY UPDATE rating = :rating2, comment = :comment2";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':event_id'  => $eventId,
                ':user_id'   => $userId,
                ':rating'    => $rating,
                ':comment'   => $comment,
                ':rating2'   => $rating,
                ':comment2'  => $comment
            ]);

            echo "[Ratings-DB] Rating saved.\n";

            $response = [
                'ok'       => true,
                'message'  => 'Rating saved successfully',
                'event_id' => $eventId,
                'user_id'  => $userId,
                'rating'   => $rating,
                'comment'  => $comment
            ];
        }

        $channel->basic_publish(
            new AMQPMessage(json_encode($response), ['delivery_mode' => 2]),
            '',
            $queueOut
        );

        return;
    }


    // ============================================================
    // ACTION: GET EVENT RATINGS
    // ============================================================
    if ($action === 'get_event_ratings') {

        $eventId = intval($data['event_id'] ?? 0);

        if ($eventId <= 0) {

            $response = [
                'ok' => false,
                'error' => 'Invalid event ID'
            ];

        } else {

            $stmt = $pdo->prepare("
                SELECT id, user_id, rating, comment, created_at
                FROM event_ratings
                WHERE event_id = :event_id
                ORDER BY created_at DESC
            ");
            $stmt->execute([':event_id' => $eventId]);
            $ratings = $stmt->fetchAll();

            $count = count($ratings);
            $avg   = $count > 0 ? array_sum(array_column($ratings, 'rating')) / $count : 0;

            $response = [
                'ok'             => true,
                'event_id'       => $eventId,
                'average_rating' => round($avg, 2),
                'rating_count'   => $count,
                'ratings'        => $ratings
            ];
        }

        $channel->basic_publish(
            new AMQPMessage(json_encode($response), ['delivery_mode' => 2]),
            '',
            $queueOut
        );

        return;
    }


    // ============================================================
    // NEW ACTION: GET USER RATINGS
    // ============================================================
    if ($action === 'get_user_ratings') {

        echo "[Ratings-DB] GET USER RATINGS\n";

        $userId = intval($data['user_id'] ?? 0);

        if ($userId <= 0) {
            $response = [
                'ok' => false,
                'error' => 'Invalid user ID'
            ];
        } else {

            $stmt = $pdo->prepare("
                SELECT r.id, r.event_id, r.rating, r.comment, r.created_at, e.title
                FROM event_ratings r
                JOIN events e ON e.id = r.event_id
                WHERE r.user_id = :user_id
                ORDER BY r.created_at DESC
            ");
            $stmt->execute([':user_id' => $userId]);
            $ratings = $stmt->fetchAll();

            $response = [
                'ok'       => true,
                'user_id'  => $userId,
                'count'    => count($ratings),
                'ratings'  => $ratings
            ];
        }

        $channel->basic_publish(
            new AMQPMessage(json_encode($response), ['delivery_mode' => 2]),
            '',
            $queueOut
        );

        return;
    }


    // ============================================================
    // UNKNOWN ACTION
    // ============================================================
    echo "[Ratings-DB] UNKNOWN ACTION RECEIVED: $action\n";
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
        echo "[Ratings-DB] ERROR: " . $e->getMessage() . "\n";
    }
}

$channel->close();
$connection->close();

?>
