-- ============================================================
-- Full Database Schema: prac
-- Includes: users, transactions, password_reset_tokens,
--           rate_limit_attempts, global_rate_limit, 
--           login_history, notifications
-- ============================================================

-- Create database if not exists
CREATE DATABASE IF NOT EXISTS prac
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE prac;

-- ============================================================
-- Users table
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    full_name          VARCHAR(100) NOT NULL,
    email              VARCHAR(150) NOT NULL UNIQUE,
    username           VARCHAR(50)  NOT NULL UNIQUE,
    password           VARCHAR(255) NOT NULL,
    profile_picture    VARCHAR(255) DEFAULT 'default.png',
    phone_number       VARCHAR(20)  NULL,
    country            VARCHAR(50)  NULL,
    is_admin           BOOLEAN      DEFAULT FALSE,
    status             ENUM('active', 'suspended', 'banned') DEFAULT 'active',
    rib                VARCHAR(24)  UNIQUE,
    wallet_usd         DECIMAL(15,2) DEFAULT 0.00,
    wallet_eur         DECIMAL(15,2) DEFAULT 0.00,
    wallet_gbp         DECIMAL(15,2) DEFAULT 0.00,
    is_verified        BOOLEAN      DEFAULT FALSE,
    verification_token VARCHAR(255) NULL,
    two_factor_enabled BOOLEAN      DEFAULT FALSE,
    two_factor_secret  VARCHAR(64)  NULL,
    stripe_account_id  VARCHAR(100) NULL,
    last_login         TIMESTAMP    NULL,
    created_at         TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- User Balances table (dynamic currencies)
-- ============================================================
CREATE TABLE IF NOT EXISTS user_balances (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    user_id            INT NOT NULL,
    currency_code      VARCHAR(3) NOT NULL,
    balance            DECIMAL(15,2) DEFAULT 0.00,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_currency (user_id, currency_code),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Note: no separate index needed for users.email —
-- the UNIQUE constraint above already creates one automatically.

-- ============================================================
-- Transactions table
-- ============================================================
CREATE TABLE IF NOT EXISTS transactions (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    reference_id    VARCHAR(100) UNIQUE NULL,
    user_id         INT NOT NULL,
    type            ENUM('send','receive','convert','deposit','withdraw','welcome') NOT NULL,
    amount          DECIMAL(15,2) NOT NULL,
    fee             DECIMAL(15,2) DEFAULT 0.00,
    currency        VARCHAR(3)    NOT NULL,
    recipient_id    INT           NULL,
    recipient_email VARCHAR(150)  NULL,
    recipient_rib   VARCHAR(24)   NULL,
    verification_match BOOLEAN    DEFAULT FALSE,
    description     TEXT,
    status          ENUM('pending','completed','failed','cancelled') DEFAULT 'completed',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_tx_user_id  (user_id),
    INDEX idx_tx_recipient_id (recipient_id),
    INDEX idx_tx_created  (created_at),
    INDEX idx_tx_reference (reference_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Password Reset Tokens table
-- ============================================================
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT          NOT NULL,
    token      VARCHAR(255) NOT NULL UNIQUE,
    expires_at TIMESTAMP    NOT NULL,
    used       BOOLEAN      DEFAULT FALSE,
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_prt_token      (token),
    INDEX idx_prt_user_id    (user_id),
    INDEX idx_prt_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Rate Limit Attempts table
-- ============================================================
CREATE TABLE IF NOT EXISTS rate_limit_attempts (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    ip_address    VARCHAR(45)  NOT NULL,           -- supports IPv6
    endpoint      VARCHAR(50)  NOT NULL,           -- e.g. 'login', 'signup'
    attempts      TINYINT      NOT NULL DEFAULT 0,
    block_count   TINYINT      NOT NULL DEFAULT 0, -- for exponential back-off
    blocked_until DATETIME     NULL     DEFAULT NULL, -- NULL = not currently blocked
    last_attempt  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ip_endpoint  (ip_address, endpoint),
    INDEX idx_rla_blocked_until (blocked_until),
    INDEX idx_rla_last_attempt  (last_attempt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Global Rate Limit table (for APIs)
-- ============================================================
CREATE TABLE IF NOT EXISTS global_rate_limit (
    ip_address    VARCHAR(45) NOT NULL,
    requests      INT NOT NULL DEFAULT 1,
    window_start  INT NOT NULL,
    PRIMARY KEY (ip_address)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- User Sessions / Login History
-- ============================================================
CREATE TABLE IF NOT EXISTS login_history (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    ip_address    VARCHAR(45) NOT NULL,
    user_agent    TEXT NULL,
    status        ENUM('success', 'failed') NOT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_login_user_id (user_id),
    INDEX idx_login_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Notifications
-- ============================================================
CREATE TABLE IF NOT EXISTS notifications (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    title         VARCHAR(100) NOT NULL,
    message       TEXT NOT NULL,
    type          ENUM('info', 'alert', 'transaction', 'security') DEFAULT 'info',
    is_read       BOOLEAN DEFAULT FALSE,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_notif_user_id (user_id),
    INDEX idx_notif_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Audit Log
-- ============================================================
CREATE TABLE IF NOT EXISTS audit_log (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NULL,
    action        VARCHAR(100) NOT NULL,
    details       TEXT NULL,
    ip_address    VARCHAR(45) NULL,
    user_agent    TEXT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_audit_user_id (user_id),
    INDEX idx_audit_action (action),
    INDEX idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- Default Admin Account
-- Username : ismail
-- Password : ismail2003  (bcrypt hash)
-- To re-create, run create-admin.php instead of this INSERT.
-- ============================================================
INSERT IGNORE INTO users
    (full_name, email, username, password, is_admin, wallet_usd, wallet_eur, wallet_gbp, rib)
VALUES
    ('Ismail Ezzyani', 'ismail.ezzyani.03@gmail.com', 'ismail',
     '$2y$10$PTGMAlB4JTS0LFIzGXYwAOCee.QGmqBJsRHBGzz7KJbnKsbsrlWIK',
     TRUE, 0.00, 0.00, 0.00, '001000100000000000000001');

-- ============================================================
-- Migration guard: add verification columns to existing databases
-- (safe to run repeatedly; ignored if columns already exist)
-- ============================================================
-- MySQL < 8.0.28 does not support 'IF NOT EXISTS' for ADD COLUMN.
-- If you are updating an existing database, run 'update_db_schema.php' instead.
-- ALTER TABLE users
--     ADD COLUMN IF NOT EXISTS is_verified        BOOLEAN      DEFAULT TRUE,
--     ADD COLUMN IF NOT EXISTS verification_token VARCHAR(255) NULL;

-- Mark all pre-existing accounts as verified (they signed up before verification was added)
UPDATE users SET is_verified = TRUE WHERE is_verified = FALSE OR is_verified IS NULL;
-- ============================================================
