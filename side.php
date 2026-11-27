<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

/* One question for accounts made before we asked it: groom side or bride side?
   Also used to change the side later (side?change=1). */
$u = require_login();
$back = safe_back((string)($_SESSION['after_side'] ?? ($_GET['back'] ?? ''))) ?: 'shop';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $side = isset(USER_SIDES[$_POST['side'] ?? '']) ? $_POST['side'] : '';
    if ($side) {
        db()->prepare('UPDATE users SET side = ? WHERE id = ?')->execute([$side, (int)$u['id']]);
        // saved invitation follows the side (main function ↔ side box); our default wording is swapped too
        if (($c = user_details($u)) && $c['inv']['side'] !== $side) {
            $def = ['bride' => ['title' => 'Marriage Ceremony', 'relation' => 'of our daughter'], 'groom' => ['title' => 'Valima Ceremony', 'relation' => 'of our son']];
            foreach (['title', 'relation'] as $k) if ($c['inv'][$k] === '' || $c['inv'][$k] === $def[$c['inv']['side']][$k]) $c['inv'][$k] = $def[$side][$k];
            $c['inv']['side'] = $side;
            save_user_details((int)$u['id'], $c);
        }
        unset($_SESSION['after_side']);
        flash('ok', USER_SIDES[$side][1] . ' Saved — your cards will be written for the ' . USER_SIDES[$side][0] . '.');
        redirect($back);
    }
    flash('err', 'Please choose one of the two options.');
    redirect('side');
}

page_head('Groom or Bride side? · ' . SITE_BRAND, 'auth-page');
?>
<?= flash_html() ?>
<main class="auth-wrap">
  <header class="brand">
    <div class="brand-icon">💌</div>
    <h1><span class="script">Salaam,</span><br><?= e(explode(' ', $u['name'])[0]) ?></h1>
    <p class="tagline">One quick question so we write the right invitation for you.</p>
  </header>
  <section class="auth-card">
    <form method="post" class="form">
      <?= csrf_field() ?>
      <?php side_picker(user_side($u)); ?>
      <p class="muted side-help">👰 <b>Bride side</b> cards invite to the <b>Nikah</b> (Valima shown in a small box).<br>🤵 <b>Groom side</b> cards invite to the <b>Valima</b> (Nikah shown in a small box).</p>
      <button class="btn btn-primary btn-block" type="submit">Continue ›</button>
    </form>
  </section>
</main>
<?php page_foot();
