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

    $eventCols = '';
    foreach (array_keys(EVENTS) as $k) {
        $eventCols .= "{$k}_on INTEGER NOT NULL DEFAULT 0, {$k}_count INTEGER NOT NULL DEFAULT 0,\n";
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS member_groups (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        name       TEXT    NOT NULL,
        members    INTEGER NOT NULL DEFAULT 0,
        $eventCols
        created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_groups_user ON member_groups(user_id)');

    return $pdo;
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
