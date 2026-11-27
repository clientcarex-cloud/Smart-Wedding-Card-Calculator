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
    'pearl'    => ['Pearl Rose',     '#e8f1e6', '#8c1d3a'],
    'noor'     => ['Noor Ivory',     '#f6efe2', '#6b4430'],
    'gulab'    => ['Gulab Mint',     '#e3ecdb', '#8c1d3a'],
];

/** How a printed card is made: key => [label, emoji, short help]. Drives the 3D viewer. */
const PRINT_FORMATS = [
    'flat'     => ['Flat card',       '🃏', 'Single thick card, printed front & back'],
    'folded'   => ['Folded (book)',   '📖', 'Opens like a book — cover + inside spread'],
    'gatefold' => ['Gatefold',        '🚪', 'Two doors open from the centre to reveal the invitation'],
    'boxed'    => ['Box / Premium',   '🎁', 'Rigid box with lid — card and gifts inside'],
];

/** Finishing extras shown as badges: key => [label, emoji] */
const PRINT_FEATURES = [
    'foil'     => ['Gold foil',          '✨'],
    'laser'    => ['Laser-cut',          '🔆'],
    'emboss'   => ['Embossed',           '🫧'],
    'medallion'=> ['Metal name plate',   '🏅'],
    'envelope' => ['Matching envelope',  '✉️'],
    'insert'   => ['Extra insert cards', '🗂️'],
    'urdu'     => ['Urdu / Hindi text',  '🖋️'],
    'velvet'   => ['Velvet touch',       '🧶'],
];

/** Digital (online) invitation templates. Keys are card themes, so old e-invites keep working.
 *  key => [name, tagline, motif, gate colour, seal colour, best for] */
const DIGITAL_TEMPLATES = [
    'pearl'    => ['Pearl Rose',      'Mint paper, white roses & maroon script', 'rose',    '#dfeadb', '#b8c9b4', 'Nikah · Vidai · Walima'],
    'royal'    => ['Shahi Maroon',    'Velvet maroon with Mughal gold',          'mughal',  '#5e1530', '#b8862f', 'Wedding · Reception'],
    'emerald'  => ['Emerald Noor',    'Emerald jaali, crescent & lanterns',      'crescent','#0f4d3c', '#c9a24a', 'Nikah · Walima'],
    'midnight' => ['Midnight Mehfil', 'Starry navy night with gold lines',       'stars',   '#141b2e', '#c6a15b', 'Reception · Sangeet'],
    'blush'    => ['Blush Garden',    'Soft pink petals & watercolour',          'petals',  '#f7d9e2', '#d48aa3', 'Engagement · Wedding'],
    'marigold' => ['Genda Phool',     'Sunny marigold garlands',                 'marigold','#ffcf4d', '#d0621a', 'Haldi · Mehndi · Manja'],
    'lotus'    => ['Kamal Utsav',     'Saffron lotus temple art',                'lotus',   '#ffe3c2', '#c4501c', 'Shubh Vivah · Puja'],
    'peacock'  => ['Mor Pankh',       'Peacock teal with jewel accents',         'peacock', '#0d5c63', '#e2b04a', 'Sangeet · Engagement'],
    'ivory'    => ['Ivory Script',    'Clean ivory, fine lines, modern',         'minimal', '#f4efe4', '#9b8f7c', 'Modern · Court wedding'],
];

const CARD_CATEGORIES = [
    'wedding'    => ['Wedding',    '💍'],
    'nikah'      => ['Nikah',      '🌙'],
    'engagement' => ['Engagement', '💞'],
    'haldi'      => ['Haldi / Mehndi', '🌼'],
    'reception'  => ['Reception',  '🥂'],
    'other'      => ['Other',      '🎉'],
];

/** Religion of a design (shop filter). Muslim cards first; the others are ready for later. key => [label, emoji] */
const RELIGIONS = [
    'muslim'    => ['Muslim',    '🌙'],
    'hindu'     => ['Hindu',     '🪔'],
    'christian' => ['Christian', '✝️'],
    'sikh'      => ['Sikh',      '☬'],
    'all'       => ['Any faith', '✨'],
];

