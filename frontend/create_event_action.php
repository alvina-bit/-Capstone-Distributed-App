<?php
require_once __DIR__ . "/rpc_send.php";
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: create_event.php");
    exit;
}

$event_time = $_POST['event_time'] ?? '';

$payload = [
    "action"          => "create_event",
    "title"           => $_POST['title'],
    "description"     => $_POST['description'],
    "address"         => $_POST['address'],
    "event_date"      => $_POST['event_date'],
    "event_time" => $event_time,
    "age_restriction" => $_POST['age_restriction'],   // ⭐ REQUIRED
    "source"          => "user",
    "created_by"      => $_SESSION['username'] ?? "unknown"
];

send_to_queue("Events_frontend_to_backend_q5", $payload);

header("Location: rmq_web_consumer.php?queue=Events_backend_to_frontend_q5&origin=create_event");
exit;
?>
