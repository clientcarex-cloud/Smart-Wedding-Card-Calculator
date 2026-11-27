<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

/* ------------------------------------------------------------------
 *  JSON API used by the dashboard.
 *  GET  ?a=sync&w=ID&v=VERSION   → live sync (returns full state only when changed)
 *  POST ?a=<action>&w=ID          → edits (header X-CSRF required)
 * ------------------------------------------------------------------ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(string $msg, int $code = 400): never { out(['ok' => false, 'msg' => $msg], $code); }

$user = current_user();
if (!$user) fail('Please login again.', 401);
$uid = (int)$user['id'];

$a   = (string)($_GET['a'] ?? '');
$wid = (int)($_GET['w'] ?? 0);
$w   = wedding_for($wid, $uid);
if (!$w) fail('You are not a member of this list.', 403);

$EV = events_for($w);       // built-in + this list's custom functions
$CATS = categories_for($w); // this list's categories, in order
$CATKEYS = array_column($CATS, 'k');

const LIVE_TIMEOUT = 45;   // live ends if the host disappears this long
const ONLINE_WINDOW = 12;  // seconds a member counts as "watching"

/* ================================================================
 *  SYNC (polling)
 * ================================================================ */
if ($a === 'sync') {
    session_write_close(); // don't block other requests from this browser
    $now = time();

    // presence (throttled) — an admin using "view as" stays invisible
    if (!is_viewing_as()) db()->prepare('UPDATE wedding_members SET last_seen = ? WHERE wedding_id = ? AND user_id = ? AND last_seen < ?')
        ->execute([$now, $wid, $uid, $now - 5]);

    // end a live session whose host went away
    if ($w['live_by']) {
        $st = db()->prepare('SELECT last_seen FROM wedding_members WHERE wedding_id = ? AND user_id = ?');
        $st->execute([$wid, $w['live_by']]);
        if ((int)$st->fetchColumn() < $now - LIVE_TIMEOUT) {
            db()->prepare('UPDATE weddings SET live_by = NULL, live_since = 0, live_draft = NULL, version = version + 1, last_action = ? WHERE id = ?')
                ->execute(['Live ended', $wid]);
            $w = wedding_for($wid, $uid);
        }
    }

    $st = db()->prepare('SELECT COUNT(*) FROM wedding_members WHERE wedding_id = ? AND last_seen >= ?');
    $st->execute([$wid, $now - ONLINE_WINDOW]);
    $watching = (int)$st->fetchColumn();

    $live = null;
    if ($w['live_by']) {
        $st = db()->prepare('SELECT name FROM users WHERE id = ?');
        $st->execute([$w['live_by']]);
        $live = ['by' => (int)$w['live_by'], 'name' => (string)$st->fetchColumn(), 'since' => (int)$w['live_since'],
                 // the Add / Edit popup the live host has open right now (shown to everyone watching)
                 'draft' => $w['live_draft'] ? json_decode($w['live_draft'], true) : null];
    }

    $light = ['ok' => true, 'v' => (int)$w['version'], 'live' => $live, 'watching' => $watching, 'action' => $w['last_action']];
    if ((int)($_GET['v'] ?? 0) === (int)$w['version']) out($light + ['same' => true]);

    // full state
    $st = db()->prepare('SELECT g.*, u.name AS by_name FROM member_groups g LEFT JOIN users u ON u.id = g.updated_by
                         WHERE g.wedding_id = ? ORDER BY g.id DESC');
    $st->execute([$wid]);
    $groups = [];
    foreach ($st as $g) {
        $row = ['id' => (int)$g['id'], 'name' => $g['name'], 'members' => (int)$g['members'],
                'cards' => max(0, (int)$g['cards']),
                'u' => $g['updated_at'], 'by' => (string)$g['by_name'],
                'cat' => in_array($g['category'], $CATKEYS, true) ? $g['category'] : '', 'pos' => (int)$g['sort_order']];
        $groups[] = $row + group_events($g, $EV);
    }

    $st = db()->prepare('SELECT u.id, u.name, m.role, m.perm_print, m.perm_live, m.last_seen FROM wedding_members m JOIN users u ON u.id = m.user_id
                         WHERE m.wedding_id = ? ORDER BY (u.id = ?) DESC, m.role = \'host\' DESC, u.name');
    $st->execute([$wid, $w['owner_id']]);
    $members = array_map(function ($m) use ($w, $now) {
        $owner = (int)$m['id'] === (int)$w['owner_id'];
        return [
            'id' => (int)$m['id'], 'name' => $m['name'],
            'role'   => $owner ? 'owner' : $m['role'],
            'edit'   => $owner || $m['role'] === 'host',
            'print'  => $owner || (int)$m['perm_print'] === 1,
            'live'   => $owner || (int)$m['perm_live'] === 1,
            'online' => (int)$m['last_seen'] >= $now - ONLINE_WINDOW,
        ];
    }, $st->fetchAll());

    out($light + [
        'wedding' => [
            'id' => $wid, 'name' => $w['name'], 'owner' => $w['owner_name'],
            'is_owner' => $w['is_owner'], 'can_edit' => $w['can_edit'],
            'can_print' => $w['can_print'], 'can_live' => $w['can_live'],
            'invite' => $w['can_edit'] ? base_url() . '/join.php?code=' . $w['invite_code'] : null,
        ],
        'events'  => events_public($EV),
        'categories' => $CATS,
        'groups'  => $groups,
        'members' => $members,
    ]);
}

/* ================================================================
 *  WRITE ACTIONS
 * ================================================================ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Bad request', 405);
if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) fail('Session expired, please reload.', 419);
session_write_close();

$in = json_decode((string)file_get_contents('php://input'), true) ?: [];
$me = $user['name'];

$requireEdit  = function () use ($w) { if (!$w['can_edit']) fail('Ask the owner for ✏️ Add / Edit permission.', 403); };
$requireOwner = function () use ($w) { if (!$w['is_owner']) fail('Only the owner can do this.', 403); };
$requireLive  = function () use ($w) { if (!$w['can_live']) fail('Ask the owner for 🔴 Live permission.', 403); };

/** Stop the live session if this user is running it. */
function end_live_of(int $wid, int $target): void
{
    db()->prepare('UPDATE weddings SET live_by = NULL, live_since = 0, live_draft = NULL WHERE id = ? AND live_by = ?')->execute([$wid, $target]);
}

/** Turn incoming group data into clean DB columns (custom functions go into the `extra` JSON column). */
function group_cols(array $g, array $events, array $catKeys): array
{
    $name    = trim((string)($g['name'] ?? ''));
    $members = max(0, min(100000, (int)($g['members'] ?? 0)));
    if ($name === '' || mb_strlen($name) > 80) fail('Please enter a group name (max 80 characters).');
    if ($members < 1) fail('Members must be at least 1.');
    $cols = ['name' => $name, 'members' => $members];
    // cards this group needs per function; 0 = invitation sent online, no printed card
    // (left out = keep the stored value / default 1, e.g. CSV re-import)
    if (isset($g['cards'])) $cols['cards'] = max(0, min(1000, (int)$g['cards']));
    $extra = [];
    foreach ($events as $k => $e) {
        $on = !empty($g["{$k}_on"]) ? 1 : 0;
        $n  = $on ? max(0, min($members, (int)($g["{$k}_count"] ?? 0))) : 0;
        if ($e['custom']) { if ($on) $extra[$k] = [1, $n]; continue; }
        $cols["{$k}_on"]    = $on;
        $cols["{$k}_count"] = $n;
    }
    $cols['extra'] = $extra ? json_encode($extra) : null;
    $cat = (string)($g['cat'] ?? '');
    $cols['category'] = in_array($cat, $catKeys, true) ? $cat : null;
    return $cols;
}

/** A stored group as form input (name, members, k_on, k_count …). */
function group_input(array $g, array $events): array
{
    return ['name' => $g['name'], 'members' => (int)$g['members'], 'cards' => max(0, (int)$g['cards']), 'cat' => (string)$g['category']] + group_events($g, $events);
}

function insert_group(int $wid, int $uid, array $cols): void
{
    // new groups go to the end of the custom order
    $st = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM member_groups WHERE wedding_id = ?');
    $st->execute([$wid]);
    $cols['sort_order'] = (int)$st->fetchColumn();
    $names = implode(', ', array_keys($cols));
    $binds = implode(', ', array_map(fn($c) => ":$c", array_keys($cols)));
    db()->prepare("INSERT INTO member_groups (user_id, wedding_id, updated_by, $names) VALUES (:uid, :wid, :ub, $binds)")
        ->execute($cols + ['uid' => $uid, 'wid' => $wid, 'ub' => $uid]);
}

function update_group(int $wid, int $uid, int $id, array $cols): int
{
    $set = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($cols)));
    $st = db()->prepare("UPDATE member_groups SET $set, updated_by = :uid, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND wedding_id = :wid");
    $st->execute($cols + ['uid' => $uid, 'id' => $id, 'wid' => $wid]);
    return $st->rowCount();
}

