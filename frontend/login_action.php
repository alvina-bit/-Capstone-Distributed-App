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
    // Collect form data
    $formData = [
        'username' => $_POST['username'] ?? '',
        'email'    => $_POST['email'] ?? '',
        'password' => $_POST['password'] ?? ''
    ];

    // ✅ Send login request to RabbitMQ
    send_to_queue("Login_frontend_to_backend", [
        "type"    => "login",
        "payload" => $formData
    ]);

    // ✅ Immediately go to consumer that handles backend response
    header("Location: rmq_web_consumer.php?queue=Login_backend_to_frontend");
    exit;
} else {
    // If someone tries to access directly
    header("Location: login.php");
    exit;
}
?>

