<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

/* QR / invite link target: join.php?code=XXXXXXXXXX */
$code = clean_code((string)($_GET['code'] ?? ''));
$w = $code !== '' ? wedding_by_code($code) : null;

if ($w) {
    $_SESSION['pending_invite'] = $code;
    if ($u = current_user()) finish_login($u);   // already logged in → join now and open the list
    redirect('index.php');                       // not logged in → login/register, then auto-join
}

page_head('Invite not valid · ' . APP_NAME, 'auth-page');
?>
<main class="auth-wrap">
  <section class="auth-card center">
    <div class="empty-icon">🔗</div>
    <h2>Invite link not valid</h2>
    <p class="muted">This QR code was reset or is incorrect. Ask the host to show you the latest QR code.</p>
    <a class="btn btn-primary btn-block" href="index.php">Go to Login</a>
  </section>
</main>
<?php page_foot();
