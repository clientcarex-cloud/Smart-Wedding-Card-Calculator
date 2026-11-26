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
    $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    $after  = ($_POST['after'] ?? 'close') === 'next' ? 'next' : 'close';

    $respond = function (bool $ok, string $msg) use ($isAjax, $after): never {
        if ($isAjax) {
            // Only queue a toast when the page is about to reload
            if ($ok && $after === 'close') flash('ok', $msg);
            header('Content-Type: application/json');
            echo json_encode(['ok' => $ok, 'msg' => $msg]);
            exit;
        }
        flash($ok ? 'ok' : 'err', $msg);
        redirect('dashboard.php' . ($ok && $after === 'next' ? '?add=1' : ''));
    };

    if ($action === 'save') {
        $id      = (int)($_POST['id'] ?? 0);
        $name    = trim((string)($_POST['name'] ?? ''));
        $members = max(0, min(100000, (int)($_POST['members'] ?? 0)));

        if ($name === '' || mb_strlen($name) > 80) $respond(false, 'Please enter a group name.');
        if ($members < 1)                          $respond(false, 'Members must be at least 1.');

        $cols = ['name' => $name, 'members' => $members];
        foreach (array_keys(EVENTS) as $k) {
            $on    = !empty($_POST["{$k}_on"]) ? 1 : 0;
            $count = $on ? max(0, min($members, (int)($_POST["{$k}_count"] ?? 0))) : 0;
            $cols["{$k}_on"]    = $on;
            $cols["{$k}_count"] = $count;
        }

        if ($id > 0) {
            $set = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($cols)));
            db()->prepare("UPDATE member_groups SET $set, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND user_id = :uid")
                ->execute($cols + ['id' => $id, 'uid' => $uid]);
            $respond(true, "“{$name}” updated");
        }
        $names = implode(', ', array_keys($cols));
        $binds = implode(', ', array_map(fn($c) => ":$c", array_keys($cols)));
        db()->prepare("INSERT INTO member_groups (user_id, $names) VALUES (:uid, $binds)")
            ->execute($cols + ['uid' => $uid]);
        $respond(true, "“{$name}” saved");
    }

    if ($action === 'delete') {
        db()->prepare('DELETE FROM member_groups WHERE id = ? AND user_id = ?')
            ->execute([(int)($_POST['id'] ?? 0), $uid]);
        flash('ok', 'Group deleted');
        redirect('dashboard.php');
    }
    redirect('dashboard.php');
}

