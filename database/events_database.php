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
} catch (PDOException $e) {
    die("MySQL connection failed: " . $e->getMessage() . "\n");
}

// ------------------------------------------------------------
// RABBITMQ SETUP
// ------------------------------------------------------------
try {
    $connection = create_rabbit_connection();
    $channel    = $connection->channel();
} catch (Exception $e) {
    die("RabbitMQ connection failed: " . $e->getMessage() . "\n");
}

$queueIn  = 'Events_backend_to_database_q5';
$queueOut = 'Events_database_to_backend_q5';

declare_quorum_queue($channel, $queueIn);
declare_quorum_queue($channel, $queueOut);

// ------------------------------------------------------------
// MAIN CALLBACK
// ------------------------------------------------------------
$callback = function ($msg) use ($pdo, $channel, $queueOut) {

    // Decode the raw body
    $data = json_decode($msg->body, true);
    if (!is_array($data)) {
        return;
    }

    // OPTION 1: Strip out external_events completely so DB code + logs never see it
    if (isset($data['external_events'])) {
        unset($data['external_events']);
    }

    // Log ONLY the trimmed message (no external_events spam)
    echo "[IN ] " . json_encode($data) . "\n";

    $action = $data['action'] ?? '';

    // ============================================================
    // ACTION: SEARCH EVENTS
    // ============================================================
    if ($action === 'search_events') {

        $query          = trim($data['query']          ?? '');
        $address        = trim($data['address']        ?? '');
        $date           = trim($data['date']           ?? '');
        $createdBy      = trim($data['created_by']     ?? '');
        $ageRestriction = trim($data['age_restriction'] ?? '');

        $sql    = "SELECT * FROM events WHERE 1=1";
        $params = [];

        // Text query
        if ($query !== '' && $query !== 'ALL') {
            $sql .= " AND (title LIKE :q OR description LIKE :q)";
            $params[':q'] = "%{$query}%";
        }

        // Address filter
        if ($address !== '' && $address !== 'ALL') {
            $sql .= " AND address LIKE :address";
            $params[':address'] = "%{$address}%";
        }

        // Exact date filter
        if ($date !== '') {
            $sql .= " AND event_date = :date";
            $params[':date'] = $date;
        }

        // created_by filter (ignore 'unknown')
        if ($createdBy !== '' && $createdBy !== 'ALL' && $createdBy !== 'unknown') {
            $sql .= " AND created_by = :created_by";
            $params[':created_by'] = $createdBy;
        }

        // age_restriction filter
        if ($ageRestriction !== '' && $ageRestriction !== 'ALL') {
            $allowed = ['All', '18+', '21+'];
            if (in_array($ageRestriction, $allowed, true)) {
                $sql .= " AND age_restriction = :age_restriction";
                $params[':age_restriction'] = $ageRestriction;
            }
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $events = $stmt->fetchAll();

        $response = [
            'ok'     => true,
            'events' => $events,
        ];

        $raw = json_encode($response);

        // RAW MESSAGE SENT BACK (trimmed)
        echo "[OUT] " . $raw . "\n";

        $msgOut = new AMQPMessage($raw, [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);
        $channel->basic_publish($msgOut, '', $queueOut);

        return;
    }

    // ============================================================
    // ACTION: GET ALL EVENTS
    // ============================================================
    if ($action === 'get_all_events') {

        $sql    = "SELECT * FROM events ORDER BY event_date ASC";
        $stmt   = $pdo->query($sql);
        $events = $stmt->fetchAll();

        $response = [
            'ok'     => true,
            'events' => $events,
        ];

        $raw = json_encode($response);

        echo "[OUT] " . $raw . "\n";

        $msgOut = new AMQPMessage($raw, [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);
        $channel->basic_publish($msgOut, '', $queueOut);

        return;
    }

    // ============================================================
    // ACTION: CREATE EVENT
    // ============================================================
    if ($action === 'create_event') {

        $title       = $data['title']       ?? '';
        $description = $data['description'] ?? '';
        $address     = $data['address']     ?? '';
        $eventDate   = $data['event_date']  ?? null;
        $source      = $data['source']      ?? 'user';
        $createdBy   = $data['created_by']  ?? 'system';

        // age_restriction handling
        $ageRestriction = $data['age_restriction'] ?? 'All';
        $allowedAges    = ['All', '18+', '21+'];
        if (!in_array($ageRestriction, $allowedAges, true)) {
            $ageRestriction = 'All';
        }

        $sql = "INSERT INTO events (title, description, address, event_date, age_restriction, source, created_by)
                VALUES (:title, :description, :address, :event_date, :age_restriction, :source, :created_by)";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':title'           => $title,
            ':description'     => $description,
            ':address'         => $address,
            ':event_date'      => $eventDate,
            ':age_restriction' => $ageRestriction,
            ':source'          => $source,
            ':created_by'      => $createdBy,
        ]);

        $eventId = $pdo->lastInsertId();

        $response = [
            'ok'       => true,
            'event_id' => $eventId,
        ];

        $raw = json_encode($response);

        echo "[OUT] " . $raw . "\n";

        $msgOut = new AMQPMessage($raw, [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);
        $channel->basic_publish($msgOut, '', $queueOut);

        return;
    }

    // Any other actions are ignored silently
};

// ------------------------------------------------------------
// START CONSUMING
// ------------------------------------------------------------
$channel->basic_consume(
    $queueIn,
    '',
    false,  // no_local
    true,   // no_ack
    false,  // exclusive
    false,  // nowait
    $callback
);

while ($channel->is_consuming()) {
    try {
        $channel->wait();
    } catch (Exception $e) {
        // keep quiet as requested
    }
}

$channel->close();
$connection->close();

?>
