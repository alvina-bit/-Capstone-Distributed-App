<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/config.php';

use PhpAmqpLib\Wire\AMQPTable;

session_start();

$queue = $_GET['queue'] ?? '';

$allowed = [
    'Registration_backend_to_frontend_q5',
    'Login_backend_to_frontend_q5',
    'ResetPass_backend_to_frontend_q5',
    'Username_backend_to_frontend_q5'
];

if (!in_array($queue, $allowed)) {
    exit;
}

try {
    $conn = create_rabbit_connection();
    $ch   = $conn->channel();

    declare_quorum_queue($ch, $queue);

    $attempts = 0;
    $msg = null;

    while ($attempts < 25) {
        $msg = $ch->basic_get($queue);
        if ($msg) break;
        usleep(200000);
        $attempts++;
    }

    if ($msg) {
        $data = json_decode($msg->body, true);
        $ch->basic_ack($msg->getDeliveryTag());


        switch ($queue) {

            case 'Login_backend_to_frontend_q5':
                if ($data['status'] === 'success') {
                    $_SESSION['user_email'] = $data['email'] ?? '';
                    $_SESSION['username']   = $data['user']['username'] ?? '';
                    $_SESSION['first_name'] = $data['user']['first_name'] ?? '';
                    $_SESSION['last_name']  = $data['user']['last_name'] ?? '';
                    header("Location: dashboard.php");
                } else {

                    $_SESSION['login_error'] = "Invalid username or password.";
                    header("Location: login.php");
                }
                exit;

            case 'Registration_backend_to_frontend_q5':
                header("Location: registration_confirm.php");
                exit;

            case 'ResetPass_backend_to_frontend_q5':
                header("Location: reset_password_confirm.php");
                exit;

            case 'Username_backend_to_frontend_q5':
                header("Location: forget_username_confirm.php");
                exit;
        }
    }

    $_SESSION['login_error'] = "Backend timeout. Try again.";
    header("Location: login.php");
    exit;

} catch (Exception $e) {
    $_SESSION['login_error'] = "Internal RMQ error.";
    header("Location: login.php");
    exit;
}
?>
