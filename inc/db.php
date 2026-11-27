<?php
declare(strict_types=1);

/* ------------------------------------------------------------------
 *  MySQL / MariaDB storage: config, connection, schema, backups,
 *  and one-time import of an old SQLite database.
 * ------------------------------------------------------------------ */

const DB_TABLES = ['users', 'weddings', 'wedding_members', 'member_groups'];   // FK-safe order

/* ================================================================
 *  Config — saved by setup.php NEXT TO the app folder so deploys never erase it
 * ================================================================ */

/** Where the config file is written (and read first). SWCC_CONFIG overrides (testing). */
function config_write_path(): string
{
    if ($env = getenv('SWCC_CONFIG')) return $env;
    $app = dirname(__DIR__);
    $outside = dirname($app) . '/wedding-cards-config.php';
    return (is_file($outside) || is_writable(dirname($app))) ? $outside : $app . '/config.php';
}

function app_config(): ?array
{
    static $cfg = false;
    if ($cfg !== false) return $cfg;
    $app = dirname(__DIR__);
    $paths = getenv('SWCC_CONFIG') ? [getenv('SWCC_CONFIG')] : [dirname($app) . '/wedding-cards-config.php', $app . '/config.php'];
    foreach ($paths as $p) {
        if (is_file($p)) {
            $c = require $p;
            if (is_array($c) && !empty($c['name'])) return $cfg = $c;
        }
    }
    return $cfg = null;
}

function save_config(array $c): string
{
    $path = config_write_path();
    $php = "<?php\n// Smart Wedding Cards Calculator — MySQL settings (written by setup.php)\n"
         . "// Keep this file private. Delete it to run setup.php again.\nreturn " . var_export($c, true) . ";\n";
    if (file_put_contents($path, $php, LOCK_EX) === false) throw new RuntimeException("Could not write $path");
    @chmod($path, 0640);
    return $path;
}

/* ================================================================
 *  Connection
 * ================================================================ */

function mysql_connect_cfg(array $c): PDO
{
    $dsn = !empty($c['socket'])
        ? "mysql:unix_socket={$c['socket']};dbname={$c['name']};charset=utf8mb4"
        : 'mysql:host=' . ($c['host'] ?: 'localhost') . ';port=' . (int)($c['port'] ?? 3306) . ";dbname={$c['name']};charset=utf8mb4";
    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
        PDO::MYSQL_ATTR_FOUND_ROWS   => true,   // UPDATE reports matched rows, not only changed rows
        PDO::ATTR_TIMEOUT            => 5,
    ]);
    $offset = (new DateTime('now', new DateTimeZone(APP_TIMEZONE)))->format('P');
    $pdo->exec("SET time_zone = '$offset'");
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $cfg = app_config();
    if (!$cfg) {
        if (PHP_SAPI === 'cli') throw new RuntimeException('Database not set up yet. Open setup.php in your browser first.');
        if (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'setup.php') redirect('setup.php');
        throw new RuntimeException('Not configured');
    }
    try {
        $pdo = mysql_connect_cfg($cfg);
    } catch (PDOException $e) {
        error_log('Wedding cards: MySQL connection failed: ' . $e->getMessage());
        db_down_page();
    }
    ensure_schema($pdo);
    auto_backup($pdo);
    return $pdo;
}

/** Friendly page instead of a crash when MySQL is unreachable. */
function db_down_page(): never
{
    if (PHP_SAPI === 'cli') { fwrite(STDERR, "❌ Cannot connect to MySQL. Check the settings file: " . config_write_path() . "\n"); exit(1); }
    http_response_code(503);
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'api.php')) {
        header('Content-Type: application/json');
        exit(json_encode(['ok' => false, 'msg' => 'Database is not reachable right now. Please try again shortly.']));
    }
    exit('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font-family:system-ui;padding:40px 16px;text-align:center;color:#5e1530">'
       . '<div style="font-size:48px">🛠️</div><h2>Database not reachable</h2><p>Your data is safe. The app cannot reach MySQL right now — please try again in a minute.</p></body>');
}

