<?php
session_start();

$response = $_SESSION["rsvp_response"] ?? null;
$error    = $_SESSION["rsvp_error"] ?? null;

unset($_SESSION["rsvp_response"]);
unset($_SESSION["rsvp_error"]);
?>
<!DOCTYPE html>
<html>
<head>
<title>RSVP Status</title>
<link rel="stylesheet" href="style.css">

<style>
body {
    background: linear-gradient(135deg, #0a0a0a, #240024);
    color: white;
    font-family: "Segoe UI", Arial, sans-serif;
}
.status-box {
    max-width: 500px;
    margin: 6rem auto;
    background: rgba(20,0,30,0.9);
    padding: 25px;
    border-radius: 12px;
    border: 2px solid #ff0084;
    text-align: center;
    color: white;
    box-shadow: 0 0 25px rgba(255,0,102,0.6);
}
.status-title {
    font-size: 1.8rem;
    color: #ff66cc;
    margin-bottom: 10px;
}
.status-success {
    color: #ff3366;
    font-size: 1.3rem;
}
.status-error {
    color: #ff3366;
    font-size: 1.3rem;
}
.back-btn {
    background: #ff0084;
    padding: 10px 18px;
    color: white;
    border-radius: 8px;
    border: none;
    cursor: pointer;
    margin-top: 15px;
}
.back-btn:hover {
    background: #ff33aa;
}
</style>
</head>
<body>

<?php include 'nav.php'; ?>

<div class="status-box">
    <div class="status-title">RSVP Status</div>

    <?php if ($error): ?>
        <div class="status-error">❌ <?= htmlspecialchars($error) ?></div>
    <?php elseif ($response && !empty($response["ok"])): ?>
        <div class="status-success">✔ You have successfully RSVP'd!</div>
    <?php else: ?>
        <div class="status-error">
            ❌ RSVP Failed<br>
            <?= htmlspecialchars($response["error"] ?? "Unknown error") ?>
        </div>
    <?php endif; ?>

    <br>
    <button class="back-btn" onclick="window.location='events_all.php'">Back to Events</button>
</div>

</body>
</html>
