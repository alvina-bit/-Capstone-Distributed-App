<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config.php';
use PhpAmqpLib\Connection\AMQPStreamConnection;

session_start();

$queue = $_GET['queue'] ?? '';
$allowed = [
  'Registration_backend_to_frontend',
  'Login_backend_to_frontend',
  'ResetPass_backend_to_frontend',
  'Username_backend_to_frontend'
];

// Security check
if (!in_array($queue, $allowed)) {
  exit; // invalid queue
}

try {
  $conn = new AMQPStreamConnection(
    RABBIT_IP, RABBIT_PORT, RABBIT_USER, RABBIT_PASS, RABBIT_VHOST
  );
  $ch = $conn->channel();

  $ch->queue_declare($queue, false, true, false, false);

  // 🧠 Wait for backend response: up to 5 seconds
  $attempts = 0;
  $msg = null;

  while ($attempts < 25) { // 25 × 200ms = 5 seconds
    $msg = $ch->basic_get($queue);
    if ($msg) break;
    usleep(200000); // wait 0.2 sec
    $attempts++;
  }

  if ($msg) {
    $data = json_decode($msg->body, true);
    $ch->basic_ack($msg->getDeliveryTag());

    /* --------------------------------------
       LOGIN RESPONSE HANDLING
    ---------------------------------------*/
    if ($queue === 'Login_backend_to_frontend') {

      if (isset($data['status']) && $data['status'] === 'success') {

        // Set session
        $_SESSION['user_email']   = $data['email'] ?? '';
        $_SESSION['username']     = $data['user']['username'] ?? '';
        $_SESSION['first_name']   = $data['user']['first_name'] ?? '';
        $_SESSION['last_name']    = $data['user']['last_name'] ?? '';

        $ch->close();
        $conn->close();

        header("Location: dashboard.php");
        exit;
      }

      if (isset($data['status']) && $data['status'] === 'failed') {
        $_SESSION['login_error'] = "Invalid username or password.";
        $ch->close();
        $conn->close();
        header("Location: login.php");
        exit;
      }
    }

    /* --------------------------------------
       REGISTRATION RESPONSE (if needed)
    ---------------------------------------*/
    if ($queue === 'Registration_backend_to_frontend') {
      header("Location: registration_confirm.php");
      exit;
    }

    /* --------------------------------------
       RESET PASSWORD RESPONSE
    ---------------------------------------*/
    if ($queue === 'ResetPass_backend_to_frontend') {
      header("Location: reset_password_confirm.php");
      exit;
    }

    /* --------------------------------------
       USERNAME RECOVERY RESPONSE
    ---------------------------------------*/
    if ($queue === 'Username_backend_to_frontend') {
      header("Location: forget_username_confirm.php");
      exit;
    }
  }

  // ❗ If no message received after full wait → timeout
  $_SESSION['login_error'] = "Login server is busy. Try again.";
  $ch->close();
  $conn->close();
  header("Location: login.php");
  exit;

} catch (Exception $e) {
  error_log("RMQ Web Consumer Error: " . $e->getMessage());
  $_SESSION['login_error'] = "Internal system error.";
  header("Location: login.php");
  exit;
}
?>
