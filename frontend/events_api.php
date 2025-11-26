<?php
// events_api.php
header("Content-Type: application/json");

require_once __DIR__ . "/rpc_send.php";

// Read JSON from JS fetch() in maps_test.php
$raw = file_get_contents("php://input");
$data = json_decode($raw, true);

// Default values if fields are missing
$query    = $data["query"]    ?? "events";
$location = $data["location"] ?? "Newark, NJ";

// Build payload that goes into RabbitMQ
$payload = [
    "query"    => $query,
    "location" => $location
];

// Send to backend1 queue for EVENTS
$response = send_to_queue("Events_frontend_to_backend", $payload);

// Send backend1's response back to browser as JSON
echo json_encode($response);
?>

