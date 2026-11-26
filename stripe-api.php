<?php
/**
 * Stripe API Endpoint - Handles Checkout Session Creation
 */
require "config.php";
require "rate_limiter.php";
require_once "stripe-php-14.5.0/init.php";

// Handle preflight OPTIONS request
if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);
enforceGlobalApiLimit($conn, getRealIp());

// Check authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(["success" => false, "message" => "Authentication required"]);
    exit;
}

$user_id = $_SESSION['user_id'];
$action = sanitizeString($_GET['action'] ?? '');

// ============================================================================
// STRIPE CONNECT — Connected Account onboarding (for user deposits/payouts)
// ============================================================================

if ($action === 'connect_account_status') {
    $stripe_secret = getenv('STRIPE_SECRET_KEY');
    if (!$stripe_secret) {
        echo json_encode(["success" => false, "message" => "Stripe configuration error."]);
        exit;
    }

    $stmt = $conn->prepare("SELECT stripe_account_id FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (empty($row['stripe_account_id'])) {
        echo json_encode([
            "success" => true,
            "connected" => false,
            "message" => "No Stripe account connected yet."
        ]);
        exit;
    }

    \Stripe\Stripe::setApiKey($stripe_secret);

    try {
        $account = \Stripe\Account::retrieve($row['stripe_account_id']);
        echo json_encode([
            "success" => true,
            "connected" => true,
            "account_id" => $account->id,
            "details_submitted" => (bool) $account->details_submitted,
            "charges_enabled" => (bool) $account->charges_enabled,
            "payouts_enabled" => (bool) $account->payouts_enabled,
            "message" => $account->details_submitted
                ? "Stripe account verified and active."
                : "Stripe account created. Finish onboarding to receive funds."
        ]);
    } catch (Exception $e) {
        error_log("Stripe Connect Status Error: " . $e->getMessage());
        echo json_encode(["success" => false, "message" => "Could not retrieve Stripe account status."]);
    }
    exit;
}

if ($action === 'connect_account') {
    if ($_SERVER["REQUEST_METHOD"] != "POST") {
        echo json_encode(["success" => false, "message" => "POST method required"]);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);

    // Validate CSRF token
    if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
        echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
        exit;
    }

    $stripe_secret = getenv('STRIPE_SECRET_KEY');
    if (!$stripe_secret) {
        echo json_encode(["success" => false, "message" => "Stripe configuration error."]);
        exit;
    }

    \Stripe\Stripe::setApiKey($stripe_secret);

    // Reuse the existing connected account if there is one
    $stmt = $conn->prepare("SELECT stripe_account_id FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    try {
        if (!empty($row['stripe_account_id'])) {
            $account = \Stripe\Account::retrieve($row['stripe_account_id']);
        } else {
            // Create an Express connected account for this user.
            // country can be extended later (e.g. from the user's profile).
            $stmt = $conn->prepare("SELECT country, email, full_name FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $profile = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $account = \Stripe\Account::create([
                'type' => 'express',
                'country' => strtoupper(sanitizeString($profile['country'] ?? 'US')) ?: 'US',
                'email' => $profile['email'],
                'capabilities' => [
                    'card_payments' => ['requested' => true],
                    'transfers' => ['requested' => true],
                ],
                'business_type' => 'individual',
                'metadata' => ['prac_user_id' => $user_id],
            ]);

            // Persist the connected account ID on the user record
            $stmt = $conn->prepare("UPDATE users SET stripe_account_id = ? WHERE id = ?");
            $stmt->bind_param("si", $account->id, $user_id);
            $stmt->execute();
            $stmt->close();

            logAudit($conn, 'stripe_connect_account_created', 'Created Stripe Connect account ' . $account->id, $user_id);
        }

        echo json_encode([
            "success" => true,
            "account_id" => $account->id,
            "details_submitted" => (bool) $account->details_submitted,
            "message" => "Stripe account ready. Use connect_onboarding to finish setup."
        ]);
    } catch (Exception $e) {
        error_log("Stripe Connect Account Error: " . $e->getMessage());
        echo json_encode(["success" => false, "message" => "Could not create Stripe account."]);
    }
    exit;
}

