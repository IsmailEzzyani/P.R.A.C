<?php
// config.php - SECURE VERSION

// ============================================
// SECURITY SETTINGS
// ============================================

// Environment detection
$environment = getenv('APP_ENV') ?: 'development';

// Force HTTPS in production
if ($environment === 'production') {
    if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
        header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
        exit;
    }
    // HSTS header - tell browsers to only connect via HTTPS for 1 year
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// Disable X-Powered-By header
header_remove('X-Powered-By');

// Add security headers
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Error reporting based on environment
if ($environment === 'production') {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
    ini_set('log_errors', 1);
    ini_set('error_log', __DIR__ . '/logs/php-errors.log');
} else {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
}

ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
ini_set('session.cookie_samesite', 'Strict');

// Regenerate session ID frequently
ini_set('session.use_strict_mode', 1);
ini_set('session.gc_maxlifetime', 86400); // 24 hours
ini_set('session.cookie_lifetime', 86400);

// ============================================
// DATABASE CONFIGURATION (.env RECOMMENDED)
// ============================================

// Load from .env file if exists
$env_path = __DIR__ . '/.env';
if (file_exists($env_path)) {
    $lines = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || strpos($line, '#') === 0 || strpos($line, '=') === false)
            continue; // Skip empty, comments, or lines without '='
        list($key, $value) = explode('=', $line, 2);
        putenv(trim($key) . '=' . trim($value));
    }
}

// Load from .env.StripeCle file if exists
$stripe_env_path = __DIR__ . '/.env.StripeCle';
if (file_exists($stripe_env_path)) {
    $lines = file($stripe_env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || strpos($line, '#') === 0 || strpos($line, '=') === false)
            continue; // Skip empty, comments, or lines without '='
        list($key, $value) = explode('=', $line, 2);
        // Clean the key from any trailing/leading whitespaces especially when reading from custom .env files
        putenv(trim($key) . '=' . trim($value));
    }
}

// Database configuration - can be overridden by environment variables
$servername = getenv('DB_HOST') ?: "127.0.0.1";
$username = getenv('DB_USER') ?: "root";
$password = getenv('DB_PASS') ?: "";
$dbname = getenv('DB_NAME') ?: "prac";
$port = getenv('DB_PORT') ?: 3306;

// Email Configuration
define('MAIL_FROM', 'no-reply@prac.com');
define('MAIL_FROM_NAME', 'PRAC Support');

// CORS configuration
$allowed_origins = [
    'http://localhost',
    'http://localhost:8080',
    'http://127.0.0.1',
    'http://127.0.0.1:8080',
    'http://prac-siteweb-copy.test',
    'http://prac-siteweb-copy.loc'
];

// Get current origin for development
$current_origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (!in_array($current_origin, $allowed_origins) && !empty($current_origin)) {
    $allowed_origins[] = $current_origin;
}

// Add production domain here
if ($environment === 'production') {
    // $allowed_origins = ['https://yourdomain.com']; // Restrict to your domain
    $allowed_origins = [];
}

// ============================================
// DATABASE CONNECTION
// ============================================

// Create connection using MySQLi (Object-Oriented)
$conn = new mysqli($servername, $username, $password, $dbname, $port);

// Check the connection
if ($conn->connect_error) {
    // Always return JSON for API endpoints
    header('Content-Type: application/json');
    die(json_encode(["success" => false, "message" => "Database connection failed: " . $conn->connect_error]));
}

// Set charset to utf8mb4 for proper encoding
$conn->set_charset("utf8mb4");

// ============================================
// HELPER FUNCTIONS
// ============================================

/**
 * Set CORS headers securely
 */
function setCorsHeaders($allowed_origins)
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $is_production = getenv('APP_ENV') === 'production';

    // In production, only allow explicitly listed origins
    if ($is_production) {
        if (in_array($origin, $allowed_origins)) {
            header("Access-Control-Allow-Origin: $origin");
        } else {
            http_response_code(403);
            exit;
        }
    } else {
        // In development, allow current origin (required for credentials support)
        if (!empty($origin)) {
            header("Access-Control-Allow-Origin: $origin");
        }
    }

    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
    header("Access-Control-Allow-Credentials: true");
    header("Content-Type: application/json");
}

/**
 * Generate CSRF token
 */
function generateCsrfToken()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token
 */
function validateCsrfToken($token)
{
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        return false;
    }
    return true;
}

/**
 * Secure input validation
 */
