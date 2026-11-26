<?php
/**
 * Forgot Password API - Request password reset
 */
require "config.php";
require "rate_limiter.php";
require "send-email.php"; // Email helper with SMTP support


// Handle preflight OPTIONS request
if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $data = json_decode(file_get_contents("php://input"), true);

    $clientIp = getRealIp();

    // ── Rate-limit check ──────────────────────────────────────────
    $rl = checkRateLimit($conn, $clientIp, 'forgot_password');
    if ($rl['blocked']) {
        sendRateLimitResponse($rl['retry_after']);
    }
    // ─────────────────────────────────────────────────────────────

    // Validate CSRF Token
    if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
        echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
        exit;
    }

    // Validate input
    $validation = validateInput($data, [
        'email' => ['required' => true, 'type' => 'email']
    ]);

    if (!empty($validation)) {
        echo json_encode(["success" => false, "message" => implode(", ", $validation)]);
        exit;
    }

    $email = sanitizeString($data['email']);

    // Check if user exists
    $stmt = $conn->prepare("SELECT id, username, email FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    // Successful parsing of the endpoint but keep checking if they are spaming
    $rl = recordFailedAttempt($conn, $clientIp, 'forgot_password');
    if ($rl['blocked']) {
        $stmt->close();
        sendRateLimitResponse($rl['retry_after']);
    }

    // Always return success message (security best practice - don't reveal if email exists)
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $user_id = $user['id'];

        // Generate unique 6-digit code
        $is_unique = false;
        $max_attempts = 10;
        $attempts = 0;
        $token = "";

        while (!$is_unique && $attempts < $max_attempts) {
            $token = sprintf("%06d", random_int(100000, 999999));
            $check_stmt = $conn->prepare("SELECT id FROM password_reset_tokens WHERE token = ? AND used = FALSE");
            $check_stmt->bind_param("s", $token);
            $check_stmt->execute();
            if ($check_stmt->get_result()->num_rows === 0) {
                $is_unique = true;
            }
            $check_stmt->close();
            $attempts++;
        }

        $expires_at = date('Y-m-d H:i:s', strtotime('+15 minutes')); // Code valid for 15 minutes

        // Invalidate any existing tokens for this user
        $invalidate_stmt = $conn->prepare("UPDATE password_reset_tokens SET used = TRUE WHERE user_id = ? AND used = FALSE");
        $invalidate_stmt->bind_param("i", $user_id);
        $invalidate_stmt->execute();
        $invalidate_stmt->close();

        // Insert new token
        $token_stmt = $conn->prepare("INSERT INTO password_reset_tokens (user_id, token, expires_at) VALUES (?, ?, ?)");
        $token_stmt->bind_param("iss", $user_id, $token, $expires_at);

        if ($token_stmt->execute()) {

            // Create HTML email
            $htmlBody = "
<!DOCTYPE html>
<html>

<head>
    <meta charset='UTF-8'>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
        }

        .container {
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
            border-radius: 10px 10px 0 0;
        }

        .content {
            background: #f8f9fa;
            padding: 30px;
            border-radius: 0 0 10px 10px;
        }

        .button {
            display: inline-block;
            padding: 15px 30px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            border-radius: 5px;
            margin: 20px 0;
        }

        .footer {
            text-align: center;
            color: #666;
            font-size: 12px;
            margin-top: 20px;
        }
    </style>
</head>

<body>
    <div class='container'>
        <div class='header'>
            <h1>PRAC - Reset Your Password</h1>
        </div>
        <div class='content'>
            <p>Hi there,</p>
            <p>We received a request to reset your password. Use the verification code below to create a new password:</p>
            <div style='text-align: center; margin: 30px 0;'>
                <div style='display: inline-block; padding: 15px 30px; background: #e0e7ff; letter-spacing: 8px; font-size: 28px; font-weight: bold; color: #4f46e5; border-radius: 8px;'>$token</div>
            </div>
            <p><strong>This code expires in 15 minutes.</strong></p>
            <p>If you didn't request a password reset, you can safely ignore this email. Your password will not be
                changed.</p>
        </div>
        <div class='footer'>
            <p>© " . date('Y') . " PRAC. All rights reserved.</p>
        </div>
    </div>
</body>

</html>
";

            // Plain text version
            $textBody = "Hi there,\n\nWe received a request to reset your password.\n\nYour verification code is: $token\n\nThis code expires in 15 minutes.\n\nIf you didn't request this, please ignore this email.\n\n© " .
                date('Y') . " PRAC";

            // Send email using new helper
            $emailResult = sendEmail($email, "Reset your password - PRAC", $htmlBody, $textBody);

            // Log the reset request
            if (getenv('APP_ENV') === 'development') {
                error_log("Password reset requested for: $email");
                error_log("Reset code: $token");
                error_log("Email send status: " . ($emailResult['success'] ? "SUCCESS" : "FAILED"));
                if (!$emailResult['success']) {
                    error_log("Email error: " . $emailResult['debug']);
                }
            }

            echo json_encode([
                "success" => true,
                "message" => "If an account exists with this email, a password reset link has been sent.",
                // In development, include debug info
                "dev_reset_code" => (getenv('APP_ENV') === 'development') ? $token : null,
                "dev_email_status" => (getenv('APP_ENV') === 'development') ? $emailResult : null
            ]);
        } else {
            echo json_encode(["success" => false, "message" => "Error generating reset token"]);
        }

        $token_stmt->close();
    } else {
        // User doesn't exist, but return success anyway (security)
        echo json_encode([
            "success" => true,
            "message" => "If an account exists with this email, a password reset link has been sent."
        ]);
    }

    $stmt->close();
} else {
    echo json_encode(["success" => false, "message" => "POST method required"]);
}
?>