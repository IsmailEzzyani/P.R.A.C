<?php
require "config.php";
require "rate_limiter.php";
require_once "send-email.php";
// Note: session_start() removed — config.php already handles session initialisation

// ── Preflight ─────────────────────────────────────────────────────────────────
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

$data     = json_decode(file_get_contents("php://input"), true);
$clientIp = getRealIp();

// ── Rate-limit check (account farming) ───────────────────────────────────────
$rl = checkRateLimit($conn, $clientIp, 'signup');
if ($rl['blocked']) {
    sendRateLimitResponse($rl['retry_after']);
}
// ─────────────────────────────────────────────────────────────────────────────

// ── CSRF validation ───────────────────────────────────────────────────────────
if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
    echo json_encode(["success" => false, "message" => "Invalid CSRF token."]);
    exit;
}
// ─────────────────────────────────────────────────────────────────────────────

// ── Input validation ──────────────────────────────────────────────────────────
$validation = validateInput($data, [
    'full_name' => ['required' => true, 'min_length' => 2,  'max_length' => 100],
    'email'     => ['required' => true, 'type' => 'email',  'max_length' => 255],
    'username'  => ['required' => true, 'min_length' => 3,  'max_length' => 50],
    'password'  => ['required' => true, 'min_length' => 8,  'max_length' => 255],
]);

if (!empty($validation)) {
    echo json_encode(["success" => false, "message" => implode(", ", $validation)]);
    exit;
}

$full_name        = sanitizeString($data['full_name']        ?? '');
$email            = sanitizeString($data['email']            ?? '');
$username         = sanitizeString($data['username']         ?? '');
$password         = $data['password']                        ?? '';
$confirm_password = $data['confirm_password']                ?? '';

// ── Server-side password confirmation (only if the field was sent) ────────────
if (isset($data['confirm_password']) && $password !== $confirm_password) {
    echo json_encode(["success" => false, "message" => "Passwords do not match."]);
    exit;
}
// ─────────────────────────────────────────────────────────────────────────────

// ── Password strength validation ──────────────────────────────────────────────
if (!preg_match('/[A-Z]/', $password)) {
    echo json_encode(["success" => false, "message" => "Password must contain at least one uppercase letter."]);
    exit;
}
if (!preg_match('/[a-z]/', $password)) {
    echo json_encode(["success" => false, "message" => "Password must contain at least one lowercase letter."]);
    exit;
}
if (!preg_match('/[0-9]/', $password)) {
    echo json_encode(["success" => false, "message" => "Password must contain at least one number."]);
    exit;
}
if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) {
    echo json_encode(["success" => false, "message" => "Password must contain at least one special character (!@#$%^&*)."]);
    exit;
}
// ─────────────────────────────────────────────────────────────────────────────

// ── Username format: letters, numbers and underscores only ────────────────────
if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
    echo json_encode(["success" => false, "message" => "Username may only contain letters, numbers, and underscores."]);
    exit;
}
// ─────────────────────────────────────────────────────────────────────────────

// ── Duplicate email / username check ───────────────────────────────────────────────
$check = $conn->prepare("SELECT id, email, username FROM users WHERE email = ? OR username = ? LIMIT 1");
if (!$check) {
    echo json_encode(["success" => false, "message" => "Database error."]);
    exit;
}
$check->bind_param("ss", $email, $username);
$check->execute();
$existing = $check->get_result()->fetch_assoc();
$check->close();

if ($existing) {
    // Generic message to prevent user enumeration
    echo json_encode(["success" => false, "message" => "An account with these details already exists."]);
    exit;
}
// ─────────────────────────────────────────────────────────────────────────────

// ── MX record check — verify the email domain can receive mail ────────────────
$domain = substr(strrchr($email, "@"), 1);
if (!checkdnsrr($domain, "MX")) {
    echo json_encode(["success" => false, "message" => "The email domain does not exist or cannot receive emails."]);
    exit;
}
// ─────────────────────────────────────────────────────────────────────────────

// ── Hash password (explicit BCRYPT) ──────────────────────────────────────────
$hashed_password = password_hash($password, PASSWORD_BCRYPT);

