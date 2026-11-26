<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$user = require_login();
$uid  = (int)$user['id'];

/* ---------------- Actions (save / delete) ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id      = (int)($_POST['id'] ?? 0);
        $name    = trim((string)($_POST['name'] ?? ''));
        $members = max(0, min(100000, (int)($_POST['members'] ?? 0)));

        if ($name === '' || mb_strlen($name) > 80) {
            flash('err', 'Please enter a group name (max 80 characters).');
            redirect('dashboard.php');
        }
        if ($members < 1) {
            flash('err', 'Members count must be at least 1.');
            redirect('dashboard.php');
        }

        $cols = ['name' => $name, 'members' => $members];
        foreach (array_keys(EVENTS) as $k) {
            $on    = !empty($_POST["{$k}_on"]) ? 1 : 0;
            $count = $on ? max(0, min($members, (int)($_POST["{$k}_count"] ?? 0))) : 0;
            $cols["{$k}_on"]    = $on;
            $cols["{$k}_count"] = $count;
        }

        if ($id > 0) {
            $set = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($cols)));
            $st  = db()->prepare("UPDATE member_groups SET $set, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND user_id = :uid");
            $st->execute($cols + ['id' => $id, 'uid' => $uid]);
            flash('ok', "“$name” updated.");
        } else {
            $names = implode(', ', array_keys($cols));
            $binds = implode(', ', array_map(fn($c) => ":$c", array_keys($cols)));
            $st    = db()->prepare("INSERT INTO member_groups (user_id, $names) VALUES (:uid, $binds)");
            $st->execute($cols + ['uid' => $uid]);
            flash('ok', "“$name” added — that's 1 more card 💌");
        }
        redirect('dashboard.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare('DELETE FROM member_groups WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
        flash('ok', 'Group deleted.');
        redirect('dashboard.php');
    }
}

/* ---------------- Data + card calculations ---------------- */
$st = db()->prepare('SELECT * FROM member_groups WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$st->execute([$uid]);
$groups = $st->fetchAll();

$totalCards   = count($groups);            // each member group = 1 card
$totalMembers = array_sum(array_column($groups, 'members'));
$stats = [];
foreach (EVENTS as $k => [$label]) {
    $stats[$k] = [
        'cards'  => count(array_filter($groups, fn($g) => (int)$g["{$k}_on"] === 1)),
        'guests' => array_sum(array_map(fn($g) => (int)$g["{$k}_count"], $groups)),
    ];
}

/* Plain-text summary for share / copy */
$summary = "💌 " . APP_NAME . "\n"
         . "👤 {$user['name']}\n\n"
         . "💳 Total Cards: $totalCards\n"
         . "👥 Total Members: $totalMembers\n\n";
foreach (EVENTS as $k => [$label, $emoji]) {
    $summary .= "$emoji $label: {$stats[$k]['cards']} cards · {$stats[$k]['guests']} guests\n";
}

$firstName = explode(' ', $user['name'])[0];
page_head('Dashboard · ' . APP_NAME, 'app-page');
?>
<?= flash_html() ?>

<header class="topbar">
  <div class="topbar-left">
    <div class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></div>
    <div>
      <div class="hello">Assalam-o-Alaikum 👋</div>
      <div class="uname"><?= e($firstName) ?></div>
    </div>
  </div>
  <form method="post" action="logout.php">
    <?= csrf_field() ?>
    <button class="icon-btn" title="Logout" aria-label="Logout">🚪</button>
  </form>
</header>

<main class="app">
  <!-- Hero: total cards -->
  <section class="hero">
    <div class="hero-main">
      <div class="hero-label">Total Wedding Cards</div>
      <div class="hero-num" data-count="<?= $totalCards ?>"><?= $totalCards ?></div>
      <div class="hero-sub">💡 1 member group = 1 card</div>
    </div>
    <div class="hero-side">
      <div class="mini"><span>👥</span><b><?= $totalMembers ?></b><small>Members</small></div>
      <div class="mini"><span>📋</span><b><?= $totalCards ?></b><small>Groups</small></div>
    </div>
    <div class="hero-deco" aria-hidden="true">💌</div>
  </section>

  <!-- Event stats -->
  <section class="events-grid">
    <?php foreach (EVENTS as $k => [$label, $emoji, $cls]): ?>
      <article class="ev-tile <?= $cls ?>">
        <div class="ev-head"><span class="ev-emoji"><?= $emoji ?></span><?= e($label) ?></div>
        <div class="ev-nums">
          <div><b><?= $stats[$k]['cards'] ?></b><small>💳 Cards</small></div>
          <div><b><?= $stats[$k]['guests'] ?></b><small>🧑‍🤝‍🧑 Guests</small></div>
        </div>
        <?php $pct = $totalMembers ? round($stats[$k]['guests'] / $totalMembers * 100) : 0; ?>
        <div class="bar"><i style="width: <?= $pct ?>%"></i></div>
        <div class="ev-pct"><?= $pct ?>% of members attending</div>
      </article>
    <?php endforeach; ?>
  </section>

  <!-- Toolbar -->
  <section class="toolbar">
    <label class="search">
      <span>🔍</span>
      <input type="search" id="search" placeholder="Search groups…" autocomplete="off">
    </label>
    <div class="view-toggle" role="tablist">
      <button class="vt active" data-view="cards" aria-label="Card view">🗂️</button>
      <button class="vt" data-view="table" aria-label="Table view">📑</button>
    </div>
  </section>

  <div class="actions-row">
    <button class="chip-btn" id="shareBtn" data-summary="<?= e($summary) ?>">📤 Share Summary</button>
    <a class="chip-btn" href="export.php">📥 Export CSV</a>
    <button class="chip-btn" onclick="window.print()">🖨️ Print</button>
  </div>

  <?php if (!$groups): ?>
    <section class="empty">
      <div class="empty-icon">🎊</div>
      <h2>No groups yet</h2>
      <p>Add your first member group like <b>“Fahad Friends”</b> and choose who is coming to each function.</p>
      <button class="btn btn-primary" data-open-form>➕ Add First Group</button>
    </section>
  <?php else: ?>

    <!-- Card view -->
    <section class="group-list" id="view-cards">
      <?php foreach ($groups as $g):
          $json = ['id' => (int)$g['id'], 'name' => $g['name'], 'members' => (int)$g['members']];
          foreach (array_keys(EVENTS) as $k) {
              $json["{$k}_on"] = (int)$g["{$k}_on"];
              $json["{$k}_count"] = (int)$g["{$k}_count"];
          } ?>
        <article class="group-card" data-name="<?= e(mb_strtolower($g['name'])) ?>">
          <div class="gc-top">
            <div class="gc-title">
              <span class="gc-icon">👨‍👩‍👧‍👦</span>
              <div>
                <h3><?= e($g['name']) ?></h3>
                <small><?= (int)$g['members'] ?> members · 💳 1 card</small>
              </div>
            </div>
            <div class="gc-actions">
              <button class="icon-btn sm" data-edit='<?= e(json_encode($json)) ?>' aria-label="Edit">✏️</button>
              <form method="post" onsubmit="return confirm('Delete “<?= e(addslashes($g['name'])) ?>”?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                <button class="icon-btn sm danger" aria-label="Delete">🗑️</button>
              </form>
            </div>
          </div>
          <div class="gc-events">
            <?php foreach (EVENTS as $k => [$label, $emoji, $cls]):
                $on = (int)$g["{$k}_on"] === 1; ?>
              <div class="ev-chip <?= $on ? $cls : 'off' ?>">
                <span><?= $emoji ?></span>
                <div>
                  <small><?= e($label) ?></small>
                  <b><?= $on ? 'Yes (' . (int)$g["{$k}_count"] . ')' : 'No' ?></b>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </section>

    <!-- Table view -->
    <section class="table-wrap" id="view-table" hidden>
      <table class="gtable">
        <thead>
          <tr>
            <th>Member Group Name</th>
            <th>Members</th>
            <?php foreach (EVENTS as [$label, $emoji]): ?><th><?= $emoji ?> <?= e($label) ?></th><?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($groups as $g): ?>
            <tr data-name="<?= e(mb_strtolower($g['name'])) ?>">
              <td><b><?= e($g['name']) ?></b></td>
              <td><?= (int)$g['members'] ?></td>
              <?php foreach (array_keys(EVENTS) as $k): ?>
                <td class="<?= $g["{$k}_on"] ? 'yes' : 'no' ?>"><?= $g["{$k}_on"] ? 'Yes (' . (int)$g["{$k}_count"] . ')' : 'No' ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <td>💳 <?= $totalCards ?> Cards</td>
            <td><?= $totalMembers ?></td>
            <?php foreach (array_keys(EVENTS) as $k): ?>
              <td><?= $stats[$k]['cards'] ?> cards<br><small><?= $stats[$k]['guests'] ?> guests</small></td>
            <?php endforeach; ?>
          </tr>
        </tfoot>
      </table>
    </section>

    <p class="no-results" id="noResults" hidden>😕 No groups match your search.</p>
  <?php endif; ?>
</main>

<!-- Floating add button -->
<button class="fab" data-open-form aria-label="Add group">➕</button>

<!-- Add / Edit bottom sheet -->
<div class="sheet-backdrop" id="sheet" hidden>
  <form class="sheet" method="post" id="groupForm">
    <div class="sheet-handle"></div>
    <div class="sheet-head">
      <h2 id="sheetTitle">➕ Add Member Group</h2>
      <button type="button" class="icon-btn sm" data-close-form aria-label="Close">✖️</button>
    </div>

    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" id="f_id" value="0">

    <label class="lbl">👥 Member Group Name</label>
    <label class="field">
      <span class="field-icon">🏷️</span>
      <input type="text" name="name" id="f_name" placeholder="e.g. Fahad Friends" maxlength="80" required>
    </label>

    <label class="lbl">🔢 Members (count)</label>
    <div class="stepper big" data-stepper>
      <button type="button" data-step="-1">−</button>
      <input type="number" name="members" id="f_members" value="1" min="1" max="100000" inputmode="numeric" required>
      <button type="button" data-step="1">+</button>
    </div>

    <label class="lbl">🎉 Who is coming to each function?</label>
    <div class="ev-form">
      <?php foreach (EVENTS as $k => [$label, $emoji, $cls]): ?>
        <div class="ev-row <?= $cls ?>" data-event="<?= $k ?>">
          <label class="switch">
            <input type="checkbox" name="<?= $k ?>_on" value="1" id="f_<?= $k ?>_on">
            <span class="slider"></span>
          </label>
          <div class="ev-row-name"><span><?= $emoji ?></span><?= e($label) ?></div>
          <div class="stepper" data-stepper>
            <button type="button" data-step="-1">−</button>
            <input type="number" name="<?= $k ?>_count" id="f_<?= $k ?>_count" value="0" min="0" inputmode="numeric">
            <button type="button" data-step="1">+</button>
          </div>
          <button type="button" class="all-btn" data-all>All</button>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="preview" id="preview">💳 This group = <b>1 card</b></div>

    <button class="btn btn-primary btn-block" type="submit" id="saveBtn">💾 Save Group</button>
  </form>
</div>

<?php page_foot();
