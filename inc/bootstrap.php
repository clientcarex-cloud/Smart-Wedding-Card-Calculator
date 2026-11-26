<?php
declare(strict_types=1);

/* ------------------------------------------------------------------
 *  Smart Wedding Cards Calculator — core bootstrap
 *  SQLite storage, sessions, auth + CSRF helpers.
 * ------------------------------------------------------------------ */

const APP_NAME = 'Smart Wedding Cards Calculator';

/** Wedding events: key => [label, emoji, colour class] */
const EVENTS = [
    'manja'   => ['Manja',   '🌼', 'ev-manja'],
    'sanchak' => ['Sanchak', '🎁', 'ev-sanchak'],
    'shadi'   => ['Shadi',   '💍', 'ev-shadi'],
    'valima'  => ['Valima',  '🍽️', 'ev-valima'],
];

const MAX_LOGIN_ATTEMPTS = 5;
const LOCK_MINUTES       = 15;

ini_set('display_errors', '0');
error_reporting(E_ALL);

session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 30,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $dir = __DIR__ . '/../data';
    if (!is_dir($dir)) mkdir($dir, 0775, true);

    $pdo = new PDO('sqlite:' . $dir . '/wedding.sqlite', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');

    $pdo->exec('CREATE TABLE IF NOT EXISTS users (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        name            TEXT    NOT NULL,
        mobile          TEXT    NOT NULL UNIQUE,
        pin_hash        TEXT    NOT NULL,
        failed_attempts INTEGER NOT NULL DEFAULT 0,
        locked_until    INTEGER NOT NULL DEFAULT 0,
        created_at      TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');

    /* A wedding = one shared list of member groups. Owner invites others via QR. */
    $pdo->exec('CREATE TABLE IF NOT EXISTS weddings (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        owner_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        name        TEXT    NOT NULL,
        invite_code TEXT    NOT NULL UNIQUE,
        version     INTEGER NOT NULL DEFAULT 1,
        live_by     INTEGER,
        live_since  INTEGER NOT NULL DEFAULT 0,
        last_action TEXT    NOT NULL DEFAULT \'\',
        created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');

    /* role: host (can edit) | viewer (watch live) */
    $pdo->exec('CREATE TABLE IF NOT EXISTS wedding_members (
        wedding_id INTEGER NOT NULL REFERENCES weddings(id) ON DELETE CASCADE,
        user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        role       TEXT    NOT NULL DEFAULT \'viewer\',
        joined_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen  INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY (wedding_id, user_id)
    )');

    $eventCols = '';
    foreach (array_keys(EVENTS) as $k) {
        $eventCols .= "{$k}_on INTEGER NOT NULL DEFAULT 0, {$k}_count INTEGER NOT NULL DEFAULT 0,\n";
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS member_groups (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        wedding_id INTEGER REFERENCES weddings(id) ON DELETE CASCADE,
        updated_by INTEGER,
        name       TEXT    NOT NULL,
        members    INTEGER NOT NULL DEFAULT 0,
        $eventCols
        created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");

    // Migrate lists created before shared weddings existed
    $cols = array_column($pdo->query('PRAGMA table_info(member_groups)')->fetchAll(), 'name');
    if (!in_array('wedding_id', $cols, true)) {
        $pdo->exec('ALTER TABLE member_groups ADD COLUMN wedding_id INTEGER REFERENCES weddings(id) ON DELETE CASCADE');
        $pdo->exec('ALTER TABLE member_groups ADD COLUMN updated_by INTEGER');
    }
    $orphans = $pdo->query('SELECT DISTINCT g.user_id, u.name FROM member_groups g JOIN users u ON u.id = g.user_id WHERE g.wedding_id IS NULL')->fetchAll();
    foreach ($orphans as $o) {
        $wid = ensure_own_wedding((int)$o['user_id'], $o['name'], $pdo);
        $pdo->prepare('UPDATE member_groups SET wedding_id = ? WHERE user_id = ? AND wedding_id IS NULL')->execute([$wid, $o['user_id']]);
    }

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_groups_wedding ON member_groups(wedding_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_members_user ON wedding_members(user_id)');

    return $pdo;
}

/* ---------------- Weddings, roles & invites ---------------- */

function new_invite_code(): string
{
    $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < 10; $i++) $s .= $abc[random_int(0, strlen($abc) - 1)];
    return $s;
}

/** Returns the user's own wedding id, creating it on first use. */
function ensure_own_wedding(int $uid, string $userName, ?PDO $pdo = null): int
{
    $pdo ??= db();
    $st = $pdo->prepare('SELECT id FROM weddings WHERE owner_id = ? ORDER BY id LIMIT 1');
    $st->execute([$uid]);
    $id = $st->fetchColumn();
    if ($id) return (int)$id;

    $first = explode(' ', trim($userName))[0] ?: 'My';
    $pdo->prepare('INSERT INTO weddings (owner_id, name, invite_code) VALUES (?, ?, ?)')
        ->execute([$uid, "$first's Wedding", new_invite_code()]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT OR REPLACE INTO wedding_members (wedding_id, user_id, role) VALUES (?, ?, 'host')")->execute([$id, $uid]);
    return $id;
}

/** Wedding row + caller's role, or null if the user is not a member. */
function wedding_for(int $wid, int $uid): ?array
{
    $st = db()->prepare('SELECT w.*, m.role, u.name AS owner_name
        FROM weddings w
        JOIN wedding_members m ON m.wedding_id = w.id AND m.user_id = ?
        JOIN users u ON u.id = w.owner_id
        WHERE w.id = ?');
    $st->execute([$uid, $wid]);
    $w = $st->fetch();
    if (!$w) return null;
    $w['is_owner'] = (int)$w['owner_id'] === $uid;
    $w['can_edit'] = $w['is_owner'] || $w['role'] === 'host';
    return $w;
}

function wedding_by_code(string $code): ?array
{
    $st = db()->prepare('SELECT w.*, u.name AS owner_name FROM weddings w JOIN users u ON u.id = w.owner_id WHERE w.invite_code = ?');
    $st->execute([strtoupper($code)]);
    return $st->fetch() ?: null;
}

/** Bump the version so every open screen re-syncs, and record what happened. */
function touch_wedding(int $wid, string $action): void
{
    db()->prepare('UPDATE weddings SET version = version + 1, last_action = ? WHERE id = ?')->execute([$action, $wid]);
}

/** Join a wedding by invite code. Returns wedding id or null if the code is invalid. */
function accept_invite(string $code, array $user): ?int
{
    $w = wedding_by_code($code);
    if (!$w) return null;
    $st = db()->prepare("INSERT OR IGNORE INTO wedding_members (wedding_id, user_id, role) VALUES (?, ?, 'viewer')");
    $st->execute([$w['id'], $user['id']]);
    if ($st->rowCount()) touch_wedding((int)$w['id'], "{$user['name']} joined");
    return (int)$w['id'];
}

function clean_code(string $c): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $c));
}

/** After login/register: accept a pending QR invite if there is one, then go to the right list. */
function finish_login(array $user): never
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id'];
    ensure_own_wedding((int)$user['id'], $user['name']);

    if (!empty($_SESSION['pending_invite'])) {
        $wid = accept_invite($_SESSION['pending_invite'], $user);
        unset($_SESSION['pending_invite']);
        if ($wid) {
            $w = wedding_for($wid, (int)$user['id']);
            flash('ok', '🎉 You joined ' . ($w['name'] ?? 'the list'));
            redirect('dashboard.php?w=' . $wid);
        }
    }
    redirect('dashboard.php');
}

function base_url(): string
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    return ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $dir;
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Session expired. Please go back and try again.');
    }
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function current_user(): ?array
{
    if (empty($_SESSION['uid'])) return null;
    static $user = null;
    if ($user === null) {
        $st = db()->prepare('SELECT id, name, mobile FROM users WHERE id = ?');
        $st->execute([$_SESSION['uid']]);
        $user = $st->fetch() ?: null;
        if (!$user) unset($_SESSION['uid']);
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) redirect('index.php');
    return $u;
}

/** Keep digits only, allow a leading + */
function normalize_mobile(string $m): string
{
    $m = trim($m);
    $plus = str_starts_with($m, '+') ? '+' : '';
    return $plus . preg_replace('/\D+/', '', $m);
}