if ($action === 'connect_onboarding') {
    if ($_SERVER["REQUEST_METHOD"] != "POST") {
        echo json_encode(["success" => false, "message" => "POST method required"]);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);

    // Validate CSRF token
    if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
        echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
        exit;
    }

    $stripe_secret = getenv('STRIPE_SECRET_KEY');
    if (!$stripe_secret) {
        echo json_encode(["success" => false, "message" => "Stripe configuration error."]);
        exit;
    }

    $stmt = $conn->prepare("SELECT stripe_account_id FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (empty($row['stripe_account_id'])) {
        echo json_encode(["success" => false, "message" => "No Stripe account found. Create one first."]);
        exit;
    }

    \Stripe\Stripe::setApiKey($stripe_secret);

    // Build absolute URLs for onboarding return
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
    $base_url = $protocol . "://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']);

    try {
        $account_link = \Stripe\AccountLink::create([
            'account' => $row['stripe_account_id'],
            'refresh_url' => $base_url . '/stripe-api.php?action=connect_onboarding',
            'return_url' => $base_url . '/profil.html?stripe_connect=success',
            'type' => 'account_onboarding',
        ]);

        echo json_encode([
            "success" => true,
            "url" => $account_link->url,
            "message" => "Complete your Stripe onboarding, then return here."
        ]);
    } catch (Exception $e) {
        error_log("Stripe Onboarding Link Error: " . $e->getMessage());
        echo json_encode(["success" => false, "message" => "Could not create onboarding link."]);
    }
    exit;
}

if ($action === 'create_checkout') {
    if ($_SERVER["REQUEST_METHOD"] != "POST") {
        echo json_encode(["success" => false, "message" => "POST method required"]);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);

    // Validate CSRF token (if sent)
    if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
        echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
        exit;
    }

    // Validate input amount and currency
    $validation = validateInput($data, [
        'amount' => ['required' => true, 'type' => 'float'],
        'currency' => ['required' => true]
    ]);

    if (!empty($validation)) {
        echo json_encode(["success" => false, "message" => implode(", ", $validation)]);
        exit;
    }

    $amount_raw = (float) $data['amount'];
    $currency = strtoupper(sanitizeString($data['currency']));

    if ($amount_raw <= 0 || !in_array($currency, ['USD', 'EUR', 'GBP'])) {
        echo json_encode(["success" => false, "message" => "Invalid amount or currency"]);
        exit;
    }

    // Amount needs to be in cents for Stripe (e.g., $10.00 = 1000)
    $amount_cents = (int) round($amount_raw * 100);

    // Initialize Stripe
    $stripe_secret = getenv('STRIPE_SECRET_KEY');
    if (!$stripe_secret) {
        // Fallback for some server setups: check if it's directly defined globally or try reading it again
        echo json_encode(["success" => false, "message" => "Stripe configuration error. Missing Secret Key."]);
        exit;
    }

    \Stripe\Stripe::setApiKey($stripe_secret);

    // Build absolute URL for success/cancel redirects
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'];
    $uri_parts = explode('?', $_SERVER['REQUEST_URI'], 2);
    $uri = dirname($uri_parts[0]);
    $base_url = $protocol . "://" . $host . $uri;

    try {
        $checkout_session = \Stripe\Checkout\Session::create([
            'payment_method_types' => ['card'],
            'line_items' => [
                [
                    'price_data' => [
                        'currency' => strtolower($currency),
                        'unit_amount' => $amount_cents,
                        'product_data' => [
                            'name' => 'Deposit to PRAC Wallet',
                            'description' => "Replenish your " . $currency . " balance.",
                        ],
                    ],
                    'quantity' => 1,
                ]
            ],
            'mode' => 'payment',
            'success_url' => $base_url . '/stripe-success.php?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $base_url . '/dashboard.html',
            'client_reference_id' => (string) $user_id,
            // Pass the original amount to easily read it during successful verification
            'metadata' => [
                'user_id' => $user_id,
                'currency' => $currency,
                'amount' => $amount_raw
            ]
        ]);

        echo json_encode([
            "success" => true,
            "id" => $checkout_session->id,
            "url" => $checkout_session->url
        ]);

    } catch (Exception $e) {
        // Log the actual error internally
        error_log("Stripe Checkout Error: " . $e->getMessage());
        echo json_encode(["success" => false, "message" => "Could not generate checkout session."]);
    }
    exit;
}

