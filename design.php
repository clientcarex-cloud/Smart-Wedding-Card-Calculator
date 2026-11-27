<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/editor.php';

/* One design: customise the wording with live preview, choose quantity, place the order. */
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM card_designs WHERE id = ? AND active = 1');
$st->execute([$id]);
$d = $st->fetch();
if (!$d) { http_response_code(404); flash('err', 'That design is not available any more.'); redirect('shop'); }
$pub  = design_public($d);
$user = current_user();
$errors = [];
$smart = valid_religion((string)($d['religion'] ?? 'muslim')) === 'muslim';   // Nikah / Valima smart details form

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$user) login_then("design?id=$id");   // wording is kept in the browser while they log in
    csrf_check();
    $content = clean_content(json_decode((string)($_POST['content'] ?? ''), true));
    $theme   = valid_theme((string)($_POST['theme'] ?? $d['theme']));
    $qty     = (int)($_POST['qty'] ?? 0);
    $name    = clip($_POST['contact_name'] ?? '', 80);
    $mobile  = normalize_mobile((string)($_POST['contact_mobile'] ?? ''));
    $address = clip($_POST['address'] ?? '', 500);
    $city    = clip($_POST['city'] ?? '', 60);
    $pin     = clip($_POST['pincode'] ?? '', 12);
    $needBy  = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['need_by'] ?? '')) ? $_POST['need_by'] : null;
    $notes   = clip($_POST['notes'] ?? '', 1000);

    if ($content['bride'] === '' && $content['groom'] === '') $errors[] = 'Please enter the names for the card.';
    if ($qty < (int)$d['min_qty']) $errors[] = 'Minimum order for this design is ' . (int)$d['min_qty'] . ' cards.';
    if ($qty > MAX_QTY) $errors[] = 'For more than ' . number_format(MAX_QTY) . ' cards please contact us.';
    if (mb_strlen($name) < 2) $errors[] = 'Please enter the contact name.';
    if (strlen(ltrim($mobile, '+')) < 8) $errors[] = 'Please enter a valid mobile number.';
    if (mb_strlen($address) < 8 || $city === '') $errors[] = 'Please enter the delivery address and city.';

    if (!$errors) {
        $unit  = unit_price($d, $qty);
        $total = round($unit * $qty, 2);
        $code  = 'WC' . random_code(6);
        $hist  = json_encode([['s' => 'placed', 't' => time(), 'n' => '']]);
        db()->prepare('INSERT INTO orders (code, user_id, design_id, design_title, theme, quantity, unit_price, total, content,
                         contact_name, contact_mobile, address, city, pincode, need_by, notes, history)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$code, $user['id'], $id, $d['title'], $theme, $qty, $unit, $total, json_encode($content, JSON_UNESCAPED_UNICODE),
                       $name, $mobile, $address, $city, $pin, $needBy, $notes, $hist]);
        $oid = (int)db()->lastInsertId();
        if ($content['inv']) save_user_details((int)$user['id'], $content);   // reuse for the next design
        db()->prepare('UPDATE card_designs SET orders_count = orders_count + 1 WHERE id = ?')->execute([$id]);
        flash('ok', "🎉 Order $code placed! We will share a proof on WhatsApp before printing.");
        redirect("orders?id=$oid&placed=1");
    }
}

$listCards = $user ? my_list_cards((int)$user['id']) : 0;
$content = isset($_POST['content']) ? clean_content(json_decode((string)$_POST['content'], true))
         : ($smart ? (user_details($user) ?? clean_content([])) : sample_content());
$qty = max((int)$d['min_qty'], (int)($_POST['qty'] ?? ($listCards >= (int)$d['min_qty'] ? $listCards : (int)$d['min_qty'])));
$theme = valid_theme((string)($_POST['theme'] ?? $d['theme']));
$styleGuess = ['islamic' => 'islamic', 'traditional' => 'hindu', 'floral' => 'modern', 'modern' => 'modern'][$d['style']] ?? 'modern';
if ($d['category'] === 'nikah') $styleGuess = 'islamic';

