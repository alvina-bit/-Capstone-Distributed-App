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

<style>
.rate-container {
    max-width: 600px;
    margin: 4rem auto;
    background: rgba(20,0,30,0.85);
    padding: 30px;
    border-radius: 12px;
    border: 2px solid #ff0084;
    box-shadow: 0 0 25px rgba(255,0,132,0.5);
}

.rate-container h2 {
    color: #ff66cc;
    text-align:center;
    margin-bottom: 1.5rem;
}

.label {
    font-weight: bold;
    margin-top: 10px;
    display: block;
}

select, textarea {
    width: 100%;
    padding: 10px;
    margin-top:5px;
    border-radius: 8px;
    border: 1px solid #ff0084;
    background: #2a002f;
    color: white;
}

textarea {
    height: 120px;
}

.submit-btn {
    background: #ff0084;
    border: none;
    padding: 12px;
    width: 100%;
    font-size: 1.1rem;
    border-radius: 10px;
    margin-top: 20px;
    cursor: pointer;
    color: white;
}

.submit-btn:hover {
    background: #ff33aa;
}
</style>
</head>

<body>
<?php include 'nav.php'; ?>

<div class="rate-container">
    <h2>Rate This Event</h2>

    <form action="rate_event_action.php" method="POST">
        <input type="hidden" name="event_id" value="<?= $event_id ?>">

        <label class="label">Rating (1–5 ⭐)</label>
        <select name="rating" required>
            <option value="1">1 ⭐</option>
            <option value="2">2 ⭐⭐</option>
            <option value="3">3 ⭐⭐⭐</option>
            <option value="4">4 ⭐⭐⭐⭐</option>
            <option value="5">5 ⭐⭐⭐⭐⭐</option>
        </select>

        <label class="label">Comment</label>
        <textarea name="comment" placeholder="Write your review..." required></textarea>

        <button type="submit" class="submit-btn">Submit Rating</button>
    </form>
</div>

</body>
</html>
