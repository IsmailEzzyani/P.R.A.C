<?php
require "config.php";
require "rate_limiter.php";

// Handle preflight OPTIONS request
if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);
header('Content-Type: application/json');

// GET request validation is omitted since verification code is submitted via POST.
// POST Request: Reset Password
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $data = json_decode(file_get_contents("php://input"), true);

    $clientIp = getRealIp();

    // ── Rate-limit check ──────────────────────────────────────────
    $rl = checkRateLimit($conn, $clientIp, 'reset_password');
    if ($rl['blocked']) {
        sendRateLimitResponse($rl['retry_after']);
    }
    // ─────────────────────────────────────────────────────────────

    // Validate CSRF Token
    if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
        echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
        exit;
    }

    $token = $data['token'] ?? '';
    $password = $data['password'] ?? '';

    if (empty($token) || empty($password)) {
        echo json_encode(["success" => false, "message" => "Missing required fields"]);
        exit;
    }

    // Validate password strength
    if (strlen($password) < 8) {
        echo json_encode(["success" => false, "message" => "Password must be at least 8 characters"]);
        exit;
    }

    // Verify token again
    $stmt = $conn->prepare("SELECT id, user_id, expires_at, used FROM password_reset_tokens WHERE token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $rl = recordFailedAttempt($conn, $clientIp, 'reset_password');
        if ($rl['blocked']) {
            $stmt->close();
            sendRateLimitResponse($rl['retry_after']);
        }
        echo json_encode(["success" => false, "message" => "Invalid verification code"]);
        exit;
    }

    $resetToken = $result->fetch_assoc();

    if ($resetToken['used']) {
        $rl = recordFailedAttempt($conn, $clientIp, 'reset_password');
        if ($rl['blocked']) {
            $stmt->close();
            sendRateLimitResponse($rl['retry_after']);
        }
        echo json_encode(["success" => false, "message" => "This verification code has already been used"]);
        exit;
    }

    if (strtotime($resetToken['expires_at']) < time()) {
        $rl = recordFailedAttempt($conn, $clientIp, 'reset_password');
        if ($rl['blocked']) {
            $stmt->close();
            sendRateLimitResponse($rl['retry_after']);
        }
        echo json_encode(["success" => false, "message" => "This verification code has expired"]);
        exit;
    }

    // Hash new password
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    // Start transaction
    $conn->begin_transaction();

    try {
        // Update user password
        $updateUser = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $updateUser->bind_param("si", $hashedPassword, $resetToken['user_id']);
        $updateUser->execute();

        // Mark token as used
        $updateToken = $conn->prepare("UPDATE password_reset_tokens SET used = 1 WHERE id = ?");
        $updateToken->bind_param("i", $resetToken['id']);
        $updateToken->execute();

        $conn->commit();

        // ── Successful reset: clear rate-limit counter ────────────
        resetAttempts($conn, $clientIp, 'reset_password');
        // ─────────────────────────────────────────────────────────

        echo json_encode(["success" => true, "message" => "Password has been reset successfully"]);
    } catch (Exception $e) {
        $conn->rollback();
        error_log("Password reset error: " . $e->getMessage());
        echo json_encode(["success" => false, "message" => "An error occurred. Please try again."]);
    }
    exit;
}

// Method not allowed
http_response_code(405);
echo json_encode(["success" => false, "message" => "Method not allowed"]);
?>