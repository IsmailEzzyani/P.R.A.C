<?php
/**
 * Backup Scheduler Setup Helper
 *
 * Prints (and optionally installs) the cron entry / Windows scheduled task
 * needed to run backup_db.php automatically every day.
 *
 * Usage (CLI only):
 *   php backup_scheduler.php            # show instructions
 *   php backup_scheduler.php --install  # install a Windows scheduled task
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die("CLI only.");
}

$php_bin = PHP_BINARY;
$backup_script = __DIR__ . DIRECTORY_SEPARATOR . 'backup_db.php';
$log_file = __DIR__ . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'backup.log';

echo "====================================================\n";
echo " PRAC — Automated Backup Scheduler\n";
echo "====================================================\n\n";

echo "PHP binary   : $php_bin\n";
echo "Backup script: $backup_script\n";
echo "Log file     : $log_file\n\n";

echo "Schedule: daily at 03:00, keeping the last 10 backups.\n\n";

if (in_array('--install', $argv ?? []) && strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
    // ── Windows: create a scheduled task ────────────────────────────
    $taskName = 'PRAC_DailyBackup';
    $cmd = sprintf(
        'schtasks /Create /TN "%s" /SC DAILY /ST 03:00 /TR "%s %s" /F',
        $taskName,
        $php_bin,
        '"' . $backup_script . '"'
    );
    echo "Installing Windows scheduled task...\n";
    echo "Command: $cmd\n\n";
    passthru($cmd, $exitCode);
    if ($exitCode === 0) {
        echo "\n✓ Scheduled task '$taskName' created. It will run daily at 03:00.\n";
        echo "  Verify with: schtasks /Query /TN \"$taskName\"\n";
    } else {
        echo "\n✗ Failed to create the scheduled task. Run this shell as Administrator.\n";
    }
    exit($exitCode);
}

// ── Linux / macOS: print the crontab entry ────────────────────────────
echo "── Linux / macOS (add via `crontab -e`) ─────────────────────────\n";
echo sprintf(
    "0 3 * * * %s %s >> \"%s\" 2>&1\n",
    escapeshellarg($php_bin),
    escapeshellarg($backup_script),
    str_replace('\\', '/', $log_file)
);

echo "\n── Windows (manual one-time install, run as Administrator) ──────\n";
echo sprintf(
    "schtasks /Create /TN \"PRAC_DailyBackup\" /SC DAILY /ST 03:00 /TR \"%s \"%s\"\" /F\n",
    $php_bin,
    $backup_script
);

echo "\n── Off-site copies (recommended for real money) ─────────────────\n";
echo "After each backup, copy the newest file to remote storage, e.g.:\n";
echo "  aws s3 sync \"$(dirname " . escapeshellarg($backup_script) . ")/backups\" s3://prac-backups/\n";
echo "  rclone sync ./backups remote:prac-backups\n";
echo "\nRemember: backups/ is blocked from web access by .htaccess.\n";
