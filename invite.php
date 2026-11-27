<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

/* Public online invitation: invite.php?c=<slug>. No login needed for guests. */
$slug = preg_replace('/[^a-z0-9\-]/', '', strtolower((string)($_GET['c'] ?? '')));
$st = db()->prepare('SELECT e.*, u.name AS owner_name FROM einvites e JOIN users u ON u.id = e.user_id WHERE e.slug = ?');
$st->execute([$slug]);
$inv = $slug !== '' ? $st->fetch() : null;
$me = current_user();
$isOwner = $inv && $me && (int)$me['id'] === (int)$inv['user_id'];
$visible = $inv && !(int)$inv['disabled'] && ((int)$inv['published'] || $isOwner);

if (!$visible) {
    http_response_code(404);
    page_head('Invitation · ' . SITE_BRAND, 'auth-page');
    echo '<main class="auth-wrap"><section class="auth-card center"><div class="empty-icon">💌</div><h2>Invitation not available</h2>'
       . '<p class="muted">This link is not active right now. Please check with the person who sent it.</p>'
       . '<a class="btn btn-primary btn-block" href="einvite.php">Create your own free invitation</a></section></main>';
    page_foot();
    exit;
}

$iid = (int)$inv['id'];
$sent = $_SESSION['rsvp'][$iid] ?? null;
$rsvpErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (int)$inv['rsvp_on']) {
    csrf_check();
    $name = clip($_POST['name'] ?? '', 80);
    $mobile = normalize_mobile((string)($_POST['mobile'] ?? ''));
    $att = ($_POST['attending'] ?? '1') === '1' ? 1 : 0;
    $guests = $att ? max(1, min(50, (int)($_POST['guests'] ?? 1))) : 0;
    $msg = clip($_POST['message'] ?? '', 500);
    $count = (int)($_SESSION['rsvp_n'][$iid] ?? 0);
    if (mb_strlen($name) < 2) $rsvpErr = 'Please enter your name.';
    elseif ($count >= 10) $rsvpErr = 'Thank you! We already received your replies.';
    else {
        if ($sent && !empty($sent['id'])) {   // same guest changing their answer
            db()->prepare('UPDATE einvite_rsvps SET name = ?, mobile = ?, attending = ?, guests = ?, message = ? WHERE id = ? AND einvite_id = ?')
                ->execute([$name, mb_substr($mobile, 0, 20), $att, $guests, $msg, $sent['id'], $iid]);
            $rid = (int)$sent['id'];
        } else {
            db()->prepare('INSERT INTO einvite_rsvps (einvite_id, name, mobile, attending, guests, message) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$iid, $name, mb_substr($mobile, 0, 20), $att, $guests, $msg]);
            $rid = (int)db()->lastInsertId();
        }
        $_SESSION['rsvp'][$iid] = ['id' => $rid, 'name' => $name, 'att' => $att, 'guests' => $guests];
        $_SESSION['rsvp_n'][$iid] = $count + 1;
        redirect("invite.php?c=$slug#rsvp");
    }
}

// count a view once per visitor session (not the owner, not an admin viewing)
if (!$isOwner && !is_viewing_as() && empty($_SESSION['viewed'][$iid])) {
    $_SESSION['viewed'][$iid] = 1;
    db()->prepare('UPDATE einvites SET views = views + 1 WHERE id = ?')->execute([$iid]);
}

$c = content_from_json($inv['content']);
$theme = valid_theme($inv['theme']);
$link = base_url() . '/invite.php?c=' . $slug;
$names = trim($c['bride'] . ($c['bride'] && $c['groom'] ? ' & ' : '') . $c['groom']) ?: $inv['title'];

page_head($names . ' · Wedding Invitation', 'invite-page inv-' . $theme,
    '<meta property="og:title" content="' . e($names) . ' — Wedding Invitation">'
  . '<meta property="og:description" content="' . e($c['intro'] ?: "You're invited! Tap to open.") . '">');
?>
<?php if ($isOwner && !(int)$inv['published']): ?><div class="viewas-bar">⏸️ Only you can see this — the link is hidden. <a href="einvite.php?id=<?= $iid ?>">Edit</a></div><?php endif; ?>

<div class="envelope" id="envelope" <?= $sent ? 'hidden' : '' ?>>
  <button class="env-in" id="openEnv">
    <span class="env-seal">💌</span>
    <span class="env-to">You're invited</span>
    <span class="env-names"><?= e($names) ?></span>
    <span class="env-tap">Tap to open</span>
  </button>
</div>

<main class="inv">
  <div class="inv-card" id="invCard"></div>

  <?php if ($c['events']): ?>
    <section class="inv-count" id="countBox" hidden>
      <small id="countLabel">Counting down</small>
      <div class="cd"><div><b id="cdD">0</b><span>Days</span></div><div><b id="cdH">0</b><span>Hours</span></div><div><b id="cdM">0</b><span>Min</span></div><div><b id="cdS">0</b><span>Sec</span></div></div>
    </section>

    <section class="inv-events">
      <?php foreach ($c['events'] as $i => $ev): $place = trim($ev['venue'] . ' ' . $ev['address']); ?>
        <div class="inv-ev">
          <b><?= e($ev['name'] ?: 'Celebration') ?></b>
          <?php if ($ev['date']): ?><span>📅 <span data-date="<?= e($ev['date']) ?>"></span><?= $ev['time'] ? ' · 🕰️ <span data-time="' . e($ev['time']) . '"></span>' : '' ?></span><?php endif; ?>
          <?php if ($ev['venue']): ?><span>📍 <?= e($ev['venue']) ?></span><?php endif; ?>
          <?php if ($ev['address']): ?><small><?= e($ev['address']) ?></small><?php endif; ?>
          <div class="inv-ev-btns">
            <?php if ($place !== ''): ?><a class="chip" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= rawurlencode($place) ?>">🗺️ Map</a><?php endif; ?>
            <?php if ($ev['date']): ?><button class="chip" data-ics="<?= $i ?>">📅 Add to calendar</button><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>

  <?php if ((int)$inv['rsvp_on']): ?>
    <section class="inv-rsvp" id="rsvp">
      <h2>Will you join us?</h2>
      <?php if ($sent): ?>
        <div class="rsvp-done"><?= $sent['att'] ? '🎉' : '💐' ?> Thank you, <b><?= e($sent['name']) ?></b>!
          <?= $sent['att'] ? 'We can\'t wait to see you' . ($sent['guests'] > 1 ? ' (' . (int)$sent['guests'] . ' guests)' : '') . '.' : 'We\'ll miss you.' ?>
          <button class="link-btn" onclick="document.getElementById('rsvpForm').hidden=false;this.parentNode.hidden=true">Change reply</button></div>
      <?php endif; ?>
      <form method="post" id="rsvpForm" class="form" <?= $sent ? 'hidden' : '' ?>>
        <?= csrf_field() ?>
        <?php if ($rsvpErr): ?><div class="alert">⚠️ <?= e($rsvpErr) ?></div><?php endif; ?>
        <div class="seg rsvp-seg">
          <label><input type="radio" name="attending" value="1" checked><span>🎉 Yes, I'll be there</span></label>
          <label><input type="radio" name="attending" value="0"><span>💐 Sorry, can't come</span></label>
        </div>
        <label class="field"><span class="field-icon">👤</span><input name="name" maxlength="80" placeholder="Your name" required value="<?= e($sent['name'] ?? '') ?>"></label>
        <label class="field"><span class="field-icon">📱</span><input name="mobile" type="tel" maxlength="16" placeholder="Mobile (optional)"></label>
        <label class="field" id="guestsField"><span class="field-icon">👥</span><input name="guests" type="number" min="1" max="50" value="<?= (int)($sent['guests'] ?? 1) ?: 1 ?>" aria-label="Number of guests"><span class="field-suf">guests</span></label>
        <label class="field"><span class="field-icon">💬</span><input name="message" maxlength="500" placeholder="Wishes for the couple (optional)"></label>
        <button class="btn btn-primary btn-block">Send reply</button>
      </form>
    </section>
  <?php endif; ?>

  <section class="inv-share">
    <a class="btn btn-wa" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode("💌 Wedding invitation — $names\n$link") ?>">🟢 Share on WhatsApp</a>
  </section>

  <footer class="inv-foot">
    <a href="einvite.php">💌 Make your own free invitation</a> · <a href="shop.php">🛍️ Printed cards</a>
  </footer>
</main>
<script>window.INV = <?= json_attr(['theme' => $theme, 'content' => $c, 'names' => $names, 'link' => $link]) ?>;</script>
<script src="assets/cards.js?v=1"></script>
<script src="assets/invite.js?v=1"></script>
<?php page_foot();
