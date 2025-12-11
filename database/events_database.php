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

        $query     = trim($data['query'] ?? '');
        $address   = trim($data['address'] ?? '');
        $date      = trim($data['date'] ?? '');
        $createdBy = trim($data['created_by'] ?? '');
        $limit     = isset($data['limit']) ? (int)$data['limit'] : 100;

        echo "[Events-DB] SEARCH: '{$query}'\n";

        $sql    = "SELECT * FROM events WHERE 1=1";
        $params = [];

        if ($query !== '' && $query !== 'ALL') {
            $sql .= " AND (title LIKE :q OR description LIKE :q OR address LIKE :q)";
            $params[':q'] = "%{$query}%";
        }

        if ($address !== '' && $address !== 'ALL') {
            $sql .= " AND address LIKE :address";
            $params[':address'] = "%{$address}%";
        }

        if ($date !== '') {
            $sql .= " AND DATE(event_datetime) = :date";
            $params[':date'] = $date;
        }

        if ($createdBy !== '' && $createdBy !== 'ALL') {
            $sql .= " AND created_by = :created_by";
            $params[':created_by'] = $createdBy;
        }

        $sql .= " ORDER BY event_datetime ASC";
        if ($limit > 0) {
            $sql .= " LIMIT {$limit}";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $events = $stmt->fetchAll();

        $response = [
            'ok'     => true,
            'events' => $events,
        ];

        $msgOut = new AMQPMessage(json_encode($response), [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);
        $channel->basic_publish($msgOut, '', $queueOut);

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
        $eventTime   = $data['event_time']  ?? '';
        $source      = $data['source']      ?? 'user';
        $createdBy   = $data['created_by']  ?? 'system';

        // ----------------------------
        // COMBINE DATE + TIME → DATETIME
        // ----------------------------
        if (preg_match('/^\d{2}:\d{2}$/', $eventTime)) {
            $eventTime .= ':00';
        }

        $event_datetime = "{$eventDate} {$eventTime}";

        echo "[Events-DB] Combined datetime: {$event_datetime}\n";

        // Insert event using the single DATETIME column
        $sql = "INSERT INTO events 
                (title, description, address, event_datetime, source, created_by)
                VALUES 
                (:title, :description, :address, :event_datetime, :source, :created_by)";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':title'          => $title,
            ':description'    => $description,
            ':address'        => $address,
            ':event_datetime' => $event_datetime,
            ':source'         => $source,
            ':created_by'     => $createdBy,
        ]);

        $eventId = $pdo->lastInsertId();
        echo "[Events-DB] Event created with ID {$eventId}\n";

        $response = [
            'ok'             => true,
            'event_id'       => $eventId,
            'event_datetime' => $event_datetime,
        ];

        $msgOut = new AMQPMessage(json_encode($response), [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);
        $channel->basic_publish($msgOut, '', $queueOut);

        return;
    }

    // ============================================================
    // UNKNOWN ACTION
    // ============================================================
    $response = [
        'ok'      => false,
        'message' => "Unknown action '{$action}'",
    ];

    $msgOut = new AMQPMessage(json_encode($response));
    $channel->basic_publish($msgOut, '', $queueOut);
};

// ------------------------------------------------------------
// START CONSUMING
// ------------------------------------------------------------
$channel->basic_consume($queueIn, '', false, true, false, false, $callback);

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