/* ---------------- Data + card calculations ---------------- */
$st = db()->prepare('SELECT * FROM member_groups WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$st->execute([$uid]);
$groups = $st->fetchAll();

$totalCards   = count($groups);            // each member group = 1 card
$totalMembers = array_sum(array_column($groups, 'members'));
$stats = [];
foreach (array_keys(EVENTS) as $k) {
    $stats[$k] = [
        'cards'  => count(array_filter($groups, fn($g) => (int)$g["{$k}_on"] === 1)),
        'guests' => array_sum(array_map(fn($g) => (int)$g["{$k}_count"], $groups)),
    ];
}

$summary = "💌 Wedding Cards Summary\n\n"
         . "💳 Total Cards: $totalCards\n"
         . "👥 Total Members: $totalMembers\n\n";
foreach (EVENTS as $k => [$label, $emoji]) {
    $summary .= "$emoji $label: {$stats[$k]['cards']} cards · {$stats[$k]['guests']} guests\n";
}

page_head('Dashboard · ' . APP_NAME, 'app-page');
?>
<?= flash_html() ?>

<header class="topbar">
  <div class="topbar-left">
    <div class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></div>
    <div class="uname"><?= e($user['name']) ?></div>
  </div>
  <form method="post" action="logout.php">
    <?= csrf_field() ?>
    <button class="icon-btn" title="Logout" aria-label="Logout">🚪</button>
  </form>
</header>

<main class="app">
  <!-- Total cards -->
  <section class="hero">
    <div>
      <div class="hero-label">💌 Total Cards</div>
      <div class="hero-num" data-count="<?= $totalCards ?>"><?= $totalCards ?></div>
    </div>
    <div class="hero-side">
      <div><b><?= $totalMembers ?></b><small>👥 Members</small></div>
    </div>
    <div class="hero-note">1 member group = 1 card</div>
  </section>

  <!-- Per-function totals -->
  <section class="events-grid">
    <?php foreach (EVENTS as $k => [$label, $emoji, $cls]): ?>
      <article class="ev-tile <?= $cls ?>">
        <div class="ev-head"><span><?= $emoji ?></span><?= e($label) ?></div>
        <div class="ev-nums">
          <b><?= $stats[$k]['cards'] ?></b><small>cards</small>
          <b><?= $stats[$k]['guests'] ?></b><small>guests</small>
        </div>
      </article>
    <?php endforeach; ?>
  </section>

  <?php if (!$groups): ?>
    <section class="empty">
      <div class="empty-icon">🎊</div>
      <h2>No groups yet</h2>
      <p>Tap ➕ to add your first member group.</p>
      <button class="btn btn-primary" data-open-form>➕ Add Group</button>
    </section>
  <?php else: ?>
    <section class="toolbar">
      <label class="search">
        <span>🔍</span>
        <input type="search" id="search" placeholder="Search" autocomplete="off">
      </label>
      <div class="view-toggle">
        <button class="vt active" data-view="cards" aria-label="Card view" title="Cards">🗂️</button>
        <button class="vt" data-view="table" aria-label="Table view" title="Table">📑</button>
      </div>
      <button class="icon-btn sm" id="shareBtn" data-summary="<?= e($summary) ?>" title="Share" aria-label="Share summary">📤</button>
      <a class="icon-btn sm" href="export.php" title="Export CSV" aria-label="Export CSV">📄</a>
    </section>

    <!-- Card view -->
    <section class="group-list" id="view-cards">
      <?php foreach ($groups as $g):
          $json = ['id' => (int)$g['id'], 'name' => $g['name'], 'members' => (int)$g['members']];
          foreach (array_keys(EVENTS) as $k) {
              $json["{$k}_on"]    = (int)$g["{$k}_on"];
              $json["{$k}_count"] = (int)$g["{$k}_count"];
          } ?>
        <article class="group-card" data-name="<?= e(mb_strtolower($g['name'])) ?>">
          <div class="gc-top">
            <div class="gc-title">
              <h3><?= e($g['name']) ?></h3>
              <small>👥 <?= (int)$g['members'] ?></small>
            </div>
            <div class="gc-actions">
              <button class="icon-btn xs" data-edit='<?= e(json_encode($json)) ?>' aria-label="Edit">✏️</button>
              <form method="post" data-confirm="Delete “<?= e($g['name']) ?>”?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                <button class="icon-btn xs" aria-label="Delete">🗑️</button>
              </form>
            </div>
          </div>
          <div class="gc-events">
            <?php foreach (EVENTS as $k => [$label, $emoji, $cls]):
                $on = (int)$g["{$k}_on"] === 1; ?>
              <div class="ev-chip <?= $on ? $cls : 'off' ?>" title="<?= e($label) ?>">
                <span><?= $emoji ?> <?= e($label) ?></span>
                <b><?= $on ? 'Yes (' . (int)$g["{$k}_count"] . ')' : 'No' ?></b>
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

    <p class="no-results" id="noResults" hidden>No groups found</p>
  <?php endif; ?>
</main>

<button class="fab" data-open-form aria-label="Add group">➕</button>

<!-- Add / Edit group -->
<div class="sheet-backdrop" id="sheet" hidden <?= isset($_GET['add']) ? 'data-autoopen' : '' ?>>
  <form class="sheet" method="post" id="groupForm" novalidate>
    <div class="sheet-head">
      <h2 id="sheetTitle">New Group</h2>
      <button type="button" class="icon-btn xs" data-close-form aria-label="Close">✖️</button>
    </div>

    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" id="f_id" value="0">

    <label class="field">
      <span class="field-icon">🏷️</span>
      <input type="text" name="name" id="f_name" placeholder="Group name" maxlength="80" required enterkeyhint="done" autocomplete="off">
    </label>

    <div class="row">
      <div class="row-name"><span>👥</span>Members</div>
      <div class="stepper" data-stepper>
        <button type="button" data-step="-1" aria-label="Less">−</button>
        <input type="number" name="members" id="f_members" value="1" min="1" max="100000" inputmode="numeric" aria-label="Members">
        <button type="button" data-step="1" aria-label="More">+</button>
      </div>
    </div>

    <?php foreach (EVENTS as $k => [$label, $emoji, $cls]): ?>
      <div class="row ev-row <?= $cls ?>" data-event="<?= $k ?>">
        <label class="row-name ev-toggle">
          <span class="switch">
            <input type="checkbox" name="<?= $k ?>_on" value="1" id="f_<?= $k ?>_on">
            <span class="slider"></span>
          </span>
          <span><?= $emoji ?></span><?= e($label) ?>
        </label>
        <div class="stepper" data-stepper>
          <button type="button" data-step="-1" aria-label="Less">−</button>
          <input type="number" name="<?= $k ?>_count" id="f_<?= $k ?>_count" value="0" min="0" inputmode="numeric" aria-label="<?= e($label) ?> guests">
          <button type="button" data-step="1" aria-label="More">+</button>
        </div>
      </div>
    <?php endforeach; ?>

    <div class="form-msg" id="formMsg" role="status"></div>

    <div class="sheet-btns">
      <button class="btn btn-soft" type="submit" name="after" value="next" id="btnNext">➕ Save &amp; Next</button>
      <button class="btn btn-primary" type="submit" name="after" value="close" id="btnClose">✔️ Save &amp; Close</button>
    </div>
  </form>
</div>

<?php page_foot();