/** Who the account belongs to: key => [label, emoji, child word, own function, other function] */
const USER_SIDES = [
    'bride' => ['Bride side', '👰', 'daughter', 'nikah', 'valima'],
    'groom' => ['Groom side', '🤵', 'son', 'valima', 'nikah'],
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
        // extra lines used by richer cards & digital invites (all optional)
        'blessing'     => clip($c['blessing'] ?? '', 200),
        'hosts'        => clip($c['hosts'] ?? '', 200),
        'dress_women'  => clip($c['dress_women'] ?? '', 160),
        'dress_men'    => clip($c['dress_men'] ?? '', 160),
        'travel'       => clip($c['travel'] ?? '', 300),
        'stay'         => clip($c['stay'] ?? '', 300),
        'gifts'        => clip($c['gifts'] ?? '', 300),
        'events'       => [],
        // structured Muslim (Nikah / Valima) invitation from the smart details form
        'inv'          => clean_inv($c['inv'] ?? null),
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

/** The smart Muslim invitation details (bride side → Nikah card, groom side → Valima card). */
function clean_inv(mixed $v): ?array
{
    if (!is_array($v) || !isset(USER_SIDES[$v['side'] ?? ''])) return null;
    $fn = function (mixed $f): array {
        $f = is_array($f) ? $f : [];
        $hm = fn($t) => preg_match('/^\d{2}:\d{2}$/', (string)$t) ? $t : '';
        return [
            'date'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($f['date'] ?? '')) ? $f['date'] : '',
            'hijri'    => clip($f['hijri'] ?? '', 80),
            'hoff'     => max(-2, min(2, (int)($f['hoff'] ?? -1))),
            'time'     => clip($f['time'] ?? '', 60),
            'venue'    => clip($f['venue'] ?? '', 120),
            'address'  => clip($f['address'] ?? '', 200),
            'dinner'   => $hm($f['dinner'] ?? ''),
            'dvenue'   => clip($f['dvenue'] ?? '', 120),
            'daddress' => clip($f['daddress'] ?? '', 200),
        ];
    };
    return [
        'side'         => $v['side'],
        'lang'         => ($v['lang'] ?? '') === 'ur' ? 'ur' : 'en',
        'top'          => clip($v['top'] ?? '', 160),
        'guard_label'  => clip($v['guard_label'] ?? '', 60),
        'guardians'    => clip($v['guardians'] ?? '', 500),
        'hosts'        => clip($v['hosts'] ?? '', 200),
        'invite'       => clip($v['invite'] ?? '', 200),
        'title'        => clip($v['title'] ?? '', 60),
        'relation'     => clip($v['relation'] ?? '', 60),
        'bride'        => clip($v['bride'] ?? '', 60),
        'bride_q'      => clip($v['bride_q'] ?? '', 40),
        'bride_parent' => clip($v['bride_parent'] ?? '', 160),
        'groom'        => clip($v['groom'] ?? '', 60),
        'groom_q'      => clip($v['groom_q'] ?? '', 40),
        'groom_parent' => clip($v['groom_parent'] ?? '', 160),
        'insha'        => empty($v['insha']) ? 0 : 1,
        'box'          => empty($v['box']) ? 0 : 1,
        'nikah'        => $fn($v['nikah'] ?? null),
        'valima'       => $fn($v['valima'] ?? null),
        'closing'      => clip($v['closing'] ?? '', 200),
        'rsvp'         => clip($v['rsvp'] ?? '', 200),
    ];
}

/** The user's side ('bride' | 'groom') or '' when not chosen yet. */
function user_side(?array $u): string
{
    return isset(USER_SIDES[$u['side'] ?? '']) ? $u['side'] : '';
}

/** The invitation details the user saved (with the smart form), or null. */
function user_details(?array $u): ?array
{
    if (!$u || empty($u['card_details'])) return null;
    $c = content_from_json($u['card_details']);
    return $c['inv'] ? $c : null;
}

function save_user_details(int $uid, array $content): void
{
    $side = $content['inv']['side'] ?? null;
    db()->prepare('UPDATE users SET card_details = ?' . ($side ? ', side = ?' : '') . ' WHERE id = ?')
        ->execute($side ? [json_encode($content, JSON_UNESCAPED_UNICODE), $side, $uid] : [json_encode($content, JSON_UNESCAPED_UNICODE), $uid]);
}

function valid_religion(string $r): string
{
    return isset(RELIGIONS[$r]) ? $r : 'muslim';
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
    if (is_viewing_as()) redirect('admin?a=exit_view');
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
        'format' => isset(PRINT_FORMATS[$d['format'] ?? '']) ? $d['format'] : 'flat',
        'features' => design_features($d),
        'gallery' => array_values(array_filter(array_map(
            fn($g) => ($u = media_url($g['f'] ?? '')) ? ['src' => $u, 'label' => (string)($g['l'] ?? '')] : null,
            json_decode((string)($d['gallery'] ?? ''), true) ?: []))),
        'spin' => array_values(array_filter(array_map('media_url', json_decode((string)($d['spin'] ?? ''), true) ?: []))),
    ];
}

/** ['foil', 'envelope', …] — only known keys. */
function design_features(array $d): array
{
    return array_values(array_filter(explode(',', (string)($d['features'] ?? '')), fn($k) => isset(PRINT_FEATURES[$k])));
}

/** The best picture for a design card in the shop grid: first real photo, else null (3D art is drawn). */
function design_cover(array $pub): ?string
{
    return $pub['gallery'][0]['src'] ?? ($pub['spin'][0] ?? null);
}

