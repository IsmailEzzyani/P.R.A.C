<?php
require "config.php";
require "rate_limiter.php";
require_once "send-email.php";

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

// ── Rate-limit: max 3 resends per 10 minutes per IP ───────────────
$clientIp = getRealIp();
$rl = checkRateLimit($conn, $clientIp, 'signup'); // reuse signup bucket
if ($rl['blocked']) {
    sendRateLimitResponse($rl['retry_after']);
}
// ──────────────────────────────────────────────────────────────────

// CSRF
if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
    echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
    exit;
}

$email = sanitizeString($data['email'] ?? '');

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(["success" => false, "message" => "A valid email is required"]);
    exit;
}

// Fetch user
$stmt = $conn->prepare("SELECT id, full_name, username, is_verified FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // Don't reveal whether the email exists
    echo json_encode(["success" => true, "message" => "If this email is registered you will receive a new code."]);
    $stmt->close();
    exit;
}

$user = $result->fetch_assoc();
$stmt->close();

if ($user['is_verified']) {
    echo json_encode(["success" => false, "message" => "This account is already verified. Please log in."]);
    exit;
}

// Generate fresh 6-digit code with 15-minute expiry
$new_code  = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$new_token = $new_code . '|' . (time() + 300); // 5 min

$upd = $conn->prepare("UPDATE users SET verification_token = ? WHERE id = ?");
$upd->bind_param("si", $new_token, $user['id']);

if (!$upd->execute()) {
    echo json_encode(["success" => false, "message" => "Database error. Please try again."]);
    $upd->close();
    exit;
}
$upd->close();

// Send email with new code
$full_name = $user['full_name'];
$username  = $user['username'];

$subject = "PRAC — Your new verification code";
$htmlBody = "
    <div style='font-family:Arial,sans-serif;max-width:600px;margin:0 auto;background:#0f0f1a;color:#e0e0e0;border-radius:16px;padding:36px;'>
    <div style='font-size:28px;font-weight:800;margin-bottom:4px;'>PRAC</div>
    <h2 style='color:#9b59f5;margin-bottom:8px;'>New verification code</h2>
    <p>Hi <strong>{$full_name}</strong>, here is your new code.</p>
    <p>Enter it on the verification page. It expires in <strong>5 minutes</strong>.</p>
    <div style='text-align:center;margin:32px 0;'>
        <div style='display:inline-block;background:rgba(155,89,245,0.12);border:2px solid rgba(155,89,245,0.5);border-radius:16px;padding:24px 40px;'>
            <div style='font-size:11px;text-transform:uppercase;letter-spacing:2px;color:#aaa;margin-bottom:12px;'>Your verification code</div>
            <div style='font-family:monospace;font-size:42px;font-weight:900;letter-spacing:10px;color:#9b59f5;'>{$new_code}</div>
        </div>
    </div>
    <p style='font-size:12px;color:#666;margin-top:28px;'>If you did not request this, please ignore this email.</p>
    </div>
";

$email_result = sendEmail($email, $subject, $htmlBody);

echo json_encode([
    "success" => true,
    "message" => "A new verification code has been sent to your email."
]);
