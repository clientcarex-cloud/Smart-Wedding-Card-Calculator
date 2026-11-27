<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/editor.php';

/* Public card catalogue (no login needed to browse). */
$cat   = array_key_exists($_GET['cat'] ?? '', CARD_CATEGORIES) ? $_GET['cat'] : '';
$style = array_key_exists($_GET['style'] ?? '', CARD_STYLES) ? $_GET['style'] : '';
$fmt   = array_key_exists($_GET['fmt'] ?? '', PRINT_FORMATS) ? $_GET['fmt'] : '';
$rel   = array_key_exists($_GET['rel'] ?? '', RELIGIONS) ? $_GET['rel'] : '';
$q     = clip($_GET['q'] ?? '', 60);
$sort  = in_array($_GET['sort'] ?? '', ['low', 'high', 'popular', 'new'], true) ? $_GET['sort'] : 'featured';

$where = ['active = 1']; $args = [];
if ($cat)   { $where[] = 'category = ?'; $args[] = $cat; }
if ($style) { $where[] = 'style = ?'; $args[] = $style; }
if ($fmt)   { $where[] = 'format = ?'; $args[] = $fmt; }
if ($rel)   { $where[] = "(religion = ? OR religion = 'all')"; $args[] = $rel; }
if ($q !== '') { $where[] = '(title LIKE ? OR description LIKE ? OR tags LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
$order = match ($sort) {
    'low' => 'price ASC', 'high' => 'price DESC', 'popular' => 'orders_count DESC, featured DESC', 'new' => 'id DESC',
    default => 'featured DESC, sort_order, id DESC',
};
$st = db()->prepare('SELECT * FROM card_designs WHERE ' . implode(' AND ', $where) . " ORDER BY $order LIMIT 200");
$st->execute($args);
$designs = $st->fetchAll();

$relCount = db()->query('SELECT religion, COUNT(*) FROM card_designs WHERE active = 1 GROUP BY religion')->fetchAll(PDO::FETCH_KEY_PAIR);

// signed in with saved details → every design is drawn with the user's own wording
$user  = current_user();
$side  = user_side($user);
$mine  = user_details($user);
$sample = $mine ?? sample_content();
$qs = fn(array $over) => '?' . http_build_query(array_filter(array_merge(['rel' => $rel, 'cat' => $cat, 'style' => $style, 'fmt' => $fmt, 'q' => $q, 'sort' => $sort === 'featured' ? '' : $sort], $over)));

page_head('Printed Wedding Invitation Cards · ' . SITE_BRAND, 'shop-page');
site_nav('shop');
?>
<?= flash_html() ?>
<main class="shop">
  <?php kind_switch('print'); ?>
  <section class="shop-hero">
    <div>
      <h1><span class="script">Real</span> invitation cards,<br>printed &amp; delivered.</h1>
      <p>Gatefold doors, gold foil, laser-cut name plates, velvet boxes — <b>turn every card around in 3D</b>, open it, see the real photos, type your names and order. We print and deliver to your door.</p>
      <div class="hero-cta">
        <a class="btn btn-primary" href="#grid">🖨️ Browse printed cards</a>
        <a class="btn btn-gold" href="digital">📱 Digital invites</a>
      </div>
      <div class="trust"><span>🧊 360° 3D view</span><span>📷 Real photos</span><span>✨ Smart wording</span><span>🧮 Count from your guest list</span><span>🖼️ Proof on WhatsApp</span><span>🚚 Doorstep delivery</span></div>
    </div>
    <div class="hero-3d" aria-hidden="true">
      <div class="h3 h3a" data-v3thumb='<?= e(json_attr(['format' => 'folded', 'theme' => 'emerald', 'content' => $sample])) ?>'></div>
      <div class="h3 h3b" data-v3thumb='<?= e(json_attr(['format' => 'gatefold', 'theme' => 'pearl', 'content' => $sample])) ?>'></div>
      <div class="h3 h3c" data-v3thumb='<?= e(json_attr(['format' => 'flat', 'theme' => 'royal', 'content' => $sample])) ?>'></div>
    </div>
  </section>

  <section class="my-details <?= $mine ? 'has' : '' ?>">
    <div class="md-ic"><?= $side ? USER_SIDES[$side][1] : '✍️' ?></div>
    <div class="md-txt">
      <?php if ($mine): $iv = $mine['inv']; ?>
        <b>Showing every card with your details</b>
        <small><?= e(implode(' with ', array_filter($iv['side'] === 'bride' ? [$iv['bride'], $iv['groom']] : [$iv['groom'], $iv['bride']])) ?: 'Names not filled yet') ?>
          · <?= $iv['side'] === 'bride' ? '🕌 Nikah card (Bride side)' : '🍽️ Valima card (Groom side)' ?></small>
      <?php elseif ($user): ?>
        <b>Enter your real invitation details</b>
        <small><?= $side ? USER_SIDES[$side][1] . ' ' . e(USER_SIDES[$side][0]) . ' → ' . ($side === 'bride' ? 'Nikah card, Valima in a side box' : 'Valima card, Nikah in a side box') . ' · ' : '' ?>names, Hijri date &amp; venues filled smartly — then every design shows your card.</small>
      <?php else: ?>
        <b>See every card with your own names</b>
        <small>Login, tell us if you are from the groom or bride side, and fill your details once.</small>
      <?php endif; ?>
    </div>
    <div class="md-act">
      <a class="btn <?= $mine ? 'btn-soft' : 'btn-primary' ?>" href="details"><?= $mine ? '✏️ Edit details' : '✍️ Enter invitation details' ?></a>
      <?php if ($user && $side): ?><a class="md-side" href="side?back=shop">Change side</a><?php endif; ?>
    </div>
  </section>

  <section class="shop-filters" id="grid">
    <div class="filters rel-filters" aria-label="Religion">
      <a class="chip <?= !$rel ? 'active' : '' ?>" href="<?= e($qs(['rel' => ''])) ?>">All religions</a>
      <?php foreach (RELIGIONS as $k => [$l, $ic]): if ($k === 'all') continue; $n = (int)($relCount[$k] ?? 0); ?>
        <?php if ($n || $rel === $k): ?>
          <a class="chip <?= $rel === $k ? 'active' : '' ?>" href="<?= e($qs(['rel' => $k])) ?>"><?= $ic ?> <?= e($l) ?> <small><?= $n ?></small></a>
        <?php else: ?>
          <span class="chip chip-soon" title="Coming soon"><?= $ic ?> <?= e($l) ?> <small>soon</small></span>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <div class="filters fmt-filters">
      <a class="chip <?= !$fmt ? 'active' : '' ?>" href="<?= e($qs(['fmt' => ''])) ?>">All formats</a>
      <?php foreach (PRINT_FORMATS as $k => [$l, $ic]): ?>
        <a class="chip <?= $fmt === $k ? 'active' : '' ?>" href="<?= e($qs(['fmt' => $k])) ?>"><?= $ic ?> <?= e($l) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="filters">
      <a class="chip <?= !$cat ? 'active' : '' ?>" href="<?= e($qs(['cat' => ''])) ?>">All</a>
      <?php foreach (CARD_CATEGORIES as $k => [$l, $ic]): ?>
        <a class="chip <?= $cat === $k ? 'active' : '' ?>" href="<?= e($qs(['cat' => $k])) ?>"><?= $ic ?> <?= e($l) ?></a>
      <?php endforeach; ?>
    </div>
    <form class="shop-search" method="get">
      <?php if ($cat): ?><input type="hidden" name="cat" value="<?= e($cat) ?>"><?php endif; ?>
      <?php if ($rel): ?><input type="hidden" name="rel" value="<?= e($rel) ?>"><?php endif; ?>
      <?php if ($fmt): ?><input type="hidden" name="fmt" value="<?= e($fmt) ?>"><?php endif; ?>
      <label class="search"><span>🔍</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search designs"></label>
      <select name="style" class="sort" onchange="this.form.submit()" aria-label="Style">
        <option value="">All styles</option>
        <?php foreach (CARD_STYLES as $k => $l): ?><option value="<?= $k ?>" <?= $style === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
      <select name="sort" class="sort" onchange="this.form.submit()" aria-label="Sort">
        <option value="">⭐ Featured</option>
        <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>🔥 Popular</option>
        <option value="low" <?= $sort === 'low' ? 'selected' : '' ?>>₹ Low to high</option>
        <option value="high" <?= $sort === 'high' ? 'selected' : '' ?>>₹ High to low</option>
        <option value="new" <?= $sort === 'new' ? 'selected' : '' ?>>🆕 Newest</option>
      </select>
    </form>
  </section>

  <?php if (!$designs): ?>
    <section class="empty"><div class="empty-icon">🔍</div><h2>No designs found</h2><p class="muted">Try another category or search.</p>
      <a class="btn btn-soft" href="shop">Show all</a></section>
  <?php endif; ?>

  <section class="dgrid">
    <?php foreach ($designs as $d): $pub = design_public($d); $off = $pub['mrp'] > $pub['price'] ? (int)round(100 - $pub['price'] / $pub['mrp'] * 100) : 0;
          $cover = design_cover($pub); $hover = $pub['gallery'][1]['src'] ?? null; ?>
      <a class="dcard" href="design?id=<?= (int)$d['id'] ?>">
        <?php if ($cover): ?>
          <div class="dthumb dphoto"><img src="<?= e($cover) ?>" alt="<?= e($d['title']) ?>" loading="lazy"><?php if ($hover): ?><img class="dphoto-2" src="<?= e($hover) ?>" alt="" loading="lazy"><?php endif; ?></div>
        <?php else: ?>
          <div class="dthumb d3" data-v3thumb='<?= e(json_attr(['format' => $pub['format'], 'theme' => $pub['theme'], 'content' => $sample, 'image' => $pub['image']])) ?>'></div>
        <?php endif; ?>
        <?php if ((int)$d['featured']): ?><span class="dbadge">⭐ Bestseller</span><?php endif; ?>
        <?php if ($off): ?><span class="doff"><?= $off ?>% off</span><?php endif; ?>
        <span class="dfmt"><?= PRINT_FORMATS[$pub['format']][1] ?> <?= e(PRINT_FORMATS[$pub['format']][0]) ?><?= $pub['spin'] ? ' · 360°' : '' ?></span>
        <div class="dinfo">
          <b><?= e($d['title']) ?></b>
          <small><?= RELIGIONS[valid_religion((string)($d['religion'] ?? ''))][1] ?> <?= e(CARD_CATEGORIES[$d['category']][0] ?? 'Card') ?> · <?= e(CARD_STYLES[$d['style']] ?? '') ?></small>
          <?php if ($pub['features']): ?><div class="dfeat"><?php foreach (array_slice($pub['features'], 0, 3) as $fk): ?><span title="<?= e(PRINT_FEATURES[$fk][0]) ?>"><?= PRINT_FEATURES[$fk][1] ?> <?= e(PRINT_FEATURES[$fk][0]) ?></span><?php endforeach; ?></div><?php endif; ?>
          <div class="dprice"><b><?= money($d['price']) ?></b><small>/card</small>
            <?php if ($off): ?><s><?= money($d['mrp']) ?></s><?php endif; ?></div>
          <small class="muted">Min <?= (int)$d['min_qty'] ?> cards<?= $pub['tiers'] ? ' · bulk from ' . money(end($pub['tiers'])[1]) : '' ?></small>
        </div>
      </a>
    <?php endforeach; ?>
  </section>

  <section class="how">
    <h2>How it works</h2>
    <div class="how-grid">
      <div><span>1</span><b>Pick a design</b><small>Turn it around in 3D, open it, check the real photos.</small></div>
      <div><span>2</span><b>Make it yours</b><small>✨ Smart wording writes it for you. Live preview as you type.</small></div>
      <div><span>3</span><b>Choose quantity</b><small>Use the exact count from your Guest Calculator.</small></div>
      <div><span>4</span><b>We print &amp; deliver</b><small>Proof on WhatsApp before printing. Track your order.</small></div>
    </div>
  </section>
  <footer class="foot">Made with 💖 · <?= e(SITE_BRAND) ?></footer>
</main>
<script src="assets/cards.js?v=3"></script>
<script src="assets/viewer3d.js?v=1"></script>
<script>document.querySelectorAll('[data-v3thumb]').forEach(el => WView.thumb(el, JSON.parse(el.dataset.v3thumb)));</script>
<?php page_foot();
