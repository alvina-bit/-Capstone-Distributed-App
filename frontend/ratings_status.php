<?php
session_start();

$ok    = $_SESSION["rating_ok"] ?? false;
$error = $_SESSION["rating_error"] ?? "";

unset($_SESSION["rating_ok"]);
unset($_SESSION["rating_error"]);
?>
<!DOCTYPE html>
<html>
<head>
<title>Rating Status</title>
<link rel="stylesheet" href="style.css">

<style>
body { background: #0a0a0a; color:white; font-family:"Segoe UI"; }
.box {
    max-width:500px; margin:6rem auto; padding:25px;
    background:rgba(20,0,30,0.9); border-radius:12px;
    border:2px solid #ff0084; text-align:center;
}
.success { color:#66ff99; font-size:1.3rem; }
.error   { color:#ff3366; font-size:1.3rem; }
button { background:#ff0084; padding:10px 18px; border:none;
         border-radius:8px; color:white; margin-top:15px; }
button:hover { background:#ff33aa; }
</style>
</head>

<body>
<?php include "nav.php"; ?>

<div class="box">
    <h2 style="color:#ff66cc;">Rating Status</h2>

    <?php if ($ok): ?>
        <div class="success">✔ Rating Submitted Successfully!</div>
    <?php else: ?>
        <div class="error">❌ <?= htmlspecialchars($error ?: "Unknown error") ?></div>
    <?php endif; ?>

    <button onclick="window.location='events_all.php'">Back to Events</button>
</div>

</body>
</html>