/* ================================================================
 *  Schema
 * ================================================================ */

function schema_sql(): array
{
    $ev = '';
    foreach (array_keys(EVENTS) as $k) {
        $ev .= "  {$k}_on TINYINT(1) NOT NULL DEFAULT 0,\n  {$k}_count INT UNSIGNED NOT NULL DEFAULT 0,\n";
    }
    $tail = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        "CREATE TABLE IF NOT EXISTS users (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(60) NOT NULL,
          mobile VARCHAR(20) NOT NULL,
          pin_hash VARCHAR(255) NOT NULL,
          failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
          locked_until INT UNSIGNED NOT NULL DEFAULT 0,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_mobile (mobile)
        ) $tail",

        "CREATE TABLE IF NOT EXISTS weddings (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          owner_id INT UNSIGNED NOT NULL,
          name VARCHAR(80) NOT NULL,
          invite_code VARCHAR(16) NOT NULL,
          version INT UNSIGNED NOT NULL DEFAULT 1,
          live_by INT UNSIGNED NULL,
          live_since INT UNSIGNED NOT NULL DEFAULT 0,
          last_action VARCHAR(255) NOT NULL DEFAULT '',
          live_draft TEXT NULL,
          custom_events TEXT NULL,
          categories TEXT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_invite (invite_code),
          KEY idx_owner (owner_id),
          CONSTRAINT fk_wed_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
        ) $tail",

        "CREATE TABLE IF NOT EXISTS wedding_members (
          wedding_id INT UNSIGNED NOT NULL,
          user_id INT UNSIGNED NOT NULL,
          role VARCHAR(10) NOT NULL DEFAULT 'viewer',
          perm_print TINYINT(1) NOT NULL DEFAULT 0,
          perm_live TINYINT(1) NOT NULL DEFAULT 0,
          joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          last_seen INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (wedding_id, user_id),
          KEY idx_member_user (user_id),
          CONSTRAINT fk_wm_wedding FOREIGN KEY (wedding_id) REFERENCES weddings(id) ON DELETE CASCADE,
          CONSTRAINT fk_wm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) $tail",

        "CREATE TABLE IF NOT EXISTS member_groups (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          user_id INT UNSIGNED NOT NULL,
          wedding_id INT UNSIGNED NOT NULL,
          updated_by INT UNSIGNED NULL,
          name VARCHAR(80) NOT NULL,
          members INT UNSIGNED NOT NULL DEFAULT 0,
          cards INT UNSIGNED NOT NULL DEFAULT 1,
          category VARCHAR(16) NULL,
          sort_order INT NOT NULL DEFAULT 0,
$ev          extra TEXT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          KEY idx_groups_wedding (wedding_id),
          CONSTRAINT fk_mg_wedding FOREIGN KEY (wedding_id) REFERENCES weddings(id) ON DELETE CASCADE
        ) $tail",
    ];
}

function ensure_schema(PDO $pdo): void
{
    $have = $pdo->query("SHOW TABLES LIKE 'member_groups'")->fetchColumn();
    if (!$have) {
        foreach (schema_sql() as $sql) $pdo->exec($sql);
        return;
    }
    migrate_schema($pdo);
}

