<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Forgot Password - WTF</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'nav.php'; ?>
<section class="hero">
  <h1>Forgot Your Password?</h1>
  <form method="post" action="rpc_send.php">
    <input type="hidden" name="action" value="forgot_password">
    <input name="email" type="email" placeholder="Enter your email" required>
    <button type="submit">Send Reset Link</button>
  </form>
</section>
</body>
</html>

