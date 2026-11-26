<?php
/**
 * Stripe Success Handler - Verifies payment and credits the user account
 */
require "config.php";
require_once "stripe-php-14.5.0/init.php";

// config.php already starts the session securely.
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

$user_id = $_SESSION['user_id'];
$session_id = $_GET['session_id'] ?? '';

if (empty($session_id)) {
    header("Location: dashboard.html?error=missing_session");
    exit;
}

$stripe_secret = getenv('STRIPE_SECRET_KEY');
if (!$stripe_secret) {
    error_log("Missing STRIPE_SECRET_KEY during success verification.");
    header("Location: dashboard.html?error=server_configuration");
    exit;
}

\Stripe\Stripe::setApiKey($stripe_secret);

try {
    // Retrieve the checkout session directly from Stripe for ultimate verification
    $checkout_session = \Stripe\Checkout\Session::retrieve($session_id);

    // Validate that the payment actually succeeded
    if ($checkout_session->payment_status !== 'paid') {
        header("Location: dashboard.html?error=payment_not_completed");
        exit;
    }

    // IDEMPOTENCY CHECK
    // Ensure we haven't already processed this exact session_id to prevent double-crediting
    $stmt = $conn->prepare("SELECT id FROM transactions WHERE description LIKE ?");
    $search = "%" . $session_id . "%";
    $stmt->bind_param("s", $search);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        // Already processed, redirect gracefully
        $stmt->close();
        header("Location: dashboard.html?msg=already_processed");
        exit;
    }
    $stmt->close();

    // Verify metadata matches our internal tracking expectations
    $meta_user_id = $checkout_session->metadata->user_id ?? null;
    $currency = strtoupper($checkout_session->metadata->currency ?? '');
    $amount = (float) ($checkout_session->metadata->amount ?? 0);

    // Ensure the user trying to claim the deposit is the one who initiated it
    if ($meta_user_id != $user_id) {
        header("Location: dashboard.html?error=invalid_user");
        exit;
    }

    if (!in_array($currency, ['USD', 'EUR', 'GBP'])) {
        header("Location: dashboard.html?error=invalid_currency");
        exit;
    }

    // Transaction looks completely valid. Credit the user.
    $conn->begin_transaction();
    try {
        $balance_field = "wallet_" . strtolower($currency);

        // Add to wallet
        $add_stmt = $conn->prepare("UPDATE users SET $balance_field = $balance_field + ? WHERE id = ?");
        $add_stmt->bind_param("di", $amount, $user_id);
        $add_stmt->execute();
        $add_stmt->close();

        // Log the transaction along with the Stripe Session ID
        $trans_stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, currency, description, status) 
            VALUES (?, 'deposit', ?, ?, ?, 'completed')");

        $description = "Stripe Deposit (Session: " . $session_id . ")";
        $trans_stmt->bind_param("idss", $user_id, $amount, $currency, $description);
        $trans_stmt->execute();
        $trans_stmt->close();

        $conn->commit();
        header("Location: dashboard.html?msg=deposit_successful");
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Database Deposit Error: " . $e->getMessage());
        header("Location: dashboard.html?error=deposit_failed");
        exit;
    }

} catch (Exception $e) {
    error_log("Stripe Session Retrieval Error: " . $e->getMessage());
    header("Location: dashboard.html?error=verification_failed");
    exit;
}
?>