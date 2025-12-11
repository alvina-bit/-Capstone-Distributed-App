<?php
require_once __DIR__ . '/rpc_send.php';

// When the form is submitted, handle it directly here
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'email' => $_POST['email'] ?? ''
    ];

    //  RabbitMQ queue
<<<<<<< HEAD
    send_to_queue('ResetPass_frontend_to_backend', [
=======
    send_to_queue('ResetPass_frontend_to_backend_q5', [
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
        'type' => 'reset',
        'payload' => $formData
    ]);

    // Redirect 
    header("Location: forget_password_confirm.php");
    exit;
}
?>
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

  <!--  Form posts to this same page -->
  <form method="post">
    <input name="email" type="email" placeholder="Enter your email" required>
    <button type="submit">Send Reset Link</button>
  </form>
</section>
</body>
</html>

