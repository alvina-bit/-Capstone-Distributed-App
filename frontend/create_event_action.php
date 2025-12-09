<?php
// Sends event creation data to backend through RabbitMQ
require_once __DIR__ . "/rpc_send.php";
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: create_event.php");
    exit;
}

$payload = [
    "action"      => "create_event", // ⭐ Correct field for backend
    "title"       => $_POST['title'] ?? '',
    "description" => $_POST['description'] ?? '',
    "address"     => $_POST['address'] ?? '',
    "event_date"  => $_POST['event_date'] ?? '',
    "source"      => "user",
    "created_by"  => $_SESSION['username'] ?? "unknown"

];

// SEND event to backend1 queue
send_to_queue("Events_frontend_to_backend_q5", $payload);

// FRONTEND waits for backend2’s response
header("Location: rmq_web_consumer.php?queue=Events_backend_to_frontend_q5&origin=create_event");
exit;
?>
