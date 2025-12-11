<?php
require_once __DIR__ . "/rpc_send.php";
session_start();

// Read POST
$title       = $_POST['title'] ?? '';
$description = $_POST['description'] ?? '';
$address     = $_POST['address'] ?? '';
$event_date  = $_POST['event_date'] ?? '';
$event_time = $_POST['event_time'] ?? '';


$payload = [
    "action"      => "create_event",
    "title"       => $title,
    "description" => $description,
    "address"     => $address,
    "event_date"  => $event_date,
    "event_time"      => $event_time, 
    "age_restriction" => $_POST['age_restriction'],
    "source"      => "user",
    "created_by"  => $_SESSION['username'] ?? "unknown"

];

send_to_queue("Events_frontend_to_backend_q5", $payload);

$_SESSION['event_message'] = "Event successfully created!";
header("Location: create_event.php");
exit;
?>
