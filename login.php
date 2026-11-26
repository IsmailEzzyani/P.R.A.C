<?php
error_reporting(0);
ini_set('display_errors', 0);
ob_start();

require "config.php";
require "rate_limiter.php";
// session_start(); // Removed: Already started in config.php

// Handle preflight OPTIONS request
if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);
require_once "totp.php";

// ============================================================================
// STEP 2 OF LOGIN: Verify Two-Factor Authentication (2FA) code
// If login.php is called with ?step=verify_2fa, the password was already
// verified and a pending-2FA session exists. We only check the TOTP code.
// ============================================================================
if (isset($_GET['step']) && $_GET['step'] === 'verify_2fa') {
    if ($_SERVER["REQUEST_METHOD"] != "POST") {
        echo json_encode(["success" => false, "message" => "POST method required"]);
        exit;
    }

    // A pending 2FA session must exist (set after successful password check)
    if (empty($_SESSION['pending_2fa_user_id'])) {
        echo json_encode(["success" => false, "message" => "No 2FA verification in progress. Please log in again."]);
        exit;
    }

    // Expire pending 2FA sessions after 5 minutes
    if (empty($_SESSION['pending_2fa_expires']) || time() > $_SESSION['pending_2fa_expires']) {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_expires']);
        echo json_encode(["success" => false, "message" => "2FA verification expired. Please log in again."]);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);
    $pending_user_id = (int) $_SESSION['pending_2fa_user_id'];

    // Rate-limit 2FA attempts per IP (brute-force protection)
    $rl = checkRateLimit($conn, getRealIp(), 'login');
    if ($rl['blocked']) {
        sendRateLimitResponse($rl['retry_after']);
    }

    $code = sanitizeString($data['code'] ?? '');

    // Fetch the stored secret and user record
    $stmt = $conn->prepare(
        "SELECT id, username, email, full_name, is_admin, wallet_usd, wallet_eur, wallet_gbp, rib, two_factor_secret
         FROM users WHERE id = ? AND two_factor_enabled = TRUE"
    );
    $stmt->bind_param("i", $pending_user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user || !TOTP::verify($user['two_factor_secret'], $code)) {
        $rl = recordFailedAttempt($conn, getRealIp(), 'login');
        if ($rl['blocked']) {
            unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_expires']);
            sendRateLimitResponse($rl['retry_after']);
        }
        echo json_encode(["success" => false, "requires_2fa" => true, "message" => "Invalid authentication code. Please try again."]);
        exit;
    }

    // ── 2FA verified: complete the login ────────────────────────────
    resetAttempts($conn, getRealIp(), 'login');
    unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_expires']);

    $_SESSION["user_id"] = $user["id"];
    $_SESSION["username"] = $user["username"];
    $_SESSION["email"] = $user["email"];
    $_SESSION["full_name"] = $user["full_name"];
    $_SESSION["is_admin"] = (bool) $user["is_admin"];

    logAudit($conn, 'login_2fa_success', 'User completed 2FA login', $user["id"]);

    echo json_encode([
        "success" => true,
        "message" => "Login successful",
        "user" => [
            "id" => (int) $user["id"],
            "username" => $user["username"],
            "email" => $user["email"],
            "full_name" => $user["full_name"],
            "is_admin" => (bool) $user["is_admin"],
            "wallet_usd" => (float) $user["wallet_usd"],
            "wallet_eur" => (float) $user["wallet_eur"],
            "wallet_gbp" => (float) $user["wallet_gbp"],
            "rib" => $user["rib"]
        ]
    ]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $data = json_decode(file_get_contents("php://input"), true);

    $clientIp = getRealIp();

    // ── Rate-limit check ──────────────────────────────────────────
    $rl = checkRateLimit($conn, $clientIp, 'login');
    if ($rl['blocked']) {
        sendRateLimitResponse($rl['retry_after']);
    }
    // ─────────────────────────────────────────────────────────────

    // Validate CSRF Token
    if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
        echo json_encode(["success" => false, "message" => "Invalid CSRF token."]);
        exit;
    }

    // Validate input
    $validation = validateInput($data, [
        'email' => ['required' => true],
        'password' => ['required' => true, 'min_length' => 6]
    ]);

    if (!empty($validation)) {
        echo json_encode(["success" => false, "message" => implode(", ", $validation)]);
        exit;
    }

    $email = sanitizeString($data["email"] ?? '');
    $password = $data["password"] ?? '';

    // Use prepared statement to prevent SQL injection
    // Check if it's email or username
    if (strpos($email, '@') !== false) {
        $stmt = $conn->prepare("SELECT id, username, email, full_name, password, is_admin, wallet_usd, wallet_eur, wallet_gbp, is_verified, rib, two_factor_enabled FROM users WHERE email = ?");
    } else {
        $stmt = $conn->prepare("SELECT id, username, email, full_name, password, is_admin, wallet_usd, wallet_eur, wallet_gbp, is_verified, rib, two_factor_enabled FROM users WHERE username = ?");
    }

    if (!$stmt) {
        echo json_encode(["success" => false, "message" => "Database error"]);
        exit;
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();

        // Verify password
        if (password_verify($password, $user["password"])) {
            // Check verification status
            if (isset($user['is_verified']) && $user['is_verified'] == 0) {
                // Record as a soft failure (don't reset counter, but don't count
                // against unverified users — just inform them)
                echo json_encode(["success" => false, "message" => "Please verify your email address before logging in."]);
                $stmt->close();
                exit;
            }

            // ── Successful login: clear rate-limit counter ────────────
            resetAttempts($conn, $clientIp, 'login');
            // ─────────────────────────────────────────────────────────

            // ── Two-Factor Authentication: pause login if 2FA enabled ──
            if (!empty($user['two_factor_enabled'])) {
                // Regenerate session ID to prevent fixation, then store a
                // short-lived "pending" marker instead of the full session.
                session_regenerate_id(true);
                $_SESSION['pending_2fa_user_id'] = $user['id'];
                $_SESSION['pending_2fa_expires'] = time() + 300; // 5 minutes

                logAudit($conn, 'login_2fa_challenge', 'Password OK, 2FA code required', $user['id']);

                echo json_encode([
                    "success" => false,
                    "requires_2fa" => true,
                    "message" => "Two-factor authentication enabled. Enter the 6-digit code from your authenticator app."
                ]);
                $stmt->close();
                exit;
            }
            // ─────────────────────────────────────────────────────────

            $_SESSION["user_id"] = $user["id"];
            $_SESSION["username"] = $user["username"];
            $_SESSION["email"] = $user["email"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["is_admin"] = (bool) $user["is_admin"];

            // Return user data for frontend
            echo json_encode([
                "success" => true,
                "message" => "Login successful",
                "user" => [
                    "id" => (int) $user["id"],
                    "username" => $user["username"],
                    "email" => $user["email"],
                    "full_name" => $user["full_name"],
                    "is_admin" => (bool) $user["is_admin"],
                    "wallet_usd" => (float) $user["wallet_usd"],
                    "wallet_eur" => (float) $user["wallet_eur"],
                    "wallet_gbp" => (float) $user["wallet_gbp"],
                    "rib" => $user["rib"]
                ]
            ]);
        } else {
            // ── Wrong password: record failed attempt ─────────────────
            $rl = recordFailedAttempt($conn, $clientIp, 'login');
            if ($rl['blocked']) {
                $stmt->close();
                sendRateLimitResponse($rl['retry_after']);
            }
            // ─────────────────────────────────────────────────────────
            $remaining = RATE_LIMIT_MAX_ATTEMPTS - $rl['attempts'];
            $extra = $remaining > 0
                ? " You have {$remaining} attempt(s) remaining."
                : "";
            echo json_encode(["success" => false, "message" => "Invalid email or password." . $extra]);
        }
    } else {
        // Don't reveal if user exists or not (security best practice)
        // Still count as a failed attempt to deter user enumeration via timing
        $rl = recordFailedAttempt($conn, $clientIp, 'login');
        if ($rl['blocked']) {
            $stmt->close();
            sendRateLimitResponse($rl['retry_after']);
        }
        $remaining = RATE_LIMIT_MAX_ATTEMPTS - $rl['attempts'];
        $extra = $remaining > 0
            ? " You have {$remaining} attempt(s) remaining."
            : "";
        echo json_encode(["success" => false, "message" => "Invalid email or password." . $extra]);
    }

    $stmt->close();
} else {
    echo json_encode(["success" => false, "message" => "Invalid request method"]);
}
?>