if ($action === 'create_external_transfer') {
    if ($_SERVER["REQUEST_METHOD"] != "POST") {
        echo json_encode(["success" => false, "message" => "POST method required"]);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);

    // Validate CSRF token
    if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
        echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
        exit;
    }

    $amount_raw = (float) ($data['amount'] ?? 0);
    $currency = strtoupper(sanitizeString($data['currency'] ?? ''));
    $destination_rib = sanitizeString($data['destination_rib'] ?? '');

    if ($amount_raw <= 0 || empty($currency) || empty($destination_rib)) {
        echo json_encode(["success" => false, "message" => "Missing required transfer details."]);
        exit;
    }

    // Amount in cents
    $amount_cents = (int) round($amount_raw * 100);

    // Initialize Stripe
    $stripe_secret = getenv('STRIPE_SECRET_KEY');
    if (!$stripe_secret) {
        echo json_encode(["success" => false, "message" => "Stripe configuration error."]);
        exit;
    }

    \Stripe\Stripe::setApiKey($stripe_secret);

    try {
        /*
         * TYPICAL WORKFLOW FOR EXTERNAL TRANSFER:
         * 1. Check user wallet (Already done in transaction-api.php)
         * 2. Call Stripe Payout API with Destination (BankAccount Token or Account Reference)
         * 
         * Note: Directly sending to a raw IBAN string requires either:
         * a) Tokenizing the IBAN first using Stripe.js (recommended)
         * b) Providing it via the API if the country/account supports it.
         * For this project, we log the intent as a standard payout with the RIB in metadata.
         */

        $payout = \Stripe\Payout::create([
            'amount' => $amount_cents,
            'currency' => strtolower($currency),
            'description' => "External transfer from user " . $user_id . " to bank (" . $destination_rib . ")",
            'metadata' => [
                'user_id' => $user_id,
                'type' => 'external_transfer',
                'destination_rib' => $destination_rib
            ]
        ]);

        echo json_encode([
            "success" => true,
            "message" => "External Stripe payout initiated",
            "payout_id" => $payout->id,
            "status" => $payout->status
        ]);

    } catch (Exception $e) {
        error_log("Stripe External Payout Error: " . $e->getMessage());
        echo json_encode(["success" => false, "message" => "Stripe Error: " . $e->getMessage()]);
    }
    exit;
}

if ($action === 'create_payout') {
    if ($_SERVER["REQUEST_METHOD"] != "POST") {
        echo json_encode(["success" => false, "message" => "POST method required"]);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);

    // Validate CSRF token
    if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
        echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
        exit;
    }

    // Validate input amount and currency
    $validation = validateInput($data, [
        'amount' => ['required' => true, 'type' => 'float'],
        'currency' => ['required' => true]
    ]);

    if (!empty($validation)) {
        echo json_encode(["success" => false, "message" => implode(", ", $validation)]);
        exit;
    }

    $amount_raw = (float) $data['amount'];
    $currency = strtoupper(sanitizeString($data['currency']));

    // Amount in cents for Stripe
    $amount_cents = (int) round($amount_raw * 100);

    // Initialize Stripe
    $stripe_secret = getenv('STRIPE_SECRET_KEY');
    if (!$stripe_secret) {
        echo json_encode(["success" => false, "message" => "Stripe configuration error."]);
        exit;
    }

    \Stripe\Stripe::setApiKey($stripe_secret);

    try {
        /*
         * TYPICAL WORKFLOW FOR PAYOUT:
         * 1. Check balance (already done in transaction-api.php)
         * 2. Call Stripe Payout API
         * 3. Handle response
         */

        // Note: For a standard Stripe account, payouts go to the platform's bank.
        // For paying OUT to users, you'd typically use Stripe Connect and specify a destination.
        // This implementation follows the standard payout workflow.

        $payout = \Stripe\Payout::create([
            'amount' => $amount_cents,
            'currency' => strtolower($currency),
            'description' => "Wallet withdrawal for user ID: " . $user_id,
            'metadata' => [
                'user_id' => $user_id,
                'type' => 'wallet_withdrawal'
            ]
        ]);

        echo json_encode([
            "success" => true,
            "message" => "Stripe payout initiated",
            "payout_id" => $payout->id,
            "status" => $payout->status
        ]);

    } catch (Exception $e) {
        error_log("Stripe Payout Error: " . $e->getMessage());
        // We return success: false but the wallet deduction in transaction-api.php
        // should be handled (either rolled back or marked as failed).
        // For simplicity in this demo, we just relay the error.
        echo json_encode(["success" => false, "message" => "Stripe Error: " . $e->getMessage()]);
    }
    exit;
}

echo json_encode(["success" => false, "message" => "Invalid action"]);
