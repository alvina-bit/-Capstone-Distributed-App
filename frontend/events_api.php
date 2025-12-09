<?php
require_once __DIR__ . "/rpc_send.php";
session_start();

$query    = $_GET["query"]    ?? "";
$location = $_GET["location"] ?? "";
$date     = $_GET["date"]     ?? "";

if ($query === "ALL") {
    $payload = ["action" => "get_all_events"];
} else {
    $payload = [
        "action"   => "search_events",
        "query"    => $query,
        "location" => $location,
        "date"     => $date
    ];
}

send_to_queue("Events_frontend_to_backend_q5", $payload);

header("Location: rmq_web_consumer.php?queue=Events_backend_to_frontend_q5");
exit;
?>
