<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$user = require_login();
$w = wedding_for((int)($_GET['w'] ?? $_SESSION['wid'] ?? 0), (int)$user['id']);
if (!$w) redirect('dashboard.php');
if (!$w['can_print']) { flash('err', 'Ask the owner for 🖨️ Print permission to export.'); redirect('dashboard.php?w=' . (int)$w['id']); }
$st = db()->prepare('SELECT * FROM member_groups WHERE wedding_id = ? ORDER BY sort_order, id');
$st->execute([$w['id']]);
$groups = $st->fetchAll();
// by category (in the list's order, groups without one last), then the custom drag & drop order
$CATS = categories_for($w);
$catIdx = array_flip(array_column($CATS, 'k'));
$catName = array_column($CATS, 'l', 'k');
usort($groups, fn($a, $b) => [$catIdx[$a['category']] ?? 999, $a['sort_order'], $a['id']] <=> [$catIdx[$b['category']] ?? 999, $b['sort_order'], $b['id']]);
$EV = events_for($w);
$rows = array_map(fn($g) => group_events($g, $EV), $groups);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="wedding-cards-' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows names correctly

$head = ['Category', 'Member Group Name', 'Members'];
foreach ($EV as $e) $head[] = $e['label'];
$head[] = 'Cards';
fputcsv($out, $head, ',', '"', '');

/** Prevent spreadsheet formula injection */
$safe = fn(string $v) => preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;

$tot = ['members' => 0];
foreach ($groups as $i => $g) {
    $row = [$safe($catName[$g['category']] ?? ''), $safe($g['name']), (int)$g['members']];
    foreach (array_keys($EV) as $k) {
        $row[] = $rows[$i]["{$k}_on"] ? 'Yes (' . $rows[$i]["{$k}_count"] . ')' : 'No';
    }
    $row[] = (int)$g['cards'] > 0 ? (int)$g['cards'] : 'Online';
    fputcsv($out, $row, ',', '"', '');
    $tot['members'] += (int)$g['members'];
}

$foot = ['', 'TOTAL', $tot['members']];
foreach (array_keys($EV) as $k) {
    // a function with 0 guests, or a group sent online, does not need a card
    $cards = 0;
    foreach ($rows as $i => $r) if ($r["{$k}_on"] && $r["{$k}_count"] > 0) $cards += max(0, (int)$groups[$i]['cards']);
    $guests = array_sum(array_map(fn($r) => $r["{$k}_count"], $rows));
    $foot[] = "$cards cards / $guests guests";
}
$online = count(array_filter($groups, fn($g) => (int)$g['cards'] < 1));
$printed = array_sum(array_map(fn($g) => max(0, (int)$g['cards']), $groups));
$foot[] = $online ? "$printed (+ $online online)" : $printed;
fputcsv($out, $foot, ',', '"', '');
fclose($out);