/** Add columns introduced after the first MySQL version (safe to run on every request). */
function migrate_schema(PDO $pdo): void
{
    $cols = $pdo->query("SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN ('perm_print', 'perm_live', 'live_draft', 'custom_events', 'extra', 'categories', 'category', 'sort_order', 'cards')")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('weddings.categories', $cols, true)) {
        $pdo->exec('ALTER TABLE weddings ADD COLUMN categories TEXT NULL AFTER custom_events');
    }
    if (!in_array('member_groups.category', $cols, true)) {
        $pdo->exec('ALTER TABLE member_groups ADD COLUMN category VARCHAR(16) NULL AFTER members');
    }
    // how many cards one group needs (existing groups keep 1 card each)
    if (!in_array('member_groups.cards', $cols, true)) {
        $pdo->exec('ALTER TABLE member_groups ADD COLUMN cards INT UNSIGNED NOT NULL DEFAULT 1 AFTER members');
    }
    if (!in_array('member_groups.sort_order', $cols, true)) {
        $pdo->exec('ALTER TABLE member_groups ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER category');
    }
    if (!in_array('weddings.custom_events', $cols, true)) {
        $pdo->exec('ALTER TABLE weddings ADD COLUMN custom_events TEXT NULL AFTER live_draft');
    }
    if (!in_array('member_groups.extra', $cols, true)) {
        $pdo->exec('ALTER TABLE member_groups ADD COLUMN extra TEXT NULL AFTER valima_count');
    }
    if (!in_array('weddings.live_draft', $cols, true)) {
        $pdo->exec('ALTER TABLE weddings ADD COLUMN live_draft TEXT NULL AFTER last_action');
    }
    if (!in_array('wedding_members.perm_live', $cols, true)) {
        if (!in_array('wedding_members.perm_print', $cols, true)) {
            $pdo->exec("ALTER TABLE wedding_members ADD COLUMN perm_print TINYINT(1) NOT NULL DEFAULT 0 AFTER role");
        }
        $pdo->exec("ALTER TABLE wedding_members ADD COLUMN perm_live TINYINT(1) NOT NULL DEFAULT 0 AFTER perm_print");
        perms_from_roles($pdo);
    }
}

/** Data from before per-member permissions: hosts keep everything they could do. */
function perms_from_roles(PDO $pdo): void
{
    $pdo->exec("UPDATE wedding_members SET perm_print = 1, perm_live = 1 WHERE role = 'host'");
}

/* ================================================================
 *  Backups (compressed SQL files, kept outside the app folder)
 * ================================================================ */

