<?php
session_start();
if (!isset($_SESSION["username"])) {
    header("Location: login.php");
    exit();
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>WTF: Where’s The Function</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>

<?php include 'nav.php'; ?>

<section class="landing-container">
  <h1>WTF: Where’s The Function</h1>
  <p>Explore the nightlife around you! Discover, RSVP, and rate the best events nearby.</p>
  <p>Find experiences that match your vibe — all in one place.</p>
  <a href="registration.php" class="landing-btn">Join Now</a>
</section>

</body>
</html>

