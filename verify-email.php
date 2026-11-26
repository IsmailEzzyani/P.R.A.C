<?php
require "config.php";

$token = $_GET['token'] ?? '';

if (empty($token)) {
    die("Invalid token");
}

// Find user with this token
$stmt = $conn->prepare("SELECT id FROM users WHERE verification_token = ?");
$stmt->bind_param("s", $token);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $user = $result->fetch_assoc();
    $user_id = $user['id'];

    // Verify user
    $update_stmt = $conn->prepare("UPDATE users SET is_verified = 1, verification_token = NULL WHERE id = ?");
    $update_stmt->bind_param("i", $user_id);

    if ($update_stmt->execute()) {
        // Redirect to login with success message
        header("Location: login.html?verified=true");
        exit;
    } else {
        die("Error verifying account");
    }
} else {
    die("Invalid or expired token");
}
?>