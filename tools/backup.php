<?php
declare(strict_types=1);

/*
 *  Database backup tool (command line only)
 *
 *    php tools/backup.php                     → take a backup now
 *    php tools/backup.php list                → show all backups
 *    php tools/backup.php where               → show database + backup locations
 *    php tools/backup.php restore N           → restore backup number N from the list
 *                                               (your current data is backed up first)
 *    php tools/backup.php import-sqlite FILE  → copy an old SQLite database into empty MySQL
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); }
require __DIR__ . '/../inc/bootstrap.php';

$cmd = $argv[1] ?? 'now';

function human(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
}
function counts(?array $i): string
{
    return $i ? "{$i['users']} users, {$i['groups']} groups" : 'unreadable';
}
function live_counts(): string
{
    $p = db();
    return (int)$p->query('SELECT COUNT(*) FROM users')->fetchColumn() . ' users, '
         . (int)$p->query('SELECT COUNT(*) FROM member_groups')->fetchColumn() . ' groups';
}

switch ($cmd) {
    case 'now':
        $f = backup_db(db(), 'manual');
        if (!$f) { fwrite(STDERR, "❌ Backup failed (see PHP error log)\n"); exit(1); }
        echo "✅ Backup saved: $f (" . counts(backup_info($f)) . ")\n";
        break;

    case 'where':
        $c = app_config();
        echo "Database: MySQL " . ($c['socket'] ?? '') . ($c['host'] ?? '') . " / {$c['name']} (" . live_counts() . ")\n";
        echo "Settings: " . config_write_path() . "\n";
        echo "Backups:  " . backup_dir() . "\n";
        break;

    case 'list':
        $all = list_backups();
        if (!$all) { echo "No backups yet.\n"; break; }
        echo "Backups in " . backup_dir() . " (newest first):\n";
        foreach ($all as $i => $b) {
            printf("  %2d) %s  %-7s  %-22s  %s\n", $i + 1, date('Y-m-d H:i', $b['time']), human($b['size']), counts(backup_info($b['file'])), basename($b['file']));
        }
        echo "\nRestore one with:  php tools/backup.php restore <number>\n";
        break;

    case 'restore':
        $all = list_backups();
        $n = (int)($argv[2] ?? 0);
        if ($n < 1 || $n > count($all)) { fwrite(STDERR, "Choose a number from:  php tools/backup.php list\n"); exit(1); }
        $pick = $all[$n - 1]['file'];
        $info = backup_info($pick);
        if (!$info) { fwrite(STDERR, "❌ That backup file is damaged.\n"); exit(1); }

        echo "Restore " . basename($pick) . " (" . counts($info) . ")?\n";
        echo "Current data (" . live_counts() . ") will be backed up first. Type YES to continue: ";
        if (trim((string)fgets(STDIN)) !== 'YES') { echo "Cancelled.\n"; exit(0); }

        $safety = backup_db(db(), 'before-restore');
        if (!$safety) { fwrite(STDERR, "❌ Could not back up current data, restore cancelled.\n"); exit(1); }
        try {
            restore_backup(db(), $pick);
        } catch (Throwable $e) {
            fwrite(STDERR, "❌ Restore failed, nothing was changed: " . $e->getMessage() . "\n");
            exit(1);
        }
        echo "✅ Restored (" . live_counts() . "). Previous data kept in: " . basename($safety) . "\n";
        break;

    case 'import-sqlite':
        $file = $argv[2] ?? (find_old_sqlite()[0] ?? '');
        if (!$file || !is_file($file)) { fwrite(STDERR, "Give the path to the old wedding.sqlite file.\n"); exit(1); }
        try {
            $r = import_sqlite(db(), $file);
            echo "✅ Imported {$r['users']} users and {$r['groups']} groups from $file\n";
        } catch (Throwable $e) {
            fwrite(STDERR, "❌ " . $e->getMessage() . "\n");
            exit(1);
        }
        break;

    default:
        echo "Usage: php tools/backup.php [now|list|where|restore N|import-sqlite FILE]\n";
}
