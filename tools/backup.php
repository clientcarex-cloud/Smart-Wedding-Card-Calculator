<?php
declare(strict_types=1);

/*
 *  Database backup tool (command line only)
 *
 *    php tools/backup.php              → take a backup now
 *    php tools/backup.php list         → show all backups
 *    php tools/backup.php where        → show where the database is stored
 *    php tools/backup.php restore N    → restore backup number N from the list
 *                                        (your current data is backed up first)
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); }
require __DIR__ . '/../inc/bootstrap.php';

$cmd = $argv[1] ?? 'now';

function human(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
}

function summary(string $file): string
{
    try {
        $p = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $u = (int)$p->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $g = (int)$p->query('SELECT COUNT(*) FROM member_groups')->fetchColumn();
        return "$u users, $g groups";
    } catch (Throwable $e) {
        return 'unreadable';
    }
}

switch ($cmd) {
    case 'now':
        $f = backup_db(db(), 'manual');
        if (!$f) { fwrite(STDERR, "❌ Backup failed (see PHP error log)\n"); exit(1); }
        echo "✅ Backup saved: $f (" . summary($f) . ")\n";
        break;

    case 'where':
        echo "Database: " . db_path() . " (" . summary(db_path()) . ")\nBackups:  " . backup_dir() . "\n";
        break;

    case 'list':
        $all = list_backups();
        if (!$all) { echo "No backups yet.\n"; break; }
        echo "Backups in " . backup_dir() . " (newest first):\n";
        foreach ($all as $i => $b) {
            printf("  %2d) %s  %-8s  %s  %s\n", $i + 1, date('Y-m-d H:i', $b['time']), human($b['size']), summary($b['file']), basename($b['file']));
        }
        echo "\nRestore one with:  php tools/backup.php restore <number>\n";
        break;

    case 'restore':
        $all = list_backups();
        $n = (int)($argv[2] ?? 0);
        if ($n < 1 || $n > count($all)) { fwrite(STDERR, "Choose a number from:  php tools/backup.php list\n"); exit(1); }
        $pick = $all[$n - 1]['file'];
        if (summary($pick) === 'unreadable') { fwrite(STDERR, "❌ That backup file is damaged.\n"); exit(1); }

        echo "Restore " . basename($pick) . " (" . summary($pick) . ")?\n";
        echo "Current data (" . summary(db_path()) . ") will be backed up first. Type YES to continue: ";
        if (trim((string)fgets(STDIN)) !== 'YES') { echo "Cancelled.\n"; exit(0); }

        $safety = backup_db(db(), 'before-restore');
        if (!$safety) { fwrite(STDERR, "❌ Could not back up current data, restore cancelled.\n"); exit(1); }

        $tmp = db_path() . '.restoring';
        if (!copy($pick, $tmp)) { fwrite(STDERR, "❌ Copy failed.\n"); exit(1); }
        @unlink(db_path() . '-wal');
        @unlink(db_path() . '-shm');
        rename($tmp, db_path());
        echo "✅ Restored. Previous data kept in: " . basename($safety) . "\n";
        break;

    default:
        echo "Usage: php tools/backup.php [now|list|where|restore N]\n";
}
