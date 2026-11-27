<?php
declare(strict_types=1);
/* ------------------------------------------------------------------
 *  Super admin access from the command line (SSH / cPanel Terminal):
 *    php tools/admin.php list                 → show super admins
 *    php tools/admin.php grant  <mobile>      → make a registered user super admin
 *    php tools/admin.php revoke <mobile>      → remove super admin
 * ------------------------------------------------------------------ */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); }
require dirname(__DIR__) . '/inc/bootstrap.php';

$cmd = $argv[1] ?? 'list';
$mobile = normalize_mobile((string)($argv[2] ?? ''));

if ($cmd === 'list') {
    $rows = db()->query('SELECT id, name, mobile FROM users WHERE is_admin = 1 ORDER BY id')->fetchAll();
    if (!$rows) echo "No super admins yet. Register in the app, then run: php tools/admin.php grant <your mobile>\n";
    foreach ($rows as $r) echo "🛡️  #{$r['id']}  {$r['name']}  {$r['mobile']}\n";
    exit(0);
}
if (!in_array($cmd, ['grant', 'revoke'], true) || $mobile === '') {
    fwrite(STDERR, "Usage: php tools/admin.php list | grant <mobile> | revoke <mobile>\n");
    exit(1);
}
$st = db()->prepare('SELECT id, name FROM users WHERE mobile = ?');
$st->execute([$mobile]);
$u = $st->fetch();
if (!$u) { fwrite(STDERR, "❌ No user with mobile $mobile. They must register in the app first.\n"); exit(1); }
db()->prepare('UPDATE users SET is_admin = ? WHERE id = ?')->execute([$cmd === 'grant' ? 1 : 0, $u['id']]);
echo $cmd === 'grant' ? "✅ {$u['name']} is now a super admin. Open admin.php after login.\n" : "✅ {$u['name']} is no longer a super admin.\n";
