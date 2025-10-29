<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config.php';
use PhpAmqpLib\Connection\AMQPStreamConnection;

header('Content-Type: application/json');
$queue = $_GET['queue'] ?? '';
$allowed = [
  'Registration_backend_to_frontend',
  'Login_backend_to_frontend',
  'ResetPass_backend_to_frontend',
  'Username_backend_to_frontend'
];
if (!in_array($queue, $allowed)) { echo json_encode(['status'=>'error']); exit; }

try {
  $conn = new AMQPStreamConnection(RABBIT_IP, RABBIT_PORT, RABBIT_USER, RABBIT_PASS, RABBIT_VHOST);
  $ch = $conn->channel();
  $ch->queue_declare($queue, false, true, false, false);

  $msg = $ch->basic_get($queue);
  if ($msg) {
    $data = json_decode($msg->body, true);
    $ch->basic_ack($msg->getDeliveryTag());
    echo json_encode($data);
  } else {
    echo json_encode(['status'=>'pending','message'=>'Waiting for backend...']);
  }
  $ch->close(); $conn->close();
} catch (Exception $e) {
  echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
}