/** "Yes (5)", "5", "yes", "all", "no", "-", "" → [on, count] */
function parse_event(string $v, int $members): array
{
    $v = strtolower(trim($v));
    if ($v === '' || in_array($v, ['no', 'n', '-', '–', 'x', 'none'], true)) return [0, 0];
    if (preg_match('/(\d+)/', $v, $m)) return [1, min($members, (int)$m[1])];
    if (in_array($v, ['yes', 'y', 'all', 'ok', '✓', '✔'], true)) return [1, $members];
    return [0, 0];
}

$pdo = db();

switch ($a) {
    case 'save': {
        $requireEdit();
        $cols = group_cols($in, $EV, $CATKEYS);
        $id = (int)($in['id'] ?? 0);
        if ($id > 0) {
            if (!update_group($wid, $uid, $id, $cols)) fail('This group no longer exists.');
            touch_wedding($wid, "$me updated “{$cols['name']}”");
        } else {
            insert_group($wid, $uid, $cols);
            touch_wedding($wid, "$me added “{$cols['name']}”");
        }
        out(['ok' => true, 'msg' => "“{$cols['name']}” saved"]);
    }

    case 'delete': {
        $requireEdit();
        $ids = array_values(array_filter(array_map('intval', (array)($in['ids'] ?? [])), fn($i) => $i > 0));
        if (!$ids) fail('Nothing selected.');
        $pdo->beginTransaction();
        $st = $pdo->prepare('DELETE FROM member_groups WHERE id = ? AND wedding_id = ?');
        $n = 0;
        foreach ($ids as $id) { $st->execute([$id, $wid]); $n += $st->rowCount(); }
        touch_wedding($wid, $n === 1 ? "$me deleted a group" : "$me deleted $n groups");
        $pdo->commit();
        out(['ok' => true, 'msg' => $n === 1 ? 'Group deleted' : "$n groups deleted"]);
    }

    /* Change functions for many groups at once: changes = {manja: 'all'|'none', ...} */
    case 'bulk_update': {
        $requireEdit();
        $ids = array_values(array_filter(array_map('intval', (array)($in['ids'] ?? []))));
        $changes = array_filter(array_intersect_key((array)($in['changes'] ?? []), $EV), fn($m) => $m === 'all' || $m === 'none');
        $setCat = array_key_exists('category', $in) && $in['category'] !== null;   // '' = no category
        if (!$ids || (!$changes && !$setCat)) fail('Nothing to change.');
        $pdo->beginTransaction();
        $get = $pdo->prepare('SELECT * FROM member_groups WHERE id = ? AND wedding_id = ? FOR UPDATE');
        $n = 0;
        foreach ($ids as $id) {
            $get->execute([$id, $wid]);
            if (!$g = $get->fetch()) continue;
            $d = group_input($g, $EV);
            foreach ($changes as $k => $mode) {
                $d["{$k}_on"]    = $mode === 'all' ? 1 : 0;
                $d["{$k}_count"] = $mode === 'all' ? $d['members'] : 0;
            }
            if ($setCat) $d['cat'] = (string)$in['category'];
            $n += update_group($wid, $uid, $id, group_cols($d, $EV, $CATKEYS));
        }
        touch_wedding($wid, "$me updated $n groups");
        $pdo->commit();
        out(['ok' => true, 'msg' => "$n groups updated"]);
    }

    /* Paste / CSV import. One group per line:  Name, Members, Manja, Sanchak, Shadi, Valima */
    case 'import': {
        $requireEdit();
        $lines = preg_split('/\r\n|\r|\n/', (string)($in['text'] ?? ''));
        if (count($lines) > 3000) fail('Please import at most 3000 lines at a time.');
        $defaults   = array_intersect_key((array)($in['defaults'] ?? []), $EV);
        $onExisting = ($in['existing'] ?? 'update') === 'skip' ? 'skip' : 'update';
        $importCat  = (string)($in['category'] ?? '');

        $existing = [];
        $st = $pdo->prepare('SELECT id, name FROM member_groups WHERE wedding_id = ?');
        $st->execute([$wid]);
        foreach ($st as $r) $existing[mb_strtolower(trim($r['name']))] = (int)$r['id'];

        $added = $updated = $skipped = 0;
        $pdo->beginTransaction();
        foreach ($lines as $line) {
            $line = trim(preg_replace('/^\xEF\xBB\xBF/', '', $line));
            if ($line === '') continue;
            $f = str_contains($line, '|') ? explode('|', $line)
               : (str_contains($line, "\t") ? explode("\t", $line) : str_getcsv($line, ',', '"', ''));
            $f = array_map('trim', $f);

            $name = ltrim($f[0] ?? '', "'");
            $membersRaw = $f[1] ?? '';
            // skip header / total rows and junk
            if ($name === '' || mb_strlen($name) > 80 || strtoupper($name) === 'TOTAL'
                || ($membersRaw !== '' && !preg_match('/^\d+$/', $membersRaw))) { $skipped++; continue; }

            $members = max(1, min(100000, (int)($membersRaw ?: 1)));
            $d = ['name' => $name, 'members' => $members, 'cat' => $importCat];
            $i = 2;
            foreach (array_keys($EV) as $k) {
                if (count($f) > 2) {
                    [$on, $count] = parse_event($f[$i] ?? '', $members);
                } else {
                    $on = ($defaults[$k] ?? false) ? 1 : 0;
                    $count = $on ? $members : 0;
                }
                $d["{$k}_on"] = $on;
                $d["{$k}_count"] = $count;
                $i++;
            }
            $cols = group_cols($d, $EV, $CATKEYS);

            $key = mb_strtolower($name);
            if (isset($existing[$key])) {
                if ($onExisting === 'skip') { $skipped++; continue; }
                update_group($wid, $uid, $existing[$key], $cols);
                $updated++;
            } else {
                insert_group($wid, $uid, $cols);
                $existing[$key] = (int)$pdo->lastInsertId();
                $added++;
            }
        }
        if ($added || $updated) touch_wedding($wid, "$me imported " . ($added + $updated) . ' groups');
        $pdo->commit();
        out(['ok' => true, 'added' => $added, 'updated' => $updated, 'skipped' => $skipped,
             'msg' => "$added added · $updated updated" . ($skipped ? " · $skipped skipped" : '')]);
    }

    /* Live host's open Add / Edit popup → mirrored on every watcher's screen (no version bump: rides on sync) */
    case 'draft': {
        if ((int)$w['live_by'] !== $uid) out(['ok' => true, 'skipped' => true]);
        $d = null;
        if (is_array($in['draft'] ?? null)) {
            $g = $in['draft'];
            $m = max(1, min(100000, (int)($g['members'] ?? 1)));
            $d = ['id' => max(0, (int)($g['id'] ?? 0)), 'name' => mb_substr(trim((string)($g['name'] ?? '')), 0, 80),
                  'members' => $m, 'cards' => max(0, min(1000, (int)($g['cards'] ?? 1))), 'pos' => mb_substr((string)($g['pos'] ?? ''), 0, 20),
                  'cat' => in_array($g['cat'] ?? '', $CATKEYS, true) ? $g['cat'] : ''];
            foreach (array_keys($EV) as $k) {
                $on = !empty($g["{$k}_on"]);
                $d["{$k}_on"] = $on ? 1 : 0;
                $d["{$k}_count"] = $on ? max(0, min($m, (int)($g["{$k}_count"] ?? 0))) : 0;
            }
        }
        $pdo->prepare('UPDATE weddings SET live_draft = ? WHERE id = ? AND live_by = ?')
            ->execute([$d ? json_encode($d, JSON_UNESCAPED_UNICODE) : null, $wid, $uid]);
        out(['ok' => true]);
    }

    case 'live': {
        $requireLive();
        if (!empty($in['on'])) {
            $pdo->prepare('UPDATE weddings SET live_by = ?, live_since = ?, live_draft = NULL WHERE id = ?')->execute([$uid, time(), $wid]);
            $pdo->prepare('UPDATE wedding_members SET last_seen = ? WHERE wedding_id = ? AND user_id = ?')->execute([time(), $wid, $uid]);
            touch_wedding($wid, "🔴 $me is live");
            out(['ok' => true, 'msg' => 'You are live 🔴']);
        }
        $pdo->prepare('UPDATE weddings SET live_by = NULL, live_since = 0, live_draft = NULL WHERE id = ?')->execute([$wid]);
        touch_wedding($wid, 'Live ended');
        out(['ok' => true, 'msg' => 'Live ended']);
    }

    /* Owner turns a member's permissions on/off: perm = edit | print | live */
    case 'perm': {
        $requireOwner();
        $target = (int)($in['user_id'] ?? 0);
        $perm = (string)($in['perm'] ?? '');
        $on = !empty($in['on']);
        if ($target === (int)$w['owner_id']) fail('The owner always has every permission.');
        $sql = match ($perm) {
            'edit'  => 'UPDATE wedding_members SET role = ? WHERE wedding_id = ? AND user_id = ?',
            'print' => 'UPDATE wedding_members SET perm_print = ? WHERE wedding_id = ? AND user_id = ?',
            'live'  => 'UPDATE wedding_members SET perm_live = ? WHERE wedding_id = ? AND user_id = ?',
            default => fail('Unknown permission.'),
        };
        $st = $pdo->prepare($sql);
        $st->execute([$perm === 'edit' ? ($on ? 'host' : 'viewer') : ($on ? 1 : 0), $wid, $target]);
        if (!$st->rowCount()) fail('Member not found.');
        if ($perm === 'live' && !$on) end_live_of($wid, $target);
        touch_wedding($wid, 'Permissions updated');
        $label = ['edit' => '✏️ Add / Edit', 'print' => '🖨️ Print', 'live' => '🔴 Live'][$perm];
        out(['ok' => true, 'msg' => "$label " . ($on ? 'allowed' : 'turned off')]);
    }

    case 'remove_member': {
        $requireOwner();
        $target = (int)($in['user_id'] ?? 0);
        if ($target === (int)$w['owner_id']) fail('The owner cannot be removed.');
        $pdo->prepare('DELETE FROM wedding_members WHERE wedding_id = ? AND user_id = ?')->execute([$wid, $target]);
        end_live_of($wid, $target);
        touch_wedding($wid, 'A member was removed');
        out(['ok' => true, 'msg' => 'Member removed']);
    }

    case 'leave': {
        if ($w['is_owner']) fail('The owner cannot leave their own list.');
        $pdo->prepare('DELETE FROM wedding_members WHERE wedding_id = ? AND user_id = ?')->execute([$wid, $uid]);
        end_live_of($wid, $uid);
        touch_wedding($wid, "$me left");
        out(['ok' => true, 'msg' => 'You left the list']);
    }

    case 'rename': {
        $requireOwner();
        $name = trim((string)($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 60) fail('Name must be 1–60 characters.');
        $pdo->prepare('UPDATE weddings SET name = ? WHERE id = ?')->execute([$name, $wid]);
        touch_wedding($wid, "Renamed to “{$name}”");
        out(['ok' => true, 'msg' => 'Renamed']);
    }

    /* Custom functions: add / edit / delete (built-in ones stay) */
    case 'fn_add':
    case 'fn_edit': {
        $requireEdit();
        $label = trim(preg_replace('/\s+/u', ' ', (string)($in['label'] ?? '')));
        $emoji = trim((string)($in['emoji'] ?? '')) ?: '🎉';
        if ($label === '' || mb_strlen($label) > 24) fail('Function name must be 1–24 characters.');
        if (mb_strlen($emoji) > 8 || preg_match('/[<>"\'&\s]/u', $emoji)) fail('Please use one emoji as the icon.');
        $key = (string)($in['key'] ?? '');
        foreach ($EV as $k => $e) {
            if ($k !== $key && mb_strtolower($e['label']) === mb_strtolower($label)) fail("“{$label}” already exists.");
        }
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM weddings WHERE id = ? FOR UPDATE');
        $st->execute([$wid]);
        $list = custom_events($st->fetch());
        if ($a === 'fn_add') {
            if (count($list) >= MAX_CUSTOM_EVENTS) { $pdo->rollBack(); fail('You can add up to ' . MAX_CUSTOM_EVENTS . ' extra functions.'); }
            $list[] = ['k' => 'c' . bin2hex(random_bytes(4)), 'l' => $label, 'e' => $emoji];
            $msg = "$me added function “{$label}”";
        } else {
            $i = array_search($key, array_column($list, 'k'), true);
            if ($i === false) { $pdo->rollBack(); fail('Only added functions can be changed.'); }
            $list[$i]['l'] = $label; $list[$i]['e'] = $emoji;
            $msg = "$me renamed a function to “{$label}”";
        }
        $pdo->prepare('UPDATE weddings SET custom_events = ? WHERE id = ?')->execute([json_encode($list, JSON_UNESCAPED_UNICODE), $wid]);
        touch_wedding($wid, $msg);
        $pdo->commit();
        out(['ok' => true, 'msg' => $a === 'fn_add' ? "$emoji $label added" : 'Function updated']);
    }

    case 'fn_delete': {
        $requireEdit();
        $key = (string)($in['key'] ?? '');
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM weddings WHERE id = ? FOR UPDATE');
        $st->execute([$wid]);
        $list = custom_events($st->fetch());
        $i = array_search($key, array_column($list, 'k'), true);
        if ($i === false) { $pdo->rollBack(); fail('Only added functions can be deleted.'); }
        $label = $list[$i]['l'];
        array_splice($list, $i, 1);
        $pdo->prepare('UPDATE weddings SET custom_events = ? WHERE id = ?')->execute([$list ? json_encode($list, JSON_UNESCAPED_UNICODE) : null, $wid]);
        // remove its counts from every group of this list
        $get = $pdo->prepare("SELECT id, extra FROM member_groups WHERE wedding_id = ? AND extra LIKE ?");
        $get->execute([$wid, '%"' . $key . '"%']);
        $put = $pdo->prepare('UPDATE member_groups SET extra = ?, updated_at = updated_at WHERE id = ?');
        foreach ($get->fetchAll() as $g) {
            $x = json_decode((string)$g['extra'], true) ?: [];
            unset($x[$key]);
            $put->execute([$x ? json_encode($x) : null, $g['id']]);
        }
        touch_wedding($wid, "$me deleted function “{$label}”");
        $pdo->commit();
        out(['ok' => true, 'msg' => "“{$label}” deleted"]);
    }

    /* Drag & drop: new order (and category) for the groups, top to bottom: items = [[id, catKey], …] */
    case 'reorder': {
        $requireEdit();
        $items = array_slice((array)($in['items'] ?? []), 0, 5000);
        if (!$items) fail('Nothing to reorder.');
        $pdo->beginTransaction();
        $st = $pdo->prepare('UPDATE member_groups SET sort_order = ?, category = ?, updated_at = updated_at WHERE id = ? AND wedding_id = ?');
        foreach (array_values($items) as $i => $it) {
            $cat = (string)($it[1] ?? '');
            $st->execute([$i + 1, in_array($cat, $CATKEYS, true) ? $cat : null, (int)($it[0] ?? 0), $wid]);
        }
        touch_wedding($wid, "$me changed the order");
        $pdo->commit();
        out(['ok' => true, 'msg' => 'Order saved']);
    }

    /* Categories: add / rename / delete / reorder */
    case 'cat_add':
    case 'cat_edit':
    case 'cat_delete':
    case 'cat_order': {
        $requireEdit();
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM weddings WHERE id = ? FOR UPDATE');
        $st->execute([$wid]);
        $list = categories_for($st->fetch());
        $key = (string)($in['key'] ?? '');
        $i = array_search($key, array_column($list, 'k'), true);
        $bail = function (string $m) use ($pdo) { $pdo->rollBack(); fail($m); };

        if ($a === 'cat_add' || $a === 'cat_edit') {
            $label = trim(preg_replace('/\s+/u', ' ', (string)($in['label'] ?? '')));
            $emoji = trim((string)($in['emoji'] ?? '')) ?: '📂';
            if ($label === '' || mb_strlen($label) > 30) $bail('Category name must be 1–30 characters.');
            if (mb_strlen($emoji) > 8 || preg_match('/[<>"\'&\s]/u', $emoji)) $bail('Please use one emoji as the icon.');
            foreach ($list as $c) if ($c['k'] !== $key && mb_strtolower($c['l']) === mb_strtolower($label)) $bail("“{$label}” already exists.");
            if ($a === 'cat_add') {
                if (count($list) >= MAX_CATEGORIES) $bail('You can have up to ' . MAX_CATEGORIES . ' categories.');
                $list[] = ['k' => 'g' . bin2hex(random_bytes(4)), 'l' => $label, 'e' => $emoji];
                $msg = "$me added category “{$label}”"; $reply = "$emoji $label added";
            } else {
                if ($i === false) $bail('Category not found.');
                $list[$i]['l'] = $label; $list[$i]['e'] = $emoji;
                $msg = "$me renamed a category to “{$label}”"; $reply = 'Category updated';
            }
        } elseif ($a === 'cat_delete') {
            if ($i === false) $bail('Category not found.');
            $label = $list[$i]['l'];
            array_splice($list, $i, 1);
            // its groups stay, just without a category
            $pdo->prepare('UPDATE member_groups SET category = NULL, updated_at = updated_at WHERE wedding_id = ? AND category = ?')->execute([$wid, $key]);
            $msg = "$me deleted category “{$label}”"; $reply = "“{$label}” deleted — its groups are kept";
        } else {
            $byKey = array_column($list, null, 'k');
            $new = [];
            foreach ((array)($in['keys'] ?? []) as $k) if (isset($byKey[$k])) { $new[] = $byKey[$k]; unset($byKey[$k]); }
            $list = array_merge($new, array_values($byKey));
            $msg = "$me reordered categories"; $reply = 'Order saved';
        }
        $pdo->prepare('UPDATE weddings SET categories = ? WHERE id = ?')->execute([json_encode($list, JSON_UNESCAPED_UNICODE), $wid]);
        touch_wedding($wid, $msg);
        $pdo->commit();
        out(['ok' => true, 'msg' => $reply]);
    }

    case 'reset_invite': {
        $requireOwner();
        $pdo->prepare('UPDATE weddings SET invite_code = ? WHERE id = ?')->execute([new_invite_code(), $wid]);
        touch_wedding($wid, 'Invite QR reset');
        out(['ok' => true, 'msg' => 'New QR created — old one no longer works']);
    }
}

fail('Unknown action', 404);
