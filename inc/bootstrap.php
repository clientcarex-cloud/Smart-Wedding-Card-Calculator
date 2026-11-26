<?php
declare(strict_types=1);

/* ------------------------------------------------------------------
 *  Smart Wedding Cards Calculator — core bootstrap
 *  MySQL storage (inc/db.php), sessions, auth + CSRF helpers.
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

const APP_TIMEZONE = 'Asia/Kolkata';   // change to your local timezone if needed
date_default_timezone_set(APP_TIMEZONE);

const BACKUP_KEEP_DAYS = 14;   // daily backups older than this are removed
const BACKUP_KEEP_MIN  = 5;    // …but always keep at least this many

if (PHP_SAPI !== 'cli') {
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

require __DIR__ . '/db.php';   // MySQL connection, schema, backups

// First run on a new server: send visitors to the one-time database setup
if (PHP_SAPI !== 'cli' && !app_config() && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'setup.php') redirect('setup.php');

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
    $pdo->prepare("INSERT IGNORE INTO wedding_members (wedding_id, user_id, role) VALUES (?, ?, 'host')")->execute([$id, $uid]);
    return $id;
}

/** Wedding row + caller's role, or null if the user is not a member. */
function wedding_for(int $wid, int $uid): ?array
{
    $st = db()->prepare('SELECT w.*, m.role, m.perm_print, m.perm_live, u.name AS owner_name
        FROM weddings w
        JOIN wedding_members m ON m.wedding_id = w.id AND m.user_id = ?
        JOIN users u ON u.id = w.owner_id
        WHERE w.id = ?');
    $st->execute([$uid, $wid]);
    $w = $st->fetch();
    if (!$w) return null;
    $w['is_owner'] = (int)$w['owner_id'] === $uid;
    // Permissions the owner gives each member: add/edit (role = host), print, live stream
    $w['can_edit']  = $w['is_owner'] || $w['role'] === 'host';
    $w['can_print'] = $w['is_owner'] || (int)$w['perm_print'] === 1;
    $w['can_live']  = $w['is_owner'] || (int)$w['perm_live'] === 1;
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
    db()->prepare('UPDATE weddings SET version = version + 1, last_action = ? WHERE id = ?')->execute([mb_substr($action, 0, 250), $wid]);
}

/** Join a wedding by invite code. Returns wedding id or null if the code is invalid. */
function accept_invite(string $code, array $user): ?int
{
    $w = wedding_by_code($code);
    if (!$w) return null;
    $st = db()->prepare("INSERT IGNORE INTO wedding_members (wedding_id, user_id, role) VALUES (?, ?, 'viewer')");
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
