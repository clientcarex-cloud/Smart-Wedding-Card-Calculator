<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/editor.php';

/* "My invitation details": fill the real wording once (bride side → Nikah card, groom side → Valima card).
   Saved to the account, so every design in the shop and the order page show the user's own card. */
$u = current_user();
if (!$u) login_then('details');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ajax = !empty($_POST['ajax']);
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        if ($ajax) { header('Content-Type: application/json'); exit(json_encode(['ok' => false, 'msg' => 'Session expired — reload the page.'])); }
        csrf_check();
    }
    $content = clean_content(json_decode((string)($_POST['content'] ?? ''), true));
    if ($content['inv']) save_user_details((int)$u['id'], $content);
    if ($ajax) { header('Content-Type: application/json'); exit(json_encode(['ok' => (bool)$content['inv']])); }
    flash('ok', '✅ Details saved — every card in the shop now shows your wording.');
    redirect('shop#grid');
}

$side    = user_side($u);
$content = user_details($u) ?? clean_content([]);
$theme   = valid_theme((string)($_GET['theme'] ?? 'pearl'));

page_head('My invitation details · ' . SITE_BRAND, 'shop-page editor-page');
site_nav('shop');
?>
<?= flash_html() ?>
<main class="editor">
  <a class="back" href="shop">‹ All designs</a>
  <form method="post" class="ed-layout" id="detailsForm" novalidate>
    <?= csrf_field() ?>
    <aside class="ed-preview">
      <div class="ed-preview-in">
        <button type="button" class="icon-btn sm ed-close" data-preview-close aria-label="Close preview">✖️</button>
        <div id="cardPreview" class="card-stage"></div>
        <div class="sub-lbl center-text">🎨 Preview in other colours</div>
        <?php theme_picker($theme); ?>
      </div>
    </aside>

    <section class="ed-form">
      <header class="ed-head">
        <h1>✍️ My invitation details</h1>
        <p class="muted">Fill it once — we write the card the way it is printed. Every design in the shop then shows <b>your</b> names, dates and venues.
          <span class="sf-status" id="sfStatus"></span></p>
      </header>
      <?php smart_editor($content, $side); ?>
    </section>

    <div class="order-bar">
      <button type="button" class="btn btn-soft ob-prev" data-preview-open>👀 Preview</button>
      <div class="ob-total"><small>✓ Saved as you type</small></div>
      <button class="btn btn-primary" type="submit">Save &amp; see designs ›</button>
    </div>
  </form>
</main>
<script>
window.ED = <?= json_attr(['theme' => $theme, 'side' => $side, 'saveUrl' => 'details', 'csrf' => csrf_token()]) ?>;
</script>
<script src="assets/cards.js?v=3"></script>
<script src="assets/smartform.js?v=1"></script>
<?php page_foot();
