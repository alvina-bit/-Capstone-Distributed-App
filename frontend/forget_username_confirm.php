<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Email Sent - WTF: Where’s The Function</title>
  <link rel="stylesheet" href="style.css">
  <style>
    body { background: linear-gradient(135deg, #1a1a1a, #2a002a); color: #fff; text-align: center; font-family: 'Segoe UI', Arial, sans-serif; }
    .hero { margin-top: 10%; }
    h1 { color: #ff66cc; font-size: 2.5em; margin-bottom: 0.2em; }
    p { font-size: 1.2em; color: #ccc; }
    .email-icon { font-size: 60px; margin-top: 20px; color: #ff66cc; animation: float 2s ease-in-out infinite; }
    @keyframes float { 0%,100%{transform:translateY(0);} 50%{transform:translateY(-10px);} }
    .button { margin-top:30px; padding:12px 25px; background:#ff66cc; color:white; text-decoration:none; border-radius:6px; transition:0.3s; }
    .button:hover { background:#ff3385; }
  </style>
</head>
<body>
<?php include 'nav.php'; ?>
<section class="hero">
  <div class="email-icon">📧</div>
  <h1>Email Sent!</h1>
  <p>We’ve sent your username to the email address you provided.</p>
  <p>If you don’t see it soon, please check your spam or junk folder.</p>
  <a href="login.php" class="button">Back to Login</a>
</section>
</body>
</html>

