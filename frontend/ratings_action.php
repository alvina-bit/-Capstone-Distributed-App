<?php
session_start();
require_once "rpc_send.php";

$user_id = $_SESSION["user_id"] ?? 0;

$message = [
    "action" => "get_my_ratings",
    "user_id" => $user_id
];

send_to_queue("Ratings_frontend_to_backend_q5", $message);

header("Location: rmq_web_consumer.php?queue=Ratings_backend_to_frontend_q5&origin=ratings_page");
exit;
?>
