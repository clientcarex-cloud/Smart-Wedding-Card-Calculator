<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/editor.php';

/* Public card catalogue (no login needed to browse). */
$cat   = array_key_exists($_GET['cat'] ?? '', CARD_CATEGORIES) ? $_GET['cat'] : '';
$style = array_key_exists($_GET['style'] ?? '', CARD_STYLES) ? $_GET['style'] : '';
$q     = clip($_GET['q'] ?? '', 60);
$sort  = in_array($_GET['sort'] ?? '', ['low', 'high', 'popular', 'new'], true) ? $_GET['sort'] : 'featured';

$where = ['active = 1']; $args = [];
if ($cat)   { $where[] = 'category = ?'; $args[] = $cat; }
if ($style) { $where[] = 'style = ?'; $args[] = $style; }
if ($q !== '') { $where[] = '(title LIKE ? OR description LIKE ? OR tags LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
$order = match ($sort) {
    'low' => 'price ASC', 'high' => 'price DESC', 'popular' => 'orders_count DESC, featured DESC', 'new' => 'id DESC',
    default => 'featured DESC, sort_order, id DESC',
};
$st = db()->prepare('SELECT * FROM card_designs WHERE ' . implode(' AND ', $where) . " ORDER BY $order LIMIT 200");
$st->execute($args);
$designs = $st->fetchAll();

$sample = sample_content();
$qs = fn(array $over) => '?' . http_build_query(array_filter(array_merge(['cat' => $cat, 'style' => $style, 'q' => $q, 'sort' => $sort === 'featured' ? '' : $sort], $over)));

page_head('Wedding Invitation Cards · ' . SITE_BRAND, 'shop-page');
site_nav('shop');
?>
<?= flash_html() ?>
<main class="shop">
  <section class="shop-hero">
    <div>
      <h1><span class="script">Beautiful</span> invitation cards,<br>printed &amp; delivered.</h1>
      <p>Pick a design, type your names, see it live, choose how many — done. Or send a <b>free online invite</b> on WhatsApp in 2 minutes.</p>
      <div class="hero-cta">
        <a class="btn btn-primary" href="#grid">🛍️ Browse cards</a>
        <a class="btn btn-gold" href="einvite.php">💌 Free e-invite</a>
      </div>
      <div class="trust"><span>✨ Smart wording</span><span>👀 Live preview</span><span>🧮 Count from your guest list</span><span>🚚 Doorstep delivery</span></div>
    </div>
    <div class="hero-cards" aria-hidden="true">
      <div class="hc hc1" data-card='<?= e(json_attr(['theme' => 'emerald', 'content' => $sample])) ?>'></div>
      <div class="hc hc2" data-card='<?= e(json_attr(['theme' => 'royal', 'content' => $sample])) ?>'></div>
      <div class="hc hc3" data-card='<?= e(json_attr(['theme' => 'blush', 'content' => $sample])) ?>'></div>
    </div>
  </section>

  <section class="shop-filters" id="grid">
    <div class="filters">
      <a class="chip <?= !$cat ? 'active' : '' ?>" href="<?= e($qs(['cat' => ''])) ?>">All</a>
      <?php foreach (CARD_CATEGORIES as $k => [$l, $ic]): ?>
        <a class="chip <?= $cat === $k ? 'active' : '' ?>" href="<?= e($qs(['cat' => $k])) ?>"><?= $ic ?> <?= e($l) ?></a>
      <?php endforeach; ?>
    </div>
    <form class="shop-search" method="get">
      <?php if ($cat): ?><input type="hidden" name="cat" value="<?= e($cat) ?>"><?php endif; ?>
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
      <a class="btn btn-soft" href="shop.php">Show all</a></section>
  <?php endif; ?>

  <section class="dgrid">
    <?php foreach ($designs as $d): $pub = design_public($d); $off = $pub['mrp'] > $pub['price'] ? (int)round(100 - $pub['price'] / $pub['mrp'] * 100) : 0; ?>
      <a class="dcard" href="design.php?id=<?= (int)$d['id'] ?>">
        <div class="dthumb wc-thumb" data-card='<?= e(json_attr(['theme' => $pub['theme'], 'content' => $sample, 'image' => $pub['image']])) ?>'></div>
        <?php if ((int)$d['featured']): ?><span class="dbadge">⭐ Bestseller</span><?php endif; ?>
        <?php if ($off): ?><span class="doff"><?= $off ?>% off</span><?php endif; ?>
        <div class="dinfo">
          <b><?= e($d['title']) ?></b>
          <small><?= CARD_CATEGORIES[$d['category']][1] ?? '🎉' ?> <?= e(CARD_CATEGORIES[$d['category']][0] ?? 'Card') ?> · <?= e(CARD_STYLES[$d['style']] ?? '') ?></small>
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
      <div><span>1</span><b>Pick a design</b><small>Filter by function or style.</small></div>
      <div><span>2</span><b>Make it yours</b><small>✨ Smart wording writes it for you. Live preview as you type.</small></div>
      <div><span>3</span><b>Choose quantity</b><small>Use the exact count from your Guest Calculator.</small></div>
      <div><span>4</span><b>We print &amp; deliver</b><small>Proof on WhatsApp before printing. Track your order.</small></div>
    </div>
  </section>
  <footer class="foot">Made with 💖 · <?= e(SITE_BRAND) ?></footer>
</main>
<script src="assets/cards.js?v=1"></script>
<script>document.querySelectorAll('[data-card]').forEach(el => WCard.render(el, JSON.parse(el.dataset.card)));</script>
<?php page_foot();
