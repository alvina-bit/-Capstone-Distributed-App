<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Reset Password - WTF</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'nav.php'; ?>
<section class="hero">
  <h1>Reset Your Password</h1>
  <form method="post" action="rpc_send.php">
    <input type="hidden" name="action" value="reset_password">
    <input name="token" placeholder="Reset Token" required>
    <input name="new_password" type="password" placeholder="New Password" required>
    <button type="submit">Update Password</button>
  </form>
</section>
</body>
</html>