// ── 6-digit verification code (CODE|UNIX_EXPIRY, no schema change needed) ────
$verification_code  = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$verification_token = $verification_code . '|' . (time() + 300); // 5 min

// ── Generate unique 24-digit RIB ──────────────────────────────────────────────
$rib_assigned = false;
$rib = "";
while (!$rib_assigned) {
    $bank    = "001";
    $branch  = "0001";
    $account = "";
    for ($i = 0; $i < 15; $i++) {
        $account .= mt_rand(0, 9);
    }
    $check_digits = str_pad(mt_rand(0, 99), 2, "0", STR_PAD_LEFT);
    $rib = "{$bank}{$branch}{$account}{$check_digits}";

    $rib_check = $conn->prepare("SELECT id FROM users WHERE rib = ?");
    if ($rib_check) {
        $rib_check->bind_param("s", $rib);
        $rib_check->execute();
        if ($rib_check->get_result()->num_rows === 0) {
            $rib_assigned = true;
        }
        $rib_check->close();
    } else {
        echo json_encode(["success" => false, "message" => "Database error."]);
        exit;
    }
}
// ─────────────────────────────────────────────────────────────────────────────

// ── Insert new user (unverified, zero wallet balances) ────────────────────────
$insert = $conn->prepare(
    "INSERT INTO users (full_name, email, username, password, wallet_usd, wallet_eur, wallet_gbp, is_verified, verification_token, rib)
     VALUES (?, ?, ?, ?, 0.00, 0.00, 0.00, 0, ?, ?)"
);
if (!$insert) {
    echo json_encode(["success" => false, "message" => "Database error. Please try again."]);
    exit;
}
$insert->bind_param("ssssss", $full_name, $email, $username, $hashed_password, $verification_token, $rib);

if (!$insert->execute()) {
    // ── Race-condition: concurrent request already inserted this email/username ─
    if ($conn->errno === 1062) {
        echo json_encode(["success" => false, "message" => "Email or username is already registered."]);
    } else {
        $rl = recordFailedAttempt($conn, $clientIp, 'signup');
        if ($rl['blocked']) {
            $insert->close();
            sendRateLimitResponse($rl['retry_after']);
        }
        echo json_encode(["success" => false, "message" => "Could not create account. Please try again."]);
    }
    $insert->close();
    exit;
}

$insert->close();

// ── Successful insert: reset rate-limit counter ───────────────────────────────
resetAttempts($conn, $clientIp, 'signup');
// ─────────────────────────────────────────────────────────────────────────────

// ── Build and send verification email ────────────────────────────────────────
$subject  = "Welcome to PRAC — Your verification code";
$htmlBody = "
<!DOCTYPE html>
<html lang='en'>
<head>
  <meta charset='UTF-8'>
  <meta name='viewport' content='width=device-width, initial-scale=1.0'>
  <title>Verify your PRAC account</title>
