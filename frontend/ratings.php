<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once "rpc_send.php";

$message = [
    "action"  => "get_user_ratings",
    "user_id" => $_SESSION["user_id"]
];

send_to_queue("Ratings_frontend_to_backend_q5", $message);

// go wait for the response
header("Location: rmq_web_consumer.php?queue=Ratings_backend_to_frontend_q5");
exit;
