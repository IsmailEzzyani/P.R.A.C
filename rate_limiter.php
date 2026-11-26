<?php
/**
 * rate_limiter.php
 * IP-based rate limiting for authentication endpoints.
 *
 * Rules:
 *  - Track failed attempts per (IP + endpoint).
 *  - Block after MAX_ATTEMPTS failures within WINDOW_SECONDS.
 *  - Apply an exponential back-off ban once blocked:
 *      1st block  →  15 min
 *      2nd block  →  30 min
 *      3rd+ block →  60 min
 *  - A successful login/signup resets the counter for that IP+endpoint.
 */

define('RATE_LIMIT_MAX_ATTEMPTS', 5);       // failures before block
define('RATE_LIMIT_WINDOW_SECONDS', 900);    // 15 minutes sliding window

// Global API limits (e.g. for api.php, transaction-api.php, etc.)
define('GLOBAL_API_MAX_REQUESTS', 120);     // 120 requests
define('GLOBAL_API_WINDOW_SECONDS', 60);    // per 60 seconds (1 minute)

/**
 * Get the real client IP address, handling common proxy headers.
 * Returns a sanitised IPv4 or IPv6 string.
 */
function getRealIp(): string
{
    $candidates = [
        'HTTP_CF_CONNECTING_IP',   // Cloudflare
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
        'REMOTE_ADDR',
    ];

    foreach ($candidates as $key) {
        if (!empty($_SERVER[$key])) {
            // X-Forwarded-For can be a comma-separated list; take the first
            $ip = trim(explode(',', $_SERVER[$key])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }

    return '0.0.0.0';
}

/**
 * Check whether the given IP is currently rate-limited for $endpoint.
 *
 * Returns an array:
 *   ['blocked' => bool, 'retry_after' => int (seconds), 'attempts' => int]
 */
function checkRateLimit(mysqli $conn, string $ip, string $endpoint): array
{
    // Clean up old, fully-expired records first (housekeeping)
    $cleanup = $conn->prepare(
        "DELETE FROM rate_limit_attempts
          WHERE ip_address = ? AND endpoint = ?
            AND blocked_until IS NULL
            AND last_attempt < DATE_SUB(NOW(), INTERVAL ? SECOND)"
    );
    $window = RATE_LIMIT_WINDOW_SECONDS;
    $cleanup->bind_param('ssi', $ip, $endpoint, $window);
    $cleanup->execute();
    $cleanup->close();

    // Fetch current record
    $stmt = $conn->prepare(
        "SELECT attempts, blocked_until, block_count
           FROM rate_limit_attempts
          WHERE ip_address = ? AND endpoint = ?
          LIMIT 1"
    );
    $stmt->bind_param('ss', $ip, $endpoint);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['blocked' => false, 'retry_after' => 0, 'attempts' => 0];
    }

    // Check active block
    if ($row['blocked_until'] !== null) {
        $retryAfter = strtotime($row['blocked_until']) - time();
        if ($retryAfter > 0) {
            return [
                'blocked' => true,
                'retry_after' => $retryAfter,
                'attempts' => (int) $row['attempts'],
            ];
        }
        // Block has expired — reset attempt counter but keep block_count for backoff
        resetAttempts($conn, $ip, $endpoint, true);
        return ['blocked' => false, 'retry_after' => 0, 'attempts' => 0];
    }

    return ['blocked' => false, 'retry_after' => 0, 'attempts' => (int) $row['attempts']];
}

/**
 * Record a failed attempt for $ip/$endpoint.
 * If this tips the count over the limit, the IP is blocked with exponential back-off.
 *
 * Returns the updated rate limit status (same shape as checkRateLimit).
 */
function recordFailedAttempt(mysqli $conn, string $ip, string $endpoint): array
{
    $window = RATE_LIMIT_WINDOW_SECONDS;

    // Upsert: insert or increment
    $upsert = $conn->prepare(
        "INSERT INTO rate_limit_attempts (ip_address, endpoint, attempts, last_attempt)
              VALUES (?, ?, 1, NOW())
         ON DUPLICATE KEY UPDATE
              attempts     = IF(last_attempt < DATE_SUB(NOW(), INTERVAL ? SECOND), 1, attempts + 1),
              last_attempt = NOW()"
    );
    $upsert->bind_param('ssi', $ip, $endpoint, $window);
    $upsert->execute();
    $upsert->close();

    // Re-fetch the current count + block_count
    $fetch = $conn->prepare(
        "SELECT attempts, block_count FROM rate_limit_attempts
          WHERE ip_address = ? AND endpoint = ? LIMIT 1"
    );
    $fetch->bind_param('ss', $ip, $endpoint);
    $fetch->execute();
    $row = $fetch->get_result()->fetch_assoc();
    $fetch->close();

    $attempts = (int) ($row['attempts'] ?? 1);
    $blockCount = (int) ($row['block_count'] ?? 0);

    if ($attempts >= RATE_LIMIT_MAX_ATTEMPTS) {
        // Exponential back-off: 15 → 30 → 60 minutes
        $banMinutes = min(15 * (int) pow(2, $blockCount), 60);
        $newBlockCount = $blockCount + 1;

        $block = $conn->prepare(
            "UPDATE rate_limit_attempts
                SET blocked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE),
                    block_count   = ?,
                    attempts      = 0
              WHERE ip_address = ? AND endpoint = ?"
        );
        $block->bind_param('iiss', $banMinutes, $newBlockCount, $ip, $endpoint);
        $block->execute();
        $block->close();

        return [
            'blocked' => true,
            'retry_after' => $banMinutes * 60,
            'attempts' => $attempts,
        ];
    }

    return ['blocked' => false, 'retry_after' => 0, 'attempts' => $attempts];
}