</head>
<body style='margin:0;padding:0;background:#0f0f1a;font-family:\"Segoe UI\",Tahoma,Geneva,Verdana,sans-serif;'>
  <table width='100%' cellpadding='0' cellspacing='0' style='background:#0f0f1a;padding:40px 20px;'>
    <tr>
      <td align='center'>
        <table width='100%' cellpadding='0' cellspacing='0'
               style='max-width:540px;background:#1a1a2e;border-radius:16px;overflow:hidden;
                      box-shadow:0 8px 32px rgba(0,0,0,0.4);'>

          <!-- Header -->
          <tr>
            <td style='background:linear-gradient(135deg,#667eea,#764ba2);padding:36px 40px;text-align:center;'>
              <div style='display:inline-block;width:52px;height:52px;background:rgba(255,255,255,0.15);
                          border-radius:14px;line-height:52px;font-size:26px;font-weight:800;color:#fff;
                          margin-bottom:12px;'>P</div>
              <h1 style='margin:0;color:#fff;font-size:24px;font-weight:700;letter-spacing:-0.5px;'>PRAC</h1>
            </td>
          </tr>

          <!-- Body -->
          <tr>
            <td style='padding:40px 40px 32px;'>
              <h2 style='margin:0 0 8px;color:#f0f0ff;font-size:20px;font-weight:600;'>
                Verify your email address
              </h2>
              <p style='margin:0 0 24px;color:#9ca3af;font-size:15px;line-height:1.6;'>
                Hi <strong style='color:#c4b5fd;'>{$full_name}</strong>, welcome to PRAC!<br>
                Enter the 6-digit code below to confirm your email and activate your account.
                The code expires in <strong style='color:#c4b5fd;'>5 minutes</strong>.
              </p>

              <!-- Code block -->
              <table width='100%' cellpadding='0' cellspacing='0'>
                <tr>
                  <td align='center' style='padding:8px 0 28px;'>
                    <div style='display:inline-block;background:rgba(155,89,245,0.12);
                                border:2px solid rgba(155,89,245,0.5);border-radius:16px;
                                padding:24px 40px;text-align:center;'>
                      <div style='font-size:11px;text-transform:uppercase;letter-spacing:2px;
                                  color:#aaa;margin-bottom:12px;'>Your verification code</div>
                      <div style='font-family:monospace;font-size:42px;font-weight:900;
                                  letter-spacing:10px;color:#9b59f5;'>{$verification_code}</div>
                    </div>
                  </td>
                </tr>
              </table>

              <hr style='border:none;border-top:1px solid #2d2d44;margin:0 0 24px;'>

              <!-- RIB section -->
              <h3 style='margin:0 0 8px;color:#9b59f5;font-size:15px;'>&#127974; Your 24-Digit Bank RIB</h3>
              <p style='margin:0 0 12px;color:#9ca3af;font-size:14px;'>
                Your unique identifier for receiving transfers at PRAC:
              </p>
              <div style='background:rgba(155,89,245,0.10);border:1px solid rgba(155,89,245,0.3);
                          border-radius:12px;padding:18px 22px;margin-bottom:16px;'>
                <div style='font-size:11px;text-transform:uppercase;letter-spacing:1px;
                            color:#aaa;margin-bottom:8px;'>Numeric RIB</div>
                <div style='font-family:monospace;font-size:20px;font-weight:700;
                            letter-spacing:2px;color:#9b59f5;'>{$rib}</div>
              </div>
              <p style='margin:0 0 28px;color:#6b7280;font-size:13px;line-height:1.6;'>
                Share this RIB along with your username
                (<strong style='color:#9ca3af;'>@{$username}</strong>)
                so others can send you money securely.
                Find it anytime in <strong style='color:#9ca3af;'>Settings &rarr; My RIB</strong>.
              </p>

              <p style='margin:0;color:#4b5563;font-size:12px;line-height:1.6;'>
                If you did not create a PRAC account, you can safely ignore this email.
              </p>
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style='background:#12122a;padding:20px 40px;text-align:center;'>
              <p style='margin:0;color:#374151;font-size:12px;'>
                &copy; " . date('Y') . " PRAC &mdash; All rights reserved.
              </p>
            </td>
          </tr>

        </table>
      </td>
    </tr>
  </table>
</body>
</html>
";

$textBody = "Hi {$full_name},\n\n"
          . "Welcome to PRAC! Your 6-digit verification code is:\n\n"
          . "  {$verification_code}\n\n"
          . "It expires in 5 minutes.\n\n"
          . "Your RIB: {$rib}\n\n"
          . "If you did not sign up, please ignore this email.\n\n"
          . "— PRAC Support";

$email_result = sendEmail($email, $subject, $htmlBody, $textBody);

if (!$email_result['success']) {
    error_log("Verification email failed for {$email} — " . ($email_result['debug'] ?? ''));
}

// ── Respond ───────────────────────────────────────────────────────────────────
$message = $email_result['success']
    ? "Account created! Please check your email for your verification code."
    : "Account created, but we couldn't send the verification email. Please use 'Resend code' on the next page.";

echo json_encode([
    "success"              => true,
    "message"              => $message,
    "require_verification" => true,
    "email"                => $email,   // used by frontend to redirect to verify page
]);