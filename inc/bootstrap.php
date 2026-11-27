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

const MAX_CUSTOM_EVENTS = 8;   // extra functions a list can add (stored per list)

/** Categories every list starts with (the owner can rename, reorder, add or delete) */
const DEFAULT_CATEGORIES = [
    ['k' => 'mat', 'l' => 'Maternal', 'e' => '👩'],
    ['k' => 'pat', 'l' => 'Paternal', 'e' => '👨'],
    ['k' => 'fri', 'l' => 'Friends',  'e' => '🤝'],
];
const MAX_CATEGORIES = 20;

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
require __DIR__ . '/commerce.php';   // card shop, orders, e-invites, super admin

// First run on a new server: send visitors to the one-time database setup
if (PHP_SAPI !== 'cli' && !app_config() && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'setup.php') redirect('setup');

// "View as" by a super admin is read-only: nothing can be changed while looking at someone's account
if (PHP_SAPI !== 'cli' && !empty($_SESSION['view_as_admin']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['logout.php', 'admin.php'], true)) {
    http_response_code(403);
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'api.php')) {
        header('Content-Type: application/json');
        exit(json_encode(['ok' => false, 'msg' => '👁️ View-only: you are viewing this account as admin.']));
    }
    exit('👁️ View-only: you are viewing this account as admin. <a href="admin?a=exit_view">Back to admin</a>');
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

/* ---------------- Functions (built-in + custom per list) ---------------- */

/** Custom functions saved on a list: [['k' => key, 'l' => label, 'e' => emoji], …] */
function custom_events(array $w): array
{
    $c = json_decode((string)($w['custom_events'] ?? ''), true);
    return is_array($c) ? array_values(array_filter($c, fn($x) => is_array($x) && preg_match('/^c[a-z0-9]{2,12}$/', (string)($x['k'] ?? '')))) : [];
}

/** All functions of a list, in order: key => ['label', 'emoji', 'cls', 'custom' => bool] */
function events_for(array $w): array
{
    $ev = [];
    foreach (EVENTS as $k => [$label, $emoji, $cls]) $ev[$k] = ['label' => $label, 'emoji' => $emoji, 'cls' => $cls, 'custom' => false];
    foreach (custom_events($w) as $i => $c) {
        $ev[$c['k']] = ['label' => (string)$c['l'], 'emoji' => (string)$c['e'], 'cls' => 'ev-cx ev-c' . ($i % 4), 'custom' => true];
    }
    return $ev;
}

/** Functions as a list for the browser. */
function events_public(array $events): array
{
    $out = [];
    foreach ($events as $k => $e) $out[] = ['key' => $k] + $e;
    return $out;
}

/** A group row's values for every function: ["{k}_on" => 0|1, "{k}_count" => n] */
function group_events(array $g, array $events): array
{
    $extra = json_decode((string)($g['extra'] ?? ''), true);
    if (!is_array($extra)) $extra = [];
    $out = [];
    foreach ($events as $k => $e) {
        if (!$e['custom']) { $on = (int)$g["{$k}_on"]; $n = (int)$g["{$k}_count"]; }
        else { $v = $extra[$k] ?? [0, 0]; $on = !empty($v[0]) ? 1 : 0; $n = $on ? (int)($v[1] ?? 0) : 0; }
        $out["{$k}_on"] = $on;
        $out["{$k}_count"] = $n;
    }
    return $out;
}

/** A list's categories in display order: [['k' => key, 'l' => label, 'e' => emoji], …] */
function categories_for(array $w): array
{
    if (($w['categories'] ?? null) === null) return DEFAULT_CATEGORIES;
    $c = json_decode((string)$w['categories'], true);
    return is_array($c) ? array_values(array_filter($c, fn($x) => is_array($x) && preg_match('/^[a-z0-9]{2,16}$/', (string)($x['k'] ?? '')))) : [];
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
    db()->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([time(), (int)$user['id']]);
    ensure_own_wedding((int)$user['id'], $user['name']);

    // came from the shop / e-invite page → go back there
    $back = (string)($_SESSION['after_login'] ?? '');
    unset($_SESSION['after_login']);

    if (!empty($_SESSION['pending_invite'])) {
        $wid = accept_invite($_SESSION['pending_invite'], $user);
        unset($_SESSION['pending_invite']);
        if ($wid) {
            $w = wedding_for($wid, (int)$user['id']);
            flash('ok', '🎉 You joined ' . ($w['name'] ?? 'the list'));
            redirect('dashboard?w=' . $wid);
        }
    }
    $dest = safe_back($back) ?: 'dashboard';
    // accounts made before we asked: are you from the groom's or the bride's side? (asked once)
    $st = db()->prepare('SELECT side FROM users WHERE id = ?');
    $st->execute([(int)$user['id']]);
    if (!isset(USER_SIDES[(string)$st->fetchColumn()])) { $_SESSION['after_side'] = $dest; redirect('side'); }
    redirect($dest);
}

/** Only local pages of this app (e.g. "design?id=3") are allowed as a return target. */
function safe_back(string $p): string
{
    return preg_match('#^[a-z_-]+(\.php)?(\?[A-Za-z0-9_=&%.+\-]*)?$#', $p) ? $p : '';
}

/** Send to login and come back to $back afterwards. */
function login_then(string $back): never
{
    $_SESSION['after_login'] = safe_back($back);
    redirect('./');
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
        $st = db()->prepare('SELECT id, name, mobile, side, card_details, is_admin, blocked FROM users WHERE id = ?');
        $st->execute([$_SESSION['uid']]);
        $user = $st->fetch() ?: null;
        // blocked accounts are signed out (an admin may still view them)
        if ($user && (int)$user['blocked'] === 1 && empty($_SESSION['view_as_admin'])) $user = null;
        if (!$user) unset($_SESSION['uid']);
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) redirect('./');
    return $u;
}

/** Keep digits only, allow a leading + */
function normalize_mobile(string $m): string
{
    $m = trim($m);
    $plus = str_starts_with($m, '+') ? '+' : '';
    return $plus . preg_replace('/\D+/', '', $m);
}
