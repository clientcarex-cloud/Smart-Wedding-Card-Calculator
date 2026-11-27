<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

/* ------------------------------------------------------------------
 *  TEMPORARY one-time page: makes the logged-in account the FIRST super admin.
 *  It only works while the site has no super admin at all, so it locks itself
 *  as soon as it has been used. Delete this file after use.
 * ------------------------------------------------------------------ */

$user = current_user() ?? login_then('make-admin');
$hasAdmin = (int)db()->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn() > 0;
$error = '';
$done = false;

if (!$hasAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $st = db()->prepare('SELECT pin_hash FROM users WHERE id = ?');
    $st->execute([$user['id']]);
    if (!password_verify((string)($_POST['pin'] ?? ''), (string)$st->fetchColumn())) {
        $error = 'PIN is not correct.';
    } else {
        // only if still no admin (two people at the same moment cannot both become admin)
        $up = db()->prepare('UPDATE users SET is_admin = 1 WHERE id = ? AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM users WHERE is_admin = 1) a)');
        $up->execute([$user['id']]);
        if ($up->rowCount()) {
            admin_log((int)$user['id'], 'first_admin', "#{$user['id']} {$user['name']} via make-admin page");
            $done = true;
        }
        $hasAdmin = true;
    }
}

page_head('Make Super Admin', 'auth-page');
?>
<main class="auth-wrap">
  <section class="auth-card center">
  <?php if ($done): ?>
    <div class="empty-icon">🛡️</div>
    <h2>You are now the Super Admin</h2>
    <p class="muted"><b><?= e($user['name']) ?></b> (<?= e($user['mobile']) ?>) can now open the admin panel.<br>
      This page is now locked. For safety, delete <code>make-admin.php</code> from your hosting files.</p>
    <a class="btn btn-primary btn-block" href="admin">Open Super Admin ➜</a>
  <?php elseif ($hasAdmin): ?>
    <div class="empty-icon">🔒</div>
    <h2>Already set up</h2>
    <p class="muted">This site already has a super admin, so this page does nothing.<br>
      An existing admin can add more admins from <b>Admin → Users</b>. You can delete <code>make-admin.php</code>.</p>
    <a class="btn btn-primary btn-block" href="<?= is_admin($user) ? 'admin' : './' ?>">Continue</a>
  <?php else: ?>
    <div class="empty-icon">🛡️</div>
    <h2>Become the Super Admin</h2>
    <p class="muted">You are logged in as <b><?= e($user['name']) ?></b> (<?= e($user['mobile']) ?>).<br>
      Enter your PIN to make <b>this account</b> the master super admin. Works only once.</p>
    <?php if ($error): ?><div class="alert">⚠️ <?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label class="field"><span class="field-icon">🔑</span>
        <input type="password" name="pin" placeholder="Your PIN" inputmode="numeric" pattern="\d{4,6}" maxlength="6" required autocomplete="current-password"></label>
      <button class="btn btn-primary btn-block">🛡️ Make me Super Admin</button>
    </form>
  <?php endif; ?>
  </section>
</main>
<?php page_foot();
