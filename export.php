<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$user = require_login();
$w = wedding_for((int)($_GET['w'] ?? $_SESSION['wid'] ?? 0), (int)$user['id']);
if (!$w) redirect('dashboard.php');
if (!$w['can_print']) { flash('err', 'Ask the owner for 🖨️ Print permission to export.'); redirect('dashboard.php?w=' . (int)$w['id']); }
$st = db()->prepare('SELECT * FROM member_groups WHERE wedding_id = ? ORDER BY name');
$st->execute([$w['id']]);
$groups = $st->fetchAll();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="wedding-cards-' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows names correctly

$head = ['Member Group Name', 'Members'];
foreach (EVENTS as [$label]) $head[] = $label;
$head[] = 'Cards';
fputcsv($out, $head, ',', '"', '');

/** Prevent spreadsheet formula injection */
$safe = fn(string $v) => preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;

$tot = ['members' => 0];
foreach ($groups as $g) {
    $row = [$safe($g['name']), (int)$g['members']];
    foreach (array_keys(EVENTS) as $k) {
        $row[] = $g["{$k}_on"] ? 'Yes (' . (int)$g["{$k}_count"] . ')' : 'No';
    }
    $row[] = 1;
    fputcsv($out, $row, ',', '"', '');
    $tot['members'] += (int)$g['members'];
}

$foot = ['TOTAL', $tot['members']];
foreach (array_keys(EVENTS) as $k) {
    $cards  = count(array_filter($groups, fn($g) => (int)$g["{$k}_on"] === 1));
    $guests = array_sum(array_map(fn($g) => (int)$g["{$k}_count"], $groups));
    $foot[] = "$cards cards / $guests guests";
}
$foot[] = count($groups);
fputcsv($out, $foot, ',', '"', '');
fclose($out);