page_head($d['title'] . ' · ' . SITE_BRAND, 'shop-page editor-page');
site_nav('shop');
?>
<?= flash_html() ?>
<main class="editor">
  <a class="back" href="shop">‹ All designs</a>
  <form method="post" class="ed-layout has-3d" id="orderForm" novalidate>
    <?= csrf_field() ?>
    <aside class="ed-preview">
      <div class="ed-preview-in">
        <button type="button" class="icon-btn sm ed-close" data-preview-close aria-label="Close preview">✖️</button>
        <div class="pv-switch" role="tablist"><button type="button" class="on" data-pv="3d">🧊 3D card</button><button type="button" data-pv="flat">📄 Printed wording</button></div>
        <div id="viewer3d"></div>
        <div id="cardPreview" class="card-stage" hidden></div>
        <div class="sub-lbl center-text">🎨 Try other colours</div>
        <?php theme_picker($theme); ?>
      </div>
    </aside>

    <section class="ed-form">
      <header class="ed-head">
        <h1><?= e($d['title']) ?></h1>
        <p class="muted"><?= e((string)$d['description']) ?></p>
        <div class="spec">
          <span><?= PRINT_FORMATS[$pub['format']][1] ?> <?= e(PRINT_FORMATS[$pub['format']][0]) ?> — <?= e(PRINT_FORMATS[$pub['format']][2]) ?></span>
          <?php if ($d['paper']): ?><span>📄 <?= e($d['paper']) ?></span><?php endif; ?>
          <?php if ($d['size']): ?><span>📐 <?= e($d['size']) ?></span><?php endif; ?>
          <span>⏱️ Ready in ~<?= (int)$d['days'] ?> days</span>
        </div>
        <?php if ($pub['features']): ?><div class="feat-list"><?php foreach ($pub['features'] as $fk): ?><span><?= PRINT_FEATURES[$fk][1] ?> <?= e(PRINT_FEATURES[$fk][0]) ?></span><?php endforeach; ?></div><?php endif; ?>
      </header>

      <?php if ($errors): ?><div class="alert"><?php foreach ($errors as $er) echo '<div>⚠️ ' . e($er) . '</div>'; ?></div><?php endif; ?>

      <?php if ($smart): ?>
        <div class="sf-note"><?= $user && user_details($user) ? '✅ Your saved invitation details are filled in — changes are saved to your account.' : '✍️ Fill your real invitation details below — the card updates as you type.' ?>
          <span class="sf-status" id="sfStatus"></span></div>
        <?php smart_editor($content, user_side($user)); ?>
      <?php else: content_editor($content, $styleGuess); endif; ?>

      <div class="ed-block">
        <div class="ed-title"><span>5</span>Quantity</div>
        <div class="qty-row">
          <div class="stepper big">
            <button type="button" data-qstep="-10" aria-label="10 fewer">−</button>
            <input type="number" name="qty" id="qty" value="<?= $qty ?>" min="<?= (int)$d['min_qty'] ?>" max="<?= MAX_QTY ?>" inputmode="numeric" aria-label="Number of cards">
            <button type="button" data-qstep="10" aria-label="10 more">+</button>
          </div>
          <?php if ($listCards): ?>
            <button type="button" class="chip" id="useList" data-n="<?= $listCards ?>">🧮 Use my guest list: <b><?= $listCards ?></b> cards</button>
          <?php elseif ($user): ?>
            <a class="chip" href="dashboard">🧮 Count cards with Guest Calculator</a>
          <?php endif; ?>
        </div>
        <div class="qty-chips">
          <?php foreach (array_unique([(int)$d['min_qty'], 200, 300, 500, 1000]) as $n): if ($n < (int)$d['min_qty']) continue; ?>
            <button type="button" class="chip" data-qset="<?= $n ?>"><?= $n ?></button>
          <?php endforeach; ?>
        </div>
        <?php if ($pub['tiers']): ?>
          <div class="tiers"><span>Bulk price:</span>
            <span data-tier="0">Up to <?= $pub['tiers'][0][0] - 1 ?>: <b><?= money($d['price']) ?></b></span>
            <?php foreach ($pub['tiers'] as $i => [$tq, $tp]): ?><span data-tier="<?= $tq ?>"><?= $tq ?>+: <b><?= money($tp) ?></b></span><?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="ed-block">
        <div class="ed-title"><span>6</span>Delivery</div>
        <div class="ed-grid2">
          <label class="ed-f"><small>Contact name</small><input name="contact_name" maxlength="80" value="<?= e($_POST['contact_name'] ?? ($user['name'] ?? '')) ?>" autocomplete="name"></label>
          <label class="ed-f"><small>WhatsApp / mobile</small><input name="contact_mobile" type="tel" maxlength="16" value="<?= e($_POST['contact_mobile'] ?? ($user['mobile'] ?? '')) ?>" autocomplete="tel"></label>
        </div>
        <label class="ed-f"><small>Delivery address</small><textarea name="address" rows="2" maxlength="500" autocomplete="street-address"><?= e($_POST['address'] ?? '') ?></textarea></label>
        <div class="ed-grid2">
          <label class="ed-f"><small>City</small><input name="city" maxlength="60" value="<?= e($_POST['city'] ?? '') ?>" autocomplete="address-level2"></label>
          <label class="ed-f"><small>PIN code</small><input name="pincode" maxlength="12" inputmode="numeric" value="<?= e($_POST['pincode'] ?? '') ?>" autocomplete="postal-code"></label>
          <label class="ed-f"><small>Need cards by</small><input name="need_by" type="date" min="<?= date('Y-m-d', strtotime('+' . (int)$d['days'] . ' days')) ?>" value="<?= e($_POST['need_by'] ?? '') ?>"></label>
        </div>
        <label class="ed-f"><small>Notes for us <i>(optional)</i></small><textarea name="notes" rows="2" maxlength="1000" placeholder="Envelope colour, Urdu/Hindi text, extra inserts…"><?= e($_POST['notes'] ?? '') ?></textarea></label>
      </div>
      <div class="pay-note">💬 No online payment needed now — we confirm price &amp; proof on WhatsApp, then you pay.</div>
    </section>

    <div class="order-bar">
      <button type="button" class="btn btn-soft ob-prev" data-preview-open>👀 Preview</button>
      <div class="ob-total"><small><span id="obQty"></span> × <span id="obUnit"></span></small><b id="obTotal"></b></div>
      <button class="btn btn-primary" type="submit"><?= $user ? '🛒 Place order' : '🔐 Login &amp; order' ?></button>
    </div>
  </form>
