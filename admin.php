<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/editor.php';

/* ------------------------------------------------------------------
 *  Master Super Admin: overview, users (view as / block / admin / PIN),
 *  orders, card catalogue, e-invites and the audit log.
 * ------------------------------------------------------------------ */

// Leave "view as" → back to the admin's own account
if (($_GET['a'] ?? '') === 'exit_view') {
    if (!empty($_SESSION['view_as_admin'])) {
        $back = (int)$_SESSION['view_as_admin'];
        unset($_SESSION['view_as_admin'], $_SESSION['wid']);
        session_regenerate_id(true);
        $_SESSION['uid'] = $back;
        flash('ok', 'Back in your admin account.');
    }
    redirect('admin?t=users');
}

$admin = require_admin();
$aid   = (int)$admin['id'];
/** Chosen files of a multiple file input, as single-file arrays. */
function admin_files(string $key): array
{
    $f = $_FILES[$key] ?? null;
    if (!$f || !is_array($f['name'])) return [];
    $out = [];
    foreach ($f['name'] as $i => $n) {
        if ($n === '' || ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $n, 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

$tab   = in_array($_GET['t'] ?? '', ['overview', 'users', 'orders', 'catalog', 'einvites', 'log'], true) ? $_GET['t'] : 'overview';

/* ================================================================
 *  Actions
 * ================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a  = (string)($_POST['a'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $back = safe_back((string)($_POST['back'] ?? '')) ?: "admin?t=$tab";
    $userRow = function (int $id): ?array {
        $st = db()->prepare('SELECT id, name, mobile, is_admin, blocked FROM users WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    };

    try {
        switch ($a) {
            case 'view_as': {
                $u = $userRow($id) ?? throw new RuntimeException('User not found.');
                admin_log($aid, 'view_as', "#{$u['id']} {$u['name']} {$u['mobile']}");
                session_regenerate_id(true);
                $_SESSION['view_as_admin'] = $aid;
                $_SESSION['uid'] = (int)$u['id'];
                unset($_SESSION['wid']);
                redirect('dashboard');
            }
            case 'block':
            case 'unblock': {
                $u = $userRow($id) ?? throw new RuntimeException('User not found.');
                if ((int)$u['id'] === $aid) throw new RuntimeException('You cannot block yourself.');
                db()->prepare('UPDATE users SET blocked = ? WHERE id = ?')->execute([$a === 'block' ? 1 : 0, $id]);
                admin_log($aid, $a, "#{$u['id']} {$u['name']}");
                flash('ok', ($a === 'block' ? '⛔ Blocked ' : '✅ Unblocked ') . $u['name']);
                break;
            }
            case 'make_admin':
            case 'remove_admin': {
                $u = $userRow($id) ?? throw new RuntimeException('User not found.');
                if ((int)$u['id'] === $aid) throw new RuntimeException('You cannot change your own admin access.');
                db()->prepare('UPDATE users SET is_admin = ? WHERE id = ?')->execute([$a === 'make_admin' ? 1 : 0, $id]);
                admin_log($aid, $a, "#{$u['id']} {$u['name']}");
                flash('ok', $a === 'make_admin' ? "🛡️ {$u['name']} is now a super admin" : "{$u['name']} is no longer an admin");
                break;
            }
            case 'reset_pin': {
                $u = $userRow($id) ?? throw new RuntimeException('User not found.');
                $pin = (string)($_POST['pin'] ?? '');
                if (!preg_match('/^\d{4,6}$/', $pin)) throw new RuntimeException('New PIN must be 4 to 6 digits.');
                db()->prepare('UPDATE users SET pin_hash = ?, failed_attempts = 0, locked_until = 0 WHERE id = ?')->execute([password_hash($pin, PASSWORD_DEFAULT), $id]);
                admin_log($aid, 'reset_pin', "#{$u['id']} {$u['name']}");
                flash('ok', "🔑 PIN changed for {$u['name']}. Tell them the new PIN privately.");
                break;
            }
            case 'order_update': {
                $st = db()->prepare('SELECT * FROM orders WHERE id = ?');
                $st->execute([$id]);
                $o = $st->fetch() ?: throw new RuntimeException('Order not found.');
                $status = array_key_exists($_POST['status'] ?? '', ORDER_STATUSES) ? $_POST['status'] : $o['status'];
                $note = clip($_POST['admin_note'] ?? '', 1000);
                $total = isset($_POST['total']) && is_numeric($_POST['total']) ? max(0, round((float)$_POST['total'], 2)) : (float)$o['total'];
                $hist = json_decode((string)$o['history'], true) ?: [];
                if ($status !== $o['status']) $hist[] = ['s' => $status, 't' => time(), 'n' => ''];
                db()->prepare('UPDATE orders SET status = ?, admin_note = ?, total = ?, history = ? WHERE id = ?')
                    ->execute([$status, $note, $total, json_encode($hist), $id]);
                admin_log($aid, 'order_update', "{$o['code']} → $status");
                flash('ok', "Order {$o['code']} updated");
                break;
            }
            case 'design_save': {
                $f = [
                    'title' => clip($_POST['title'] ?? '', 100),
                    'category' => array_key_exists($_POST['category'] ?? '', CARD_CATEGORIES) ? $_POST['category'] : 'wedding',
                    'religion' => valid_religion((string)($_POST['religion'] ?? '')),
                    'style' => array_key_exists($_POST['style'] ?? '', CARD_STYLES) ? $_POST['style'] : 'modern',
                    'theme' => valid_theme((string)($_POST['theme'] ?? '')),
                    'format' => array_key_exists($_POST['format'] ?? '', PRINT_FORMATS) ? $_POST['format'] : 'flat',
                    'features' => implode(',', array_values(array_intersect(array_keys(PRINT_FEATURES), (array)($_POST['features'] ?? [])))),
                    'description' => clip($_POST['description'] ?? '', 1000),
                    'price' => max(0, round((float)($_POST['price'] ?? 0), 2)),
                    'mrp' => max(0, round((float)($_POST['mrp'] ?? 0), 2)),
                    'min_qty' => max(1, min(MAX_QTY, (int)($_POST['min_qty'] ?? 50))),
                    'tiers' => implode(',', array_map(fn($t) => "{$t[0]}:{$t[1]}", parse_tiers((string)($_POST['tiers'] ?? '')))),
                    'paper' => clip($_POST['paper'] ?? '', 120),
                    'size' => clip($_POST['size'] ?? '', 60),
                    'days' => max(1, min(90, (int)($_POST['days'] ?? 7))),
                    'tags' => clip($_POST['tags'] ?? '', 255),
                    'featured' => !empty($_POST['featured']) ? 1 : 0,
                    'active' => !empty($_POST['active']) ? 1 : 0,
                    'sort_order' => (int)($_POST['sort_order'] ?? 0),
                ];
                if (mb_strlen($f['title']) < 2) throw new RuntimeException('Please enter a design name.');
                if ($f['price'] <= 0) throw new RuntimeException('Please enter the price per card.');
                if (!empty($_FILES['image']['name'])) $f['image'] = save_upload($_FILES['image']);
                if (!empty($_POST['remove_image'])) $f['image'] = null;

                // real photos (labelled) and 360° turntable frames
                $cur = ['gallery' => '[]', 'spin' => '[]'];
                if ($id) { $st = db()->prepare('SELECT gallery, spin FROM card_designs WHERE id = ?'); $st->execute([$id]); $cur = $st->fetch() ?: $cur; }
                $rmG = array_map('strval', (array)($_POST['rm_gallery'] ?? []));
                $labels = (array)($_POST['gal_label'] ?? []);
                $gal = [];
                foreach (json_decode((string)$cur['gallery'], true) ?: [] as $g) {
                    if (in_array($g['f'] ?? '', $rmG, true)) continue;
                    $gal[] = ['f' => $g['f'], 'l' => clip($labels[$g['f']] ?? ($g['l'] ?? ''), 40)];
                }
                $newLabel = clip($_POST['gal_new_label'] ?? '', 40);
                foreach (admin_files('gallery_new') as $i => $file) {
                    if (count($gal) >= 12) break;
                    $gal[] = ['f' => save_upload($file), 'l' => $newLabel !== '' ? $newLabel . (count(admin_files('gallery_new')) > 1 ? ' ' . ($i + 1) : '') : ''];
                }
                $f['gallery'] = json_encode($gal);
                $spin = empty($_POST['clear_spin']) ? (json_decode((string)$cur['spin'], true) ?: []) : [];
                $frames = admin_files('spin_new');
                if ($frames) {
                    usort($frames, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));   // 01.jpg, 02.jpg … in turntable order
                    // added after the frames already there, so a long turntable set can go up in batches
                    // (many hosts accept only 20 files per upload)
                    foreach ($frames as $file) { if (count($spin) >= 72) break; $spin[] = save_upload($file); }
                }
                $f['spin'] = json_encode($spin);
                if ($id) {
                    $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($f)));
                    db()->prepare("UPDATE card_designs SET $set WHERE id = ?")->execute([...array_values($f), $id]);
                } else {
                    db()->prepare('INSERT INTO card_designs (`' . implode('`,`', array_keys($f)) . '`) VALUES (' . implode(',', array_fill(0, count($f), '?')) . ')')
                        ->execute(array_values($f));
                    $id = (int)db()->lastInsertId();
                }
                admin_log($aid, 'design_save', "#$id {$f['title']}");
                flash('ok', "💾 Saved “{$f['title']}”");
                $back = 'admin?t=catalog';
                break;
            }
            case 'design_toggle': {
                db()->prepare('UPDATE card_designs SET active = 1 - active WHERE id = ?')->execute([$id]);
                admin_log($aid, 'design_toggle', "#$id");
                break;
            }
            case 'design_delete': {
                // designs with orders are hidden instead, so order history keeps its link
                $st = db()->prepare('SELECT COUNT(*) FROM orders WHERE design_id = ?');
                $st->execute([$id]);
                if ((int)$st->fetchColumn()) {
                    db()->prepare('UPDATE card_designs SET active = 0 WHERE id = ?')->execute([$id]);
                    flash('ok', 'This design has orders, so it was hidden from the shop instead of deleted.');
                } else {
                    db()->prepare('DELETE FROM card_designs WHERE id = ?')->execute([$id]);
                    flash('ok', 'Design deleted.');
                }
                admin_log($aid, 'design_delete', "#$id");
                break;
            }
            case 'einvite_toggle': {
                db()->prepare('UPDATE einvites SET disabled = 1 - disabled WHERE id = ?')->execute([$id]);
                admin_log($aid, 'einvite_toggle', "#$id");
                break;
            }
            default: throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $e) {
        flash('err', $e->getMessage());
    }
    redirect($back);
}

// CSV of orders (for accounts / the print shop)
if (($_GET['a'] ?? '') === 'orders_csv') {
    admin_log($aid, 'orders_csv');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="orders-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Code', 'Date', 'Status', 'Design', 'Qty', 'Unit', 'Total', 'Customer', 'Mobile', 'Address', 'City', 'PIN', 'Need by', 'Bride', 'Groom', 'Notes'], ',', '"', '');
    foreach (db()->query('SELECT * FROM orders ORDER BY id DESC') as $o) {
        $c = content_from_json($o['content']);
        $cell = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'$v" : (string)$v;   // no spreadsheet formulas
        fputcsv($out, array_map($cell, [$o['code'], $o['created_at'], $o['status'], $o['design_title'], $o['quantity'], $o['unit_price'], $o['total'],
            $o['contact_name'], $o['contact_mobile'], $o['address'], $o['city'], $o['pincode'], $o['need_by'], $c['bride'], $c['groom'], $o['notes']]), ',', '"', '');
    }
    exit;
}

/* ================================================================
 *  Data for the tab
 * ================================================================ */
$q = clip($_GET['q'] ?? '', 60);
$num = fn(string $sql, array $a = []) => (function () use ($sql, $a) { $st = db()->prepare($sql); $st->execute($a); return (float)$st->fetchColumn(); })();

page_head('Super Admin · ' . SITE_BRAND, 'shop-page admin-page');
site_nav('admin');
$tabs = ['overview' => '📊 Overview', 'users' => '👥 Users', 'orders' => '📦 Orders', 'catalog' => '🛍️ Catalog', 'einvites' => '💌 E-Invites', 'log' => '📜 Audit log'];
?>
<?= flash_html() ?>
<main class="shop admin">
  <div class="admin-head"><h1>🛡️ Master Super Admin</h1><small class="muted">Signed in as <?= e($admin['name']) ?></small></div>
  <nav class="admin-tabs">
    <?php foreach ($tabs as $k => $l): ?><a href="admin?t=<?= $k ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= $l ?></a><?php endforeach; ?>
  </nav>

<?php if ($tab === 'overview'):
    $k = [
        'Users'           => [$num('SELECT COUNT(*) FROM users'), '👥', '+' . (int)$num('SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 7 DAY') . ' this week'],
        'Guest lists'     => [$num('SELECT COUNT(*) FROM weddings'), '📋', (int)$num('SELECT COUNT(*) FROM member_groups') . ' groups'],
        'Cards counted'   => [$num('SELECT COALESCE(SUM(cards),0) FROM member_groups'), '💌', 'in all lists'],
        'Orders'          => [$num('SELECT COUNT(*) FROM orders'), '📦', (int)$num("SELECT COUNT(*) FROM orders WHERE status = 'placed'") . ' new to confirm'],
        'Revenue'         => [$num("SELECT COALESCE(SUM(total),0) FROM orders WHERE status <> 'cancelled'"), '💰', money($num("SELECT COALESCE(SUM(total),0) FROM orders WHERE status = 'delivered'")) . ' delivered'],
        'Cards sold'      => [$num("SELECT COALESCE(SUM(quantity),0) FROM orders WHERE status <> 'cancelled'"), '🖨️', 'printed cards'],
        'E-invites'       => [$num('SELECT COUNT(*) FROM einvites'), '📲', (int)$num('SELECT COALESCE(SUM(views),0) FROM einvites') . ' views'],
        'RSVPs'           => [$num('SELECT COUNT(*) FROM einvite_rsvps'), '✅', (int)$num('SELECT COALESCE(SUM(guests),0) FROM einvite_rsvps WHERE attending = 1') . ' guests coming'],
    ];
    // last 14 days: signups and orders per day
    $days = [];
    for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i days"))] = ['u' => 0, 'o' => 0];
    foreach (db()->query('SELECT DATE(created_at) d, COUNT(*) n FROM users WHERE created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY d') as $r) if (isset($days[$r['d']])) $days[$r['d']]['u'] = (int)$r['n'];
    foreach (db()->query('SELECT DATE(created_at) d, COUNT(*) n FROM orders WHERE created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY d') as $r) if (isset($days[$r['d']])) $days[$r['d']]['o'] = (int)$r['n'];
    $max = max(1, ...array_values(array_map(fn($d) => max($d["u"], $d["o"]), $days)));
    $recent = db()->query('SELECT o.id, o.code, o.design_title, o.quantity, o.total, o.status, o.created_at, u.name FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 6')->fetchAll();
    $newUsers = db()->query('SELECT id, name, mobile, created_at FROM users ORDER BY id DESC LIMIT 6')->fetchAll(); ?>
  <section class="kpis">
    <?php foreach ($k as $label => [$v, $ic, $sub]): ?>
      <div class="kpi"><span><?= $ic ?></span><b><?= $label === 'Revenue' ? money($v) : number_format($v) ?></b><small><?= e($label) ?></small><em><?= e($sub) ?></em></div>
    <?php endforeach; ?>
  </section>
  <section class="panel">
    <div class="panel-row"><h2 class="panel-title">Last 14 days</h2><span class="legend2"><i class="l-u"></i>Sign-ups <i class="l-o"></i>Orders</span></div>
    <div class="bars">
      <?php foreach ($days as $d => $v): ?>
        <div class="bar" title="<?= e(date('d M', strtotime($d))) ?>: <?= $v['u'] ?> sign-ups, <?= $v['o'] ?> orders">
          <div class="bar-in"><i class="b-u" style="height:<?= round($v['u'] / $max * 100) ?>%"></i><i class="b-o" style="height:<?= round($v['o'] / $max * 100) ?>%"></i></div>
          <small><?= e(date('j', strtotime($d))) ?></small>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <div class="two-col">
    <section class="panel"><div class="panel-row"><h2 class="panel-title">Recent orders</h2><a href="admin?t=orders">All ›</a></div>
      <?php foreach ($recent as $o): ?>
        <a class="mini-row" href="admin?t=orders&open=<?= (int)$o['id'] ?>#o<?= (int)$o['id'] ?>"><b><?= e($o['code']) ?></b><span><?= e($o['name']) ?> · <?= (int)$o['quantity'] ?> × <?= e($o['design_title']) ?></span><span class="status st-<?= e($o['status']) ?>"><?= e(ORDER_STATUSES[$o['status']][0] ?? '') ?></span></a>
      <?php endforeach; ?>
      <?php if (!$recent): ?><p class="muted">No orders yet.</p><?php endif; ?>
    </section>
    <section class="panel"><div class="panel-row"><h2 class="panel-title">New users</h2><a href="admin?t=users">All ›</a></div>
      <?php foreach ($newUsers as $u): ?>
        <div class="mini-row"><b><?= e($u['name']) ?></b><span><?= e($u['mobile']) ?></span><small class="muted"><?= e(date('d M', strtotime($u['created_at']))) ?></small></div>
      <?php endforeach; ?>
    </section>
  </div>

<?php elseif ($tab === 'users'):
    $page = max(1, (int)($_GET['p'] ?? 1)); $per = 50;
    $filter = in_array($_GET['f'] ?? '', ['admins', 'blocked', 'buyers'], true) ? $_GET['f'] : '';
    $where = ['1=1']; $args = [];
    if ($q !== '') { $where[] = '(u.name LIKE ? OR u.mobile LIKE ?)'; array_push($args, "%$q%", "%$q%"); }
    if ($filter === 'admins') $where[] = 'u.is_admin = 1';
    if ($filter === 'blocked') $where[] = 'u.blocked = 1';
    if ($filter === 'buyers') $where[] = 'EXISTS (SELECT 1 FROM orders o WHERE o.user_id = u.id)';
    $w = implode(' AND ', $where);
    $total = (int)$num("SELECT COUNT(*) FROM users u WHERE $w", $args);
    $st = db()->prepare("SELECT u.id, u.name, u.mobile, u.is_admin, u.blocked, u.last_login, u.created_at,
          (SELECT COUNT(*) FROM wedding_members m WHERE m.user_id = u.id) AS lists,
          (SELECT COUNT(*) FROM member_groups g JOIN weddings x ON x.id = g.wedding_id WHERE x.owner_id = u.id) AS groups_n,
          (SELECT COALESCE(SUM(g.cards),0) FROM member_groups g JOIN weddings x ON x.id = g.wedding_id WHERE x.owner_id = u.id) AS cards_n,
          (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS orders_n,
          (SELECT COUNT(*) FROM einvites i WHERE i.user_id = u.id) AS inv_n
        FROM users u WHERE $w ORDER BY u.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
    $st->execute($args);
    $users = $st->fetchAll();
    $back = 'admin?' . http_build_query(['t' => 'users', 'q' => $q, 'f' => $filter, 'p' => $page]); ?>
  <section class="panel">
    <form class="admin-search" method="get"><input type="hidden" name="t" value="users">
      <label class="search"><span>🔍</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="Name or mobile"></label>
      <select name="f" class="sort" onchange="this.form.submit()"><option value="">All users</option>
        <option value="buyers" <?= $filter === 'buyers' ? 'selected' : '' ?>>🛍️ Customers</option>
        <option value="admins" <?= $filter === 'admins' ? 'selected' : '' ?>>🛡️ Admins</option>
        <option value="blocked" <?= $filter === 'blocked' ? 'selected' : '' ?>>⛔ Blocked</option></select>
    </form>
    <p class="muted small"><?= number_format($total) ?> users · 👁️ <b>View as</b> opens the app exactly as that user sees it, read-only. It is not shown to them and is recorded in the audit log.</p>
    <div class="table-wrap"><table class="tbl">
      <thead><tr><th>User</th><th>Joined</th><th>Last login</th><th>Lists</th><th>Groups</th><th>Cards</th><th>Orders</th><th>E-inv</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): $self = (int)$u['id'] === $aid; ?>
        <tr class="<?= (int)$u['blocked'] ? 'row-off' : '' ?>">
          <td><b><?= e($u['name']) ?></b> <?= (int)$u['is_admin'] ? '<span class="tag">🛡️ admin</span>' : '' ?><?= (int)$u['blocked'] ? '<span class="tag tag-bad">⛔ blocked</span>' : '' ?><br><small><?= e($u['mobile']) ?></small></td>
          <td><small><?= e(date('d M Y', strtotime($u['created_at']))) ?></small></td>
          <td><small><?= (int)$u['last_login'] ? e(date('d M, g:i A', (int)$u['last_login'])) : '–' ?></small></td>
          <td><?= (int)$u['lists'] ?></td><td><?= (int)$u['groups_n'] ?></td><td><?= (int)$u['cards_n'] ?></td><td><?= (int)$u['orders_n'] ?></td><td><?= (int)$u['inv_n'] ?></td>
          <td class="acts">
            <?php if (!$self): ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="view_as"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="chip">👁️ View as</button></form>
              <details class="more"><summary class="chip">⋯</summary><div class="more-menu">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button name="a" value="<?= (int)$u['blocked'] ? 'unblock' : 'block' ?>" class="link-btn"><?= (int)$u['blocked'] ? '✅ Unblock' : '⛔ Block' ?></button>
                  <button name="a" value="<?= (int)$u['is_admin'] ? 'remove_admin' : 'make_admin' ?>" class="link-btn" onclick="return confirm('Change admin access for <?= e($u['name']) ?>?')"><?= (int)$u['is_admin'] ? '➖ Remove admin' : '🛡️ Make super admin' ?></button></form>
                <form method="post" class="pin-form"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="a" value="reset_pin"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <input name="pin" inputmode="numeric" pattern="\d{4,6}" maxlength="6" placeholder="New PIN" required><button class="chip">🔑 Set</button></form>
              </div></details>
            <?php else: ?><small class="muted">you</small><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php if ($total > $per): ?><div class="pager">
      <?php if ($page > 1): ?><a class="chip" href="?<?= e(http_build_query(['t' => 'users', 'q' => $q, 'f' => $filter, 'p' => $page - 1])) ?>">‹ Prev</a><?php endif; ?>
      <span class="muted">Page <?= $page ?> of <?= (int)ceil($total / $per) ?></span>
      <?php if ($page * $per < $total): ?><a class="chip" href="?<?= e(http_build_query(['t' => 'users', 'q' => $q, 'f' => $filter, 'p' => $page + 1])) ?>">Next ›</a><?php endif; ?>
    </div><?php endif; ?>
  </section>

<?php elseif ($tab === 'orders'):
    $sf = array_key_exists($_GET['s'] ?? '', ORDER_STATUSES) ? $_GET['s'] : '';
    $where = ['1=1']; $args = [];
    if ($sf) { $where[] = 'o.status = ?'; $args[] = $sf; }
    if ($q !== '') { $where[] = '(o.code LIKE ? OR o.contact_name LIKE ? OR o.contact_mobile LIKE ? OR u.name LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%", "%$q%"); }
    $st = db()->prepare('SELECT o.*, u.name AS user_name, u.mobile AS user_mobile FROM orders o JOIN users u ON u.id = o.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY o.id DESC LIMIT 200');
    $st->execute($args);
    $orders = $st->fetchAll();
    $counts = [];
    foreach (db()->query('SELECT status, COUNT(*) n FROM orders GROUP BY status') as $r) $counts[$r['status']] = (int)$r['n'];
    $open = (int)($_GET['open'] ?? 0);
    $back = 'admin?' . http_build_query(['t' => 'orders', 's' => $sf, 'q' => $q]); ?>
  <section class="panel">
    <div class="filters">
      <a class="chip <?= !$sf ? 'active' : '' ?>" href="admin?t=orders">All <?= array_sum($counts) ?></a>
      <?php foreach (ORDER_STATUSES as $k => [$l, $ic]): ?><a class="chip <?= $sf === $k ? 'active' : '' ?>" href="admin?t=orders&s=<?= $k ?>"><?= $ic ?> <?= e($l) ?> <?= $counts[$k] ?? 0 ?></a><?php endforeach; ?>
    </div>
    <form class="admin-search" method="get"><input type="hidden" name="t" value="orders"><?php if ($sf): ?><input type="hidden" name="s" value="<?= e($sf) ?>"><?php endif; ?>
      <label class="search"><span>🔍</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="Order code, name or mobile"></label>
      <a class="btn btn-soft" href="admin?a=orders_csv">📄 Export CSV</a></form>
    <?php if (!$orders): ?><p class="muted">No orders here.</p><?php endif; ?>
    <div class="aorders">
    <?php foreach ($orders as $o): $c = content_from_json($o['content']); ?>
      <details class="aorder" id="o<?= (int)$o['id'] ?>" <?= $open === (int)$o['id'] ? 'open' : '' ?>>
        <summary>
          <b><?= e($o['code']) ?></b>
          <span><?= e($o['contact_name']) ?> · <?= (int)$o['quantity'] ?> × <?= e($o['design_title']) ?></span>
          <span class="muted small"><?= e(date('d M, g:i A', strtotime($o['created_at']))) ?></span>
          <b><?= money($o['total']) ?></b>
          <span class="status st-<?= e($o['status']) ?>"><?= ORDER_STATUSES[$o['status']][1] ?? '' ?> <?= e(ORDER_STATUSES[$o['status']][0] ?? '') ?></span>
        </summary>
        <div class="aorder-body">
          <div class="od-card" data-card='<?= e(json_attr(['theme' => valid_theme($o['theme']), 'content' => $c])) ?>'></div>
          <div>
            <dl class="kv">
              <dt>Customer</dt><dd><?= e($o['contact_name']) ?> · <a href="https://wa.me/<?= e(ltrim($o['contact_mobile'], '+')) ?>" target="_blank" rel="noopener"><?= e($o['contact_mobile']) ?> 🟢</a><br><small>Account: <?= e($o['user_name']) ?> (<?= e($o['user_mobile']) ?>)</small></dd>
              <dt>Address</dt><dd><?= nl2br(e((string)$o['address'])) ?>, <?= e($o['city']) ?> <?= e($o['pincode']) ?></dd>
              <dt>Qty</dt><dd><?= (int)$o['quantity'] ?> × <?= money($o['unit_price']) ?> (<?= e(CARD_THEMES[valid_theme($o['theme'])][0]) ?> colours)</dd>
              <?php if ($o['need_by']): ?><dt>Need by</dt><dd><b><?= e(date('d M Y', strtotime($o['need_by']))) ?></b></dd><?php endif; ?>
              <?php if ($o['notes']): ?><dt>Notes</dt><dd><?= nl2br(e($o['notes'])) ?></dd><?php endif; ?>
              <dt>Wording</dt><dd class="wording"><?= e($c['headline']) ?><br><?= e($c['intro']) ?><br><b><?= e($c['bride']) ?> &amp; <?= e($c['groom']) ?></b><br><?= e($c['bride_family']) ?> <?= e($c['groom_family']) ?><br><?= e($c['message']) ?>
                <?php foreach ($c['events'] as $ev): ?><br>• <?= e($ev['name']) ?> — <?= e($ev['date']) ?> <?= e($ev['time']) ?> — <?= e($ev['venue']) ?><?php endforeach; ?>
                <br><?= e($c['rsvp']) ?><br><?= e($c['closing']) ?></dd>
            </dl>
            <form method="post" class="order-upd"><?= csrf_field() ?>
              <input type="hidden" name="a" value="order_update"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
              <label class="ed-f"><small>Status</small><select name="status"><?php foreach (ORDER_STATUSES as $k => [$l, $ic]): ?><option value="<?= $k ?>" <?= $o['status'] === $k ? 'selected' : '' ?>><?= $ic ?> <?= e($l) ?></option><?php endforeach; ?></select></label>
              <label class="ed-f"><small>Final total (<?= CURRENCY ?>)</small><input name="total" type="number" step="0.01" min="0" value="<?= e((string)$o['total']) ?>"></label>
              <label class="ed-f full"><small>Message to customer (shown on their order)</small><textarea name="admin_note" rows="2" maxlength="1000"><?= e((string)$o['admin_note']) ?></textarea></label>
              <button class="btn btn-primary">💾 Update order</button>
            </form>
          </div>
        </div>
      </details>
    <?php endforeach; ?>
    </div>
  </section>

<?php elseif ($tab === 'catalog'):
    $editId = $_GET['edit'] ?? null;
    if ($editId !== null):
        $d = ['id' => 0, 'title' => '', 'category' => 'wedding', 'religion' => 'muslim', 'style' => 'traditional', 'theme' => 'royal', 'format' => 'flat', 'features' => 'envelope', 'gallery' => '[]', 'spin' => '[]', 'description' => '', 'price' => '', 'mrp' => '', 'min_qty' => 100,
              'tiers' => '', 'paper' => '', 'size' => '', 'days' => 7, 'tags' => '', 'featured' => 0, 'active' => 1, 'sort_order' => 0, 'image' => null];
        if ((int)$editId) { $st = db()->prepare('SELECT * FROM card_designs WHERE id = ?'); $st->execute([(int)$editId]); $d = $st->fetch() ?: $d; } ?>
  <section class="panel">
    <a class="back" href="admin?t=catalog">‹ Catalog</a>
    <h2 class="panel-title"><?= (int)$d['id'] ? 'Edit design' : '➕ New design' ?></h2>
    <form method="post" enctype="multipart/form-data" class="design-form">
      <?= csrf_field() ?><input type="hidden" name="a" value="design_save"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <div class="df-grid">
        <div class="df-preview"><div id="cardPreview" class="card-stage"></div>
          <?php if ((int)$d['id']): ?><a class="btn btn-soft btn-block" href="design?id=<?= (int)$d['id'] ?>" target="_blank">🧊 Open 3D view</a><?php endif; ?>
          <div class="sub-lbl center-text">Colour theme</div><?php theme_picker(valid_theme($d['theme'])); ?></div>
        <div class="df-fields">
          <label class="ed-f"><small>Design name</small><input name="title" maxlength="100" required value="<?= e($d['title']) ?>"></label>
          <div class="ed-grid2">
            <label class="ed-f"><small>Category</small><select name="category"><?php foreach (CARD_CATEGORIES as $k => [$l, $ic]): ?><option value="<?= $k ?>" <?= $d['category'] === $k ? 'selected' : '' ?>><?= $ic ?> <?= e($l) ?></option><?php endforeach; ?></select></label>
            <label class="ed-f"><small>Religion <i>(shop filter · Muslim cards get the smart Nikah / Valima form)</i></small><select name="religion"><?php foreach (RELIGIONS as $k => [$l, $ic]): ?><option value="<?= $k ?>" <?= ($d['religion'] ?? 'muslim') === $k ? 'selected' : '' ?>><?= $ic ?> <?= e($l) ?></option><?php endforeach; ?></select></label>
            <label class="ed-f"><small>Style</small><select name="style"><?php foreach (CARD_STYLES as $k => $l): ?><option value="<?= $k ?>" <?= $d['style'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label class="ed-f"><small>Price per card (<?= CURRENCY ?>)</small><input name="price" type="number" step="0.01" min="0" required value="<?= e((string)$d['price']) ?>"></label>
            <label class="ed-f"><small>MRP / strike price (<?= CURRENCY ?>)</small><input name="mrp" type="number" step="0.01" min="0" value="<?= e((string)$d['mrp']) ?>"></label>
            <label class="ed-f"><small>Minimum quantity</small><input name="min_qty" type="number" min="1" value="<?= (int)$d['min_qty'] ?>"></label>
            <label class="ed-f"><small>Ready in (days)</small><input name="days" type="number" min="1" max="90" value="<?= (int)$d['days'] ?>"></label>
          </div>
          <div class="ed-grid2">
            <label class="ed-f"><small>Card format <i>(drives the 3D view)</i></small><select name="format"><?php foreach (PRINT_FORMATS as $k => [$l, $ic, $help]): ?><option value="<?= $k ?>" <?= ($d['format'] ?? 'flat') === $k ? 'selected' : '' ?>><?= $ic ?> <?= e($l) ?> — <?= e($help) ?></option><?php endforeach; ?></select></label>
            <div></div>
          </div>
          <div class="ed-f"><small>Finishing</small><div class="feat-checks"><?php $fs = design_features($d); foreach (PRINT_FEATURES as $k => [$l, $ic]): ?>
            <label class="chip"><input type="checkbox" name="features[]" value="<?= $k ?>" <?= in_array($k, $fs, true) ? 'checked' : '' ?>> <?= $ic ?> <?= e($l) ?></label><?php endforeach; ?></div></div>
          <label class="ed-f"><small>Bulk prices — <i>qty:price, e.g. 300:40, 500:36</i></small><input name="tiers" value="<?= e($d['tiers']) ?>" placeholder="300:40, 500:36, 1000:32"></label>
          <div class="ed-grid2">
            <label class="ed-f"><small>Paper</small><input name="paper" maxlength="120" value="<?= e($d['paper']) ?>" placeholder="350 GSM matte + gold foil"></label>
            <label class="ed-f"><small>Size</small><input name="size" maxlength="60" value="<?= e($d['size']) ?>" placeholder="7 × 10 in"></label>
          </div>
          <label class="ed-f"><small>Description</small><textarea name="description" rows="3" maxlength="1000"><?= e((string)$d['description']) ?></textarea></label>
          <label class="ed-f"><small>Search tags</small><input name="tags" maxlength="255" value="<?= e($d['tags']) ?>" placeholder="gold, laser cut, scroll"></label>
          <label class="ed-f"><small>Background photo <i>(optional — JPG/PNG/WEBP, max 4 MB; shown softly behind the text)</i></small><input type="file" name="image" accept="image/jpeg,image/png,image/webp" id="imgIn"></label>
          <?php if ($d['image']): ?><label class="switch"><input type="checkbox" name="remove_image" value="1"><span></span>Remove current photo</label><?php endif; ?>
          <fieldset class="ad-media">
            <legend>📷 Real photos of the printed card <i>(up to 12 — cover, open, inside, envelope, close-ups…)</i></legend>
            <?php $gal = json_decode((string)($d['gallery'] ?? ''), true) ?: []; if ($gal): ?>
              <div class="ad-gal"><?php foreach ($gal as $g): if (!($u = media_url($g['f'] ?? ''))) continue; ?>
                <div><img src="<?= e($u) ?>" alt=""><input name="gal_label[<?= e($g['f']) ?>]" value="<?= e($g['l'] ?? '') ?>" maxlength="40" placeholder="Label" aria-label="Photo label">
                  <label><input type="checkbox" name="rm_gallery[]" value="<?= e($g['f']) ?>"> remove</label></div>
              <?php endforeach; ?></div>
            <?php endif; ?>
            <div class="ed-grid2">
              <label class="ed-f"><small>Add photos</small><input type="file" name="gallery_new[]" accept="image/jpeg,image/png,image/webp" multiple></label>
              <label class="ed-f"><small>Label for new photos</small><input name="gal_new_label" maxlength="40" placeholder="e.g. Inside / Envelope / Close-up"></label>
            </div>
          </fieldset>
          <fieldset class="ad-media">
            <legend>🔄 360° photo spin <i>(optional)</i></legend>
            <small class="muted">Put the card on a turntable (or turn it by hand) and take 24–36 photos all the way round, same distance and light. Name them in order (01.jpg, 02.jpg …) and upload all at once — customers drag to turn the real card.</small>
            <?php $sp = json_decode((string)($d['spin'] ?? ''), true) ?: []; if ($sp): ?><p>✅ <?= count($sp) ?> frames uploaded. <label><input type="checkbox" name="clear_spin" value="1"> remove them (start again)</label></p><?php endif; ?>
            <label class="ed-f"><small><?= $sp ? 'Add the next frames' : 'Upload frames' ?> (max 72 in total; if your host allows only 20 files at once, upload 01–20, save, then 21–36)</small><input type="file" name="spin_new[]" accept="image/jpeg,image/png,image/webp" multiple></label>
          </fieldset>
          <div class="ed-grid2">
            <label class="ed-f"><small>Sort order</small><input name="sort_order" type="number" value="<?= (int)$d['sort_order'] ?>"></label>
            <div></div>
          </div>
          <label class="switch"><input type="checkbox" name="featured" value="1" <?= (int)$d['featured'] ? 'checked' : '' ?>><span></span>⭐ Bestseller badge</label>
          <label class="switch"><input type="checkbox" name="active" value="1" <?= (int)$d['active'] ? 'checked' : '' ?>><span></span>Show in shop</label>
          <button class="btn btn-primary btn-block">💾 Save design</button>
        </div>
      </div>
    </form>
  </section>
  <script src="assets/cards.js?v=3"></script>
  <script>
  (function () {
    const sample = <?= json_attr(sample_content()) ?>;
    let img = <?= json_attr(media_url($d['image'])) ?>;
    const draw = () => WCard.render(document.getElementById('cardPreview'), { theme: (document.querySelector('input[name=theme]:checked') || {}).value, content: sample, image: img });
    document.querySelectorAll('input[name=theme]').forEach(r => r.addEventListener('change', draw));
    document.getElementById('imgIn').addEventListener('change', e => { const f = e.target.files[0]; if (f) { img = URL.createObjectURL(f); draw(); } });
    draw();
  })();
  </script>
    <?php else:
        $designs = db()->query('SELECT * FROM card_designs ORDER BY active DESC, sort_order, id DESC')->fetchAll(); ?>
  <section class="panel">
    <div class="panel-row"><h2 class="panel-title">🛍️ Card catalog (<?= count($designs) ?>)</h2><a class="btn btn-primary" href="admin?t=catalog&edit=0">➕ New design</a></div>
    <div class="acat">
      <?php foreach ($designs as $d): $pub = design_public($d); ?>
        <div class="acat-item <?= (int)$d['active'] ? '' : 'row-off' ?>">
          <div class="dthumb wc-thumb" data-card='<?= e(json_attr(['theme' => $pub['theme'], 'content' => sample_content(), 'image' => $pub['image']])) ?>'></div>
          <div class="acat-info">
            <b><?= e($d['title']) ?></b><?= (int)$d['featured'] ? ' <span class="tag">⭐</span>' : '' ?><?= (int)$d['active'] ? '' : ' <span class="tag tag-bad">hidden</span>' ?>
            <small><?= e(CARD_CATEGORIES[$d['category']][0] ?? '') ?> · <?= money($d['price']) ?>/card · min <?= (int)$d['min_qty'] ?> · <?= (int)$d['orders_count'] ?> orders</small>
            <div class="acat-acts">
              <a class="chip" href="admin?t=catalog&edit=<?= (int)$d['id'] ?>">✏️ Edit</a>
              <a class="chip" href="design?id=<?= (int)$d['id'] ?>" target="_blank">👀</a>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="design_toggle"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="chip"><?= (int)$d['active'] ? '🙈 Hide' : '👁️ Show' ?></button></form>
              <form method="post" data-confirm="Delete “<?= e($d['title']) ?>”?"><?= csrf_field() ?><input type="hidden" name="a" value="design_delete"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="chip">🗑️</button></form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
    <?php endif; ?>

<?php elseif ($tab === 'einvites'):
    $args = []; $w = '1=1';
    if ($q !== '') { $w = '(e.title LIKE ? OR u.name LIKE ? OR u.mobile LIKE ?)'; $args = ["%$q%", "%$q%", "%$q%"]; }
    $st = db()->prepare("SELECT e.*, u.name AS owner, u.mobile,
          (SELECT COUNT(*) FROM einvite_rsvps r WHERE r.einvite_id = e.id) AS rsvp_n
        FROM einvites e JOIN users u ON u.id = e.user_id WHERE $w ORDER BY e.id DESC LIMIT 300");
    $st->execute($args);
    $invs = $st->fetchAll(); ?>
  <section class="panel">
    <form class="admin-search" method="get"><input type="hidden" name="t" value="einvites">
      <label class="search"><span>🔍</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="Couple, owner or mobile"></label></form>
    <div class="table-wrap"><table class="tbl">
      <thead><tr><th>Invitation</th><th>Owner</th><th>Views</th><th>RSVPs</th><th>Status</th><th>Created</th><th></th></tr></thead>
      <tbody><?php foreach ($invs as $i): ?>
        <tr class="<?= (int)$i['disabled'] ? 'row-off' : '' ?>">
          <td><a href="invite?c=<?= e($i['slug']) ?>" target="_blank"><b><?= e($i['title']) ?></b></a><br><small><?= e(CARD_THEMES[valid_theme($i['theme'])][0]) ?></small></td>
          <td><?= e($i['owner']) ?><br><small><?= e($i['mobile']) ?></small></td>
          <td><?= (int)$i['views'] ?></td><td><?= (int)$i['rsvp_n'] ?></td>
          <td><?= (int)$i['disabled'] ? '⛔ Disabled' : ((int)$i['published'] ? '🟢 Live' : '⏸️ Hidden') ?></td>
          <td><small><?= e(date('d M Y', strtotime($i['created_at']))) ?></small></td>
          <td><form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="einvite_toggle"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>"><button class="chip"><?= (int)$i['disabled'] ? '✅ Enable' : '⛔ Disable' ?></button></form></td>
        </tr>
      <?php endforeach; ?></tbody></table></div>
    <?php if (!$invs): ?><p class="muted">No e-invites yet.</p><?php endif; ?>
  </section>

<?php else:
    $logs = db()->query('SELECT l.*, u.name FROM admin_log l LEFT JOIN users u ON u.id = l.admin_id ORDER BY l.id DESC LIMIT 300')->fetchAll(); ?>
  <section class="panel">
    <h2 class="panel-title">📜 Audit log</h2>
    <p class="muted small">Every admin action — including each “View as” — is recorded here.</p>
    <div class="table-wrap"><table class="tbl">
      <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
      <tbody><?php foreach ($logs as $l): ?>
        <tr><td><small><?= e(date('d M Y, g:i A', strtotime($l['created_at']))) ?></small></td><td><?= e($l['name'] ?? '#' . $l['admin_id']) ?></td>
          <td><span class="tag"><?= e($l['action']) ?></span></td><td><?= e($l['target']) ?></td><td><small><?= e($l['ip']) ?></small></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php if (!$logs): ?><p class="muted">Nothing yet.</p><?php endif; ?>
  </section>
<?php endif; ?>
</main>
<?php if ($tab !== 'catalog' || ($_GET['edit'] ?? null) === null): ?><script src="assets/cards.js?v=3"></script><?php endif; ?>
<script>document.querySelectorAll('[data-card]').forEach(el => WCard.render(el, JSON.parse(el.dataset.card)));</script>
<?php page_foot();
