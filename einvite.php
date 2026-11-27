<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/editor.php';

/* Free online invitation: create / edit with live preview, publish, share on WhatsApp, see RSVPs. */
const MAX_EINVITES = 20;
const MAX_PHOTOS = 6;

/** $_FILES['photos'] (multiple) → list of single-file arrays that were actually chosen. */
function picked_files(string $key): array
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
$user = current_user();
$uid  = $user ? (int)$user['id'] : 0;
$errors = [];

function my_einvite(int $id, int $uid): ?array
{
    $st = db()->prepare('SELECT * FROM einvites WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    return $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$user) login_then('einvite?new=1');   // the draft stays in the browser
    csrf_check();
    $action = (string)($_POST['action'] ?? 'save');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'delete' && ($inv = my_einvite($id, $uid))) {
        db()->prepare('DELETE FROM einvites WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
        flash('ok', 'Invitation deleted.');
        redirect('einvite');
    }
    if ($action === 'save') {
        $content = clean_content(json_decode((string)($_POST['content'] ?? ''), true));
        $theme   = valid_template((string)($_POST['theme'] ?? 'pearl'));
        $rsvpOn  = !empty($_POST['rsvp_on']) ? 1 : 0;
        $pubOn   = !empty($_POST['published']) ? 1 : 0;
        $title   = trim(($content['bride'] ?: '') . ($content['bride'] && $content['groom'] ? ' & ' : '') . ($content['groom'] ?: '')) ?: 'Our Wedding';
        if ($content['bride'] === '' && $content['groom'] === '') $errors[] = 'Please enter the names.';
        // couple photos: keep the old ones not ticked for removal, add new uploads (max MAX_PHOTOS)
        $old = $id && ($ex = my_einvite($id, $uid)) ? (json_decode((string)($ex['photos'] ?? ''), true) ?: []) : [];
        $rm = array_map('strval', (array)($_POST['rm_photo'] ?? []));
        $photos = array_values(array_filter($old, fn($p) => !in_array($p, $rm, true)));
        if (!$errors) {
            try {
                foreach (picked_files('photos') as $f) {
                    if (count($photos) >= MAX_PHOTOS) { flash('err', 'Up to ' . MAX_PHOTOS . ' photos — the extra ones were skipped.'); break; }
                    $photos[] = save_upload($f);
                }
            } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); }
        }
        $photosJson = json_encode(array_values($photos));
        if (!$errors) {
            if ($id && my_einvite($id, $uid)) {
                db()->prepare('UPDATE einvites SET theme = ?, title = ?, content = ?, photos = ?, rsvp_on = ?, published = ? WHERE id = ? AND user_id = ?')
                    ->execute([$theme, mb_substr($title, 0, 120), json_encode($content, JSON_UNESCAPED_UNICODE), $photosJson, $rsvpOn, $pubOn, $id, $uid]);
                flash('ok', '✅ Saved — your link shows the new version.');
            } else {
                $st = db()->prepare('SELECT COUNT(*) FROM einvites WHERE user_id = ?');
                $st->execute([$uid]);
                if ((int)$st->fetchColumn() >= MAX_EINVITES) { flash('err', 'You can keep up to ' . MAX_EINVITES . ' invitations. Delete an old one first.'); redirect('einvite'); }
                $slug = new_slug($content['bride'], $content['groom']);
                db()->prepare('INSERT INTO einvites (user_id, slug, theme, title, content, photos, rsvp_on, published) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$uid, $slug, $theme, mb_substr($title, 0, 120), json_encode($content, JSON_UNESCAPED_UNICODE), $photosJson, $rsvpOn, $pubOn]);
                $id = (int)db()->lastInsertId();
                flash('ok', '🎉 Your invitation is live! Share it below.');
                redirect("einvite?id=$id&created=1#share");
            }
            redirect("einvite?id=$id#share");
        }
    }
}

