<?php
declare(strict_types=1);

/* ------------------------------------------------------------------
 *  Card shop, orders, free e-invites, super admin & "view as".
 * ------------------------------------------------------------------ */

const CURRENCY = '₹';
const SITE_BRAND = 'Weds Card';

/** Card themes drawn by assets/cards.js + cards.css: key => [name, background, accent] */
const CARD_THEMES = [
    'royal'    => ['Royal Maroon',   '#5e1530', '#e2b65c'],
    'blush'    => ['Blush Floral',   '#fde8ee', '#c2547a'],
    'emerald'  => ['Emerald Mughal', '#0f4d3c', '#e7c56b'],
    'marigold' => ['Marigold',       '#ffc93c', '#b4410f'],
    'midnight' => ['Midnight Gold',  '#141b2e', '#d8b46a'],
    'ivory'    => ['Ivory Minimal',  '#fbf7ef', '#3d3a35'],
    'lotus'    => ['Lotus Temple',   '#fff1df', '#c4501c'],
    'peacock'  => ['Peacock Teal',   '#0d5c63', '#f2c14e'],
];

const CARD_CATEGORIES = [
    'wedding'    => ['Wedding',    '💍'],
    'nikah'      => ['Nikah',      '🌙'],
    'engagement' => ['Engagement', '💞'],
    'haldi'      => ['Haldi / Mehndi', '🌼'],
    'reception'  => ['Reception',  '🥂'],
    'other'      => ['Other',      '🎉'],
];

const CARD_STYLES = ['traditional' => 'Traditional', 'islamic' => 'Islamic', 'floral' => 'Floral', 'modern' => 'Modern'];

/** Order flow: key => [label, emoji] (in order) */
const ORDER_STATUSES = [
    'placed'    => ['Order placed',   '🧾'],
    'confirmed' => ['Confirmed',      '✅'],
    'proof'     => ['Proof shared',   '🖼️'],
    'printing'  => ['Printing',       '🖨️'],
    'shipped'   => ['Shipped',        '🚚'],
    'delivered' => ['Delivered',      '🎁'],
    'cancelled' => ['Cancelled',      '❌'],
];

const MAX_QTY = 20000;
const MAX_EVENTS_ON_CARD = 8;

function money(float|string|int $v): string
{
    $v = (float)$v;
    return CURRENCY . (fmod($v, 1.0) == 0.0 ? number_format($v) : number_format($v, 2));
}

/* ---------------- Pricing ---------------- */

/** "300:40,500:36" → [[300, 40.0], [500, 36.0]] sorted by quantity */
function parse_tiers(string $t): array
{
    $out = [];
    foreach (preg_split('/[,\s]+/', trim($t)) ?: [] as $part) {
        if (preg_match('/^(\d+)\s*:\s*(\d+(?:\.\d+)?)$/', $part, $m) && (int)$m[1] > 0) $out[(int)$m[1]] = (float)$m[2];
    }
    ksort($out);
    $r = [];
    foreach ($out as $q => $p) $r[] = [$q, $p];
    return $r;
}

/** Price per card for a quantity (bulk tiers lower it). */
function unit_price(array $d, int $qty): float
{
    $p = (float)$d['price'];
    foreach (parse_tiers((string)$d['tiers']) as [$q, $tp]) if ($qty >= $q) $p = $tp;
    return $p;
}

/* ---------------- Card content (shared by printed orders & e-invites) ---------------- */

function clip(mixed $v, int $max): string
{
    $s = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$v) ?? '');
    return mb_substr($s, 0, $max);
}

