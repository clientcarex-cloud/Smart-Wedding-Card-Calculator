<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$user = require_login();
$uid  = (int)$user['id'];
$own  = ensure_own_wedding($uid, $user['name']);

// Which list to open: ?w=ID → last opened → own list (or a joined list if own is still empty)
$default = $own;
$st = db()->prepare('SELECT COUNT(*) FROM member_groups WHERE wedding_id = ?');
$st->execute([$own]);
if (!(int)$st->fetchColumn()) {
    $st = db()->prepare('SELECT wedding_id FROM wedding_members WHERE user_id = ? AND wedding_id <> ? ORDER BY joined_at DESC LIMIT 1');
    $st->execute([$uid, $own]);
    $default = (int)($st->fetchColumn() ?: $own);
}
$wid = (int)($_GET['w'] ?? $_SESSION['wid'] ?? $default);
$w   = wedding_for($wid, $uid) ?? wedding_for($own, $uid);
$wid = (int)$w['id'];
$_SESSION['wid'] = $wid;

// All lists this user belongs to (for the switcher)
$st = db()->prepare('SELECT w.id, w.name, w.owner_id, m.role FROM wedding_members m JOIN weddings w ON w.id = m.wedding_id
                     WHERE m.user_id = ? ORDER BY (w.owner_id = ?) DESC, w.name');
$st->execute([$uid, $uid]);
$lists = $st->fetchAll();

$events = events_public(events_for($w));

$boot = [
    'wid'    => $wid,
    'me'     => ['id' => $uid, 'name' => $user['name']],
    'csrf'   => csrf_token(),
    'events' => $events,
    'categories' => categories_for($w),
];

page_head($w['name'] . ' · ' . APP_NAME, 'app-page');
?>
<?= flash_html() ?>

<header class="topbar">
  <button class="wsel" data-open="menu" aria-label="Open menu">
    <span class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span>
    <span class="wsel-text"><b id="wedName"><?= e($w['name']) ?></b><small id="wedRole"></small></span>
    <span class="caret">▾</span>
  </button>
  <span class="live-pill" id="livePill" hidden>🔴 LIVE <span id="liveWatch"></span></span>
  <button class="icon-btn" data-open="menu" aria-label="Menu">☰</button>
</header>

<div class="live-bar" id="liveBar" hidden>
  <span class="dot"></span>
  <span id="liveText"></span>
</div>

<main class="app">
  <div class="print-title" id="printTitle"></div>
  <section class="hero">
    <div>
      <div class="hero-label">💌 Total Cards</div>
      <div class="hero-num" id="sCards">0</div>
    </div>
    <div class="hero-side"><b id="sMembers">0</b><small>👥 Members</small></div>
    <div class="hero-note" id="sNote">1 member group = 1 card</div>
  </section>

  <section class="events-grid" id="evTiles"></section>

  <section class="toolbar">
    <label class="search">
      <span>🔍</span>
      <input type="search" id="search" placeholder="Search groups" autocomplete="off">
    </label>
    <select id="sort" class="sort" aria-label="Sort">
      <option value="cat">📂 Category</option>
      <option value="new">🆕 Newest</option>
      <option value="az">🔤 A–Z</option>
      <option value="big">👥 Biggest</option>
    </select>
  </section>

  <div class="filters cat-filters" id="catFilters"></div>
  <div class="filters" id="filters"></div>

  <div class="list-head">
    <span id="countText"></span>
    <span class="legend" id="legend"></span>
  </div>

  <div class="bulk-top" id="bulkTop" hidden>
    <button class="chip" id="selAll">☑️ Select all shown</button>
    <button class="chip" id="selNone">Clear</button>
  </div>

  <section class="glist" id="list"></section>
  <button class="btn btn-soft btn-block" id="more" hidden>Show more</button>

  <section class="table-wrap" id="tableView" hidden></section>

  <section class="empty" id="empty" hidden>
    <div class="empty-icon">🎊</div>
    <h2>No groups yet</h2>
    <p class="host-only">Add one by one, or paste your whole list at once.</p>
    <p class="viewer-only">The host hasn't added any groups yet. Changes will appear here live.</p>
    <div class="empty-btns host-only">
      <button class="btn btn-primary" data-add>➕ Add Group</button>
      <button class="btn btn-soft" data-open="bulk">📋 Paste List</button>
    </div>
  </section>
</main>

<!-- Action bar (buttons follow the permissions the owner gave) -->
<div class="dock" id="dock">
  <button class="dock-btn host-only" id="selectBtn">☑️<small>Select</small></button>
  <button class="dock-btn host-only" data-open="bulk">📋<small>Paste</small></button>
  <button class="fab host-only" data-add aria-label="Add group">➕</button>
  <button class="dock-btn host-only" data-open="invite">📲<small>Invite</small></button>
  <button class="dock-btn live-only" id="liveBtn">🔴<small>Go Live</small></button>
</div>

<!-- Selection action bar -->
<div class="selbar" id="selbar" hidden>
  <span id="selCount">0 selected</span>
  <button class="btn btn-soft" data-open="bulkEdit">🎉 Functions</button>
  <button class="btn btn-danger" id="selDelete">🗑️</button>
  <button class="icon-btn xs" id="selClose" aria-label="Done">✖️</button>
</div>

<!-- ============ Add / Edit group ============ -->
<div class="sheet-backdrop" data-sheet="group" hidden>
  <form class="sheet" id="groupForm" novalidate>
    <div class="sheet-head">
      <div class="rec-nav">
        <button type="button" class="nav-btn" id="gPrev" aria-label="Previous group" title="Previous">‹</button>
        <h2 id="gTitle">New Group</h2>
        <button type="button" class="nav-btn" id="gNextRec" aria-label="Next group" title="Next">›</button>
      </div>
      <div class="head-actions">
        <button type="button" class="icon-btn xs" id="gNew" aria-label="New group" title="New group" hidden>➕</button>
        <button type="button" class="icon-btn xs" id="gDelete" aria-label="Delete group" title="Delete" hidden>🗑️</button>
        <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
      </div>
    </div>
    <input type="hidden" id="f_id" value="0">
    <label class="field">
      <span class="field-icon">🏷️</span>
      <input type="text" id="f_name" placeholder="Group name" maxlength="80" required enterkeyhint="done" autocomplete="off">
    </label>
    <div class="dup" id="dupWarn" hidden>⚠️ A group with this name already exists</div>
    <div class="row">
      <div class="row-name"><span>👥</span>Members</div>
      <div class="stepper" data-stepper>
        <button type="button" data-step="-1" aria-label="Less">−</button>
        <input type="number" id="f_members" value="1" min="1" max="100000" inputmode="numeric" aria-label="Members">
        <button type="button" data-step="1" aria-label="More">+</button>
      </div>
    </div>
    <div class="row cards-row" id="cardsRow">
      <button type="button" class="row-name ev-name" id="cardsToggle" title="Tap: Card ↔ Online"><span>💌</span>Cards</button>
      <div class="stepper" data-stepper data-min="0" data-max="1000">
        <button type="button" data-step="-1" aria-label="Fewer cards">−</button>
        <input type="text" id="f_cards" value="1" inputmode="numeric" autocomplete="off" class="cards-val" aria-label="Cards for this group (0 = sent online)">
        <button type="button" data-step="1" aria-label="More cards">+</button>
      </div>
    </div>
    <div class="row cat-row">
      <div class="row-name"><span>📂</span>Category</div>
      <select id="f_cat" class="cat-sel" aria-label="Category"></select>
    </div>
    <div id="evRows"></div>
    <div class="form-msg" id="gMsg" role="status"></div>
    <div class="sheet-btns" id="gBtns">
      <button class="btn btn-soft" type="submit" value="close" id="btnClose">✔️ Save &amp; Close</button>
      <button class="btn btn-primary" type="submit" value="next" id="btnNext">Save &amp; Next ➜</button>
    </div>
    <div class="g-foot">
      <span class="muted small">Tap a function name: All ↔ No · Cards below 1 = 📱 Online</span>
    </div>
  </form>
</div>

<!-- ============ Live: the host's open Add / Edit popup, shown to watchers ============ -->
<div class="sheet-backdrop" data-sheet="liveDraft" hidden>
  <div class="sheet live-draft">
    <div class="sheet-head">
      <h2 id="ldTitle">🔴 Live</h2>
      <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
    </div>
    <div class="ld-sub" id="ldSub"></div>
    <div class="field ld-name"><span class="field-icon">🏷️</span><span id="ldName"></span></div>
    <div class="row" id="ldMembersRow"><div class="row-name"><span>👥</span>Members</div><b class="ld-val" id="ldMembers"></b></div>
    <div class="row" id="ldCardsRow"><div class="row-name"><span>💌</span>Cards</div><b class="ld-val" id="ldCards"></b></div>
    <div class="row" id="ldCatRow"><div class="row-name"><span>📂</span>Category</div><b class="ld-val" id="ldCat"></b></div>
    <div id="ldRows"></div>
    <p class="muted small center-text">Watching live · updates as they type</p>
  </div>
</div>

<!-- ============ Paste many / CSV import ============ -->
<div class="sheet-backdrop" data-sheet="bulk" hidden>
  <form class="sheet" id="bulkForm" novalidate>
    <div class="sheet-head">
      <h2>📋 Add Many Groups</h2>
      <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
    </div>
    <p class="hint">One group per line: <b>Name, Members</b><br>
      or full: <b>Name, Members, <span id="bulkCols">Manja, Sanchak, Shadi, Valima</span></b><br>
      <span class="muted">e.g. <code>Fahad Friends, 20, 0, 5, 10, 20</code> · use <code>no</code> or <code>-</code> for No</span></p>
    <textarea id="bulkText" rows="7" placeholder="Fahad Friends, 20&#10;Ayesha Family, 12&#10;Office Team, 35, no, 10, 35, 35"></textarea>
    <div class="bulk-row">
      <label class="chip file-chip">📄 Load CSV<input type="file" id="bulkFile" accept=".csv,.txt,text/csv,text/plain" hidden></label>
      <span class="muted" id="bulkCount">0 lines</span>
    </div>
    <div class="sub-lbl">When only Name, Members given — invite everyone to:</div>
    <div class="defaults" id="bulkDefaults"></div>
    <div class="sub-lbl">Put these groups in category:</div>
    <select id="bulkCat" class="cat-sel wide" aria-label="Category for pasted groups"></select>
    <div class="sub-lbl">If a name already exists:</div>
    <div class="seg" id="bulkExisting">
      <label><input type="radio" name="existing" value="update" checked><span>Update it</span></label>
      <label><input type="radio" name="existing" value="skip"><span>Skip it</span></label>
    </div>
    <div class="form-msg" id="bulkMsg" role="status"></div>
    <button class="btn btn-primary btn-block" type="submit" id="bulkSave">⬆️ Add Groups</button>
  </form>
</div>

<!-- ============ Bulk function change for selected ============ -->
<div class="sheet-backdrop" data-sheet="bulkEdit" hidden>
  <form class="sheet" id="bulkEditForm">
    <div class="sheet-head">
      <h2 id="beTitle">Change functions</h2>
      <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
    </div>
    <div class="row cat-row">
      <div class="row-name"><span>📂</span>Category</div>
      <select id="beCat" class="cat-sel" aria-label="Category"></select>
    </div>
    <div id="beRows"></div>
    <div class="form-msg" id="beMsg" role="status"></div>
    <button class="btn btn-primary btn-block" type="submit">✔️ Apply</button>
  </form>
</div>

<!-- ============ Invite (QR) ============ -->
<div class="sheet-backdrop" data-sheet="invite" hidden>
  <div class="sheet center">
    <div class="sheet-head">
      <h2>📲 Invite Members</h2>
      <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
    </div>
    <p class="hint">Ask them to scan with their phone camera. They login or register, then join <b id="invName"></b> automatically.</p>
    <div class="qr-box"><div id="qr"></div></div>
    <div class="inv-link" id="invLink"></div>
    <div class="sheet-btns">
      <button class="btn btn-soft" id="invCopy">📋 Copy Link</button>
      <button class="btn btn-primary" id="invShare">📤 Share</button>
    </div>
    <p class="muted small">New members join as 👀 viewers. Give them permissions from ☰ Menu → Members.</p>
    <button class="link-btn owner-only" id="invReset">🔄 Reset QR (old QR stops working)</button>
  </div>
</div>

<!-- ============ Members ============ -->
<div class="sheet-backdrop" data-sheet="members" hidden>
  <div class="sheet">
    <div class="sheet-head">
      <h2 id="mTitle">👥 Members</h2>
      <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
    </div>
    <div class="mlist" id="mlist"></div>
    <p class="muted small owner-only">Tap to allow or stop: ✏️ Add / Edit groups · 🖨️ Print &amp; export · 🔴 Go live. Everyone can watch changes live.</p>
    <p class="muted small not-owner">The owner decides who can ✏️ add / edit, 🖨️ print and 🔴 go live. Everyone can watch changes live.</p>
  </div>
</div>

<!-- ============ Functions (built-in + custom) ============ -->
<div class="sheet-backdrop" data-sheet="functions" hidden>
  <form class="sheet" id="fnForm" novalidate>
    <div class="sheet-head">
      <h2>🎉 Functions</h2>
      <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
    </div>
    <div class="fn-list" id="fnList"></div>
    <div class="sub-lbl">Add a new function</div>
    <div class="fn-add">
      <input type="text" id="fnEmoji" class="fn-emoji" value="🎉" maxlength="8" aria-label="Icon (emoji)" autocomplete="off">
      <input type="text" id="fnLabel" class="fn-label" placeholder="e.g. Mehndi, Haldi, Reception" maxlength="24" autocomplete="off" enterkeyhint="done">
      <button class="btn btn-primary" type="submit">➕ Add</button>
    </div>
    <div class="form-msg" id="fnMsg" role="status"></div>
    <p class="muted small">New functions appear for everyone on this list: in the add / edit popup, totals, filters, print and CSV.</p>
  </form>
</div>

<!-- ============ Categories (drag ⠿ to reorder) ============ -->
<div class="sheet-backdrop" data-sheet="categories" hidden>
  <form class="sheet" id="catForm" novalidate>
    <div class="sheet-head">
      <h2>📂 Categories</h2>
      <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
    </div>
    <p class="muted small">Drag <b>⠿</b> to change the order. Deleting a category keeps its groups (they move to “No category”).</p>
    <div class="fn-list" id="catList"></div>
    <div class="sub-lbl">Add a new category</div>
    <div class="fn-add">
      <input type="text" id="catEmoji" class="fn-emoji" value="📂" maxlength="8" aria-label="Icon (emoji)" autocomplete="off">
      <input type="text" id="catLabel" class="fn-label" placeholder="e.g. Office, Neighbours" maxlength="30" autocomplete="off" enterkeyhint="done">
      <button class="btn btn-primary" type="submit">➕ Add</button>
    </div>
    <div class="form-msg" id="catMsg" role="status"></div>
  </form>
</div>

<!-- ============ Print: choose a design ============ -->
<div class="sheet-backdrop" data-sheet="print" hidden>
  <div class="sheet">
    <div class="sheet-head">
      <h2>🖨️ Print</h2>
      <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
    </div>
    <button class="print-opt" data-print="default">
      <span class="po-icon">🎨</span>
      <span><b>Default</b><small>Total cards, function cards and the full table, in colour</small></span>
    </button>
    <button class="print-opt" data-print="table">
      <span class="po-icon">📊</span>
      <span><b>Table only</b><small>Minimal, like Excel — every group with all numbers and a total row</small></span>
    </button>
  </div>
</div>

<!-- ============ Menu ============ -->
<div class="sheet-backdrop" data-sheet="menu" hidden>
  <div class="sheet">
    <div class="sheet-head">
      <h2>☰ Menu</h2>
      <button type="button" class="icon-btn xs" data-close aria-label="Close">✖️</button>
    </div>
    <div class="sub-lbl">My lists</div>
    <div class="lists">
      <?php foreach ($lists as $l):
          $role = (int)$l['owner_id'] === $uid ? '👑 Owner' : ($l['role'] === 'host' ? '⭐ Host' : '👀 Viewer'); ?>
        <a class="list-item <?= (int)$l['id'] === $wid ? 'active' : '' ?>" href="dashboard.php?w=<?= (int)$l['id'] ?>">
          <span>💌</span><b><?= e($l['name']) ?></b><small><?= $role ?></small>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="menu-grid">
      <button class="menu-btn host-only" data-open="invite">📲<span>Invite (QR)</span></button>
      <button class="menu-btn" data-open="members">👥<span id="membersBtnText">Members</span></button>
      <button class="menu-btn" id="viewToggle">📑<span>Table view</span></button>
      <button class="menu-btn" id="shareBtn">📤<span>Share summary</span></button>
      <a class="menu-btn print-only" href="export.php?w=<?= $wid ?>">📄<span>Export CSV</span></a>
      <button class="menu-btn print-only" data-open="print">🖨️<span>Print</span></button>
      <button class="menu-btn host-only" data-open="functions">🎉<span>Functions</span></button>
      <button class="menu-btn host-only" data-open="categories">📂<span>Categories</span></button>
      <button class="menu-btn owner-only" id="renameBtn">✏️<span>Rename list</span></button>
      <button class="menu-btn not-owner" id="leaveBtn">🚪<span>Leave list</span></button>
    </div>
    <div class="sub-lbl">Cards &amp; invites</div>
    <div class="menu-grid">
      <a class="menu-btn" href="shop.php">🛍️<span>Shop printed cards</span></a>
      <a class="menu-btn" href="einvite.php">💌<span>Free e-invite</span></a>
      <a class="menu-btn" href="orders.php">📦<span>My orders</span></a>
      <?php if (is_admin($user)): ?><a class="menu-btn" href="admin.php">🛡️<span>Super Admin</span></a><?php endif; ?>
    </div>
    <form method="post" action="logout.php" class="logout">
      <?= csrf_field() ?>
      <button class="btn btn-soft btn-block">🔓 Logout (<?= e($user['name']) ?>)</button>
    </form>
  </div>
</div>

<div class="toast-live" id="toast" hidden></div>

<script>window.BOOT = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="assets/dashboard.js?v=11"></script>
</body>
</html>