function validateInput($data, $rules)
{
    $errors = [];
    foreach ($rules as $field => $rule) {
        $value = $data[$field] ?? null;

        if (isset($rule['required']) && $rule['required'] && empty($value)) {
            $errors[$field] = ucfirst($field) . " is required";
            continue;
        }

        if (!empty($value)) {
            if (isset($rule['type'])) {
                switch ($rule['type']) {
                    case 'email':
                        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                            $errors[$field] = "Invalid email format";
                        }
                        break;
                    case 'int':
                        if (!filter_var($value, FILTER_VALIDATE_INT)) {
                            $errors[$field] = ucfirst($field) . " must be a number";
                        }
                        break;
                    case 'float':
                        if (!filter_var($value, FILTER_VALIDATE_FLOAT)) {
                            $errors[$field] = ucfirst($field) . " must be a number";
                        }
                        break;
                }
            }

            if (isset($rule['min_length']) && strlen($value) < $rule['min_length']) {
                $errors[$field] = ucfirst($field) . " must be at least " . $rule['min_length'] . " characters";
            }

            if (isset($rule['max_length']) && strlen($value) > $rule['max_length']) {
                $errors[$field] = ucfirst($field) . " must be no more than " . $rule['max_length'] . " characters";
            }
        }
    }

    return $errors;
}

/**
 * Sanitize string input with XSS protection
 */
function sanitizeString($string)
{
    return htmlspecialchars(strip_tags(trim($string)), ENT_QUOTES, 'UTF-8');
}

/**
 * Escape output for HTML (prevent XSS)
 */
function escapeOutput($data)
{
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}

/**
 * Send standardized API response
 */
function sendApiResponse($success, $data = null, $message = '', $code = 200)
{
    http_response_code($code);
    $response = [
        'success' => $success,
        'timestamp' => time()
    ];
    if ($data !== null) {
        $response['data'] = $data;
    }
    if ($message) {
        $response['message'] = $message;
    }
    echo json_encode($response);
    exit;
}

// ============================================
// SECURE SESSION START
// ============================================

/**
 * Initialize error tracking (Sentry)
 * To enable: add SENTRY_DSN=your_sentry_dsn to .env
 *
 * Uses a lightweight HTTP client against the Sentry Store API, so no
 * composer package is required. Events are only sent when a DSN is set.
 */
function initErrorTracking() {
    $sentry_dsn = getenv('SENTRY_DSN');
    if (empty($sentry_dsn)) {
        return false; // Disabled
    }

    // Parse the DSN: https://<public_key>@<host>/<project_id>
    if (!preg_match('#^https?://([0-9a-f]+)@([^/]+)/(\d+)#i', $sentry_dsn, $m)) {
        error_log("Sentry: invalid DSN format");
        return false;
    }
    $GLOBALS['sentry_keys'] = ['key' => $m[1], 'host' => $m[2], 'project' => $m[3]];

    // Capture uncaught exceptions and fatal errors
    register_shutdown_function(function () {
        $error = error_get_last();
        if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
            sentryCapture($error['message'], [
                'file' => $error['file'],
                'line' => $error['line'],
                'fatal' => true,
            ]);
        }
    });

    return true;
}

/**
 * Send an error event to the Sentry Store API (no SDK required).
 */
function sentryCapture(string $message, array $context = [], string $level = 'error') {
    if (empty($GLOBALS['sentry_keys'])) {
        return;
    }
    $keys = $GLOBALS['sentry_keys'];

    $payload = json_encode([
        'message' => $message,
        'level'   => $level,
        'platform' => 'php',
        'timestamp' => time(),
        'environment' => getenv('APP_ENV') ?: 'development',
        'tags' => [
            'host' => $_SERVER['HTTP_HOST'] ?? 'cli',
        ],
        'extra' => $context,
        'request' => [
            'url' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? ''),
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? '',
        ],
        'exception' => [
            'values' => [[
                'type' => $level,
                'value' => $message,
            ]],
        ],
    ]);

    $url = "https://{$keys['host']}/api/{$keys['project']}/store/";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-Sentry-Auth: Sentry sentry_version=7, sentry_client=prac-php/1.0, sentry_key=' . $keys['key'],
        ],
        CURLOPT_TIMEOUT => 3,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    curl_exec($ch); // fire-and-forget; never break the app because of monitoring
    curl_close($ch);
}

// Initialize error tracking as soon as config.php is loaded
initErrorTracking();

/**
 * Log admin and important actions to audit table
 */
function logAudit($conn, $action, $details = '', $user_id = null) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    
    $stmt = $conn->prepare(
        "INSERT INTO audit_log (user_id, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->bind_param("issss", $user_id, $action, $details, $ip, $ua);
    $stmt->execute();
    $stmt->close();
}

// ============================================

// Start session with secure settings
// Start session with secure settings if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Regenerate session ID if it's too old (security)
if (!isset($_SESSION['created'])) {
    $_SESSION['created'] = time();
} else if (time() - $_SESSION['created'] > 1800) { // 30 minutes
    session_regenerate_id(true);
    $_SESSION['created'] = time();
}
// Note: Closing PHP tag intentionally omitted to prevent whitespace output
// This is a best practice for included PHP files