/** Keep only known fields, trimmed and limited, so stored content is always safe and small. */
function clean_content(mixed $c): array
{
    if (!is_array($c)) $c = [];
    $out = [
        'headline'     => clip($c['headline'] ?? '', 120),
        'intro'        => clip($c['intro'] ?? '', 300),
        'bride'        => clip($c['bride'] ?? '', 60),
        'groom'        => clip($c['groom'] ?? '', 60),
        'bride_family' => clip($c['bride_family'] ?? '', 160),
        'groom_family' => clip($c['groom_family'] ?? '', 160),
        'message'      => clip($c['message'] ?? '', 600),
        'rsvp'         => clip($c['rsvp'] ?? '', 200),
        'closing'      => clip($c['closing'] ?? '', 200),
        'hashtag'      => clip($c['hashtag'] ?? '', 40),
        'events'       => [],
    ];
    foreach (array_slice(is_array($c['events'] ?? null) ? $c['events'] : [], 0, MAX_EVENTS_ON_CARD) as $ev) {
        if (!is_array($ev)) continue;
        $row = [
            'name'  => clip($ev['name'] ?? '', 40),
            'date'  => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($ev['date'] ?? '')) ? $ev['date'] : '',
            'time'  => preg_match('/^\d{2}:\d{2}$/', (string)($ev['time'] ?? '')) ? $ev['time'] : '',
            'venue' => clip($ev['venue'] ?? '', 120),
            'address' => clip($ev['address'] ?? '', 200),
        ];
        if ($row['name'] !== '' || $row['venue'] !== '' || $row['date'] !== '') $out['events'][] = $row;
    }
    return $out;
}

function content_from_json(?string $json): array
{
    return clean_content(json_decode((string)$json, true));
}

function valid_theme(string $t): string
{
    return isset(CARD_THEMES[$t]) ? $t : 'royal';
}

function json_attr(mixed $v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/* ---------------- Codes ---------------- */

function random_code(int $len, string $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'): string
{
    $s = '';
    for ($i = 0; $i < $len; $i++) $s .= $abc[random_int(0, strlen($abc) - 1)];
    return $s;
}

/** Friendly e-invite link part: "ayesha-fahad-k7q2" */
function new_slug(string $a, string $b): string
{
    $base = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', "$a $b") ?: ''), '-'));
    $base = substr($base, 0, 16) ?: 'invite';
    return rtrim($base, '-') . '-' . random_code(4, 'abcdefghjkmnpqrstuvwxyz23456789');
}

/* ---------------- Admin & "view as" ---------------- */

function is_admin(?array $u = null): bool
{
    $u ??= current_user();
    return $u && (int)($u['is_admin'] ?? 0) === 1 && !is_viewing_as();
}

function require_admin(): array
{
    $u = require_login();
    if (is_viewing_as()) redirect('admin.php?a=exit_view');
    if (!is_admin($u)) { http_response_code(403); exit('Not allowed.'); }
    return $u;
}

/** True while a super admin is looking at the app as another user (read-only). */
function is_viewing_as(): bool
{
    return !empty($_SESSION['view_as_admin']);
}

function admin_log(int $adminId, string $action, string $target = ''): void
{
    db()->prepare('INSERT INTO admin_log (admin_id, action, target, ip) VALUES (?, ?, ?, ?)')
        ->execute([$adminId, mb_substr($action, 0, 40), mb_substr($target, 0, 255), substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
}

/* ---------------- Uploaded images (admin only), kept outside the app folder ---------------- */

function upload_dir(): string
{
    $dir = data_dir() . '/uploads';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    return $dir;
}

/** Save an uploaded image, return its file name (or throw with a friendly message). */
function save_upload(array $f): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed. Please try a smaller image.');
    if ($f['size'] > 4 * 1024 * 1024) throw new RuntimeException('Image must be under 4 MB.');
    $info = @getimagesize($f['tmp_name']);
    $ext = match ($info[2] ?? 0) { IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', default => '' };
    if (!$ext) throw new RuntimeException('Please upload a JPG, PNG or WEBP image.');
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], upload_dir() . '/' . $name)) throw new RuntimeException('Could not save the image.');
    return $name;
}

function media_url(?string $name): ?string
{
    return $name && preg_match('/^[a-f0-9]{24}\.(jpg|png|webp)$/', $name) ? 'media.php?f=' . $name : null;
}

/** A design row as data for the card renderer. */
function design_public(array $d): array
{
    return [
        'id' => (int)$d['id'], 'title' => $d['title'], 'theme' => valid_theme($d['theme']),
        'category' => $d['category'], 'style' => $d['style'],
        'price' => (float)$d['price'], 'mrp' => (float)$d['mrp'], 'min' => (int)$d['min_qty'],
        'tiers' => parse_tiers((string)$d['tiers']), 'image' => media_url($d['image']),
    ];
}

/** Total cards of the user's own list (to fill the order quantity in one tap). */
function my_list_cards(int $uid): int
{
    $st = db()->prepare('SELECT COALESCE(SUM(g.cards), 0) FROM member_groups g JOIN weddings w ON w.id = g.wedding_id WHERE w.owner_id = ?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}
