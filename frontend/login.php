<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Login - WTF</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'nav.php'; ?>
<section class="hero">
  <h1>Welcome Back!</h1>
  <form method="post" action="rpc_send.php">
    <input type="hidden" name="action" value="login">
    <input name="username" placeholder="Username or Email" required>
    <input name="password" type="password" placeholder="Password" required>
    <button type="submit">Login</button>
  </form>
</section>
</body>
</html>

