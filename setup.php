<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

/* ------------------------------------------------------------------
 *  One-time MySQL setup. Works only while no settings file exists,
 *  so nobody can change the database once the app is set up.
 * ------------------------------------------------------------------ */

$state  = 'form';
$errors = [];
$done   = [];
$old    = ['host' => 'localhost', 'port' => '3306', 'name' => '', 'user' => ''];

if ($cfg = app_config()) {
    try {
        mysql_connect_cfg($cfg);
        $state = 'ready';
    } catch (Throwable $e) {
        $state = 'broken';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $old = [
        'host' => trim((string)($_POST['host'] ?? 'localhost')) ?: 'localhost',
        'port' => trim((string)($_POST['port'] ?? '3306')) ?: '3306',
        'name' => trim((string)($_POST['name'] ?? '')),
        'user' => trim((string)($_POST['user'] ?? '')),
    ];
    $c = $old + ['pass' => (string)($_POST['pass'] ?? '')];
    $c['port'] = (int)$c['port'];

    if (!preg_match('/^[A-Za-z0-9_\-$]{1,64}$/', $c['name'])) $errors[] = 'Enter the database name (letters, numbers, _ or -).';
    if ($c['user'] === '') $errors[] = 'Enter the database username.';
    if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $c['host'])) $errors[] = 'Enter a valid host (usually localhost).';

    if (!$errors) {
        try {
            $pdo = mysql_connect_cfg($c);
            foreach (schema_sql() as $sql) $pdo->exec($sql);
            seed_designs($pdo);

            // Bring over data from the old SQLite version, if any
            $hasData = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
            if (!$hasData) {
                foreach (find_old_sqlite() as $f) {
                    $r = import_sqlite($pdo, $f);
                    if ($r['users']) { $done[] = "📦 Imported {$r['users']} users and {$r['groups']} groups from your old data"; break; }
                }
            } else {
                $done[] = '📂 Existing data found in this database — kept as is';
            }

            $path = save_config($c);
            $done[] = '🔐 Settings saved outside the app folder, so updates will not erase them';
            if (realpath(dirname($path)) === realpath(__DIR__)) {
                $done[count($done) - 1] = '🔐 Settings saved in config.php inside the app — keep this file when you upload updates';
            }
            $state = 'success';
        } catch (PDOException $e) {
            $m = $e->getMessage();
            $errors[] = match (true) {
                str_contains($m, '1045') => 'Username or password is wrong.',
                str_contains($m, '1049') => 'Database “' . $c['name'] . '” does not exist. Create it first in cPanel → MySQL Databases.',
                str_contains($m, '1044') => 'This user has no access to that database. In cPanel, add the user to the database with ALL PRIVILEGES.',
                str_contains($m, '2002'), str_contains($m, '2006') => 'Cannot reach the MySQL server. Check the host (usually “localhost”).',
                default => 'MySQL error: ' . $m,
            };
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

page_head('Setup · ' . APP_NAME, 'auth-page');
?>
<main class="auth-wrap">
  <header class="brand">
    <div class="brand-icon">🗄️</div>
    <h1>Database Setup</h1>
    <p class="tagline">Connect the app to your MySQL database. You only do this once.</p>
  </header>

  <section class="auth-card">
  <?php if ($state === 'ready'): ?>
    <div class="center">
      <div class="empty-icon">✅</div>
      <h2>Already set up</h2>
      <p class="muted">The app is connected to MySQL. To change settings, delete the settings file on the server and open this page again.</p>
      <a class="btn btn-primary btn-block" href="index.php">Go to Login</a>
    </div>

  <?php elseif ($state === 'broken'): ?>
    <div class="center">
      <div class="empty-icon">⚠️</div>
      <h2>Cannot connect</h2>
      <p class="muted">Settings exist but MySQL is not reachable. Your data is safe in MySQL.<br>
        Check the MySQL user/password in cPanel, or fix the settings file<br><code><?= e(basename(config_write_path())) ?></code>
        (delete it to run this setup again).</p>
    </div>

  <?php elseif ($state === 'success'): ?>
    <div class="center">
      <div class="empty-icon">🎉</div>
      <h2>All set!</h2>
      <?php foreach ($done as $d): ?><p class="muted"><?= e($d) ?></p><?php endforeach; ?>
      <p class="muted">💾 Daily backups are automatic.</p>
      <a class="btn btn-primary btn-block" href="index.php">Go to Login</a>
    </div>

  <?php else: ?>
    <?php if ($errors): ?>
      <div class="alert"><?php foreach ($errors as $er) echo '<div>⚠️ ' . e($er) . '</div>'; ?></div>
    <?php endif; ?>
    <p class="hint">In cPanel → <b>MySQL Databases</b>: create a database and a user, then add the user to the database with <b>All Privileges</b>. Enter those details here.</p>
    <form method="post" class="form" autocomplete="off" style="margin-top:14px">
      <?= csrf_field() ?>
      <label class="field"><span class="field-icon">🗄️</span>
        <input type="text" name="name" placeholder="Database name" value="<?= e($old['name']) ?>" required></label>
      <label class="field"><span class="field-icon">👤</span>
        <input type="text" name="user" placeholder="Database username" value="<?= e($old['user']) ?>" required autocomplete="off"></label>
      <label class="field"><span class="field-icon">🔑</span>
        <input type="password" name="pass" placeholder="Database password" autocomplete="new-password"></label>
      <div style="display:grid;grid-template-columns:1fr 110px;gap:10px">
        <label class="field"><span class="field-icon">🖥️</span>
          <input type="text" name="host" placeholder="Host" value="<?= e($old['host']) ?>"></label>
        <label class="field">
          <input type="text" name="port" placeholder="Port" value="<?= e($old['port']) ?>" inputmode="numeric" style="padding-left:14px"></label>
      </div>
      <button class="btn btn-primary btn-block" type="submit">🔌 Connect &amp; Set Up</button>
    </form>
  <?php endif; ?>
  </section>
</main>
<?php page_foot();
