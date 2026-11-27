<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

/* Public digital invitation.
 *   invite?c=<slug>        a real invitation (guests, no login)
 *   invite?demo=<template> live demo of a template with sample wording (shop gallery)
 *   POST invite?preview=1  full-screen preview from the editor, nothing is saved */
$mode = 'live';
$inv = null; $isOwner = false; $sent = null; $rsvpErr = ''; $photos = [];
$me = current_user();

if (isset($_GET['demo'])) {
    $mode = 'demo';
    $theme = valid_template((string)$_GET['demo']);
    $c = digital_sample($theme);
    $rsvpOn = true;
    $slug = '';
} elseif (isset($_GET['preview']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $mode = 'preview';
    $c = clean_content(json_decode((string)($_POST['content'] ?? ''), true));
    $theme = valid_template((string)($_POST['theme'] ?? 'pearl'));
    $rsvpOn = !empty($_POST['rsvp_on']);
    $slug = '';
    if ($me && ($pid = (int)($_POST['id'] ?? 0))) {
        $st = db()->prepare('SELECT photos FROM einvites WHERE id = ? AND user_id = ?');
        $st->execute([$pid, (int)$me['id']]);
        $photos = einvite_photos($st->fetchColumn() ?: null);
    }
} else {
    $slug = preg_replace('/[^a-z0-9\-]/', '', strtolower((string)($_GET['c'] ?? '')));
    $st = db()->prepare('SELECT e.*, u.name AS owner_name FROM einvites e JOIN users u ON u.id = e.user_id WHERE e.slug = ?');
    $st->execute([$slug]);
    $inv = $slug !== '' ? $st->fetch() : null;
    $isOwner = $inv && $me && (int)$me['id'] === (int)$inv['user_id'];
    $visible = $inv && !(int)$inv['disabled'] && ((int)$inv['published'] || $isOwner);

    if (!$visible) {
        http_response_code(404);
        page_head('Invitation · ' . SITE_BRAND, 'auth-page');
        echo '<main class="auth-wrap"><section class="auth-card center"><div class="empty-icon">💌</div><h2>Invitation not available</h2>'
           . '<p class="muted">This link is not active right now. Please check with the person who sent it.</p>'
           . '<a class="btn btn-primary btn-block" href="digital">Create your own invitation</a></section></main>';
        page_foot();
        exit;
    }

    $iid = (int)$inv['id'];
    $rsvpOn = (bool)(int)$inv['rsvp_on'];
    $sent = $_SESSION['rsvp'][$iid] ?? null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $rsvpOn) {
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
            redirect("invite?c=$slug#rsvp");
        }
    }

    // count a view once per visitor session (not the owner, not an admin viewing)
    if (!$isOwner && !is_viewing_as() && empty($_SESSION['viewed'][$iid])) {
        $_SESSION['viewed'][$iid] = 1;
        db()->prepare('UPDATE einvites SET views = views + 1 WHERE id = ?')->execute([$iid]);
    }
    $c = content_from_json($inv['content']);
    $theme = valid_template((string)$inv['theme']);
    $photos = einvite_photos($inv['photos'] ?? null);
}

$tpl = DIGITAL_TEMPLATES[$theme];
$link = $mode === 'live' ? base_url() . '/invite?c=' . $slug : base_url() . '/invite?demo=' . $theme;
$names = trim($c['bride'] . ($c['bride'] && $c['groom'] ? ' & ' : '') . $c['groom']) ?: ($inv['title'] ?? 'Our Wedding');
$ini = [mb_strtoupper(mb_substr($c['bride'] ?: 'A', 0, 1)), mb_strtoupper(mb_substr($c['groom'] ?: 'F', 0, 1))];
$events = $c['events'];
$venueEv = null;   // the main venue: the last function with a place
foreach ($events as $ev) if (trim($ev['venue'] . $ev['address']) !== '') $venueEv = $ev;
$hasInfo = $c['dress_women'] || $c['dress_men'] || $c['travel'] || $c['stay'] || $c['gifts'];

page_head($names . ' · Wedding Invitation', 'dinv t-' . $theme . ' m-' . $tpl[2],
    '<meta property="og:title" content="' . e($names) . ' — Wedding Invitation">'
  . '<meta property="og:description" content="' . e($c['intro'] ?: "You're invited! Tap to open.") . '">'
  . '<meta name="theme-color" content="' . e($tpl[3]) . '">'
  . '<link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;600&family=Tiro+Devanagari+Hindi&family=Amiri:wght@400;700&family=Pinyon+Script&display=swap" rel="stylesheet">'
  . '<link rel="stylesheet" href="assets/invite.css?v=1">');
