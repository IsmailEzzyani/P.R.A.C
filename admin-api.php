<?php
// Admin-facing API (mirrors api.php) used by admin.html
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

// Enforce global API rate limit
enforceGlobalApiLimit($conn, getRealIp());

// Require admin session
if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) {
    http_response_code(401);
    if (function_exists('logAudit')) {
        logAudit($conn, 'admin_access_denied', 'Attempted access without admin privileges');
    }
    ob_clean();
    echo json_encode(["success" => false, "message" => "Admin access required"]);
    exit;
}

setCorsHeaders($allowed_origins);

// Enforce global API rate limit
enforceGlobalApiLimit($conn, getRealIp());

// Require admin session
if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) {
    http_response_code(401);
    logAudit($conn, 'admin_access_denied', 'Attempted access without admin privileges');
    echo json_encode(["success" => false, "message" => "Admin access required"]);
    exit;
}

// Log admin access
logAudit($conn, 'admin_access', 'Admin panel accessed', $_SESSION['user_id'] ?? null);

// Sanitize action parameter
$action = sanitizeString($_GET['action'] ?? '');

switch ($action) {
    case 'stats':
        // Helper function for counts with error handling
        function getCount($conn, $sql, $params = [], $types = "") {
            $stmt = $conn->prepare($sql);
            if (!$stmt) return 0;
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            $count = $result ? (int)$result->fetch_assoc()['count'] : 0;
            $stmt->close();
            return $count;
        }

        $total_users = getCount($conn, "SELECT COUNT(*) as count FROM users");
        $verified_users = getCount($conn, "SELECT COUNT(*) as count FROM users WHERE is_verified = 1");
        $unverified_users = getCount($conn, "SELECT COUNT(*) as count FROM users WHERE is_verified = 0");
        $new_users_today = getCount($conn, "SELECT COUNT(*) as count FROM users WHERE DATE(created_at) = CURDATE()");
        $total_transactions = getCount($conn, "SELECT COUNT(*) as count FROM transactions");
        $verification_rate = $total_users > 0 ? round(($verified_users / $total_users) * 100) : 0;
        
        // Get total money in system
        $stmt = $conn->prepare("SELECT 
            COALESCE(SUM(wallet_usd), 0) as total_usd,
            COALESCE(SUM(wallet_eur), 0) as total_eur,
            COALESCE(SUM(wallet_gbp), 0) as total_gbp 
            FROM users");
        
        if ($stmt) {
            $stmt->execute();
            $result = $stmt->get_result();
            $money = $result ? $result->fetch_assoc() : ['total_usd' => 0, 'total_eur' => 0, 'total_gbp' => 0];
            $total_money = (float) $money['total_usd'] + ((float) $money['total_eur'] * 1.08) + ((float) $money['total_gbp'] * 1.27);
            $stmt->close();
        } else {
            $total_money = 0;
        }

        // Get total money sent
        $stmt_sent = $conn->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM transactions WHERE type = 'send'");
        if ($stmt_sent) {
            $stmt_sent->execute();
            $res_sent = $stmt_sent->get_result();
            $total_sent = $res_sent ? (float)$res_sent->fetch_assoc()['total'] : 0;
            $stmt_sent->close();
        } else {
            $total_sent = 0;
        }

        echo json_encode([
            "success" => true,
            "stats" => [
                "total_users" => $total_users,
                "verified_users" => $verified_users,
                "unverified_users" => $unverified_users,
                "verification_rate" => $verification_rate,
                "new_users_today" => $new_users_today,
                "total_transactions" => $total_transactions,
                "total_money_in_system" => round($total_money, 2),
                "total_money_sent" => round($total_sent, 2)
            ]
        ]);
        break;

    case 'users':
        $stmt = $conn->prepare("SELECT id, username, email, full_name, rib, is_admin, wallet_usd, wallet_eur, wallet_gbp, created_at 
                FROM users ORDER BY created_at DESC");
        $stmt->execute();
        $result = $stmt->get_result();

        $users = [];
        while ($row = $result->fetch_assoc()) {
            $users[] = [
                "id" => (int) $row["id"],
                "username" => $row["username"],
                "email" => $row["email"],
                "full_name" => $row["full_name"],
                "rib" => $row["rib"],
                "is_admin" => (bool) $row["is_admin"],
                "wallet_usd" => (float) $row["wallet_usd"],
                "wallet_eur" => (float) $row["wallet_eur"],
                "wallet_gbp" => (float) $row["wallet_gbp"],
                "created_at" => $row["created_at"]
            ];
        }
        $stmt->close();

        echo json_encode(["success" => true, "users" => $users]);
        break;

    case 'transactions':
        $user_id = isset($_GET['user_id']) ? (int) $_GET['user_id'] : 0;

        if ($user_id > 0) {
            $stmt = $conn->prepare("SELECT t.*, u.username, u.email as user_email 
                    FROM transactions t 
                    LEFT JOIN users u ON t.user_id = u.id 
                    WHERE t.user_id = ?
                    ORDER BY t.created_at DESC 
                    LIMIT 50");
            $stmt->bind_param("i", $user_id);
        } else {
            $stmt = $conn->prepare("SELECT t.*, u.username, u.email as user_email 
                    FROM transactions t 
                    LEFT JOIN users u ON t.user_id = u.id 
                    ORDER BY t.created_at DESC 
                    LIMIT 50");
        }

        $stmt->execute();
        $result = $stmt->get_result();

        $transactions = [];
        while ($row = $result->fetch_assoc()) {
            $transactions[] = $row;
        }
        $stmt->close();

        echo json_encode(["success" => true, "transactions" => $transactions]);
        break;

    default:
        echo json_encode(["success" => false, "message" => "Invalid action"]);
}
?>