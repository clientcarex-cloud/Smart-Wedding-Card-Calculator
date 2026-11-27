<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

/* "My invitation card": the user edits the wording right on the live card (assets/livecard.js) — no form.
   Saved to the account as they type, so every design in the shop and the order page show the user's own card. */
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
$content = user_details($u);
$themeQ  = (string)($_GET['theme'] ?? '');
$theme   = $themeQ !== '' ? valid_theme($themeQ) : 'noor';
$themes  = array_map(fn($t) => $t[0], CARD_THEMES);

page_head('My invitation card · ' . SITE_BRAND, 'shop-page lc-page');
site_nav('shop');
?>
<?= flash_html() ?>
<main class="lc">
  <a class="back" href="shop">‹ All designs</a>
  <header class="lc-head">
    <h1>✍️ Your invitation card</h1>
    <p class="muted"><b>Tap any line on the card and type.</b> Dates open a calendar, the Hijri date fills itself, and everything saves on its own —
      every design in the shop then shows your wording.</p>
  </header>

  <div class="lc-grid">
    <section class="lc-main">
      <div class="lc-tools" role="toolbar" aria-label="Card options">
        <div class="lc-seg" role="group" aria-label="Whose card">
          <button type="button" data-side="bride">👰 Bride side</button><button type="button" data-side="groom">🤵 Groom side</button>
        </div>
        <div class="lc-seg" role="group" aria-label="Language">
          <button type="button" data-lang="en">English</button><button type="button" data-lang="ur" lang="ur">اردو</button>
        </div>
        <div class="lc-togs">
          <button type="button" data-tog="box" title="Small box with the other function">▣ Side box</button>
          <button type="button" data-tog="insha">☪ In Sha Allah</button>
          <button type="button" data-tog="all" title="Show empty optional lines (elders, degree, masjid, contact…)">➕ More lines</button>
          <button type="button" data-tog="preview" title="See the card exactly as printed">👁 Preview</button>
        </div>
      </div>
      <div class="lc-wrap" id="lcWrap">
        <div id="lcCard" class="card-stage lc-stage"></div>
        <div class="lc-bubble" id="lcBubble" hidden></div>
      </div>
      <p class="lc-tip muted">💡 <b>Enter</b> jumps to the next line · tap <b>➕ More lines</b> to add elders, degree, masjid or contact · empty lines are not printed</p>
    </section>

    <aside class="lc-side">
      <section class="lc-box">
        <div class="lc-sub">⚡ Start from a ready card <small>— your real wording, already set</small></div>
        <div class="lc-tpl-row" id="lcTpl"></div>
      </section>
      <section class="lc-box">
        <div class="lc-sub">🎨 Your wording on every design <small>— tap one to edit on it</small></div>
        <div class="lc-strip" id="lcDesigns"></div>
      </section>
    </aside>
  </div>

  <div class="order-bar lc-bar">
    <button type="button" class="btn btn-soft" id="lcUndo" disabled>↶ Undo</button>
    <div class="ob-total"><span class="lc-status" id="lcStatus">…</span></div>
    <a class="btn btn-primary" href="shop#grid">See all designs ›</a>
  </div>
</main>
<script>
window.LC = <?= json_attr(['theme' => $theme, 'themeFromUrl' => $themeQ !== '', 'side' => $side, 'content' => $content, 'themes' => $themes, 'saveUrl' => 'details', 'csrf' => csrf_token()]) ?>;
</script>
<script src="assets/cards.js?v=4"></script>
<script src="assets/livecard.js?v=1"></script>
<?php page_foot();
