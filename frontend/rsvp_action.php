<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    $_SESSION["rsvp_error"] = "You must be logged in.";
    header("Location: rsvp_status.php");
    exit;
}

$user_id  = intval($_SESSION["user_id"]);
$event_id = intval($_POST["event_id"] ?? 0);
$required = $_POST["required_age"] ?? "All";

// ⭐ Your registration must store age in session. Example:
$user_age = $_SESSION["age"] ?? 0;

// ⭐ AGE CHECK
if ($required === "18+" && $user_age < 18) {
    $_SESSION["rsvp_error"] = "You must be 18+ to RSVP to this event.";
    header("Location: rsvp_status.php");
    exit;
}

if ($required === "21+" && $user_age < 21) {
    $_SESSION["rsvp_error"] = "You must be 21+ to RSVP to this event.";
    header("Location: rsvp_status.php");
    exit;
}

require_once __DIR__ . "/rpc_send.php";

$message = [
    "event_id" => $event_id,
    "user_id"  => $user_id,
    "session"  => session_id()
];

send_to_queue("RSVP_frontend_to_backend_q5", $message, true);

header("Location: rmq_web_consumer.php?queue=RSVP_backend_to_frontend_q5");
exit;
?>
