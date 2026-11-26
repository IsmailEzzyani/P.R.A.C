<?php
/**
 * Two-Factor Authentication (2FA) API
 *
 * Actions:
 *   - status          : GET  — is 2FA enabled for the current user?
 *   - enable          : POST — generate a secret + QR provisioning URI (not active yet)
 *   - confirm         : POST — verify a code from the authenticator app and activate 2FA
 *   - disable         : POST — deactivate 2FA (requires a valid current code)
 *   - verify_login    : POST — verify the 2FA code during login (called by login.php flow)
 */
require "config.php";
require "rate_limiter.php";
require_once "totp.php";

// Handle preflight OPTIONS request
if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);
enforceGlobalApiLimit($conn, getRealIp());

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["success" => false, "message" => "Authentication required"]);
    exit;
}

$user_id = $_SESSION['user_id'];
$action = sanitizeString($_GET['action'] ?? '');

// Load current 2FA state
$stmt = $conn->prepare("SELECT two_factor_enabled, two_factor_secret, email FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    echo json_encode(["success" => false, "message" => "User not found"]);
    exit;
}

/**
 * Helper: read JSON body
 */
function readJsonBody()
{
    return json_decode(file_get_contents("php://input"), true) ?: [];
}

/**
 * Helper: require POST + valid CSRF token
 */
function requirePostWithCsrf($data)
{
    if ($_SERVER["REQUEST_METHOD"] != "POST") {
        echo json_encode(["success" => false, "message" => "POST method required"]);
        exit;
    }
    if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
        echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
        exit;
    }
}

switch ($action) {

    // ── STATUS ────────────────────────────────────────────────────────
    case 'status':
        echo json_encode([
            "success" => true,
            "enabled" => (bool) $user['two_factor_enabled'],
            // Only report whether a secret is pending confirmation (never send the secret)
            "pending_setup" => (empty($user['two_factor_enabled']) && !empty($user['two_factor_secret']))
        ]);
        exit;

    // ── ENABLE (step 1: generate secret + QR, not yet active) ─────────
    case 'enable':
        $data = readJsonBody();
        requirePostWithCsrf($data);

        if (!empty($user['two_factor_enabled'])) {
            echo json_encode(["success" => false, "message" => "2FA is already enabled. Disable it first."]);
            exit;
        }

        $secret = TOTP::generateSecret();
        $uri = TOTP::getProvisioningUri($secret, $user['email']);

        // Store the pending secret (2FA stays OFF until confirmed via 'confirm')
        $stmt = $conn->prepare("UPDATE users SET two_factor_secret = ? WHERE id = ?");
        $stmt->bind_param("si", $secret, $user_id);
        $stmt->execute();
        $stmt->close();

        logAudit($conn, '2fa_setup_started', 'User generated a new 2FA secret', $user_id);

        echo json_encode([
            "success" => true,
            "message" => "Scan the QR code with your authenticator app, then confirm with a code.",
            "secret" => $secret,               // shown for manual entry
            "qr_image" => "https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=" . rawurlencode($uri),
            "otpauth_uri" => $uri,
            "app" => "Google Authenticator / Authy / 1Password"
        ]);
        exit;

    // ── CONFIRM (step 2: verify code, activate 2FA) ───────────────────
    case 'confirm':
        $data = readJsonBody();
        requirePostWithCsrf($data);

        $code = sanitizeString($data['code'] ?? '');

        if (empty($user['two_factor_secret'])) {
            echo json_encode(["success" => false, "message" => "No pending 2FA setup. Start with 'enable'."]);
            exit;
        }
        if (!TOTP::verify($user['two_factor_secret'], $code)) {
            echo json_encode(["success" => false, "message" => "Invalid code. Check your authenticator app and try again."]);
            exit;
        }

        $stmt = $conn->prepare("UPDATE users SET two_factor_enabled = TRUE, two_factor_secret = ? WHERE id = ?");
        $stmt->bind_param("si", $user['two_factor_secret'], $user_id);
        $stmt->execute();
        $stmt->close();

        logAudit($conn, '2fa_enabled', 'User enabled two-factor authentication', $user_id);

        echo json_encode([
            "success" => true,
            "message" => "Two-factor authentication is now ENABLED. You will need a code at every login."
        ]);
        exit;

    // ── DISABLE (requires a valid current code) ───────────────────────
    case 'disable':
        $data = readJsonBody();
        requirePostWithCsrf($data);

        if (empty($user['two_factor_enabled'])) {
            echo json_encode(["success" => false, "message" => "2FA is not enabled."]);
            exit;
        }

        $code = sanitizeString($data['code'] ?? '');
        if (!TOTP::verify($user['two_factor_secret'], $code)) {
            echo json_encode(["success" => false, "message" => "Invalid code. A valid authenticator code is required to disable 2FA."]);
            exit;
        }

        $stmt = $conn->prepare("UPDATE users SET two_factor_enabled = FALSE, two_factor_secret = NULL WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();

        logAudit($conn, '2fa_disabled', 'User disabled two-factor authentication', $user_id);

        echo json_encode([
            "success" => true,
            "message" => "Two-factor authentication has been disabled."
        ]);
        exit;

    // ── VERIFY LOGIN (used by login.php after password check) ─────────
    // This action is intentionally NOT exposed to arbitrary users here;
    // login.php includes totp.php directly and performs the check inside
    // its own authenticated login flow. Kept as a documented no-op to
    // make the API surface explicit.
    case 'verify_login':
        echo json_encode([
            "success" => false,
            "message" => "This endpoint is handled by login.php during the login flow."
        ]);
        exit;

    default:
        echo json_encode(["success" => false, "message" => "Invalid action"]);
}