?>
<?php if ($mode === 'demo'): ?>
  <div class="dv-demo">✨ Live demo · <b><?= e($tpl[0]) ?></b> <a href="einvite?new=1&amp;t=<?= e($theme) ?>">Use this design →</a></div>
<?php elseif ($mode === 'preview'): ?>
  <div class="dv-demo">👀 Preview — not saved yet. Close this tab to keep editing.</div>
<?php elseif ($isOwner && !(int)$inv['published']): ?>
  <div class="dv-demo">⏸️ Only you can see this — the link is hidden. <a href="einvite?id=<?= (int)$inv['id'] ?>">Edit</a></div>
<?php endif; ?>

<!-- ================= gate: doors + wax seal ================= -->
<div class="dv-gate" id="gate" <?= $sent ? 'hidden' : '' ?>>
  <div class="dv-door dv-door-l"><i class="dv-door-art"></i></div>
  <div class="dv-door dv-door-r"><i class="dv-door-art"></i></div>
  <div class="dv-ribbon"></div>
  <button class="dv-seal" id="openGate" aria-label="Open the invitation">
    <span class="dv-seal-wax"></span>
    <span class="dv-seal-in">
      <span class="dv-seal-mono"><?= e($ini[0]) ?><i>&amp;</i><?= e($ini[1]) ?></span>
      <span class="dv-seal-tap" data-i18n="tap">Tap to open</span>
    </span>
  </button>
  <div class="dv-gate-for"><small data-i18n="invited">You're invited</small><b><?= e($names) ?></b></div>
</div>

<canvas class="dv-petals" id="petals" aria-hidden="true"></canvas>

<div class="dv-float">
  <button class="dv-fbtn" id="musicBtn" aria-label="Music on / off" title="Music">🔈</button>
  <div class="dv-lang" role="group" aria-label="Language">
    <button data-lang="en" class="on">EN</button><button data-lang="ur">اردو</button><button data-lang="hi">हिं</button>
  </div>
</div>