$edit = null; $rsvps = [];
if ($user && ($eid = (int)($_GET['id'] ?? $_POST['id'] ?? 0))) $edit = my_einvite($eid, $uid);
$creating = !$edit && (isset($_GET['new']) || !$user || $errors);

$mine = [];
if ($user && !$edit && !$creating) {
    $st = db()->prepare('SELECT e.*, (SELECT COUNT(*) FROM einvite_rsvps r WHERE r.einvite_id = e.id) AS rsvp_n,
                                (SELECT COALESCE(SUM(r.guests), 0) FROM einvite_rsvps r WHERE r.einvite_id = e.id AND r.attending = 1) AS guests_n
                         FROM einvites e WHERE e.user_id = ? ORDER BY e.id DESC');
    $st->execute([$uid]);
    $mine = $st->fetchAll();
    if (!$mine) $creating = true;
}
if ($edit) {
    $st = db()->prepare('SELECT * FROM einvite_rsvps WHERE einvite_id = ? ORDER BY id DESC LIMIT 500');
    $st->execute([(int)$edit['id']]);
    $rsvps = $st->fetchAll();
}
$link = $edit ? base_url() . '/invite?c=' . $edit['slug'] : '';

page_head('Digital Invitation · ' . SITE_BRAND, 'shop-page editor-page');
site_nav('einvite');
?>
<?= flash_html() ?>
<?php if (!$edit && !$creating): ?>
<main class="shop narrow">
  <section class="panel">
    <div class="panel-row"><h2 class="panel-title">💌 My Digital Invitations</h2><a class="btn btn-primary" href="digital#templates">➕ New</a></div>
    <div class="ilist">
      <?php foreach ($mine as $m): $c = content_from_json($m['content']); ?>
        <a class="irow" href="einvite?id=<?= (int)$m['id'] ?>">
          <div class="ithumb wc-thumb" data-card='<?= e(json_attr(['theme' => valid_template($m['theme']), 'content' => $c])) ?>'></div>
          <div class="iinfo"><b><?= e($m['title']) ?></b>
            <small>👀 <?= (int)$m['views'] ?> views · ✅ <?= (int)$m['rsvp_n'] ?> RSVPs · 👥 <?= (int)$m['guests_n'] ?> coming</small>
            <small><?= (int)$m['disabled'] ? '⛔ Disabled by admin' : ((int)$m['published'] ? '🟢 Live' : '⏸️ Hidden') ?></small></div>
          <span class="caret">›</span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
</main>
<?php else:
    $content = $edit ? content_from_json($edit['content']) : (isset($_POST['content']) ? clean_content(json_decode((string)$_POST['content'], true)) : clean_content([]));
    $theme = $edit ? valid_template($edit['theme']) : valid_template((string)($_POST['theme'] ?? $_GET['t'] ?? 'pearl'));
    $wordStyle = in_array($theme, ['pearl', 'emerald', 'royal'], true) ? 'islamic' : (in_array($theme, ['lotus', 'marigold'], true) ? 'hindu' : 'modern');
    $myPhotos = $edit ? (json_decode((string)($edit['photos'] ?? ''), true) ?: []) : []; ?>
<main class="editor">
  <a class="back" href="einvite">‹ My invitations</a>
  <?php if ($edit): ?>
    <section class="panel share-box" id="share">
      <div class="share-l">
        <h2>📤 Share your invitation</h2>
        <div class="inv-link"><a href="<?= e($link) ?>" target="_blank" rel="noopener"><?= e($link) ?></a></div>
        <div class="share-btns">
          <a class="btn btn-wa" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode("💌 You're invited to the wedding of {$edit['title']}!\nOpen your invitation: $link") ?>">🟢 WhatsApp</a>
          <button type="button" class="btn btn-soft" data-copy="<?= e($link) ?>">📋 Copy link</button>
          <button type="button" class="btn btn-soft" id="nativeShare" data-title="<?= e($edit['title']) ?>" data-url="<?= e($link) ?>">📤 Share</button>
          <a class="btn btn-soft" href="<?= e($link) ?>" target="_blank" rel="noopener">👀 Open</a>
        </div>
        <?php if ((int)$edit['disabled']): ?><div class="alert">⛔ This invitation was disabled by the admin team.</div><?php endif; ?>
      </div>
      <div class="qr-box"><div id="qr"></div></div>
    </section>
  <?php endif; ?>

  <form method="post" class="ed-layout" id="einviteForm" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $edit ? (int)$edit['id'] : 0 ?>">
    <aside class="ed-preview">
      <div class="ed-preview-in">
        <button type="button" class="icon-btn sm ed-close" data-preview-close aria-label="Close preview">✖️</button>
        <div id="cardPreview" class="card-stage"></div>
        <button class="btn btn-gold btn-block" type="submit" formaction="invite?preview=1" formtarget="_blank" formnovalidate>👀 Full-screen preview (doors, music, RSVP)</button>
        <div class="sub-lbl center-text">🎨 Design</div>
        <div class="tpl-pick" id="themePick" role="radiogroup" aria-label="Invitation design">
          <?php foreach (DIGITAL_TEMPLATES as $k => [$name, $tag, $motif, $gate, $seal, $for]): ?>
            <label title="<?= e($tag) ?>"><input type="radio" name="theme" value="<?= $k ?>" <?= $k === $theme ? 'checked' : '' ?>>
              <span class="tp" style="--gate:<?= e($gate) ?>;--seal:<?= e($seal) ?>"><i></i><b><?= e($name) ?></b><small><?= e($for) ?></small></span></label>
          <?php endforeach; ?>
        </div>
      </div>
    </aside>
    <section class="ed-form">
      <header class="ed-head">
        <h1><?= $edit ? '✏️ Edit invitation' : '📱 Digital invitation' ?> <small class="muted">· <?= e(DIGITAL_TEMPLATES[$theme][0]) ?></small></h1>
        <p class="muted">Type your details — ✨ Smart wording writes the rest. Guests tap a wax seal, the doors open to music and petals, they scratch to reveal the date, see the programme with maps and RSVP. <a href="invite?demo=<?= e($theme) ?>" target="_blank" rel="noopener">See a demo ↗</a></p>
      </header>
      <?php if ($errors): ?><div class="alert"><?php foreach ($errors as $er) echo '<div>⚠️ ' . e($er) . '</div>'; ?></div><?php endif; ?>
      <?php content_editor($content, $wordStyle, true); ?>
      <div class="ed-block">
        <div class="ed-title"><span>📷</span>Photos <em class="ed-ai">optional · up to <?= MAX_PHOTOS ?></em></div>
        <?php if ($myPhotos): ?>
          <div class="ph-grid"><?php foreach ($myPhotos as $p): if (!($u = media_url($p))) continue; ?>
            <label title="Tick to remove"><img src="<?= e($u) ?>" alt=""><input type="checkbox" name="rm_photo[]" value="<?= e($p) ?>" aria-label="Remove this photo"></label>
          <?php endforeach; ?></div>
          <small class="muted">Tick a photo to remove it when you save.</small>
        <?php endif; ?>
        <label class="ed-f"><small>Add photos (JPG / PNG / WEBP, max 4 MB each). The first one is shown big in an arch frame.</small>
          <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple></label>
      </div>
      <div class="ed-block">
        <div class="ed-title"><span>5</span>Options</div>
        <label class="switch"><input type="checkbox" name="rsvp_on" value="1" <?= !$edit || (int)$edit['rsvp_on'] ? 'checked' : '' ?>><span></span>Ask guests to RSVP</label>
        <label class="switch"><input type="checkbox" name="published" value="1" <?= !$edit || (int)$edit['published'] ? 'checked' : '' ?>><span></span>Invitation link is live</label>
      </div>
    </section>
    <div class="order-bar">
      <button type="button" class="btn btn-soft ob-prev" data-preview-open>👀 Preview</button>
      <div class="ob-total"><small>Digital invite</small><b>Free</b></div>
      <button class="btn btn-primary" type="submit"><?= !$user ? '🔐 Login &amp; publish' : ($edit ? '💾 Save' : '🚀 Publish free') ?></button>
    </div>
  </form>

  <?php if ($edit): $yes = array_filter($rsvps, fn($r) => (int)$r['attending'] === 1); ?>
    <section class="panel">
      <h2 class="panel-title">✅ RSVPs</h2>
      <div class="rsvp-stats">
        <div><b><?= count($yes) ?></b><small>Attending</small></div>
        <div><b><?= array_sum(array_column($yes, 'guests')) ?></b><small>Guests coming</small></div>
        <div><b><?= count($rsvps) - count($yes) ?></b><small>Can't make it</small></div>
        <div><b><?= (int)$edit['views'] ?></b><small>Views</small></div>
      </div>
      <?php if ($rsvps): ?>
        <div class="table-wrap"><table class="tbl">
          <thead><tr><th>Name</th><th>Reply</th><th>Guests</th><th>Message</th><th>When</th></tr></thead>
          <tbody><?php foreach ($rsvps as $r): ?>
            <tr><td><b><?= e($r['name']) ?></b><?= $r['mobile'] ? '<br><small>' . e($r['mobile']) . '</small>' : '' ?></td>
              <td><?= (int)$r['attending'] ? '✅ Yes' : '❌ No' ?></td><td><?= (int)$r['attending'] ? (int)$r['guests'] : '–' ?></td>
              <td><?= e($r['message']) ?></td><td><small><?= e(date('d M, g:i A', strtotime($r['created_at']))) ?></small></td></tr>
          <?php endforeach; ?></tbody></table></div>
      <?php else: ?><p class="muted">No replies yet. Share your link on WhatsApp!</p><?php endif; ?>
    </section>
    <form method="post" class="danger-zone" data-confirm="Delete this invitation? The link will stop working."><?= csrf_field() ?>
      <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
      <button class="link-btn">🗑️ Delete this invitation</button></form>
  <?php endif; ?>
</main>
<script>window.ED = <?= json_attr(['theme' => $theme, 'forceTheme' => !$edit && isset($_GET['t']), 'address' => true, 'draftKey' => $edit ? '' : 'wc_einvite_new', 'preferDraft' => !$edit && !isset($_POST['content'])]) ?>;</script>
<script src="assets/cards.js?v=4"></script>
<script src="assets/editor.js?v=2"></script>
<?php if ($edit): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
  if (window.QRCode) new QRCode(document.getElementById('qr'), { text: <?= json_attr($link) ?>, width: 150, height: 150, colorDark: '#5e1530' });
  <?php if (isset($_GET['created'])): ?>try { localStorage.removeItem('wc_einvite_new'); } catch (e) {}<?php endif; ?>
</script>
<?php endif; ?>
<?php endif; ?>
<?php if (!$edit && !$creating): ?><script src="assets/cards.js?v=4"></script><?php endif; ?>
<script>
document.querySelectorAll('[data-card]').forEach(el => WCard.render(el, JSON.parse(el.dataset.card)));
document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', () => {
  navigator.clipboard.writeText(b.dataset.copy).then(() => { b.textContent = '✅ Copied'; setTimeout(() => (b.textContent = '📋 Copy link'), 1500); });
}));
const ns = document.getElementById('nativeShare');
if (ns) { if (!navigator.share) ns.hidden = true; else ns.addEventListener('click', () => navigator.share({ title: ns.dataset.title, text: "💌 You're invited!", url: ns.dataset.url })); }
document.getElementById('einviteForm')?.addEventListener('submit', e => {
  const c = window.EDITOR && window.EDITOR.content;
  if (c && !c.bride && !c.groom) { e.preventDefault(); alert('Please enter the names.'); }
});
</script>
<?php page_foot();
