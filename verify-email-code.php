<?php
require "config.php";
require "rate_limiter.php";

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "Invalid request method"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

// ── Rate-limit check (prevent brute-force on the code) ────────────
$clientIp = getRealIp();
$rl = checkRateLimit($conn, $clientIp, 'login'); // reuse login bucket
if ($rl['blocked']) {
    sendRateLimitResponse($rl['retry_after']);
}
// ──────────────────────────────────────────────────────────────────

// CSRF check
if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
    echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
    exit;
}

$email = sanitizeString($data['email'] ?? '');
$code  = trim($data['code'] ?? '');

if (empty($email) || empty($code)) {
    echo json_encode(["success" => false, "message" => "Email and code are required"]);
    exit;
}

// Only allow exactly 6 digits
if (!preg_match('/^\d{6}$/', $code)) {
    echo json_encode(["success" => false, "message" => "Invalid code format"]);
    exit;
}

// Fetch user
$stmt = $conn->prepare("SELECT id, is_verified, verification_token FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // Don't reveal whether the email exists
    echo json_encode(["success" => false, "message" => "Invalid code or email"]);
    $stmt->close();
    exit;
}

$user = $result->fetch_assoc();
$stmt->close();

if ($user['is_verified']) {
    echo json_encode(["success" => false, "message" => "This account is already verified. Please log in."]);
    exit;
}

// Parse token field: "CODE|UNIX_EXPIRY"
$tokenField = $user['verification_token'] ?? '';
$parts = explode('|', $tokenField);

if (count($parts) !== 2) {
    echo json_encode(["success" => false, "message" => "No verification code found. Please sign up again."]);
    exit;
}

[$storedCode, $expiry] = $parts;

// Check expiry
if (time() > (int)$expiry) {
    echo json_encode(["success" => false, "message" => "Code has expired. Please request a new one.", "expired" => true]);
    exit;
}

// Constant-time comparison
if (!hash_equals($storedCode, $code)) {
    recordFailedAttempt($conn, $clientIp, 'login');
    echo json_encode(["success" => false, "message" => "Incorrect code. Please try again."]);
    exit;
}

// ── Code is valid — mark user as verified ────────────────────────
$update = $conn->prepare("UPDATE users SET is_verified = 1, verification_token = NULL WHERE id = ?");
$update->bind_param("i", $user['id']);

if ($update->execute()) {
    resetAttempts($conn, $clientIp, 'login');
    echo json_encode([
        "success" => true,
        "message" => "Email verified! You can now log in."
    ]);
} else {
    echo json_encode(["success" => false, "message" => "Database error. Please try again."]);
}

$update->close();