<main class="dv">
  <!-- hero -->
  <section class="dv-sec dv-hero">
    <div class="dv-hero-art" aria-hidden="true"></div>
    <div class="dv-orn dv-orn-top" aria-hidden="true"></div>
    <?php if ($c['headline']): ?><p class="dv-headline rv"><?= nl2br(e($c['headline'])) ?></p><?php endif; ?>
    <?php if ($c['blessing']): ?><p class="dv-bless rv"><small data-i18n="blessing">With the blessings of</small><?= e($c['blessing']) ?></p><?php endif; ?>
    <?php if ($c['hosts']): ?><p class="dv-hosts rv"><?= e($c['hosts']) ?></p><?php endif; ?>
    <?php if ($c['intro']): ?><p class="dv-intro rv"><?= nl2br(e($c['intro'])) ?></p><?php endif; ?>
    <h1 class="dv-names rv">
      <span class="dv-n"><?= e($c['bride'] ?: 'Bride') ?></span>
      <span class="dv-amp">&amp;</span>
      <span class="dv-n"><?= e($c['groom'] ?: 'Groom') ?></span>
    </h1>
    <?php if ($c['bride_family'] || $c['groom_family']): ?>
      <div class="dv-fam rv"><?php if ($c['bride_family']): ?><span><?= e($c['bride_family']) ?></span><?php endif; ?>
        <?php if ($c['bride_family'] && $c['groom_family']): ?><i>&amp;</i><?php endif; ?>
        <?php if ($c['groom_family']): ?><span><?= e($c['groom_family']) ?></span><?php endif; ?></div>
    <?php endif; ?>
    <?php if ($c['message']): ?><p class="dv-msg rv"><?= nl2br(e($c['message'])) ?></p><?php endif; ?>
    <div class="dv-scroll" aria-hidden="true">⌄</div>
  </section>

  <?php if ($photos): ?>
  <section class="dv-sec dv-photos rv">
    <div class="dv-photo-main"><img src="<?= e($photos[0]) ?>" alt="<?= e($names) ?>"></div>
    <?php if (count($photos) > 1): ?>
      <div class="dv-photo-strip"><?php foreach (array_slice($photos, 1) as $p): ?><img src="<?= e($p) ?>" alt="" loading="lazy"><?php endforeach; ?></div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php $first = null; foreach ($events as $ev) if ($ev['date'] && (!$first || $ev['date'] . $ev['time'] < $first['date'] . $first['time'])) $first = $ev;
        $main = $venueEv && $venueEv['date'] ? $venueEv : $first; ?>
  <?php if ($main): ?>
  <section class="dv-sec dv-reveal rv">
    <h2 class="dv-h" data-i18n="scratch">Scratch to reveal</h2>
    <div class="dv-scratch" id="scratch">
      <div class="dv-scratch-under">
        <small data-date-day="<?= e($main['date']) ?>"></small>
        <b data-date-long="<?= e($main['date']) ?>"></b>
        <?php if ($main['time']): ?><span data-time="<?= e($main['time']) ?>"></span><?php endif; ?>
        <em><?= e($main['name']) ?></em>
      </div>
      <canvas aria-label="Scratch here to reveal the date"></canvas>
    </div>
    <button class="dv-btn" data-ics="<?= (int)array_search($main, $events, true) ?>">📅 <span data-i18n="save">Save the date</span></button>
  </section>

  <section class="dv-sec dv-count rv" id="countBox" hidden>
    <h2 class="dv-h"><span data-i18n="countdown">Counting down</span></h2>
    <div class="dv-cd">
      <div><b id="cdD">0</b><span data-i18n="days">Days</span></div>
      <div><b id="cdH">0</b><span data-i18n="hours">Hours</span></div>
      <div><b id="cdM">0</b><span data-i18n="minutes">Minutes</span></div>
      <div><b id="cdS">0</b><span data-i18n="seconds">Seconds</span></div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($events): ?>
  <section class="dv-sec dv-program">
    <h2 class="dv-h rv" data-i18n="program">Program</h2>
    <ol class="dv-tl">
      <?php foreach ($events as $i => $ev): $place = trim($ev['venue'] . ', ' . $ev['address'], ', '); ?>
        <li class="rv">
          <div class="dv-tl-when"><?php if ($ev['date']): ?><b data-date-short="<?= e($ev['date']) ?>"></b><?php endif; ?><?php if ($ev['time']): ?><span data-time="<?= e($ev['time']) ?>"></span><?php endif; ?></div>
          <div class="dv-tl-dot" aria-hidden="true"></div>
          <div class="dv-tl-card">
            <h3><?= e($ev['name'] ?: 'Celebration') ?></h3>
            <?php if ($ev['venue']): ?><p class="dv-tl-venue">📍 <?= e($ev['venue']) ?></p><?php endif; ?>
            <?php if ($ev['address']): ?><p class="dv-tl-addr"><?= e($ev['address']) ?></p><?php endif; ?>
            <div class="dv-tl-btns">
              <?php if ($place !== ''): ?><a class="dv-chip" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($place) ?>">🗺️ <span data-i18n="map">Map</span></a><?php endif; ?>
              <?php if ($ev['date']): ?><button class="dv-chip" data-ics="<?= $i ?>">📅 <span data-i18n="calendar">Add to calendar</span></button><?php endif; ?>
            </div>
          </div>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>
  <?php endif; ?>

  <?php if ($venueEv): $place = trim($venueEv['venue'] . ', ' . $venueEv['address'], ', '); ?>
  <section class="dv-sec dv-venue rv">
    <h2 class="dv-h" data-i18n="venue">Venue</h2>
    <p class="dv-venue-name"><?= e($venueEv['venue'] ?: $venueEv['address']) ?></p>
    <?php if ($venueEv['venue'] && $venueEv['address']): ?><p class="dv-venue-addr"><?= e($venueEv['address']) ?></p><?php endif; ?>
    <div class="dv-map" data-map="<?= e($place) ?>"><button class="dv-btn ghost" type="button">🗺️ <span data-i18n="showmap">Show map</span></button></div>
    <a class="dv-btn" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($place) ?>">🧭 <span data-i18n="gmaps">Open in Google Maps</span></a>
  </section>
  <?php endif; ?>

  <?php if ($hasInfo): ?>
  <section class="dv-sec dv-info">
    <?php if ($c['dress_women'] || $c['dress_men']): ?>
      <div class="dv-card rv"><h3>👗 <span data-i18n="dress">Dress code</span></h3>
        <div class="dv-dress"><?php if ($c['dress_women']): ?><div><b data-i18n="women">Women</b><p><?= e($c['dress_women']) ?></p></div><?php endif; ?>
          <?php if ($c['dress_men']): ?><div><b data-i18n="men">Men</b><p><?= e($c['dress_men']) ?></p></div><?php endif; ?></div></div>
    <?php endif; ?>
    <?php foreach (['travel' => '🚌', 'stay' => '🏨', 'gifts' => '🎁'] as $k => $ic): if (!$c[$k]) continue; ?>
      <div class="dv-card rv"><h3><?= $ic ?> <span data-i18n="<?= $k ?>"><?= ucfirst($k) ?></span></h3><p><?= nl2br(e($c[$k])) ?></p></div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <?php if ($rsvpOn): ?>
  <section class="dv-sec dv-rsvp rv" id="rsvp">
    <h2 class="dv-h" data-i18n="join">Will you join us?</h2>
    <?php if ($sent): ?>
      <div class="dv-done"><?= $sent['att'] ? '🎉' : '💐' ?> Thank you, <b><?= e($sent['name']) ?></b>!
        <?= $sent['att'] ? 'We can\'t wait to see you' . ($sent['guests'] > 1 ? ' (' . (int)$sent['guests'] . ' guests)' : '') . '.' : 'We\'ll miss you.' ?>
        <button class="dv-link" type="button" onclick="document.getElementById('rsvpForm').hidden=false;this.parentNode.hidden=true">Change reply</button></div>
    <?php endif; ?>
    <form method="post" id="rsvpForm" class="dv-form" <?= $sent ? 'hidden' : '' ?> <?= $mode !== 'live' ? 'data-demo="1"' : '' ?>>
      <?= csrf_field() ?>
      <?php if ($rsvpErr): ?><div class="dv-err">⚠️ <?= e($rsvpErr) ?></div><?php endif; ?>
      <div class="dv-seg">
        <label><input type="radio" name="attending" value="1" checked><span>🎉 <span data-i18n="yes">Yes, I'll be there</span></span></label>
        <label><input type="radio" name="attending" value="0"><span>💐 <span data-i18n="no">Sorry, can't come</span></span></label>
      </div>
      <input name="name" maxlength="80" required placeholder="Your name" data-i18n-ph="name" value="<?= e($sent['name'] ?? '') ?>">
      <input name="mobile" type="tel" maxlength="16" placeholder="Mobile (optional)" data-i18n-ph="mobile">
      <label class="dv-guests" id="guestsField"><span data-i18n="guests">Guests</span>
        <span class="dv-step"><button type="button" data-g="-1" aria-label="Fewer">−</button><input name="guests" type="number" min="1" max="50" value="<?= (int)($sent['guests'] ?? 1) ?: 1 ?>" aria-label="Number of guests"><button type="button" data-g="1" aria-label="More">+</button></span></label>
      <textarea name="message" maxlength="500" rows="2" placeholder="Wishes for the couple (optional)" data-i18n-ph="wishes"></textarea>
      <button class="dv-btn solid" type="submit"><span data-i18n="send">Send reply</span> 💌</button>
    </form>
  </section>
  <?php endif; ?>

  <section class="dv-sec dv-close rv">
    <div class="dv-orn" aria-hidden="true"></div>
    <?php if ($c['rsvp']): ?><p class="dv-rsvpline"><?= e($c['rsvp']) ?></p><?php endif; ?>
    <?php if ($c['closing']): ?><p class="dv-closing"><?= nl2br(e($c['closing'])) ?></p><?php endif; ?>
    <p class="dv-sign"><?= e($names) ?></p>
    <?php if ($c['hashtag']): ?><p class="dv-tag"><?= e(str_starts_with($c['hashtag'], '#') ? $c['hashtag'] : '#' . $c['hashtag']) ?></p><?php endif; ?>
    <div class="dv-share">
      <a class="dv-btn wa" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode("💌 Wedding invitation — $names\n$link") ?>">🟢 <span data-i18n="share">Share on WhatsApp</span></a>
    </div>
  </section>

  <footer class="dv-foot"><a href="digital">📱 Make your own digital invite</a> · <a href="shop">🖨️ Printed cards</a></footer>
</main>
<script>window.INV = <?= json_attr(['theme' => $theme, 'motif' => $tpl[2], 'content' => $c, 'names' => $names, 'link' => $link, 'mode' => $mode]) ?>;</script>
<script src="assets/cards.js?v=2"></script>
<script src="assets/invite.js?v=2"></script>
<?php page_foot();
