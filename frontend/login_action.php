<?php
session_start();
require_once __DIR__ . '/rpc_send.php';
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

/*
Flow:
1. User submits login form -> here (POST)
2. We hash their password using SHA-256
3. We send their creds to RabbitMQ queue Login_frontend_to_backend
4. We poll rmq_web_consumer.php a few times to read Login_backend_to_frontend
5. If backend says "success": create session + send to dashboard.php
6. If backend says "failed": show error on login.php
7. If backend is just slow: tell user to try again
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get form data
    $formData = $_POST;

    // ✅ Step 1: Hash password before sending to backend
    if (!empty($formData['password'])) {
        $formData['password'] = hash('sha256', $formData['password']);
    }

    // ✅ Step 2: Send login request to RabbitMQ
    send_to_queue("Login_frontend_to_backend", [
        "type"    => "login",
        "payload" => $formData
    ]);

    // ✅ Step 3: Poll backend for response
    $data = null;
    for ($i = 0; $i < 5; $i++) { // ~1 second total
        $reply = @file_get_contents('http://' . $_SERVER['HTTP_HOST'] . '/rmq_web_consumer.php?queue=Login_backend_to_frontend');
        $json  = json_decode($reply, true);

        if (is_array($json) && isset($json['status'])) {
            $data = $json;
            break;
        }

        // wait 200ms before next check
        usleep(200000);
    }

    // ✅ Step 4: Handle backend response
    if (is_array($data) && isset($data['status'])) {
        if ($data['status'] === 'success') {
            $_SESSION['user_email'] = $data['email']    ?? $formData['username'];
            $_SESSION['username']   = $data['username'] ?? $formData['username'];

            header("Location: dashboard.php");
            exit();
        }

        if ($data['status'] === 'failed') {
            $_SESSION['login_error'] = "Invalid username or password.";
            header("Location: login.php");
            exit();
        }
    }

    // ✅ Step 5: Timeout — backend didn't respond in time
    $_SESSION['login_error'] = "Login request sent — please try again in a few seconds.";
    header("Location: login.php");
    exit();

} else {
    header("Location: login.php");
    exit();
}
?>