/** Total cards of the user's own list (to fill the order quantity in one tap). */
function my_list_cards(int $uid): int
{
    $st = db()->prepare('SELECT COALESCE(SUM(g.cards), 0) FROM member_groups g JOIN weddings w ON w.id = g.wedding_id WHERE w.owner_id = ?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

/* ---------------- Digital invitations ---------------- */

function valid_template(string $t): string
{
    return isset(DIGITAL_TEMPLATES[$t]) ? $t : 'pearl';
}

/** Demo wording for a template's live preview (no database involved). */
function digital_sample(string $tpl): array
{
    $islamic = in_array($tpl, ['pearl', 'emerald', 'royal'], true);
    $hindu   = in_array($tpl, ['lotus', 'marigold'], true);
    $d = fn(int $days) => date('Y-m-d', strtotime("+$days days"));
    $base = [
        'bride' => 'Ayesha', 'groom' => 'Fahad',
        'bride_family' => 'D/o Mr. & Mrs. Imran Siddiqui', 'groom_family' => 'S/o Mr. & Mrs. Salim Ahmed',
        'dress_women' => 'Pastel or jewel tones', 'dress_men' => 'Sherwani or formal suit',
        'travel' => 'Valet parking at the venue. A shuttle leaves the city centre at 7:00 PM.',
        'stay' => 'Rooms are reserved for outstation guests at a hotel 5 minutes from the venue.',
        'gifts' => 'Your presence and duas are the greatest gift we could ask for.',
        'rsvp' => 'RSVP: Imran +91 98xxxxxx10', 'hashtag' => '#AyeshaWedsFahad',
    ];
    if ($islamic) {
        return clean_content($base + [
            'headline' => 'بسم الله الرحمن الرحيم', 'blessing' => 'Late Mr. & Mrs. Abdul Kareem Sahab',
            'hosts' => 'Mrs. & Mr. Imran Siddiqui', 'intro' => 'solicit your gracious presence on the auspicious occasion of the Nikah of their daughter',
            'message' => '"And among His signs is that He created for you mates from among yourselves, that you may dwell in tranquility with them." — Qur\'an 30:21',
            'closing' => 'With best compliments from the Siddiqui Family',
            'events' => [
                ['name' => 'Mehndi', 'date' => $d(58), 'time' => '19:00', 'venue' => "Bride's Residence", 'address' => 'Banjara Hills, Hyderabad'],
                ['name' => 'Nikah', 'date' => $d(60), 'time' => '13:30', 'venue' => 'Masjid-e-Noor', 'address' => 'Tolichowki, Hyderabad'],
                ['name' => 'Walima', 'date' => $d(61), 'time' => '20:00', 'venue' => 'Unique Palace', 'address' => 'Errakunta, Hyderabad'],
            ],
        ]);
    }
    if ($hindu) {
        return clean_content(array_merge($base, [
            'bride' => 'Ananya', 'groom' => 'Rohan', 'bride_family' => 'D/o Mr. & Mrs. Suresh Sharma', 'groom_family' => 'S/o Mr. & Mrs. Vikram Rao',
            'headline' => '॥ श्री गणेशाय नमः ॥', 'blessing' => 'Smt. & Shri Ramesh Sharma', 'hosts' => 'Mr. & Mrs. Suresh Sharma',
            'intro' => 'with the blessings of Lord Ganesha, joyfully invite you to the wedding of',
            'message' => 'Please grace the occasion and bless the couple as they take the seven sacred vows.',
            'gifts' => 'Your blessings are the greatest gift.', 'closing' => 'With warm regards from the Sharma Family', 'hashtag' => '#AnanyaWedsRohan',
            'events' => [
                ['name' => 'Haldi', 'date' => $d(58), 'time' => '10:00', 'venue' => 'Sharma Niwas', 'address' => 'Jubilee Hills, Hyderabad'],
                ['name' => 'Sangeet', 'date' => $d(59), 'time' => '19:00', 'venue' => 'Rose Garden Lawns', 'address' => 'Gachibowli, Hyderabad'],
                ['name' => 'Wedding', 'date' => $d(60), 'time' => '20:30', 'venue' => 'Grand Palace Hall', 'address' => 'Madhapur, Hyderabad'],
            ],
        ]));
    }
    return clean_content($base + [
        'headline' => 'Together with their families', 'hosts' => '',
        'intro' => 'joyfully invite you to celebrate the wedding of',
        'message' => 'Good food, great music and lots of love — your presence is all the present we need.',
        'closing' => 'With love, Ayesha & Fahad',
        'events' => [
            ['name' => 'Sangeet', 'date' => $d(59), 'time' => '19:00', 'venue' => 'Rose Garden Lawns', 'address' => 'Gachibowli, Hyderabad'],
            ['name' => 'Wedding', 'date' => $d(60), 'time' => '19:30', 'venue' => 'Grand Palace Hall', 'address' => 'Madhapur, Hyderabad'],
            ['name' => 'Reception', 'date' => $d(61), 'time' => '20:00', 'venue' => 'Taj Krishna', 'address' => 'Banjara Hills, Hyderabad'],
        ],
    ]);
}

/** ['media.php?f=…', …] from the e-invite photos column. */
function einvite_photos(?string $json): array
{
    return array_values(array_filter(array_map('media_url', json_decode((string)$json, true) ?: [])));
}
