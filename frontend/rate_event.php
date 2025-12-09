<?php
session_start();
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$event_id = intval($_GET["event_id"] ?? 0);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Rate Event</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<?php include 'nav.php'; ?>

<div class="wrap">
    <h2>Rate This Event</h2>

    <form action="rate_event_action.php" method="POST">

        <input type="hidden" name="event_id" value="<?= $event_id ?>">

        <label>Rating (1–5 ⭐)</label>
        <select name="rating" required>
            <option value="1">1 ⭐</option>
            <option value="2">2 ⭐⭐</option>
            <option value="3">3 ⭐⭐⭐</option>
            <option value="4">4 ⭐⭐⭐⭐</option>
            <option value="5">5 ⭐⭐⭐⭐⭐</option>
        </select>

        <label>Comment</label>
        <textarea name="comment" placeholder="Write your review..." required></textarea>

        <button type="submit">Submit Rating</button>
    </form>
</div>

</body>
</html>
