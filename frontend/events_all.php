<?php
// events_all.php — load ALL events automatically
require_once __DIR__ . "/rpc_send.php";
session_start();

// Send empty search to get ALL events
$payload = [
    "action"   => "search_events",
    "query"    => "",
    "location" => ""
];

// Send request to backend1
send_to_queue("Events_frontend_to_backend_q5", $payload);

// Redirect to normal results page
header("Location: rmq_web_consumer.php?queue=Events_backend_to_frontend_q5");
exit;
?>
