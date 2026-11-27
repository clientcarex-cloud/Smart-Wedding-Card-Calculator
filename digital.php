<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

/* Digital (online) invitation templates: live demos + start one. */
$user = current_user();
page_head('Digital Wedding Invitations · ' . SITE_BRAND, 'shop-page');
site_nav('digital');
?>
<?= flash_html() ?>
<main class="shop">
  <?php kind_switch('digital'); ?>
  <section class="dg-hero">
    <div>
      <h1><span class="script">Animated</span> invitations<br>your guests will open twice.</h1>
      <p>A wax seal they tap, doors that swing open, petals falling to a soft music box, a date they <b>scratch to reveal</b>,
        a live countdown, the full programme with maps, and RSVP that lands straight in your list. Send it on WhatsApp in minutes.</p>
      <div class="hero-cta">
        <a class="btn btn-primary" href="#templates">✨ See the designs</a>
        <a class="btn btn-soft" href="einvite<?= $user ? '' : '?new=1' ?>"><?= $user ? '💌 My invitations' : '🚀 Start free' ?></a>
      </div>
      <div class="trust"><span>🔏 Wax-seal opening</span><span>🎵 Music box</span><span>🪙 Scratch-to-reveal date</span><span>⏳ Countdown</span>
        <span>🗺️ Maps &amp; calendar</span><span>✅ RSVP + guest count</span><span>🌐 English · اردو · हिन्दी</span><span>📷 Your photos</span></div>
    </div>
  </section>

  <section id="templates">
    <h2 class="dg-title">Choose a design <small>Tap any card to open the live demo</small></h2>
    <div class="dg-grid">
      <?php foreach (DIGITAL_TEMPLATES as $k => [$name, $tag, $motif, $gate, $seal, $for]): ?>
        <article class="dg-card">
          <a class="dg-phone" href="invite?demo=<?= e($k) ?>" target="_blank" rel="noopener" aria-label="Open live demo of <?= e($name) ?>" style="--gate:<?= e($gate) ?>;--seal:<?= e($seal) ?>">
            <span class="dg-notch"></span>
            <iframe src="invite?demo=<?= e($k) ?>" loading="lazy" tabindex="-1" title="<?= e($name) ?> preview" aria-hidden="true"></iframe>
            <span class="dg-play">▶ Live demo</span>
          </a>
          <div class="dg-info">
            <b><?= e($name) ?></b>
            <small><?= e($tag) ?></small>
            <small class="dg-for">Best for: <?= e($for) ?></small>
            <div class="dg-actions">
              <a class="btn btn-primary" href="einvite?new=1&amp;t=<?= e($k) ?>">Use this design</a>
              <a class="btn btn-soft" href="invite?demo=<?= e($k) ?>" target="_blank" rel="noopener">👀 Demo</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="how dg-compare">
    <h2>Printed or digital — or both?</h2>
    <div class="cmp">
      <div class="cmp-col"><h3>🖨️ Printed card</h3><ul>
        <li>Real paper, gold foil, gatefold doors, boxes</li><li>Hand it to elders &amp; close family</li><li>Delivered to your door</li><li>Proof on WhatsApp before printing</li></ul>
        <a class="btn btn-soft" href="shop">Browse printed cards</a></div>
      <div class="cmp-col dig"><h3>📱 Digital invite</h3><ul>
        <li>Animated opening, music &amp; petals</li><li>Reaches everyone on WhatsApp instantly</li><li>RSVP &amp; guest totals in one place</li><li>Edit anytime — the link updates</li></ul>
        <a class="btn btn-primary" href="#templates">Pick a design</a></div>
    </div>
    <p class="muted">Tip: many families print cards for elders and send the digital invite to everyone else — same wording, same look.</p>
  </section>
  <footer class="foot">Made with 💖 · <?= e(SITE_BRAND) ?></footer>
</main>
<?php page_foot();
