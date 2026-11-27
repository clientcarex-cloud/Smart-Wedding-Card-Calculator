<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

/* My printed-card orders: list, details with status timeline, cancel while not yet confirmed. */
$user = current_user() ?? login_then('orders.php');
$uid  = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $oid = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'cancel') {
        $st = db()->prepare("SELECT history FROM orders WHERE id = ? AND user_id = ? AND status = 'placed'");
        $st->execute([$oid, $uid]);
        $h = $st->fetchColumn();
        if ($h !== false) {
            $hist = json_decode((string)$h, true) ?: [];
            $hist[] = ['s' => 'cancelled', 't' => time(), 'n' => 'Cancelled by customer'];
            db()->prepare("UPDATE orders SET status = 'cancelled', history = ? WHERE id = ? AND user_id = ?")->execute([json_encode($hist), $oid, $uid]);
            flash('ok', 'Order cancelled.');
        } else {
            flash('err', 'This order is already confirmed. Please contact us to change it.');
        }
    }
    redirect("orders.php?id=$oid");
}

$one = null;
if ($oid = (int)($_GET['id'] ?? 0)) {
    $st = db()->prepare('SELECT * FROM orders WHERE id = ? AND user_id = ?');
    $st->execute([$oid, $uid]);
    $one = $st->fetch() ?: null;
}
$st = db()->prepare('SELECT id, code, design_title, theme, quantity, total, status, created_at FROM orders WHERE user_id = ? ORDER BY id DESC');
$st->execute([$uid]);
$orders = $st->fetchAll();

page_head('My Orders · ' . SITE_BRAND, 'shop-page');
site_nav('orders');
?>
<?= flash_html() ?>
<main class="shop narrow">
<?php if ($one):
    $hist = json_decode((string)$one['history'], true) ?: [];
    $reached = array_column($hist, 't', 's');
    $flow = array_diff(array_keys(ORDER_STATUSES), $one['status'] === 'cancelled' ? [] : ['cancelled']); ?>
  <a class="back" href="orders.php">‹ All orders</a>
  <section class="panel order-detail">
    <div class="od-head">
      <div><h1>Order <?= e($one['code']) ?></h1>
        <small class="muted">Placed <?= e(date('d M Y, g:i A', strtotime($one['created_at']))) ?></small></div>
      <span class="status st-<?= e($one['status']) ?>"><?= ORDER_STATUSES[$one['status']][1] ?? '' ?> <?= e(ORDER_STATUSES[$one['status']][0] ?? $one['status']) ?></span>
    </div>
    <div class="od-grid">
      <div class="od-card" data-card='<?= e(json_attr(['theme' => valid_theme($one['theme']), 'content' => content_from_json($one['content'])])) ?>'></div>
      <div>
        <ol class="timeline">
          <?php foreach ($flow as $s): if ($s === 'cancelled' && !isset($reached['cancelled'])) continue; ?>
            <li class="<?= isset($reached[$s]) ? 'done' : '' ?> <?= $s === $one['status'] ? 'now' : '' ?>">
              <span><?= ORDER_STATUSES[$s][1] ?></span><b><?= e(ORDER_STATUSES[$s][0]) ?></b>
              <?php if (isset($reached[$s])): ?><small><?= e(date('d M, g:i A', (int)$reached[$s])) ?></small><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
        <dl class="kv">
          <dt>Design</dt><dd><?= e($one['design_title']) ?></dd>
          <dt>Quantity</dt><dd><?= (int)$one['quantity'] ?> cards × <?= money($one['unit_price']) ?></dd>
          <dt>Total</dt><dd><b><?= money($one['total']) ?></b></dd>
          <dt>Deliver to</dt><dd><?= e($one['contact_name']) ?> · <?= e($one['contact_mobile']) ?><br><?= nl2br(e((string)$one['address'])) ?>, <?= e($one['city']) ?> <?= e($one['pincode']) ?></dd>
          <?php if ($one['need_by']): ?><dt>Needed by</dt><dd><?= e(date('d M Y', strtotime($one['need_by']))) ?></dd><?php endif; ?>
          <?php if ($one['notes']): ?><dt>Your notes</dt><dd><?= nl2br(e($one['notes'])) ?></dd><?php endif; ?>
          <?php if ($one['admin_note']): ?><dt>From us</dt><dd class="admin-note">💬 <?= nl2br(e($one['admin_note'])) ?></dd><?php endif; ?>
        </dl>
        <?php if ($one['status'] === 'placed'): ?>
          <form method="post" data-confirm="Cancel this order?"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$one['id'] ?>"><input type="hidden" name="action" value="cancel">
            <button class="btn btn-danger btn-block">Cancel order</button></form>
        <?php endif; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

  <section class="panel">
    <h2 class="panel-title">📦 My Orders</h2>
    <?php if (!$orders): ?>
      <div class="empty"><div class="empty-icon">🛍️</div><h2>No orders yet</h2><p class="muted">Pick a design and make it yours.</p>
        <a class="btn btn-primary" href="shop.php">Browse cards</a></div>
    <?php else: ?>
      <div class="olist">
        <?php foreach ($orders as $o): ?>
          <a class="orow <?= $one && (int)$one['id'] === (int)$o['id'] ? 'on' : '' ?>" href="orders.php?id=<?= (int)$o['id'] ?>">
            <span class="sw" style="background:<?= CARD_THEMES[valid_theme($o['theme'])][1] ?>;border-color:<?= CARD_THEMES[valid_theme($o['theme'])][2] ?>"></span>
            <div><b><?= e($o['design_title']) ?></b><small><?= e($o['code']) ?> · <?= (int)$o['quantity'] ?> cards · <?= e(date('d M Y', strtotime($o['created_at']))) ?></small></div>
            <div class="orow-r"><b><?= money($o['total']) ?></b><span class="status st-<?= e($o['status']) ?>"><?= e(ORDER_STATUSES[$o['status']][0] ?? $o['status']) ?></span></div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</main>
<script src="assets/cards.js?v=1"></script>
<script>
document.querySelectorAll('[data-card]').forEach(el => WCard.render(el, JSON.parse(el.dataset.card)));
<?php if ($one && isset($_GET['placed'])): ?>try { localStorage.removeItem('wc_design_<?= (int)$one['design_id'] ?>'); } catch (e) {}<?php endif; ?>
</script>
<?php page_foot();
