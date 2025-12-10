<?php
session_start();
require_once "rpc_send.php";

$user_id  = $_SESSION["user_id"];
$event_id = intval($_POST["event_id"]);
$rating   = intval($_POST["rating"]);
$comment  = trim($_POST["comment"]);

$message = [
    "action"   => "submit_rating",
    "event_id" => $event_id,
    "user_id"  => $user_id,
    "rating"   => $rating,
    "comment"  => $comment
];

send_to_queue("Ratings_frontend_to_backend_q5", $message, true);

header("Location: rmq_web_consumer.php?queue=Ratings_backend_to_frontend_q5");
exit;
?>

