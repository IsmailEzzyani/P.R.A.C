<?php
require "config.php";

if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(["success" => false, "message" => "Not logged in"]);
    exit;
}

echo json_encode([
    "success" => true,
    "user_id" => $_SESSION['user_id'],
    "username" => $_SESSION['username'] ?? '',
    "is_admin" => $_SESSION['is_admin'] ?? false
]);