<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

if ($u = current_user()) {
    if (!empty($_SESSION['pending_invite'])) finish_login($u);
    redirect('dashboard');
}

// Pending QR invite (set by join.php) — shown as a banner, accepted right after login/register
$invite = !empty($_SESSION['pending_invite']) ? wedding_by_code($_SESSION['pending_invite']) : null;

$mode   = ($_GET['mode'] ?? ($invite ? 'register' : 'login')) === 'register' ? 'register' : 'login';
$errors = [];
$old    = ['name' => '', 'mobile' => '', 'side' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $mode   = ($_POST['action'] ?? '') === 'register' ? 'register' : 'login';
    $name   = trim((string)($_POST['name'] ?? ''));
    $mobile = normalize_mobile((string)($_POST['mobile'] ?? ''));
    $pin    = (string)($_POST['pin'] ?? '');
    $side   = isset(USER_SIDES[$_POST['side'] ?? '']) ? $_POST['side'] : '';
    $old    = ['name' => $name, 'mobile' => $mobile, 'side' => $side];

    $digits = ltrim($mobile, '+');
    if (strlen($digits) < 8 || strlen($digits) > 15) $errors[] = 'Enter a valid mobile number (8–15 digits).';
    if (!preg_match('/^\d{4,6}$/', $pin))             $errors[] = 'PIN must be 4 to 6 digits.';

    if ($mode === 'register') {
        $pin2 = (string)($_POST['pin2'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) $errors[] = 'Please enter your name (2–60 characters).';
        if ($pin !== $pin2) $errors[] = 'PINs do not match.';
        if (!$side) $errors[] = 'Please choose: are you from the Groom side or the Bride side?';

        if (!$errors) {
            $st = db()->prepare('SELECT 1 FROM users WHERE mobile = ?');
            $st->execute([$mobile]);
            if ($st->fetch()) {
                $errors[] = 'This mobile number is already registered. Please login.';
            } else {
                db()->prepare('INSERT INTO users (name, mobile, side, pin_hash) VALUES (?, ?, ?, ?)')
                    ->execute([$name, $mobile, $side, password_hash($pin, PASSWORD_DEFAULT)]);
                flash('ok', "Welcome, {$name}!");
                finish_login(['id' => (int)db()->lastInsertId(), 'name' => $name]);
            }
        }
    } else {
        if (!$errors) {
            $st = db()->prepare('SELECT * FROM users WHERE mobile = ?');
            $st->execute([$mobile]);
            $u = $st->fetch();

            if ($u && (int)$u['blocked'] === 1) {
                $errors[] = 'This account is disabled. Please contact support.';
            } elseif ($u && $u['locked_until'] > time()) {
                $mins = (int)ceil(($u['locked_until'] - time()) / 60);
                $errors[] = "Too many wrong attempts. Try again in $mins minute(s).";
            } elseif ($u && password_verify($pin, $u['pin_hash'])) {
                db()->prepare('UPDATE users SET failed_attempts = 0, locked_until = 0 WHERE id = ?')->execute([$u['id']]);
                flash('ok', 'Welcome back, ' . $u['name'] . '!');
                finish_login($u);
            } else {
                if ($u) {
                    $fails = $u['failed_attempts'] + 1;
                    $lock  = $fails >= MAX_LOGIN_ATTEMPTS ? time() + LOCK_MINUTES * 60 : 0;
                    db()->prepare('UPDATE users SET failed_attempts = ?, locked_until = ? WHERE id = ?')
                        ->execute([$lock ? 0 : $fails, $lock, $u['id']]);
                }
                $errors[] = 'Mobile number or PIN is incorrect.';
            }
        }
    }
}

page_head(APP_NAME, 'auth-page');
?>
<div class="petals" aria-hidden="true"><span>🌸</span><span>💮</span><span>🌺</span><span>🌸</span><span>🌼</span><span>💮</span></div>

<main class="auth-wrap">
  <header class="brand">
    <div class="brand-icon">💌</div>
    <h1><span class="script">Smart Wedding</span><br>Cards Calculator</h1>
    <p class="tagline">Count your invitation cards &amp; guests for every function — in seconds.</p>
  </header>

  <?php if ($invite): ?>
    <div class="invite-banner">
      <span>💌</span>
      <div><b><?= e($invite['owner_name']) ?></b> invited you to <b><?= e($invite['name']) ?></b>
        <small><?= $mode === 'register' ? 'Register' : 'Login' ?> below — you will join automatically.</small></div>
    </div>
  <?php endif; ?>

  <section class="auth-card">
    <div class="tabs" role="tablist">
      <a href="?mode=login" class="tab <?= $mode === 'login' ? 'active' : '' ?>" role="tab">🔐 Login</a>
      <a href="?mode=register" class="tab <?= $mode === 'register' ? 'active' : '' ?>" role="tab">✨ Register</a>
    </div>

    <?php if ($errors): ?>
      <div class="alert"><?php foreach ($errors as $er) echo '<div>⚠️ ' . e($er) . '</div>'; ?></div>
    <?php endif; ?>

    <form method="post" class="form" autocomplete="on" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $mode ?>">

      <?php if ($mode === 'register'): ?>
        <?php side_picker($old['side']); ?>
        <label class="field">
          <span class="field-icon">👤</span>
          <input type="text" name="name" placeholder="Your full name" value="<?= e($old['name']) ?>" maxlength="60" required autocomplete="name">
        </label>
      <?php endif; ?>

      <label class="field">
        <span class="field-icon">📱</span>
        <input type="tel" name="mobile" placeholder="Mobile number" value="<?= e($old['mobile']) ?>" inputmode="tel" maxlength="16" required autocomplete="tel">
      </label>

      <label class="field">
        <span class="field-icon">🔑</span>
        <input type="password" name="pin" placeholder="<?= $mode === 'register' ? 'Create 4–6 digit PIN' : 'Your PIN' ?>" inputmode="numeric" pattern="\d{4,6}" maxlength="6" required autocomplete="<?= $mode === 'register' ? 'new-password' : 'current-password' ?>">
        <button type="button" class="eye" data-toggle-pin aria-label="Show PIN">👁️</button>
      </label>

      <?php if ($mode === 'register'): ?>
        <label class="field">
          <span class="field-icon">✅</span>
          <input type="password" name="pin2" placeholder="Confirm PIN" inputmode="numeric" pattern="\d{4,6}" maxlength="6" required autocomplete="new-password">
        </label>
      <?php endif; ?>

      <button class="btn btn-primary btn-block" type="submit">
        <?= $mode === 'register' ? '🎉 Create My Account' : '🚪 Login' ?>
      </button>
    </form>

    <p class="switch-link">
      <?php if ($mode === 'register'): ?>
        Already have an account? <a href="?mode=login">Login here</a>
      <?php else: ?>
        New here? <a href="?mode=register">Create a free account</a>
      <?php endif; ?>
    </p>
  </section>

  <section class="features">
    <div><span>👥</span>Add member groups</div>
    <div><span>💳</span>1 group = 1 card</div>
    <div><span>📊</span>Guests per event</div>
  </section>

  <footer class="foot">Made with 💖 for happy weddings</footer>
</main>
<?php page_foot();
