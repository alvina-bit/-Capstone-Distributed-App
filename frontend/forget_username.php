<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Forgot Username - WTF</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'nav.php'; ?>
<section class="hero">
  <h1>Forgot Your Username?</h1>
  <form method="post" action="rpc_send.php">
    <input type="hidden" name="action" value="forgot_username">
    <input name="email" type="email" placeholder="Enter your email" required>
    <button type="submit">Send Username Reminder</button>
  </form>
</section>
</body>
</html>

