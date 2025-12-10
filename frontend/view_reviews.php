<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// Get event_id
$event_id = $_GET["event_id"] ?? 0;

// If reviews not loaded yet → send RMQ request
if (!isset($_SESSION["reviews_loaded"]) || $_SESSION["reviews_loaded"] !== $event_id) {

    require_once "rpc_send.php";

    $msg = [
        "action"   => "get_event_ratings",   // IMPORTANT FIX
        "event_id" => $event_id
    ];

    // Send to backend
    send_to_queue("Ratings_frontend_to_backend_q5", $msg, true);

    // Mark request for this event
    $_SESSION["reviews_loaded"] = $event_id;

    // Redirect to RMQ consumer to wait for backend response
    header("Location: rmq_web_consumer.php?queue=Ratings_backend_to_frontend_q5&event_id=$event_id");
    exit;
}

// Load reviews returned by the backend
$reviews = $_SESSION["reviews_list"] ?? [];
$event_title = $_SESSION["reviews_event_title"] ?? "Event";
?>
<!DOCTYPE html>
<html>
<head>
<title><?= htmlspecialchars($event_title) ?> - Reviews</title>
<link rel="stylesheet" href="style.css">

<style>
.review-box {
    background: rgba(20,0,30,0.7);
    border: 1px solid #ff0066;
    padding: 15px;
    margin: 15px 0;
    border-radius: 12px;
    color: white;
}
.username {
    font-weight: bold;
    color: #ff66cc;
}
.event-header {
    font-size: 1.8rem;
    color: #ff66cc;
    margin-bottom: 10px;
}
</style>
</head>

<body>
<?php include 'nav.php'; ?>

<div class="wrap">

    <!-- EVENT NAME ON TOP -->
    <div class="event-header">⭐ Ratings & Reviews for <?= htmlspecialchars($event_title) ?></div>

    <?php if (empty($reviews)): ?>
        <p>No reviews yet for this event.</p>

    <?php else: ?>
        <?php foreach ($reviews as $r): ?>
            <div class="review-box">

                <div class="username">
                    <?= htmlspecialchars($r["username"] ?? "Unknown User") ?>
                </div>

                <strong><?= htmlspecialchars($r["title"] ?? "") ?></strong><br>

                ⭐ <?= htmlspecialchars($r["rating"]) ?>/5  
                <br><br>

                <?= nl2br(htmlspecialchars($r["comment"])) ?>
                <br><br>

                <small><?= htmlspecialchars($r["created_at"]) ?></small>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

</div>

</body>
</html>


