<?php
require "config.php";

echo "Creating rate limit tables...\n";

$sql1 = "CREATE TABLE IF NOT EXISTS rate_limit_attempts (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    ip_address    VARCHAR(45)  NOT NULL,           -- supports IPv6
    endpoint      VARCHAR(50)  NOT NULL,            -- e.g. 'login', 'signup'
    attempts      TINYINT      NOT NULL DEFAULT 0,
    block_count   TINYINT      NOT NULL DEFAULT 0,  -- for exponential back-off
    blocked_until DATETIME     NULL     DEFAULT NULL, -- NULL = not currently blocked
    last_attempt  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ip_endpoint  (ip_address, endpoint),
    INDEX idx_rla_blocked_until (blocked_until),
    INDEX idx_rla_last_attempt  (last_attempt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

$sql2 = "CREATE TABLE IF NOT EXISTS global_rate_limit (
    ip_address    VARCHAR(45) NOT NULL,
    requests      INT NOT NULL DEFAULT 1,
    window_start  INT NOT NULL,
    PRIMARY KEY (ip_address)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

$sql3 = "CREATE TABLE IF NOT EXISTS audit_log (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT NULL,
    action       VARCHAR(100) NOT NULL,
    details      TEXT,
    ip_address   VARCHAR(45),
    user_agent   VARCHAR(255),
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_user_id (user_id),
    INDEX idx_audit_action (action),
    INDEX idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

try {
    $conn->query($sql1);
    echo "Created or verified rate_limit_attempts table.\n";
} catch (Exception $e) {
    echo "Error creating rate_limit_attempts: " . $e->getMessage() . "\n";
}

try {
    $conn->query($sql2);
    echo "Created or verified global_rate_limit table.\n";
} catch (Exception $e) {
    echo "Error creating global_rate_limit: " . $e->getMessage() . "\n";
}

try {
    $conn->query($sql3);
    echo "Created or verified audit_log table.\n";
} catch (Exception $e) {
    echo "Error creating audit_log: " . $e->getMessage() . "\n";
}

echo "Database update complete.\n";
?>
