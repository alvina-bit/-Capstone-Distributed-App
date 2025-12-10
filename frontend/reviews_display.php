<?php
session_start();

$event_id = intval($_GET["event_id"] ?? 0);
$reviews = $_SESSION["reviews_list"] ?? [];
?>

<!DOCTYPE html>
<html>
<head>
    <title>Event Reviews</title>
    <link rel="stylesheet" href="style.css">

    <style>
    body {
        background: linear-gradient(135deg, #0a0a0a, #240024);
        color: white;
        font-family: "Segoe UI", Arial, sans-serif;
    }

    .container {
        max-width: 900px;
        margin: 5rem auto;
        background: rgba(20,0,30,0.7);
        padding: 35px;
        border-radius: 12px;
        border: 2px solid #ff0066;
        box-shadow: 0 0 25px rgba(255,0,102,0.4);
    }

    h1 {
        text-align: center;
        color: #ff66cc;
        font-size: 2rem;
        margin-bottom: 1.5rem;
        text-shadow: 0 0 10px rgba(255,0,102,0.5);
    }

    .review-box {
        background: rgba(255,255,255,0.06);
        border-left: 4px solid #ff0084;
        padding: 15px;
        margin-bottom: 20px;
        border-radius: 8px;
    }

    .review-author {
        font-weight: bold;
        color: #ff66cc;
        font-size: 1.1rem;
    }

    .review-rating {
        color: gold;
        font-size: 1.1rem;
        margin: 5px 0;
    }

    .review-comment {
        color: #ddd;
        margin-top: 5px;
        white-space: pre-wrap;
    }

    .back-btn {
        display: block;
        width: 100%;
        background: #ff0084;
        text-align: center;
        padding: 12px;
        border-radius: 10px;
        text-decoration: none;
        color: white;
        margin-top: 25px;
        font-size: 1.1rem;
        font-weight: bold;
        box-shadow: 0 0 15px rgba(255,0,102,0.6);
    }

    .back-btn:hover {
        box-shadow: 0 0 25px rgba(255,0,102,1);
        transform: scale(1.02);
    }
    </style>
</head>

<body>

<?php include 'nav.php'; ?>

<div class="container">

    <h1>Event Reviews</h1>

    <?php if (empty($reviews)): ?>
        <p style="text-align:center; color:#ccc;">No reviews yet for this event.</p>
    <?php else: ?>
        <?php foreach ($reviews as $r): ?>
            <div class="review-box">
                <div class="review-author"><?= htmlspecialchars($r["username"]) ?></div>
                <div class="review-rating">⭐ <?= intval($r["rating"]) ?>/5</div>
                <div class="review-comment"><?= nl2br(htmlspecialchars($r["comment"])) ?></div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <a class="back-btn" href="events_results.php">⬅ Back to Events</a>
</div>

</body>
</html>
