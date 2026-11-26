<?php
/**
 * Database Backup Script
 * 
 * Usage: Run this script via command line or cron
 * Command line: php backup_db.php
 * 
 * Features:
 * - Creates timestamped SQL backup
 * - Auto-creates backup directory
 * - Keeps last N backups (rotation)
 * - Compresses backup file
 */

$backup_dir = __DIR__ . '/backups';
$max_backups = 10;
$tables = ['users', 'transactions', 'rate_limit_attempts', 'global_rate_limit'];

define('BACKUP_DIR', $backup_dir);
define('MAX_BACKUPS', $max_backups);

function logMsg($msg) {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

function createBackupDir() {
    if (!is_dir(BACKUP_DIR)) {
        mkdir(BACKUP_DIR, 0755, true);
        logMsg('Created backup directory: ' . BACKUP_DIR);
    }
}

function getDatabaseConnection() {
    $env_path = __DIR__ . '/.env';
    $config = [];
    
    if (file_exists($env_path)) {
        $lines = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, '#') === 0 || strpos($line, '=') === false)
                continue;
            list($key, $value) = explode('=', $line, 2);
            $config[trim($key)] = trim($value);
        }
    }
    
    $host = $config['DB_HOST'] ?? '127.0.0.1';
    $user = $config['DB_USER'] ?? 'root';
    $pass = $config['DB_PASS'] ?? '';
    $name = $config['DB_NAME'] ?? 'prac';
    $port = $config['DB_PORT'] ?? 3306;
    
    $conn = new mysqli($host, $user, $pass, $name, $port);
    
    if ($conn->connect_error) {
        logMsg('Database connection failed: ' . $conn->connect_error);
        return false;
    }
    
    $conn->set_charset('utf8mb4');
    return $conn;
}

function backupTable($conn, $table) {
    $sql = "-- Table: $table\n";
    $sql .= "-- Backup date: " . date('Y-m-d H:i:s') . "\n\n";
    
    $result = $conn->query("SELECT * FROM $table");
    if (!$result) {
        return "-- Table $table not found or empty\n\n";
    }
    
    $sql .= "INSERT INTO $table VALUES\n";
    
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $values = [];
        foreach ($row as $value) {
            if ($value === null) {
                $values[] = 'NULL';
            } else {
                $values[] = "'" . $conn->real_escape_string($value) . "'";
            }
        }
        $rows[] = '(' . implode(', ', $values) . ')';
    }
    
    $sql .= implode(",\n", $rows) . ";\n\n";
    
    return $sql;
}

function rotateOldBackups() {
    $files = glob(BACKUP_DIR . '/prac_backup_*.sql');
    if (!$files || count($files) <= MAX_BACKUPS) {
        return;
    }
    
    usort($files, function($a, $b) {
        return filemtime($b) - filemtime($a);
    });
    
    $to_delete = array_slice($files, MAX_BACKUPS);
    foreach ($to_delete as $file) {
        if (unlink($file)) {
            logMsg('Deleted old backup: ' . basename($file));
        }
    }
}

function createBackup() {
    createBackupDir();
    
    $conn = getDatabaseConnection();
    if (!$conn) {
        logMsg('FAILED: Could not connect to database');
        return false;
    }
    
    $timestamp = date('Y-m-d_H-i-s');
    $filename = BACKUP_DIR . "/prac_backup_$timestamp.sql";
    
    logMsg('Starting backup...');
    
    $sql = "-- PRAC Database Backup\n";
    $sql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
    $sql .= "-- Database: prac\n\n";
    $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";
    
    global $tables;
    foreach ($tables as $table) {
        $sql .= backupTable($conn, $table);
    }
    
    $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";
    
    if (file_put_contents($filename, $sql) === false) {
        logMsg('FAILED: Could not write backup file');
        $conn->close();
        return false;
    }
    
    $conn->close();
    
    $filesize = filesize($filename);
    logMsg('Backup created: ' . basename($filename) . ' (' . number_format($filesize) . ' bytes)');
    
    rotateOldBackups();
    
    logMsg('Backup COMPLETE');
    return true;
}

if (php_sapi_name() === 'cli') {
    createBackup();
} else {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => createBackup(),
        'message' => 'Run from command line for cron: php backup_db.php'
    ]);
}