/** Folder for backups: next to the app (survives deploys). SWCC_DATA_DIR overrides (testing). */
function data_dir(): string
{
    static $dir = null;
    if ($dir !== null) return $dir;
    $app = dirname(__DIR__);
    $outside = dirname($app) . '/wedding-cards-data';
    if ($env = getenv('SWCC_DATA_DIR'))                                                        $dir = rtrim($env, '/');
    elseif (is_dir($outside) || (is_writable(dirname($outside)) && @mkdir($outside, 0775, true))) $dir = $outside;
    else                                                                                        $dir = $app . '/data';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    if (!is_file("$dir/.htaccess")) {
        @file_put_contents("$dir/.htaccess", "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
    }
    if (!is_file("$dir/index.html")) @file_put_contents("$dir/index.html", '');
    return $dir;
}

function backup_dir(): string
{
    $dir = data_dir() . '/backups';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    return $dir;
}

function sql_value(PDO $pdo, $v): string
{
    if ($v === null) return 'NULL';
    if (is_int($v) || is_float($v)) return (string)$v;
    return $pdo->quote((string)$v);
}

/** Dump all app tables to a .sql.gz file (one statement per line). Returns the path or null. */
function backup_db(PDO $pdo, string $reason = 'daily'): ?string
{
    $reason = preg_replace('/[^a-z0-9-]/', '', strtolower($reason)) ?: 'manual';
    $file = backup_dir() . '/wedding-' . date('Y-m-d_His') . "-$reason.sql.gz";
    $tmp = "$file.part";
    $gz = null;
    try {
        $pdo->beginTransaction();   // consistent snapshot across all tables
        $users  = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $groups = (int)$pdo->query('SELECT COUNT(*) FROM member_groups')->fetchColumn();
        $gz = gzopen($tmp, 'wb6');
        gzwrite($gz, "-- Smart Wedding Cards backup " . date('Y-m-d H:i:s') . " users=$users groups=$groups\n");
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=0;\n");
        foreach (array_reverse(DB_TABLES) as $t) gzwrite($gz, "DELETE FROM `$t`;\n");
        foreach (DB_TABLES as $t) {
            $st = $pdo->query("SELECT * FROM `$t`");
            $batch = []; $cols = null;
            while ($row = $st->fetch()) {
                $cols ??= '`' . implode('`,`', array_keys($row)) . '`';
                $batch[] = '(' . implode(',', array_map(fn($v) => sql_value($pdo, $v), $row)) . ')';
                if (count($batch) === 200) { gzwrite($gz, "INSERT INTO `$t` ($cols) VALUES " . implode(',', $batch) . ";\n"); $batch = []; }
            }
            if ($batch) gzwrite($gz, "INSERT INTO `$t` ($cols) VALUES " . implode(',', $batch) . ";\n");
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n-- end\n");
        gzclose($gz); $gz = null;
        $pdo->commit();
        rename($tmp, $file);
    } catch (Throwable $e) {
        if ($gz) gzclose($gz);
        if ($pdo->inTransaction()) $pdo->rollBack();
        @unlink($tmp);
        error_log('Wedding cards backup failed: ' . $e->getMessage());
        return null;
    }
    prune_backups();
    return $file;
}

/** Info from a backup's first line: ['users' => n, 'groups' => n] or null if not a valid backup. */
function backup_info(string $file): ?array
{
    $gz = @gzopen($file, 'rb');
    if (!$gz) return null;
    $line = (string)gzgets($gz, 4096);
    gzclose($gz);
    return preg_match('/users=(\d+) groups=(\d+)/', $line, $m) ? ['users' => (int)$m[1], 'groups' => (int)$m[2]] : null;
}

/** Replace all app data with a backup, in one transaction (all or nothing). */
function restore_backup(PDO $pdo, string $file): void
{
    if (!backup_info($file)) throw new RuntimeException('Not a valid backup file.');
    $gz = gzopen($file, 'rb');
    $complete = false;
    $oldPerms = false;   // backup made before per-member permissions existed
    $pdo->beginTransaction();
    try {
        while (($line = gzgets($gz)) !== false) {
            $line = rtrim($line, "\r\n");
            if ($line === '-- end') { $complete = true; continue; }
            if ($line === '' || str_starts_with($line, '--')) continue;
            if (str_starts_with($line, 'INSERT INTO `wedding_members`') && !str_contains(substr($line, 0, 300), '`perm_live`')) $oldPerms = true;
            $pdo->exec($line);
        }
        if (!$complete) throw new RuntimeException('Backup file is incomplete.');
        if ($oldPerms) perms_from_roles($pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    } finally {
        gzclose($gz);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}

/** All backups, newest first: [['file' => path, 'time' => mtime, 'size' => bytes], …] */
function list_backups(): array
{
    $out = [];
    foreach (glob(backup_dir() . '/wedding-*.sql.gz') ?: [] as $f) {
        $out[] = ['file' => $f, 'time' => filemtime($f), 'size' => filesize($f)];
    }
    usort($out, fn($a, $b) => [$b['time'], $b['file']] <=> [$a['time'], $a['file']]);
    return $out;
}

/** Remove backups older than BACKUP_KEEP_DAYS, always keeping the newest BACKUP_KEEP_MIN. */
function prune_backups(): void
{
    $cutoff = time() - BACKUP_KEEP_DAYS * 86400;
    foreach (array_slice(list_backups(), BACKUP_KEEP_MIN) as $b) {
        if ($b['time'] < $cutoff) @unlink($b['file']);
    }
}

/** Once per day, on the first request, take a backup automatically (no cron job needed). */
function auto_backup(PDO $pdo): void
{
    $stamp = backup_dir() . '/.last-daily';
    $today = date('Y-m-d');
    if (is_file($stamp) && trim((string)@file_get_contents($stamp)) === $today) return;
    if (!(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()) return;

    $lock = @fopen(backup_dir() . '/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return;
    try {
        clearstatcache();
        if (is_file($stamp) && trim((string)file_get_contents($stamp)) === $today) return;
        if (backup_db($pdo, 'daily')) file_put_contents($stamp, $today);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/* ================================================================
 *  One-time import from the old SQLite version
 * ================================================================ */

/** Old SQLite database files that may hold data from before the MySQL switch. */
function find_old_sqlite(): array
{
    $app = dirname(__DIR__);
    $c = [dirname($app) . '/wedding-cards-data/wedding.sqlite', $app . '/data/wedding.sqlite'];
    if (getenv('SWCC_DATA_DIR')) array_unshift($c, rtrim(getenv('SWCC_DATA_DIR'), '/') . '/wedding.sqlite');
    return array_values(array_filter(array_unique($c), 'is_file'));
}

/** Copy everything from an old SQLite file into empty MySQL tables. Returns counts. */
function import_sqlite(PDO $my, string $file): array
{
    if ((int)$my->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
        throw new RuntimeException('MySQL already has data — import only works into an empty database.');
    }
    $sq = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $srcTables = $sq->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);

    // $force: columns always inserted (filled by $map) even if the old file doesn't have them
    $copy = function (string $table, array $cols, ?callable $map = null, array $force = []) use ($sq, $my, $srcTables): int {
        if (!in_array($table, $srcTables, true)) return 0;
        $srcCols = array_column($sq->query("PRAGMA table_info($table)")->fetchAll(), 'name');
        $sel = array_values(array_intersect($cols, $srcCols));
        $insCols = array_values(array_unique(array_merge($sel, $force)));
        $ins = $my->prepare("INSERT INTO `$table` (`" . implode('`,`', $insCols) . '`) VALUES (' . implode(',', array_fill(0, count($insCols), '?')) . ')');
        $n = 0;
        foreach ($sq->query('SELECT `' . implode('`,`', $sel) . "` FROM $table") as $r) {
            if ($map) $r = $map($r);
            $ins->execute(array_map(fn($c) => $r[$c] ?? null, $insCols));
            $n++;
        }
        return $n;
    };

    $ev = [];
    foreach (array_keys(EVENTS) as $k) { $ev[] = "{$k}_on"; $ev[] = "{$k}_count"; }

    $my->exec('SET FOREIGN_KEY_CHECKS=0');
    $my->beginTransaction();
    try {
        $u = $copy('users', ['id', 'name', 'mobile', 'pin_hash', 'failed_attempts', 'locked_until', 'created_at']);
        $copy('weddings', ['id', 'owner_id', 'name', 'invite_code', 'version', 'last_action', 'created_at']);
        $copy('wedding_members', ['wedding_id', 'user_id', 'role', 'joined_at', 'last_seen']);

        // very old files: groups without a wedding → give each owner their own list
        $ownWedding = function (int $uid) use ($my): int {
            $st = $my->prepare('SELECT id FROM weddings WHERE owner_id = ? ORDER BY id LIMIT 1');
            $st->execute([$uid]);
            if ($id = $st->fetchColumn()) return (int)$id;
            $st = $my->prepare('SELECT name FROM users WHERE id = ?');
            $st->execute([$uid]);
            $first = explode(' ', trim((string)$st->fetchColumn()))[0] ?: 'My';
            $my->prepare('INSERT INTO weddings (owner_id, name, invite_code) VALUES (?, ?, ?)')->execute([$uid, "$first's Wedding", new_invite_code()]);
            $id = (int)$my->lastInsertId();
            $my->prepare("INSERT IGNORE INTO wedding_members (wedding_id, user_id, role) VALUES (?, ?, 'host')")->execute([$id, $uid]);
            return $id;
        };
        $g = $copy('member_groups', array_merge(['id', 'user_id', 'wedding_id', 'updated_by', 'name', 'members'], $ev, ['created_at', 'updated_at']),
            function (array $r) use ($ownWedding) {
                if (empty($r['wedding_id'])) $r['wedding_id'] = $ownWedding((int)$r['user_id']);
                return $r;
            }, ['wedding_id']);
        perms_from_roles($my);
        $my->commit();
    } catch (Throwable $e) {
        $my->rollBack();
        throw $e;
    } finally {
        $my->exec('SET FOREIGN_KEY_CHECKS=1');
    }
    return ['users' => $u, 'groups' => $g];
}
