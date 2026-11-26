<?php
/**
 * Transaction API - Handle send, receive, convert operations
 */
error_reporting(0);
ini_set('display_errors', 0);
ob_start();

require "config.php";
require "rate_limiter.php";

// Handle preflight OPTIONS request
if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);

// Enforce global API rate limit
enforceGlobalApiLimit($conn, getRealIp());

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    ob_clean();
ob_clean();
echo json_encode(["success" => false, "message" => "Authentication required"]);
exit;
}

$user_id = $_SESSION['user_id'];
$action = sanitizeString($_GET['action'] ?? '');

// ── Real-time Exchange Rate Logic ───────────────────
const RATES_CACHE_FILE = 'rates_cache.json';
const CACHE_LIFETIME = 21600; // 6 hours

function fetchLiveRates() {
    $url = "https://open.er-api.com/v6/latest/USD";
    try {
        $ctx = stream_context_create(['http' => ['timeout' => 5]]);
        $response = @file_get_contents($url, false, $ctx);
        if ($response) {
            $data = json_decode($response, true);
            if ($data && isset($data['rates'])) {
                $cache = [
                    'timestamp' => time(),
                    'rates' => $data['rates']
                ];
                file_put_contents(RATES_CACHE_FILE, json_encode($cache));
                return $data['rates'];
            }
        }
    } catch (Exception $e) { /* Fallback to hardcoded */ }
    return null;
}

function getLiveRates() {
    if (file_exists(RATES_CACHE_FILE)) {
        $cache = json_decode(file_get_contents(RATES_CACHE_FILE), true);
        if ($cache && (time() - $cache['timestamp']) < CACHE_LIFETIME) {
            return $cache['rates'];
        }
    }
    return fetchLiveRates();
}

// Global rates variable
$CURRENT_RATES = getLiveRates();

// Flexible Exchange Rate Helper
function getExchangeRate($from, $to)
{
    global $CURRENT_RATES;
    
    // Base rates (Fallbacks)
    $fallback_rates = [
        'USD' => 1.0, 'EUR' => 0.93, 'GBP' => 0.79, 'MAD' => 10.25,
        'JPY' => 151.40, 'CAD' => 1.35, 'AUD' => 1.52, 'CHF' => 0.90,
        'CNY' => 7.23, 'INR' => 83.30, 'MXN' => 16.50, 'BRL' => 5.05,
        'AED' => 3.67, 'SAR' => 3.75, 'ZAR' => 18.70, 'TRY' => 32.10,
        'SGD' => 1.34, 'NZD' => 1.66, 'HKD' => 7.82, 'SEK' => 10.60
    ];

    $rates = $CURRENT_RATES ?: $fallback_rates;

    // If both currencies exist, calculate cross rate
    if (isset($rates[$from]) && isset($rates[$to])) {
        return $rates[$to] / $rates[$from];
    }

    return 1.0;
}

// Balance Helpers
function getUserBalance($conn, $userId, $currency) {
    $stmt = $conn->prepare("SELECT balance FROM user_balances WHERE user_id = ? AND currency_code = ?");
    $stmt->bind_param("is", $userId, $currency);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        return 0.0;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    return (float) $row['balance'];
}

function updateUserBalance($conn, $userId, $currency, $amount) {
    $stmt = $conn->prepare("INSERT INTO user_balances (user_id, currency_code, balance) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance)");
    $stmt->bind_param("isd", $userId, $currency, $amount);
    $success = $stmt->execute();
    $stmt->close();
    return $success;
}

