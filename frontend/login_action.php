<?php
session_start();
require_once __DIR__ . '/rpc_send.php';
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

/*
Flow:
1. User submits login form -> here (POST)
2. Credentials are sent to backend through RabbitMQ
3. Browser is redirected to rmq_web_consumer.php
4. rmq_web_consumer.php checks backend response
5. If "success" -> sets session and redirects to dashboard.php
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
<<<<<<< HEAD
    // Collect form data
    $formData = [
        'username' => $_POST['username'] ?? '',
        'email'    => $_POST['email'] ?? '',
        'password' => $_POST['password'] ?? ''
    ];

    // ✅ Send login request to RabbitMQ
    send_to_queue("Login_frontend_to_backend", [
=======

    // STEP 1: Get the real user's public IP
    $client_ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'];

    // STEP 2: Build the login payload with IP included
    $formData = [
        'username'   => $_POST['username'] ?? '',
        'email'      => $_POST['email'] ?? '',
        'password'   => $_POST['password'] ?? '',
        'client_ip'  => $client_ip
    ];

    // STEP 3: Send message to backend1
    send_to_queue("Login_frontend_to_backend_q5", [
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
        "type"    => "login",
        "payload" => $formData
    ]);

<<<<<<< HEAD
    // ✅ Immediately go to consumer that handles backend response
    header("Location: rmq_web_consumer.php?queue=Login_backend_to_frontend");
=======
    // STEP 4: Redirect to login response consumer
    header("Location: rmq_web_consumer.php?queue=Login_backend_to_frontend_q5");
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
    exit;
} else {
    // If someone tries to access directly
    header("Location: login.php");
    exit;
}
?>

