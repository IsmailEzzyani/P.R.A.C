<?php
/**
 * Profile API - Handle profile operations including account deletion
 */
error_reporting(0);
ini_set('display_errors', 0);
ob_start();

require "config.php";
require "rate_limiter.php";

if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    setCorsHeaders($allowed_origins);
    http_response_code(200);
    exit;
}

setCorsHeaders($allowed_origins);

if (!isset($_SESSION['user_id'])) {
    ob_clean();
ob_clean();
echo json_encode(["success" => false, "message" => "Authentication required"]);
exit;
}

$user_id = $_SESSION['user_id'];
$action = sanitizeString($_GET['action'] ?? '');

switch ($action) {
    case 'get':
    case 'get_profile':
        $stmt = $conn->prepare("SELECT id, username, email, full_name, rib, preferred_currency, created_at, wallet_usd, wallet_eur, wallet_gbp FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();
        
        if (!$user) {
            echo json_encode(["success" => false, "message" => "User not found"]);
            exit;
        }
        
        echo json_encode([
            "success" => true,
            "user" => [
                "id" => (int) $user["id"],
                "username" => $user["username"],
                "email" => $user["email"],
                "full_name" => $user["full_name"],
                "rib" => $user["rib"],
                "preferred_currency" => $user["preferred_currency"],
                "created_at" => $user["created_at"],
                "wallet_usd" => (float) $user["wallet_usd"],
                "wallet_eur" => (float) $user["wallet_eur"],
                "wallet_gbp" => (float) $user["wallet_gbp"]
            ]
        ]);
        break;

    case 'update_preferences':
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            echo json_encode(["success" => false, "message" => "POST required"]);
            exit;
        }
        
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
            echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
            exit;
        }
        
        $preferred_currency = strtoupper(sanitizeString($data['preferred_currency'] ?? 'USD'));
        $allowed_currencies = ['USD', 'EUR', 'GBP', 'MAD', 'JPY', 'CAD', 'AUD', 'CHF'];
        
        if (!in_array($preferred_currency, $allowed_currencies)) {
            echo json_encode(["success" => false, "message" => "Invalid currency"]);
            exit;
        }
        
        $stmt = $conn->prepare("UPDATE users SET preferred_currency = ? WHERE id = ?");
        $stmt->bind_param("si", $preferred_currency, $user_id);
        
        if ($stmt->execute()) {
            logAudit($conn, 'preferences_updated', "Changed preferred currency to $preferred_currency", $user_id);
            echo json_encode(["success" => true, "message" => "Preferences updated"]);
        } else {
            echo json_encode(["success" => false, "message" => "Update failed"]);
        }
        $stmt->close();
        break;

    case 'request_delete':
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            echo json_encode(["success" => false, "message" => "POST required"]);
            exit;
        }
        
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!isset($data['csrf_token']) || !validateCsrfToken($data['csrf_token'])) {
            echo json_encode(["success" => false, "message" => "Invalid CSRF token"]);
            exit;
        }
        
        // Generate deletion token with expiry (24 hours)
        $delete_token = bin2hex(random_bytes(32));
        $delete_expiry = time() + 86400; // 24 hours
        
        $stmt = $conn->prepare("UPDATE users SET verification_token = ? WHERE id = ?");
        $delete_token_value = $delete_token . '|delete|' . $delete_expiry;
        $stmt->bind_param("si", $delete_token_value, $user_id);
        
        if ($stmt->execute()) {
            logAudit($conn, 'delete_requested', 'Account deletion requested', $user_id);
            echo json_encode([
                "success" => true,
                "message" => "Account deletion requested. Check your email to confirm.",
                "expires_in" => 86400
            ]);
        } else {
            echo json_encode(["success" => false, "message" => "Request failed"]);
        }
        $stmt->close();
        break;

    case 'confirm_delete':
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            echo json_encode(["success" => false, "message" => "POST required"]);
            exit;
        }
        
        $data = json_decode(file_get_contents("php://input"), true);
        $code = trim($data['code'] ?? '');
        
        if (empty($code)) {
            echo json_encode(["success" => false, "message" => "Confirmation code required"]);
            exit;
        }
        
        $stmt = $conn->prepare("SELECT verification_token FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();
        
        if (!$user || !$user['verification_token']) {
            echo json_encode(["success" => false, "message" => "No deletion request found"]);
            exit;
        }
        
        $parts = explode('|', $user['verification_token']);
        
        if (count($parts) < 2 || $parts[1] !== 'delete') {
            echo json_encode(["success" => false, "message" => "Invalid request"]);
            exit;
        }
        
        // Check expiry
        $expiry = (int)($parts[2] ?? 0);
        if (time() > $expiry) {
            echo json_encode(["success" => false, "message" => "Confirmation code expired. Please request deletion again."]);
            exit;
        }
        
        // Verify code
        if (!hash_equals($parts[0], $code)) {
            logAudit($conn, 'delete_failed', 'Invalid confirmation code', $user_id);
            echo json_encode(["success" => false, "message" => "Invalid confirmation code"]);
            exit;
        }
        
        // Delete user data
        $conn->begin_transaction();
        try {
            // Delete transactions
            $conn->query("DELETE FROM transactions WHERE user_id = $user_id");
            
            // Delete balances
            $conn->query("DELETE FROM user_balances WHERE user_id = $user_id");
            
            // Delete user
            $conn->query("DELETE FROM users WHERE id = $user_id");
            
            $conn->commit();
            
            logAudit($conn, 'account_deleted', 'Account permanently deleted', $user_id);
            
            // Destroy session
            session_destroy();
            
            echo json_encode(["success" => true, "message" => "Account deleted successfully"]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(["success" => false, "message" => "Deletion failed: " . $e->getMessage()]);
        }
        break;

    default:
        echo json_encode(["success" => false, "message" => "Invalid action"]);
}