</main>
<script>
window.ED = <?= json_attr($smart
    ? ['image' => $pub['image'], 'theme' => $theme, 'side' => user_side($user)] + ($user ? ['saveUrl' => 'details', 'csrf' => csrf_token()] : ['draftKey' => 'wc_details'])
    : ['image' => $pub['image'], 'theme' => $theme, 'draftKey' => 'wc_design_' . $id, 'preferDraft' => !isset($_POST['content'])]) ?>;
window.DESIGN = <?= json_attr($pub) ?>;
</script>
<script src="assets/cards.js?v=3"></script>
<script src="assets/<?= $smart ? 'smartform.js?v=1' : 'editor.js?v=2' ?>"></script>
<script src="assets/viewer3d.js?v=1"></script>
<script>
(function () {
  const v = WView.mount(document.getElementById('viewer3d'), Object.assign({}, window.DESIGN, { content: window.EDITOR.content, theme: window.EDITOR.theme() }));
  let t; document.addEventListener('wc:change', e => { clearTimeout(t); t = setTimeout(() => v.update(e.detail.content, e.detail.theme), 350); });
  document.querySelectorAll('[data-pv]').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('[data-pv]').forEach(x => x.classList.toggle('on', x === b));
    document.getElementById('viewer3d').hidden = b.dataset.pv !== '3d';
    document.getElementById('cardPreview').hidden = b.dataset.pv === '3d';
  }));
})();
</script>
<script>
(function () {
  const D = window.DESIGN, q = document.getElementById('qty');
  const money = v => '₹' + (Math.round(v * 100) / 100).toLocaleString('en-IN');
  function unit(n) { let p = D.price; for (const [tq, tp] of D.tiers) if (n >= tq) p = tp; return p; }
  function calc() {
    const n = Math.max(0, parseInt(q.value, 10) || 0), u = unit(n);
    document.getElementById('obQty').textContent = n;
    document.getElementById('obUnit').textContent = money(u);
    document.getElementById('obTotal').textContent = money(u * n);
    let active = 0; for (const [tq] of D.tiers) if (n >= tq) active = tq;
    document.querySelectorAll('[data-tier]').forEach(s => s.classList.toggle('on', +s.dataset.tier === active));
    q.classList.toggle('bad', n < D.min);
  }
  document.querySelectorAll('[data-qstep]').forEach(b => b.addEventListener('click', () => { q.value = Math.max(D.min, (parseInt(q.value, 10) || 0) + +b.dataset.qstep); calc(); }));
  document.querySelectorAll('[data-qset]').forEach(b => b.addEventListener('click', () => { q.value = b.dataset.qset; calc(); }));
  const ul = document.getElementById('useList');
  if (ul) ul.addEventListener('click', () => { q.value = Math.max(D.min, +ul.dataset.n); calc(); });
  q.addEventListener('input', calc);
  calc();
  document.getElementById('orderForm').addEventListener('submit', e => {
    const c = window.EDITOR.content;
    const miss = window.EDITOR.missing ? window.EDITOR.missing() : (!c.bride && !c.groom ? document.querySelector('[data-c="bride"]') : null);
    if (miss) { e.preventDefault(); alert('Please fill the names and the date for the card.'); miss.scrollIntoView({ block: 'center' }); miss.focus(); }
  });
})();
</script>
<?php page_foot();
