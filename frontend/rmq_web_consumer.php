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
  // Invalid queue request — silently stop
  exit;
}

try {
  $conn = new AMQPStreamConnection(RABBIT_IP, RABBIT_PORT, RABBIT_USER, RABBIT_PASS, RABBIT_VHOST);
  $ch = $conn->channel();
  $ch->queue_declare($queue, false, true, false, false);

  $msg = $ch->basic_get($queue);

  if ($msg) {
    $data = json_decode($msg->body, true);
    $ch->basic_ack($msg->getDeliveryTag());

<<<<<<< HEAD
    //  If login success → set session + redirect immediately
    if ($queue === 'Login_backend_to_frontend' && isset($data['status']) && $data['status'] === 'success') {
      $_SESSION['user_email'] = $data['email'] ?? '';
      $_SESSION['username']   = $data['user']['username'] ?? '';
      $_SESSION['first_name'] = $data['user']['first_name'] ?? '';
      $_SESSION['last_name']  = $data['user']['last_name'] ?? '';
=======
    // If login success → set session + redirect immediately
    if ($queue === 'Login_backend_to_frontend' && isset($data['status']) && $data['status'] === 'success') {
      $_SESSION['user_email']   = $data['email'] ?? '';
      $_SESSION['username']     = $data['user']['username'] ?? '';
      $_SESSION['first_name']   = $data['user']['first_name'] ?? '';
      $_SESSION['last_name']    = $data['user']['last_name'] ?? '';
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
      $_SESSION['login_success'] = true;

      $ch->close();
      $conn->close();

<<<<<<< HEAD
      //  Redirect to dashboard.php
=======
      // Redirect to dashboard.php
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
      header("Location: dashboard.php");
      exit;
    }

<<<<<<< HEAD
    //  Login failed — go back to login page silently
=======
    // Login failed — go back to login page silently
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
    if ($queue === 'Login_backend_to_frontend' && isset($data['status']) && $data['status'] === 'failed') {
      $_SESSION['login_error'] = "Invalid email or password.";
      $ch->close();
      $conn->close();
      header("Location: login.php");
      exit;
    }
  }

  // If no message yet, just end quietly (no output)
  $ch->close();
  $conn->close();
  exit;

} catch (Exception $e) {
  // Log errors silently instead of showing to user
  error_log("RMQ Web Consumer Error: " . $e->getMessage());
  exit;
}
?>

