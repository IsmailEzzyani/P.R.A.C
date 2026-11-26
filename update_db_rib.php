<?php
require 'config.php';

// Set script timeout for processing users
set_time_limit(0);

try {
    // Add columns to existing tables
    // 1. Add rib column to users
    $query = "ALTER TABLE users ADD COLUMN IF NOT EXISTS rib VARCHAR(24) UNIQUE;";
    $conn->query($query);
    echo "Added rib column to users table if it didn't exist.<br>";

    // 2. Add recipient_rib and verification_match to transactions
    $query = "ALTER TABLE transactions 
              ADD COLUMN IF NOT EXISTS recipient_rib VARCHAR(24) NULL,
              ADD COLUMN IF NOT EXISTS verification_match BOOLEAN DEFAULT FALSE;";
    $conn->query($query);
    echo "Added recipient_rib and verification_match columns to transactions table if they didn't exist.<br>";

    // 3. Generate RIBs for all existing users that do not have one
    $result = $conn->query("SELECT id FROM users WHERE rib IS NULL OR rib = ''");

    if ($result && $result->num_rows > 0) {
        $update_stmt = $conn->prepare("UPDATE users SET rib = ? WHERE id = ?");

        while ($user = $result->fetch_assoc()) {
            $user_id = $user['id'];

            // Loop until a unique RIB is assigned
            $assigned = false;
            while (!$assigned) {
                // Generate a 24-digit RIB
                // format: 001(Bank)-0001(Branch)-15digits-2digits
                $bank = "001";
                $branch = "0001";

                $account = "";
                for ($i = 0; $i < 15; $i++) {
                    $account .= mt_rand(0, 9);
                }

                $check = str_pad(mt_rand(0, 99), 2, "0", STR_PAD_LEFT);

                $rib = "{$bank}{$branch}{$account}{$check}";

                $update_stmt->bind_param("si", $rib, $user_id);
                if ($update_stmt->execute()) {
                    $assigned = true; // Unique RIB assigned successfully
                } elseif ($update_stmt->errno !== 1062) {
                    // Not a duplicate key error — something else went wrong
                    throw new Exception(
                        "Failed to assign RIB to user $user_id: " . $update_stmt->error,
                        $update_stmt->errno
                    );
                }
                // errno === 1062: duplicate key — loop retries with a new RIB
            }
        }
        $update_stmt->close();
        echo "Successfully generated RIBs for {$result->num_rows} users.<br>";
    } else {
        echo "All users currently have a RIB.<br>";
    }

    echo "<b>Database migration completed successfully!</b>";

} catch (Exception $e) {
    echo "An error occurred during database update: " . $e->getMessage();
}
?>