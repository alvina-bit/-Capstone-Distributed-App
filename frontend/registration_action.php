<?php
require_once __DIR__ . '/rpc_send.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect form data
    $formData = [
        'first_name' => $_POST['first_name'] ?? '',
        'last_name'  => $_POST['last_name'] ?? '',
        'email'      => $_POST['email'] ?? '',
        'password'   => $_POST['password'] ?? ''
    ];

    // Include type for backend clarity
    $message = [
        'type' => 'registration',
        'payload' => $formData
    ];

 //  Hash password using SHA-256 before sending
    if (!empty($formData['password'])) {
        $formData['password'] = hash('sha256', $formData['password']);
    }

    // Send message to RabbitMQ queue
    send_to_queue('Registration_frontend_to_backend_q5', $message);

    // Redirect user to confirmation page
    header("Location: registration_confirm.php");
    exit;
} else {
    // Redirect if page is accessed directly
    header("Location: registration.php");
    exit;
}
?>

