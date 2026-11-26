<?php
require "config.php";
// session_start(); // Removed: Already started in config.php

// Handle preflight OPTIONS request
if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);

// Generate token if not exists
$token = generateCsrfToken();

echo json_encode([
    "success" => true,
    "csrf_token" => $token
]);
?>