/**
 * Reset failed attempts on a successful authentication.
 *
 * @param bool $keepBlockCount  When true, preserve block_count (used after block expiry).
 */
function resetAttempts(mysqli $conn, string $ip, string $endpoint, bool $keepBlockCount = false): void
{
    if ($keepBlockCount) {
        $stmt = $conn->prepare(
            "UPDATE rate_limit_attempts
                SET attempts = 0, blocked_until = NULL, last_attempt = NOW()
              WHERE ip_address = ? AND endpoint = ?"
        );
    } else {
        $stmt = $conn->prepare(
            "DELETE FROM rate_limit_attempts
              WHERE ip_address = ? AND endpoint = ?"
        );
    }
    $stmt->bind_param('ss', $ip, $endpoint);
    $stmt->execute();
    $stmt->close();
}

/**
 * Send a 429 Too Many Requests response and terminate.
 */
function sendRateLimitResponse(int $retryAfter): void
{
    $minutes = ceil($retryAfter / 60);
    http_response_code(429);
    header("Retry-After: $retryAfter");
    echo json_encode([
        'success' => false,
        'message' => "Too many failed attempts. Please try again in {$minutes} minute(s).",
        'rate_limited' => true,
        'retry_after' => $retryAfter,
    ]);
    exit;
}

/**
 * Enforce global API rate limiting for endpoints like api.php, profile-api.php, etc.
 * Uses a simple sliding window.
 * Returns void. If rate limit is exceeded, exits with 429 response.
 */
function enforceGlobalApiLimit(mysqli $conn, string $ip): void
{
    $now = time();
    $window = GLOBAL_API_WINDOW_SECONDS; // e.g. 60s
    $maxReqs = GLOBAL_API_MAX_REQUESTS; // e.g. 120

    // Cleanup expired records (keep table small)
    if (rand(1, 100) === 1) {
        $cleanup = $conn->prepare("DELETE FROM global_rate_limit WHERE window_start < ?");
        if ($cleanup) {
            $expireTime = $now - $window;
            $cleanup->bind_param('i', $expireTime);
            $cleanup->execute();
            $cleanup->close();
        }
    }

    // Insert or increment
    $stmt = $conn->prepare("
        INSERT INTO global_rate_limit (ip_address, requests, window_start) 
        VALUES (?, 1, ?)
        ON DUPLICATE KEY UPDATE 
            requests = IF(window_start < ?, 1, requests + 1),
            window_start = IF(window_start < ?, ?, window_start)
    ");

    if (!$stmt) {
        error_log("Global rate limiter prepare error: " . $conn->error);
        return; // Fail open
    }

    $expireCheck = $now - $window;
    $stmt->bind_param('siiii', $ip, $now, $expireCheck, $expireCheck, $now);

    if (!$stmt->execute()) {
        error_log("Global rate limiter execute error: " . $stmt->error);
        $stmt->close();
        return; // Fail open
    }
    $stmt->close();

    // Check current count
    $check = $conn->prepare("SELECT requests, window_start FROM global_rate_limit WHERE ip_address = ?");
    if (!$check) {
        return; // Fail open
    }
    $check->bind_param('s', $ip);
    $check->execute();
    $result = $check->get_result();
    $row = $result->fetch_assoc();
    $check->close();

    if ($row && $row['requests'] > $maxReqs) {
        $retryAfter = ($row['window_start'] + $window) - $now;

        http_response_code(429);
        header("Retry-After: " . max(1, $retryAfter));
        echo json_encode([
            'success' => false,
            'message' => 'API rate limit exceeded. Please slow down.',
            'rate_limited' => true,
            'retry_after' => max(1, $retryAfter)
        ]);
        exit;
    }
}
