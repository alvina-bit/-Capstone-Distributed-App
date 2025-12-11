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
    echo "[Events-DB] Connected to MySQL\n";
} catch (PDOException $e) {
    die("[Events-DB] MySQL connection failed: " . $e->getMessage() . "\n");
}

// ------------------------------------------------------------
// RABBITMQ SETUP
// ------------------------------------------------------------
try {
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();
    echo "[Events-DB] Connected to RabbitMQ\n";
} catch (Exception $e) {
    die("[Events-DB] RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

$queueIn  = 'Events_backend_to_database_q5';
$queueOut = 'Events_database_to_backend_q5';

declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

echo "[Events-DB] Listening on {$queueIn} ...\n";

// ------------------------------------------------------------
// MAIN CALLBACK
// ------------------------------------------------------------
$callback = function ($msg) use ($pdo, $channel, $queueOut) {

    $data = json_decode($msg->body, true);

    if (!is_array($data)) {
        echo "[Events-DB] ERROR: Could not decode JSON.\n";
        return;
    }

    $action = $data['action'] ?? '';

    // ============================================================
    // ACTION: SEARCH EVENTS
    // ============================================================
    if ($action === 'search_events') {

        $query          = trim($data['query']          ?? '');
        $address        = trim($data['address']        ?? '');
        $date           = trim($data['date']           ?? '');
        $createdBy      = trim($data['created_by']     ?? '');
        // NEW: optional age restriction filter
        $ageRestriction = trim($data['age_restriction'] ?? '');

        echo "[Events-DB] SEARCH: query='{$query}', address='{$address}', date='{$date}', created_by='{$createdBy}', age_restriction='{$ageRestriction}'\n";

        $sql    = "SELECT * FROM events WHERE 1=1";
        $params = [];

        // If query is ALL or empty → do not filter by text
        if ($query !== '' && $query !== 'ALL') {
            $sql .= " AND (title LIKE :q OR description LIKE :q)";
            $params[':q'] = "%{$query}%";
        }

        // Optional address filter
        if ($address !== '' && $address !== 'ALL') {
            $sql .= " AND address LIKE :address";
            $params[':address'] = "%{$address}%";
        }

        // Optional exact date filter
        if ($date !== '') {
            $sql .= " AND event_date = :date";
            $params[':date'] = $date;
        }

        // Ignore "unknown" created_by
        if ($createdBy !== '' && $createdBy !== 'ALL' && $createdBy !== 'unknown') {
            $sql .= " AND created_by = :created_by";
            $params[':created_by'] = $createdBy;
        }

        // NEW: optional age restriction filter
        // Expecting one of: 'All', '18+', '21+' (anything else gets ignored)
        if ($ageRestriction !== '' && $ageRestriction !== 'ALL') {
            $allowed = ['All Ages', '18+', '21+'];
            if (in_array($ageRestriction, $allowed, true)) {
                $sql .= " AND age_restriction = :age_restriction";
                $params[':age_restriction'] = $ageRestriction;
            }
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $events = $stmt->fetchAll();
        $count  = count($events);

        echo "[Events-DB] Found {$count} event(s).\n";

        $response = [
            'ok'                        => true,
            'events'                    => $events,
            'event_count'               => $count,
            'original_frontend_request' => $data,
        ];

        $msgOut = new AMQPMessage(json_encode($response), [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);

        $channel->basic_publish($msgOut, '', $queueOut);
        echo "[Events-DB → Backend2] Sent {$count} results.\n";

        return;
    }

    // ============================================================
    // ACTION: GET ALL EVENTS
    // ============================================================
    if ($action === 'get_all_events') {

        echo "[Events-DB] GET ALL EVENTS request received.\n";

        $sql    = "SELECT * FROM events ORDER BY event_date ASC";
        $stmt   = $pdo->query($sql);
        $events = $stmt->fetchAll();
        $count  = count($events);

        $response = [
            'ok'      => true,
            'events'  => $events,
            'count'   => $count,
            'message' => 'All events returned',
        ];

        $msgOut = new AMQPMessage(json_encode($response), [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);

        $channel->basic_publish($msgOut, '', $queueOut);
        echo "[Events-DB → Backend2] Sent {$count} events.\n";

        return;
    }

    // ============================================================
    // ACTION: CREATE EVENT
    // ============================================================
    if ($action === 'create_event') {

        echo "[Events-DB] CREATE EVENT received.\n";

        $title       = $data['title']       ?? '';
        $description = $data['description'] ?? '';
        $address     = $data['address']     ?? '';
        $eventDate   = $data['event_date']  ?? '';
        $source      = $data['source']      ?? 'user';
        $createdBy   = $data['created_by']  ?? 'system';

        // NEW: age_restriction handling
        $ageRestriction = $data['age_restriction'] ?? 'All Ages';
        $allowedAges    = ['All Ages', '18+', '21+'];
        if (!in_array($ageRestriction, $allowedAges, true)) {
            $ageRestriction = 'All Ages'; // fallback to safe default
        }

        $sql = "INSERT INTO events (title, description, address, event_date, age_restriction, source, created_by)
                VALUES (:title, :description, :address, :event_date, :age_restriction, :source, :created_by)";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':title'          => $title,
            ':description'    => $description,
            ':address'        => $address,
            ':event_date'     => $eventDate,
            ':age_restriction'=> $ageRestriction,
            ':source'         => $source,
            ':created_by'     => $createdBy,
        ]);

        $eventId = $pdo->lastInsertId();
        echo "[Events-DB] Event created with ID {$eventId} (age_restriction={$ageRestriction}).\n";

        $response = [
            'ok'             => true,
            'message'        => 'Event created successfully',
            'event_id'       => $eventId,
            'age_restriction'=> $ageRestriction,
        ];

        $msgOut = new AMQPMessage(json_encode($response), [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);

        $channel->basic_publish($msgOut, '', $queueOut);
        echo "[Events-DB → Backend2] Confirmed event creation.\n";

        return;
    }

    // ============================================================
    // UNKNOWN ACTION
    // ============================================================
    echo "[Events-DB] UNKNOWN ACTION RECEIVED: {$action}\n";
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
        echo "[Events-DB] ERROR: " . $e->getMessage() . "\n";
    }
}

$channel->close();
$connection->close();

?>

