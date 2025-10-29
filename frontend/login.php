<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Login - WTF</title>
  <link rel="stylesheet" href="style.css">
  <style>
    body {
      background: linear-gradient(135deg, #0a0a0a, #240024);
      color: #fff;
      font-family: 'Segoe UI', Arial, sans-serif;
    }
    .login-container {
      max-width: 400px;
      margin: 8rem auto;
      background: rgba(30, 0, 40, 0.8);
      padding: 2rem;
      border-radius: 12px;
      box-shadow: 0 0 25px rgba(255,0,102,0.3);
      text-align: center;
    }
    h1 {
      color: #ff66cc;
      margin-bottom: 1rem;
    }
    input {
      width: 90%;
      padding: 0.7rem;
      margin: 0.5rem 0;
      border-radius: 6px;
      border: 1px solid #ff4da0;
      background: #1a1a1a;
      color: white;
    }
    input::placeholder { color: #bbb; }
    button {
      margin-top: 1rem;
      padding: 0.7rem 1.5rem;
      background: #ff0066;
      border: none;
      color: white;
      border-radius: 6px;
      cursor: pointer;
      transition: 0.3s;
    }
    button:hover { background: #ff3385; }
    .error {
      background: #440000;
      border: 1px solid #ff4d4d;
      color: #ffb3b3;
      margin-bottom: 10px;
      padding: 0.5rem;
      border-radius: 6px;
    }
  </style>
</head>
<body>
<?php include 'nav.php'; ?>
<div class="login-container">
  <h1>Welcome Back</h1>
  <p>Log in to access your nightlife dashboard.</p>

  <?php
    session_start();
    if (isset($_SESSION['login_error'])) {
      echo "<div class='error'>" . htmlspecialchars($_SESSION['login_error']) . "</div>";
      unset($_SESSION['login_error']);
    }
  ?>

  <form method="post" action="login_action.php">
    <input type="text" name="username" placeholder="Email or Username" required>
    <input type="password" name="password" placeholder="Password" required>
    <button type="submit">Log In</button>
  </form>

  <p style="margin-top:1rem;">
    <a href="forget_password.php" style="color:#ff66cc;">Forgot Password?</a>
  </p>
</div>
</body>
</html>

