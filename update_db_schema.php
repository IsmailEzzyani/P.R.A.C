<?php
putenv("DB_HOST=127.0.0.1");
require "config.php";

echo "Updating database schema...\n";

// Add is_verified column if it doesn't exist
try {
    $conn->query("ALTER TABLE users ADD COLUMN is_verified BOOLEAN DEFAULT FALSE");
    echo "Added is_verified column.\n";
} catch (Exception $e) {
    echo "is_verified column might already exist.\n";
}

// Add verification_token column if it doesn't exist
try {
    $conn->query("ALTER TABLE users ADD COLUMN verification_token VARCHAR(255) NULL");
    echo "Added verification_token column.\n";
} catch (Exception $e) {
    echo "verification_token column might already exist.\n";
}

// Add preferred_currency column if it doesn't exist
try {
    $conn->query("ALTER TABLE users ADD COLUMN preferred_currency VARCHAR(3) DEFAULT 'USD'");
    echo "Added preferred_currency column.\n";
} catch (Exception $e) {
    echo "preferred_currency column might already exist.\n";
}

// Add language column if it doesn't exist
try {
    $conn->query("ALTER TABLE users ADD COLUMN language VARCHAR(50) DEFAULT 'English'");
    echo "Added language column.\n";
} catch (Exception $e) {
    echo "language column might already exist.\n";
}

// Add address column if it doesn't exist
try {
    $conn->query("ALTER TABLE users ADD COLUMN address TEXT NULL");
    echo "Added address column.\n";
} catch (Exception $e) {
    echo "address column might already exist.\n";
}

// Add dob column if it doesn't exist
try {
    $conn->query("ALTER TABLE users ADD COLUMN dob DATE NULL");
    echo "Added dob column.\n";
} catch (Exception $e) {
    echo "dob column might already exist.\n";
}

// Add two_factor_enabled column if it doesn't exist (2FA)
try {
    $conn->query("ALTER TABLE users ADD COLUMN two_factor_enabled BOOLEAN DEFAULT FALSE");
    echo "Added two_factor_enabled column.\n";
} catch (Exception $e) {
    echo "two_factor_enabled column might already exist.\n";
}

// Add two_factor_secret column if it doesn't exist (2FA TOTP secret)
try {
    $conn->query("ALTER TABLE users ADD COLUMN two_factor_secret VARCHAR(64) NULL");
    echo "Added two_factor_secret column.\n";
} catch (Exception $e) {
    echo "two_factor_secret column might already exist.\n";
}

// Add stripe_account_id column if it doesn't exist (Stripe Connect)
try {
    $conn->query("ALTER TABLE users ADD COLUMN stripe_account_id VARCHAR(100) NULL");
    echo "Added stripe_account_id column.\n";
} catch (Exception $e) {
    echo "stripe_account_id column might already exist.\n";
}

// Create user_balances table
try {
    $conn->query("CREATE TABLE IF NOT EXISTS user_balances (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        currency_code VARCHAR(3) NOT NULL,
        balance DECIMAL(15,2) DEFAULT 0.00,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_user_currency (user_id, currency_code),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Ensured user_balances table exists.\n";
} catch (Exception $e) {
    echo "Error creating user_balances table: " . $e->getMessage() . "\n";
}

// Migrate data from users table to user_balances
try {
    $users = $conn->query("SELECT id, wallet_usd, wallet_eur, wallet_gbp FROM users");
    while ($user = $users->fetch_assoc()) {
        $currencies = [
            'USD' => $user['wallet_usd'],
            'EUR' => $user['wallet_eur'],
            'GBP' => $user['wallet_gbp']
        ];
        foreach ($currencies as $code => $balance) {
            $stmt = $conn->prepare("INSERT IGNORE INTO user_balances (user_id, currency_code, balance) VALUES (?, ?, ?)");
            $stmt->bind_param("isd", $user['id'], $code, $balance);
            $stmt->execute();
            $stmt->close();
        }
    }
    echo "Migrated existing wallet data to user_balances table.\n";
} catch (Exception $e) {
    echo "Error during migration: " . $e->getMessage() . "\n";
}

echo "Database update complete.\n";

?>