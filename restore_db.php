<?php
/**
 * Database Restore Script
 *
 * Restores a backup created by backup_db.php into the prac database.
 *
 * Usage (CLI only):
 *   php restore_db.php                          # list available backups
 *   php restore_db.php backups/prac_backup_2026-01-01_030000.sql.gz
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die("CLI only.");
}

$backup_dir = __DIR__ . '/backups';

// Load .env (same logic as backup_db.php)
$config = [];
$env_path = __DIR__ . '/.env';
if (file_exists($env_path)) {
    $lines = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || strpos($line, '#') === 0 || strpos($line, '=') === false) continue;
        list($key, $value) = explode('=', $line, 2);
        $config[trim($key)] = trim($value);
    }
}

$host = $config['DB_HOST'] ?? '127.0.0.1';
$user = $config['DB_USER'] ?? 'root';
$pass = $config['DB_PASS'] ?? '';
$name = $config['DB_NAME'] ?? 'prac';
$port = $config['DB_PORT'] ?? 3306;

$file = $argv[1] ?? null;

// No argument → list available backups
if ($file === null) {
    echo "Available backups in $backup_dir:\n\n";
    $files = glob($backup_dir . '/prac_backup_*');
    if (!$files) {
        echo "  (none found)\n";
        exit(0);
    }
    usort($files, fn($a, $b) => filemtime($b) - filemtime($a));
    foreach ($files as $f) {
        printf("  %s  (%.1f KB)\n", basename($f), filesize($f) / 1024);
    }
    echo "\nUsage: php restore_db.php backups/<filename>\n";
    exit(0);
}

if (!file_exists($file)) {
    die("Backup file not found: $file\n");
}

echo "⚠️  RESTORING database '$name' from: $file\n";
echo "This will OVERWRITE existing data in the backed-up tables.\nType 'yes' to continue: ";
$confirmation = trim(fgets(STDIN));
if ($confirmation !== 'yes') {
    die("Aborted.\n");
}

// Decompress if needed
$sql = file_get_contents($file);
if (substr($file, -3) === '.gz') {
    $sql = gzdecode($sql);
    if ($sql === false) {
        die("Failed to decompress backup file.\n");
    }
}

$conn = new mysqli($host, $user, $pass, $name, $port);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error . "\n");
}

if ($conn->multi_query($sql)) {
    do {
        if ($result = $conn->store_result()) {
            $result->free();
        }
    } while ($conn->more_results() && $conn->next_result());
    if ($conn->errno) {
        die("Error during restore: " . $conn->error . "\n");
    }
    echo "\n✓ Restore completed successfully.\n";
} else {
    die("Restore failed: " . $conn->error . "\n");
}

$conn->close();
