<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Verify Your Email - WTF</title>
  <link rel="stylesheet" href="style.css">
  <style>
    body { 
      background: linear-gradient(135deg, #1a1a1a, #2a002a); 
      color: #fff; 
      text-align: center; 
      font-family: 'Segoe UI', Arial, sans-serif;
    }
    .hero { margin-top: 10%; }
    h1 { color: #ff66cc; font-size: 2.5em; margin-bottom: 0.2em; }
    p { font-size: 1.2em; color: #ccc; }
    .icon { font-size: 60px; margin-top: 20px; color: #ff66cc; animation: float 2s ease-in-out infinite; }
    @keyframes float { 0%,100%{transform:translateY(0);} 50%{transform:translateY(-10px);} }
  </style>
</head>
<body>
<?php include 'nav.php'; ?>
<section class="hero">
  <div class="icon">📧</div>
  <h1>Verify Your Email</h1>
  <p>We’ve sent a verification link to your email. Please check your inbox and click the link to complete your registration.</p>
  <p>If you don’t see the email, check your spam or junk folder.</p>
</section>
</body>
</html>

