<?php
session_start();
require_once "rpc_send.php";

// Must be logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// FIRST LOAD → fetch data
if (!isset($_SESSION["ratings_loaded"])) {

    $msg = [
        "action"  => "get_my_ratings",
        "user_id" => $_SESSION["user_id"]
    ];

    send_to_queue("Ratings_frontend_to_backend_q5", $msg, true);

    header("Location: rmq_web_consumer.php?queue=Ratings_backend_to_frontend_q5");
    exit;
}

// LOAD RESULTS
$mine   = $_SESSION["ratings"]["mine"]   ?? [];
$others = $_SESSION["ratings"]["others"] ?? [];

// CLEAR SESSION FLAGS
unset($_SESSION["ratings_loaded"]);
unset($_SESSION["ratings"]);

// ----------------------------------------------------------
// COMBINE LISTS INTO ONE FEED
// ----------------------------------------------------------
$combined = [];

// Add YOUR ratings
foreach ($mine as $r) {
    $r["type"] = "mine";
    $combined[] = $r;
}

// Add OTHER people’s ratings
foreach ($others as $r) {
    $r["type"] = "other";
    $combined[] = $r;
}

// Sort by newest date
usort($combined, function($a, $b) {
    return strtotime($b["created_at"]) - strtotime($a["created_at"]);
});
?>
<!DOCTYPE html>
<html>
<head>
<title>Ratings & Reviews</title>
<link rel="stylesheet" href="style.css">

<style>
.page-wrap {
    max-width: 900px;
    margin: 3rem auto;
    padding: 20px;
    color: white;
}

.section-title {
    font-size: 2rem;
    margin-bottom: 1.5rem;
    color: #ff66cc;
    text-shadow: 0 0 15px rgba(255,0,132,0.7);
}

.rating-box {
    background: rgba(20,0,30,0.75);
    border: 1px solid #ff0084;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 0 20px rgba(255,0,132,0.25);
}

.username {
    color: #ff66cc;
    font-weight: bold;
    font-size: 1.1rem;
}

.event-title {
    font-size: 1.2rem;
    color: #ff99dd;
    margin-top: 4px;
}

.stars {
    font-size: 1.3rem;
    color: gold;
    margin: 5px 0;
}
</style>
</head>

<body>

<?php include 'nav.php'; ?>

<div class="page-wrap">

    <div class="section-title">⭐ Ratings & Reviews</div>

    <?php if (empty($combined)): ?>
        <p>No reviews found.</p>
    <?php else: ?>
        <?php foreach ($combined as $r): ?>

            <div class="rating-box">

                <?php if ($r["type"] === "mine"): ?>
                    <div class="username">Rated</div>
                <?php else: ?>
                    <div class="username"><?= htmlspecialchars($r["username"]) ?> reviewed:</div>
                <?php endif; ?>

                <div class="event-title"><?= htmlspecialchars($r["title"]) ?></div>

                <div class="stars">⭐ <?= $r["rating"] ?>/5</div>

                <p><?= nl2br(htmlspecialchars($r["comment"])) ?></p>

                <small><?= htmlspecialchars($r["created_at"]) ?></small>
            </div>

        <?php endforeach; ?>
    <?php endif; ?>

</div>

</body>
</html>
