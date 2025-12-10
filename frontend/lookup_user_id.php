<?php
function lookup_user_id($username) {
    $conn = new mysqli("127.0.0.1", "root", "wtf_pass", "wtf_app");

    if ($conn->connect_error) {
        return null;
    }

    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    return $row["id"] ?? null;
}
?>

