<?php
declare(strict_types=1);

function page_head(string $title, string $bodyClass = '', string $extraHead = ''): void
{ ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#7a1f3d">
  <title><?= e($title) ?></title>
  <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>💌</text></svg>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&family=Noto+Nastaliq+Urdu:wght@400;600&family=Cinzel:wght@500;600&family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Great+Vibes&family=Playfair+Display:ital,wght@0,600;1,500&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css?v=10">
  <link rel="stylesheet" href="assets/cards.css?v=4">
  <link rel="stylesheet" href="assets/shop.css?v=4">
  <link rel="stylesheet" href="assets/viewer.css?v=1">
  <?= $extraHead ?>
</head>
<body class="<?= e($bodyClass) ?>">
<?php if (is_viewing_as() && ($vu = current_user())): ?>
  <div class="viewas-bar">👁️ Viewing as <b><?= e($vu['name']) ?></b> · <?= e($vu['mobile']) ?> · read-only
    <a href="admin?a=exit_view">⬅ Back to Admin</a></div>
<?php endif; ?>
<?php }

/** Top navigation for the shop, e-invite, orders and admin pages. */
function site_nav(string $active = ''): void
{
    $u = current_user();
    $links = [
        'shop'    => ['shop', '🖨️', 'Printed Cards'],
        'digital' => ['digital', '📱', 'Digital Invites'],
        'einvite' => ['einvite', '💌', 'My Invites'],
        'calc'    => ['dashboard', '🧮', 'Guest Calculator'],
        'orders'  => ['orders', '📦', 'My Orders'],
    ];
    if (is_admin($u)) $links['admin'] = ['admin', '🛡️', 'Admin'];
    ?>
<header class="site-nav">
  <a class="sn-brand" href="shop"><span>💌</span><b><?= e(SITE_BRAND) ?></b></a>
  <nav class="sn-links">
    <?php foreach ($links as $k => [$href, $ic, $label]): ?>
      <a href="<?= $href ?>" class="<?= $k === $active ? 'on' : '' ?>"><span><?= $ic ?></span><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($u): ?>
    <form method="post" action="logout" class="sn-user"><?= csrf_field() ?>
      <span class="avatar"><?= e(mb_strtoupper(mb_substr($u['name'], 0, 1))) ?></span>
      <button class="link-btn" title="Logout"><?= is_viewing_as() ? 'Exit view' : 'Logout' ?></button></form>
  <?php else: ?>
    <a class="btn btn-primary sn-login" href="./">Login</a>
  <?php endif; ?>
</header>
<?php }

/** Big switch between the two kinds of invitation we sell. */
function kind_switch(string $on): void
{ ?>
  <nav class="kind-switch" aria-label="Invitation type">
    <a href="shop" class="ks ks-print <?= $on === 'print' ? 'on' : '' ?>" <?= $on === 'print' ? 'aria-current="page"' : '' ?>>
      <span class="ks-ic">🖨️</span><span><b>Printed Cards</b><small>Real cards · foil, gatefold, boxes · delivered</small></span></a>
    <a href="digital" class="ks ks-digital <?= $on === 'digital' ? 'on' : '' ?>" <?= $on === 'digital' ? 'aria-current="page"' : '' ?>>
      <span class="ks-ic">📱</span><span><b>Digital Invites</b><small>Animated invite link · music · RSVP · WhatsApp</small></span></a>
  </nav>
<?php }

function page_foot(): void
{ ?>
<script src="assets/app.js?v=2"></script>
</body>
</html>
<?php }

function flash_html(): string
{
    $f = take_flash();
    if (!$f) return '';
    $icon = $f['type'] === 'ok' ? '✅' : '⚠️';
    return '<div class="toast toast-' . e($f['type']) . '" role="status"><span>' . $icon . '</span> ' . e($f['msg']) . '</div>';
}

/** "Are you from the groom's or the bride's side?" — asked when an account is made. */
function side_picker(string $current = '', string $q = 'Who are you making the cards for?'): void
{ ?>
  <fieldset class="side-pick">
    <legend><?= e($q) ?></legend>
    <label class="sp-opt"><input type="radio" name="side" value="groom" required <?= $current === 'groom' ? 'checked' : '' ?>>
      <span><i>🤵</i><b>Groom side</b><small>I am the groom / from the groom's family</small></span></label>
    <label class="sp-opt"><input type="radio" name="side" value="bride" required <?= $current === 'bride' ? 'checked' : '' ?>>
      <span><i>👰</i><b>Bride side</b><small>I am the bride / from the bride's family</small></span></label>
  </fieldset>
<?php }