switch ($action) {
    case 'verify_recipient':
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            echo json_encode(["success" => false, "message" => "POST method required"]);
            exit;
        }

        $data = json_decode(file_get_contents("php://input"), true);

        if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
            echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
            exit;
        }

        if (empty($data['recipient'])) {
            echo json_encode(["success" => false, "message" => "Recipient required"]);
            exit;
        }

        $recipient_input = sanitizeString($data['recipient']);

        $stmt = $conn->prepare("SELECT id, username, full_name, rib FROM users WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $recipient_input, $recipient_input);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            echo json_encode(["success" => false, "message" => "Recipient not found"]);
            $stmt->close();
            exit;
        }

        $recipient = $result->fetch_assoc();

        if ($recipient['id'] == $user_id) {
            echo json_encode(["success" => false, "message" => "Cannot send money to yourself"]);
            $stmt->close();
            exit;
        }

        echo json_encode([
            "success" => true,
            "username" => $recipient['username'],
            "full_name" => $recipient['full_name'],
            "rib" => $recipient['rib']
        ]);

        $stmt->close();
        break;

    case 'verify_rib':
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            echo json_encode(["success" => false, "message" => "POST method required"]);
            exit;
        }

        $data = json_decode(file_get_contents("php://input"), true);

        if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
            echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
            exit;
        }

        if (empty($data['rib'])) {
            echo json_encode(["success" => false, "message" => "RIB required"]);
            exit;
        }

        $rib = sanitizeString($data['rib']);

        $stmt = $conn->prepare("SELECT id, full_name, username, rib FROM users WHERE rib = ?");
        $stmt->bind_param("s", $rib);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            echo json_encode(["success" => false, "message" => "User with this RIB not found"]);
            $stmt->close();
            exit;
        }

        $recipient = $result->fetch_assoc();

        if ($recipient['id'] == $user_id) {
            echo json_encode(["success" => false, "message" => "Cannot send money to yourself"]);
            $stmt->close();
            exit;
        }

        echo json_encode([
            "success" => true,
            "full_name" => $recipient['full_name'],
            "username" => $recipient['username'],
            "rib" => $recipient['rib']
        ]);

        $stmt->close();
        break;

    case 'send':
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            echo json_encode(["success" => false, "message" => "POST method required"]);
            exit;
        }

        $data = json_decode(file_get_contents("php://input"), true);

        // Validate CSRF Token
        if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
            echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
            exit;
        }

        $type = sanitizeString($data['destination_type'] ?? 'wallet');
        $amount = (float) ($data['amount'] ?? 0);
        $currency = strtoupper(sanitizeString($data['currency'] ?? ''));

        if ($amount < 1.00) {
            echo json_encode(["success" => false, "message" => "Minimum transfer amount is $1.00"]);
            exit;
        }

        if ($amount > 5000.00) {
            echo json_encode(["success" => false, "message" => "Maximum transfer amount is $5,000.00 for the MVP phase"]);
            exit;
        }

        // 1. Calculate 1% Transaction Fee
        $fee = $amount * 0.01;
        $total_to_deduct = $amount + $fee;

        // Fetch User's Preferred Currency for backup
        $stmt_pref = $conn->prepare("SELECT preferred_currency FROM users WHERE id = ?");
        $stmt_pref->bind_param("i", $user_id);
        $stmt_pref->execute();
        $pref_res = $stmt_pref->get_result();
        $user_pref = $pref_res->fetch_assoc()['preferred_currency'] ?? 'USD';
        $stmt_pref->close();

        // 2. Determine how to cover the total_to_deduct
        $conn->begin_transaction();
        try {
            $deductions = []; // [currency => amount]
            $remaining_to_cover = $total_to_deduct;

            // Step A: Request Currency
            $primary_bal = getUserBalance($conn, $user_id, $currency);
            if ($primary_bal > 0) {
                $take = min($primary_bal, $remaining_to_cover);
                $deductions[$currency] = $take;
                $remaining_to_cover -= $take;
            }

            // Step B: Preferred Currency
            if ($remaining_to_cover > 0 && $user_pref !== $currency) {
                $pref_bal = getUserBalance($conn, $user_id, $user_pref);
                if ($pref_bal > 0) {
                    $rate = getExchangeRate($user_pref, $currency);
                    $pref_bal_in_target = $pref_bal * $rate;
                    
                    if ($pref_bal_in_target > 0) {
                        $take_target = min($pref_bal_in_target, $remaining_to_cover);
                        $take_pref = $take_target / $rate;
                        $deductions[$user_pref] = $take_pref;
                        $remaining_to_cover -= $take_target;
                    }
                }
            }

            // Step C: Other balances
            if ($remaining_to_cover > 0) {
                $res = $conn->prepare("SELECT currency_code, balance FROM user_balances WHERE user_id = ? AND balance > 0");
                $res->bind_param("i", $user_id);
                $res->execute();
                $result = $res->get_result();
while ($row = $result->fetch_assoc()) {
                    if ($remaining_to_cover <= 0) break;
                    $c = $row['currency_code'];
                    if ($c === $currency || $c === $user_pref) continue;

                    $rate = getExchangeRate($c, $currency);
                    $bal_in_target = $row['balance'] * $rate;
                    if ($bal_in_target > 0) {
                        $take_target = min($bal_in_target, $remaining_to_cover);
                        $take_curr = $take_target / $rate;
                        $deductions[$c] = $take_curr;
                        $remaining_to_cover -= $take_target;
                    }
                }
                $res->close();
            }

            if ($remaining_to_cover > 0.000001) {
                throw new Exception("Insufficient funds across all balances (Need $total_to_deduct $currency, including 1% fee)");
            }

            // Execute Deductions
            foreach ($deductions as $curr => $amt) {
                updateUserBalance($conn, $user_id, $curr, -$amt);
            }

            if ($type === 'wallet') {
                $recipient_username = sanitizeString($data['recipient'] ?? '');
                $recipient_rib = sanitizeString($data['recipient_rib'] ?? '');

                $recipient_stmt = $conn->prepare("SELECT id, username, email, rib FROM users WHERE username = ? OR email = ?");
                $recipient_stmt->bind_param("ss", $recipient_username, $recipient_username);
                $recipient_stmt->execute();
                $recipient = $recipient_stmt->get_result()->fetch_assoc();
                $recipient_stmt->close();

                if (!$recipient || $recipient['rib'] !== $recipient_rib) {
                    throw new Exception("Recipient not found or RIB mismatch");
                }

                updateUserBalance($conn, $recipient['id'], $currency, $amount);

                $description = "Sent to " . $recipient['username'] . " (Fee: " . number_format($fee, 2) . " $currency)";
                if (count($deductions) > 1 || !isset($deductions[$currency])) {
                    $parts = [];
                    foreach($deductions as $c => $a) $parts[] = number_format($a, 2) . " " . $c;
                    $description .= " (Auto-converted from: " . implode(", ", $parts) . ")";
                }

                $trans_stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, currency, recipient_id, recipient_email, recipient_rib, verification_match, description, status) VALUES (?, 'send', ?, ?, ?, ?, ?, 1, ?, 'completed')");
                $trans_stmt->bind_param("idsssss", $user_id, $amount, $currency, $recipient['id'], $recipient['email'], $recipient_rib, $description);
                $trans_stmt->execute();

                $trans_stmt2 = $conn->prepare("INSERT INTO transactions (user_id, type, amount, currency, recipient_id, recipient_email, description, status) VALUES (?, 'receive', ?, ?, ?, ?, ?, 'completed')");
                $description2 = "Received from " . ($_SESSION['username'] ?? 'User');
                $user_email = $_SESSION['email'] ?? '';
                $trans_stmt2->bind_param("idssss", $recipient['id'], $amount, $currency, $user_id, $user_email, $description2);
                $trans_stmt2->execute();
            } else {
                $destination_rib = sanitizeString($data['destination_rib'] ?? '');
                $trans_stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, currency, recipient_rib, description, status) VALUES (?, 'withdraw', ?, ?, ?, ?, 'pending')");
                $last_four = substr($destination_rib, -4);
                $description = "Bank transfer to (..." . ($last_four ?: 'Unknown') . ") (Fee: " . number_format($fee, 2) . " $currency)";
                $trans_stmt->bind_param("idsss", $user_id, $amount, $currency, $destination_rib, $description);
                $trans_stmt->execute();
            }

            $conn->commit();
            echo json_encode(["success" => true, "message" => "Transaction successful (1% fee applied)"]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(["success" => false, "message" => $e->getMessage()]);
        }
        break;

    case 'convert':
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            echo json_encode(["success" => false, "message" => "POST method required"]);
            exit;
        }

        $data = json_decode(file_get_contents("php://input"), true);

        if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
            echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
            exit;
        }

        $from_currency = strtoupper(sanitizeString($data['from_currency'] ?? ''));
        $to_currency = strtoupper(sanitizeString($data['to_currency'] ?? ''));
        $amount = (float) ($data['amount'] ?? 0);

        if ($amount < 1.00) {
            echo json_encode(["success" => false, "message" => "Minimum conversion amount is $1.00"]);
            exit;
        }

        if ($amount > 5000.00) {
            echo json_encode(["success" => false, "message" => "Maximum conversion amount is $5,000.00"]);
            exit;
        }

        if ($from_currency === $to_currency) {
            echo json_encode(["success" => false, "message" => "Cannot convert to same currency"]);
            exit;
        }

        $rate = getExchangeRate($from_currency, $to_currency);
        $converted_amount = $amount * $rate;
        $balance = getUserBalance($conn, $user_id, $from_currency);

        if ($balance < $amount) {
            echo json_encode(["success" => false, "message" => "Insufficient balance"]);
            exit;
        }

        $conn->begin_transaction();
        try {
            updateUserBalance($conn, $user_id, $from_currency, -$amount);
            updateUserBalance($conn, $user_id, $to_currency, $converted_amount);

            $trans_stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, currency, description, status) VALUES (?, 'convert', ?, ?, ?, 'completed')");
            $description = "Converted $amount $from_currency to " . number_format($converted_amount, 2) . " $to_currency (Rate: $rate)";
            $trans_stmt->bind_param("idss", $user_id, $amount, $from_currency, $description);
            $trans_stmt->execute();

            $conn->commit();

            $balances = [];
            $res = $conn->prepare("SELECT currency_code, balance FROM user_balances WHERE user_id = ?");
            $res->bind_param("i", $user_id);
            $res->execute();
            $result = $res->get_result();
            while($b = $result->fetch_assoc()) { $balances[$b['currency_code']] = (float)$b['balance']; }
            $res->close();

            echo json_encode([
                "success" => true,
                "message" => "Currency converted successfully",
                "converted_amount" => round($converted_amount, 2),
                "rate" => $rate,
                "balances" => $balances
            ]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(["success" => false, "message" => "Conversion failed: " . $e->getMessage()]);
        }
        break;

    case 'rates':
        global $CURRENT_RATES;
        $base_rates = $CURRENT_RATES ?: [
            'USD' => 1.0, 'EUR' => 0.93, 'GBP' => 0.79, 'MAD' => 10.25,
            'JPY' => 151.40, 'CAD' => 1.35, 'AUD' => 1.52, 'CHF' => 0.90,
            'CNY' => 7.23, 'INR' => 83.30, 'MXN' => 16.50, 'BRL' => 5.05,
            'AED' => 3.67, 'SAR' => 3.75, 'ZAR' => 18.70, 'TRY' => 32.10,
            'SGD' => 1.34, 'NZD' => 1.66, 'HKD' => 7.82, 'SEK' => 10.60
        ];
        $rates = [];
        $core_currencies = ['USD', 'EUR', 'GBP', 'MAD'];
        foreach ($core_currencies as $from) {
            if (!isset($base_rates[$from])) continue;
            foreach ($base_rates as $to => $to_val) {
                // limit to a reasonable subset to avoid huge response
                if (in_array($to, ['USD', 'EUR', 'GBP', 'MAD', 'JPY', 'CAD', 'AUD', 'CHF', 'CNY', 'INR', 'TRY'])) {
                    $rates[$from][$to] = $to_val / $base_rates[$from];
                }
            }
        }
        $timestamp = time();
        if (file_exists(RATES_CACHE_FILE)) {
            $cache = json_decode(file_get_contents(RATES_CACHE_FILE), true);
            $timestamp = $cache['timestamp'];
        }
        echo json_encode(["success" => true, "rates" => $rates, "timestamp" => $timestamp, "live" => !!$CURRENT_RATES]);
        break;

    case 'history':
        $limit = min((int)($_GET['limit'] ?? 50), 100);
        $page = max((int)($_GET['page'] ?? 1), 1);
        $offset = ($page - 1) * $limit;
        $search = sanitizeString($_GET['search'] ?? '');
        $type = sanitizeString($_GET['type'] ?? '');

        // First, get total count for pagination
        $count_query = "SELECT COUNT(*) as total FROM transactions WHERE user_id = ?";
        $count_params = [$user_id];
        $count_types = "i";

        if (!empty($search)) {
            $count_query .= " AND (description LIKE ? OR recipient_email LIKE ?)";
            $search_param = "%$search%";
            $count_params[] = $search_param; $count_params[] = $search_param;
            $count_types .= "ss";
        }
        if (!empty($type) && $type !== 'all') {
            $count_query .= " AND type = ?";
            $count_params[] = $type; $count_types .= "s";
        }

        $count_stmt = $conn->prepare($count_query);
        $count_stmt->bind_param($count_types, ...$count_params);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $total_count = (int)$count_result->fetch_assoc()['total'];
        $count_stmt->close();

        // Now get the paginated results
        $query = "SELECT * FROM transactions WHERE user_id = ?";
        $params = [$user_id];
        $types = "i";

        if (!empty($search)) {
            $query .= " AND (description LIKE ? OR recipient_email LIKE ?)";
            $search_param = "%$search%";
            $params[] = $search_param; $params[] = $search_param;
            $types .= "ss";
        }
        if (!empty($type) && $type !== 'all') {
            $query .= " AND type = ?";
            $params[] = $type; $types .= "s";
        }

        $query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";

        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        $transactions = [];
        while ($row = $result->fetch_assoc()) {
            $transactions[] = [
                "id" => (int) $row["id"],
                "type" => $row["type"],
                "amount" => (float) $row["amount"],
                "currency" => $row["currency"],
                "description" => $row["description"],
                "status" => $row["status"],
                "created_at" => $row["created_at"],
                "recipient_email" => $row["recipient_email"] ?? null,
                "recipient_rib" => $row["recipient_rib"] ?? null
            ];
        }
        $total_pages = ceil($total_count / $limit);
        echo json_encode([
            "success" => true,
            "transactions" => $transactions,
            "pagination" => [
                "page" => $page,
                "limit" => $limit,
                "total" => $total_count,
                "total_pages" => $total_pages,
                "has_next" => $page < $total_pages,
                "has_prev" => $page > 1
            ]
        ]);
        break;

    case 'withdraw':
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            echo json_encode(["success" => false, "message" => "POST method required"]);
            exit;
        }
        $data = json_decode(file_get_contents("php://input"), true);
        if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
            echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
            exit;
        }
        $amount = (float) ($data['amount'] ?? 0);
        $currency = strtoupper(sanitizeString($data['currency'] ?? ''));

        if ($amount < 1.00) {
            echo json_encode(["success" => false, "message" => "Minimum withdrawal amount is $1.00"]);
            exit;
        }
        if ($amount > 5000.00) {
            echo json_encode(["success" => false, "message" => "Maximum withdrawal amount is $5,000.00"]);
            exit;
        }

        $balance = getUserBalance($conn, $user_id, $currency);
        if ($balance < $amount) {
            echo json_encode(["success" => false, "message" => "Insufficient balance"]);
            exit;
        }

        $conn->begin_transaction();
        try {
            updateUserBalance($conn, $user_id, $currency, -$amount);
            
            $dst_rib = sanitizeString($data['destination_rib'] ?? '');
            $trans_stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, currency, recipient_rib, description, status) VALUES (?, 'withdraw', ?, ?, ?, ?, 'pending')");
            $last_four = substr($dst_rib, -4);
            $description = "Withdrawal to bank account (..." . ($last_four ?: 'Unknown') . ")";
            $trans_stmt->bind_param("idsss", $user_id, $amount, $currency, $dst_rib, $description);
            $trans_stmt->execute();

            $conn->commit();

            $balances = [];
            $res = $conn->prepare("SELECT currency_code, balance FROM user_balances WHERE user_id = ?");
            $res->bind_param("i", $user_id);
            $res->execute();
            $result = $res->get_result();
            while($b = $result->fetch_assoc()) { $balances[$b['currency_code']] = (float)$b['balance']; }
            $res->close();

            echo json_encode(["success" => true, "message" => "Withdrawal initiated successfully", "balances" => $balances]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(["success" => false, "message" => "Withdrawal failed: " . $e->getMessage()]);
        }
        break;

    case 'balance':
        // Try user_balances first, fallback to users table
        $balances = [];
        
        // Check user_balances table first
        $res = $conn->prepare("SELECT currency_code, balance FROM user_balances WHERE user_id = ?");
        if ($res) {
            $res->bind_param("i", $user_id);
            $res->execute();
            $result = $res->get_result();
            while($b = $result->fetch_assoc()) { 
                $balances[$b['currency_code']] = (float)$b['balance']; 
            }
            $res->close();
        }
        
        // If no data in user_balances, get from users table
        if (empty($balances)) {
            $stmt = $conn->prepare("SELECT wallet_usd, wallet_eur, wallet_gbp FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $balances['USD'] = (float) $row['wallet_usd'];
                $balances['EUR'] = (float) $row['wallet_eur'];
                $balances['GBP'] = (float) $row['wallet_gbp'];
            }
            $stmt->close();
        }
        
        echo json_encode(["success" => true, "balances" => $balances]);
        break;

    default:
        echo json_encode(["success" => false, "message" => "Invalid action"]);
}
?>