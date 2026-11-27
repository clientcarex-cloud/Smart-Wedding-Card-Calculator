/* Smart Wedding Cards Calculator — live dashboard */
(function () {
  'use strict';
  const B = window.BOOT;
  let EV = B.events;                         // [{key,label,emoji,cls,custom}] — built-in + this list's own
  // A function counts the group's cards only when at least 1 guest is invited (0 = no card needed)
  const inv = (g, k) => !!g[k + '_on'] && g[k + '_count'] > 0;
  const cardsOf = g => Math.max(0, g.cards == null ? 1 : g.cards | 0);   // printed cards one group needs (0 = sent online)
  const isOnline = g => cardsOf(g) === 0;
  let CATS = B.categories || [];             // [{k,l,e}] in the list's order
  const catOf = g => (g.cat && CATS.some(c => c.k === g.cat) ? g.cat : '');
  const catIdx = k => { const i = CATS.findIndex(c => c.k === k); return i < 0 ? 1e6 : i; };
  const catLabel = k => { const c = CATS.find(x => x.k === k); return c ? `${c.e} ${c.l}` : '📭 No category'; };
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
  const store = {
    get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} },
  };

  /* ---------------- State ---------------- */
  const S = { v: 0, loaded: false, wedding: null, groups: [], members: [], live: null, watching: 0, action: '' };
  let prevU = new Map();
  let filter = 'all', catF = 'all', sortBy = store.get('swcc-sort') || 'cat', query = '', limit = 200;
  let dragging = false;
  let view = store.get('swcc-view2') || 'list';
  let selectMode = false;
  const sel = new Set();
  const canEdit = () => !!(S.wedding && S.wedding.can_edit);
  const canPrint = () => !!(S.wedding && S.wedding.can_print);
  const canLive = () => !!(S.wedding && S.wedding.can_live);
  const isOwner = () => !!(S.wedding && S.wedding.is_owner);
  const liveMine = () => !!(S.live && S.live.by === B.me.id);

  /* ---------------- Toast ---------------- */
  let toastT;
  function toast(msg) {
    const t = $('#toast');
    t.textContent = msg; t.hidden = false;
    t.classList.remove('show'); void t.offsetWidth; t.classList.add('show');
    clearTimeout(toastT); toastT = setTimeout(() => { t.hidden = true; }, 2600);
  }

  /* ---------------- API ---------------- */
  async function api(action, body) {
    try {
      const r = await fetch(`api.php?a=${action}&w=${B.wid}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF': B.csrf },
        body: JSON.stringify(body || {}),
      });
      if (r.status === 401) { location.href = 'index.php'; return { ok: false }; }
      const d = await r.json();
      if (d.ok) setTimeout(sync, 50);
      return d;
    } catch (e) { return { ok: false, msg: 'No connection. Please try again.' }; }
  }

  /* ---------------- Live sync (polling) ---------------- */
  let syncing = false, timer = null;
  async function sync() {
    if (syncing) return;
    syncing = true;
    try {
      const r = await fetch(`api.php?a=sync&w=${B.wid}&v=${S.v}`, { cache: 'no-store' });
      if (r.status === 401) { location.href = 'index.php'; return; }
      if (r.status === 403) { toast('You are no longer a member of this list'); setTimeout(() => (location.href = 'dashboard.php?w=0'), 1500); return; }
      const d = await r.json();
      document.body.classList.remove('offline');
      applyLight(d);
      if (!d.same) applyFull(d);
    } catch (e) {
      document.body.classList.add('offline');
    } finally {
      syncing = false;
      schedule();
    }
  }
  function schedule() {
    clearTimeout(timer);
    if (document.hidden) return;
    timer = setTimeout(sync, S.live ? (S.live.draft ? 1000 : 1500) : 4000);
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) sync(); });

  function applyLight(d) {
    const actionChanged = S.loaded && d.action && d.action !== S.action;
    S.live = d.live; S.watching = d.watching;
    if (actionChanged && !d.action.includes(B.me.name)) toast(d.action);
    S.action = d.action;
    S.v = d.v;
    renderLive();
    renderLiveDraft();
  }

  function applyFull(d) {
    const first = !S.loaded;
    S.wedding = d.wedding; S.groups = d.groups; S.members = d.members;
    if (d.events && JSON.stringify(d.events) !== JSON.stringify(EV)) {
      EV = d.events;
      const fk = filter.replace(/^no_/, '');
      if (filter !== 'all' && !EV.some(e => e.key === fk)) filter = 'all';
      buildEvUI();
    }
    if (d.categories && JSON.stringify(d.categories) !== JSON.stringify(CATS)) {
      CATS = d.categories;
      if (catF !== 'all' && catF !== '_none' && !CATS.some(c => c.k === catF)) catF = 'all';
      buildCatUI();
    }
    const changed = new Set();
    if (!first) d.groups.forEach(g => { if (prevU.get(g.id) !== g.u) changed.add(g.id); });
    prevU = new Map(d.groups.map(g => [g.id, g.u]));
    S.loaded = true;
    // drop selections of deleted groups
    for (const id of sel) if (!prevU.has(id)) sel.delete(id);

    document.body.classList.toggle('can-edit', canEdit());
    document.body.classList.toggle('is-owner', isOwner());
    document.body.classList.toggle('can-print', canPrint());
    document.body.classList.toggle('can-live', canLive());
    $('#membersBtnText').textContent = isOwner() ? 'Members & Permissions' : 'Members';
    $('#mTitle').textContent = isOwner() ? '👥 Members & Permissions' : '👥 Members';
    $('#wedName').textContent = S.wedding.name;
    $('#wedRole').textContent = isOwner() ? '👑 Owner' : canEdit() ? '⭐ Host' : '👀 Viewer';
    document.title = S.wedding.name + ' · Wedding Cards';
    if (!canEdit() && selectMode) setSelectMode(false);

    renderStats(); renderCatFilters(); renderFilters(); renderList(changed); renderMembers(); renderLive();
    if (!$('[data-sheet="categories"]').hidden) renderCatList();
    if (!$('[data-sheet="invite"]').hidden) renderInvite();
  }

  /* ---------------- Live UI ---------------- */
  function renderLive() {
    const pill = $('#livePill'), bar = $('#liveBar');
    const watching = S.watching > 1 ? `👀 ${S.watching}` : '';
    pill.hidden = !S.live;
    $('#liveWatch').textContent = watching;
    if (S.live) {
      const who = liveMine() ? 'You are live' : `<b>${esc(S.live.name)}</b> is live`;
      const dr = S.live.draft;
      const doing = dr ? ` · ✏️ ${dr.id ? 'editing' : 'adding'} <i>${esc(dr.name || 'a group')}</i>`
        : S.action && !S.action.startsWith('🔴') ? ` · <i>${esc(S.action)}</i>` : '';
      $('#liveText').innerHTML = `${who}${S.watching > 1 ? ` · ${S.watching} watching` : ''}${doing}`;
      bar.hidden = false;
    } else bar.hidden = true;
    const lb = $('#liveBtn');
    if (lb) {
      lb.classList.toggle('on', liveMine());
      lb.querySelector('small').textContent = liveMine() ? 'End Live' : 'Go Live';
    }
    document.body.classList.toggle('is-live', !!S.live);
  }

  $('#liveBtn').addEventListener('click', async () => {
    const goingLive = !liveMine();
    if (goingLive && S.live && !confirm(`${S.live.name} is live now. Take over the live?`)) return;
    const d = await api('live', { on: goingLive });
    toast(d.msg || (d.ok ? '' : 'Could not change live'));
  });

  /* ---------------- Stats ---------------- */
  function stats(arr) {
    arr = arr || S.groups;
    const s = { cards: 0, groups: arr.length, members: 0, online: 0 };
    EV.forEach(e => (s[e.key] = { cards: 0, guests: 0 }));
    for (const g of arr) {
      s.members += g.members;
      s.cards += cardsOf(g);
      if (isOnline(g)) s.online++;
      for (const e of EV) if (g[e.key + '_on']) { s[e.key].guests += g[e.key + '_count']; if (inv(g, e.key)) s[e.key].cards += cardsOf(g); }
    }
    return s;
  }
  function renderStats() {
    const s = stats();
    $('#sCards').textContent = s.cards;
    $('#sMembers').textContent = s.members;
    const extra = S.groups.some(g => cardsOf(g) > 1);
    $('#sNote').textContent = !s.online && !extra ? '1 member group = 1 card'
      : `${s.groups} member group${s.groups === 1 ? '' : 's'}${extra ? ' · some need more cards' : ''}${s.online ? ` · 📱 ${s.online} sent online (no card)` : ''}`;
    $('#evTiles').innerHTML = EV.map(e => `
      <article class="ev-tile ${e.cls}">
        <div class="ev-head"><span>${e.emoji}</span>${esc(e.label)}</div>
        <div class="ev-nums"><b>${s[e.key].cards}</b><small>cards</small><b>${s[e.key].guests}</b><small>guests</small></div>
      </article>`).join('');
  }

  /* ---------------- Filters / sort / search ---------------- */
  function renderFilters() {
    const s = stats();
    const chips = [`<button class="chip ${filter === 'all' ? 'active' : ''}" data-f="all">All ${S.groups.length}</button>`]
      .concat(EV.map(e => `<button class="chip ${e.cls} ${filter === e.key ? 'active' : ''}" data-f="${e.key}">${e.emoji} ${s[e.key].cards}</button>`))
      .concat(EV.map(e => `<button class="chip ${filter === 'no_' + e.key ? 'active' : ''}" data-f="no_${e.key}" title="Not invited to ${esc(e.label)}">🚫${e.emoji}</button>`));
    $('#filters').innerHTML = chips.join('');
  }
  $('#filters').addEventListener('click', e => {
    const b = e.target.closest('[data-f]');
    if (!b) return;
    filter = filter === b.dataset.f ? 'all' : b.dataset.f;
    limit = 200; renderFilters(); renderList();
  });

  let qT;
  $('#search').addEventListener('input', e => {
    clearTimeout(qT);
    qT = setTimeout(() => { query = e.target.value.trim().toLowerCase(); limit = 200; renderList(); }, 120);
  });
  $('#sort').value = sortBy;
  $('#sort').addEventListener('change', e => { sortBy = e.target.value; store.set('swcc-sort', sortBy); renderList(); });

  function visibleGroups() {
    let arr = S.groups;
    if (query) arr = arr.filter(g => g.name.toLowerCase().includes(query));
    if (catF !== 'all') arr = arr.filter(g => catOf(g) === (catF === '_none' ? '' : catF));
    if (filter !== 'all') {
      const not = filter.startsWith('no_'), k = not ? filter.slice(3) : filter;
      arr = arr.filter(g => not ? !inv(g, k) : inv(g, k));
    }
    arr = arr.slice();
    if (sortBy === 'cat') arr.sort((a, b) => catIdx(catOf(a)) - catIdx(catOf(b)) || a.pos - b.pos || a.id - b.id);
    else if (sortBy === 'az') arr.sort((a, b) => a.name.localeCompare(b.name));
    else if (sortBy === 'big') arr.sort((a, b) => b.members - a.members || a.name.localeCompare(b.name));
    else arr.sort((a, b) => b.id - a.id);
    return arr;
  }

  /* ---------------- List (fast for 500+) ---------------- */

  function rowHtml(g, flash, drag) {
    const badges = EV.map(e => g[e.key + '_on']
      ? `<span class="b ${e.cls}" title="${esc(e.label)}: Yes (${g[e.key + '_count']})">${g[e.key + '_count']}</span>`
      : `<span class="b off" title="${esc(e.label)}: No">–</span>`).join('');
    return `<div class="grow${sel.has(g.id) ? ' sel' : ''}${flash ? ' flash' : ''}" data-id="${g.id}">
      ${drag ? '<span class="drag" data-drag title="Drag to move" aria-label="Drag to move">⠿</span>' : ''}<span class="ck"></span>
      <div class="g-main"><b>${esc(g.name)}</b><small>👥 ${g.members}${isOnline(g) ? ' · 📱 Online' : cardsOf(g) > 1 ? ` · 💌 ${cardsOf(g)}` : ''}</small></div>
      <div class="g-ev">${badges}</div>
    </div>`;
  }

  /** Drag & drop needs the whole list in category order (no search / filter / select). */
  const dragOK = () => sortBy === 'cat' && canEdit() && filter === 'all' && catF === 'all' && !query && !selectMode;

  let pendingRender = false;
  function renderList(changed) {
    if (dragging) { pendingRender = true; return; }   // a live update waits until the drop
    const arr = visibleGroups();
    const total = S.groups.length;
    $('#empty').hidden = total > 0;
    $('.list-head').hidden = total === 0;
    $('#countText').textContent = arr.length === total ? `${total} group${total === 1 ? '' : 's'}` : `${arr.length} of ${total} groups`;

    const tableOn = view === 'table';
    $('#list').hidden = tableOn;
    $('#tableView').hidden = !tableOn || total === 0;
    $('#viewToggle span').textContent = tableOn ? 'List view' : 'Table view';

    if (tableOn) { renderTable(arr); $('#more').hidden = true; return; }
    const drag = dragOK();
    const shown = drag ? arr : arr.slice(0, limit);
    const flash = g => changed && changed.has(g.id);
    let html;
    if (sortBy === 'cat' && total) {
      // one section per category (in the list's order), groups without a category last
      html = CATS.map(c => c.k).concat(['']).map(k => {
        const items = shown.filter(g => catOf(g) === k);
        if (!items.length && (!drag || k === '')) return '';
        const mem = items.reduce((t, g) => t + g.members, 0);
        return `<div class="cat-head" data-cat="${k}"><b>${esc(catLabel(k))}</b><small>${items.length} group${items.length === 1 ? '' : 's'} · 👥 ${mem}</small></div>`
          + (items.length ? items.map(g => rowHtml(g, flash(g), drag)).join('') : '<div class="cat-empty">Drag groups here</div>');
      }).join('');
    } else html = shown.map(g => rowHtml(g, flash(g), false)).join('');
    $('#list').innerHTML = html
      + (total && !arr.length ? '<p class="no-results">No groups found</p>' : '')
      + (arr.length ? totalRowsHtml(arr) : '');
    $('#list').classList.toggle('can-drag', drag);
    $('#more').hidden = shown.length >= arr.length;
    $('#more').textContent = `Show more (${arr.length - limit} left)`;
  }
  $('#more').addEventListener('click', () => { limit += 300; renderList(); });

  /** Total rows under the list: guests per function, then cards per function (of the groups shown). */
  function totalRowsHtml(arr) {
    const s = stats(arr), all = arr.length === S.groups.length;
    return `<div class="grow gtotal">
        <span class="ck"></span>
        <div class="g-main"><b>${all ? 'Total' : 'Total (shown)'} guests</b><small>👥 ${s.members} members</small></div>
        <div class="g-ev">${EV.map(e => `<span class="b tot ${e.cls}" title="${esc(e.label)}: ${s[e.key].guests} guests">${s[e.key].guests}</span>`).join('')}</div>
      </div>
      <div class="grow gtotal gtotal-cards">
        <span class="ck"></span>
        <div class="g-main"><b>💌 ${all ? 'Total' : 'Total (shown)'} cards</b><small>${s.cards} card${s.cards === 1 ? '' : 's'} · ${s.groups} group${s.groups === 1 ? '' : 's'}${s.online ? ` · 📱 ${s.online} online` : ''} · 0 guests = no card</small></div>
        <div class="g-ev">${EV.map(e => `<span class="b tot-c" title="${esc(e.label)}: ${s[e.key].cards} cards">${s[e.key].cards}</span>`).join('')}</div>
      </div>`;
  }

  /** mode 'table' = minimal Excel-like (numbers only, serial no.) used for the table-only print. */
  function renderTable(arr, mode) {
    const s = stats(arr), x = mode === 'table', grouped = sortBy === 'cat', colCat = !grouped && CATS.length > 0;
    const ncol = 3 + EV.length + (x ? 1 : 0) + (colCat ? 1 : 0);
    let lastCat = null;
    const sect = g => {
      if (!grouped || catOf(g) === lastCat) return '';
      lastCat = catOf(g);
      const items = arr.filter(y => catOf(y) === lastCat);
      return `<tr class="cat-tr"><td colspan="${ncol}">${esc(catLabel(lastCat))} <small>· ${items.length} group${items.length === 1 ? '' : 's'} · ${items.reduce((t, y) => t + y.members, 0)} members</small></td></tr>`;
    };
    // Yes (0) = invited but no guests → no card, shown grey like "No"
    const cell = (g, k) => x ? (g[k + '_on'] ? `<td class="num${g[k + '_count'] ? '' : ' zero'}">${g[k + '_count']}</td>` : '<td class="num no">–</td>')
      : g[k + '_on'] ? `<td class="yes${g[k + '_count'] ? '' : ' zero'}">Yes (${g[k + '_count']})</td>` : '<td class="no">No</td>';
    $('#tableView').innerHTML = `<table class="gtable${x ? ' xls' : ''}${EV.length > 6 ? ' many' : ''}"><thead><tr>${x ? '<th class="num">#</th>' : ''}${colCat ? '<th>Category</th>' : ''}<th>Member Group Name</th><th${x ? ' class="num"' : ''}>Members</th><th class="num">Cards</th>${EV.map(e => `<th${x ? ' class="num"' : ''}>${x ? '' : e.emoji + ' '}${esc(e.label)}</th>`).join('')}</tr></thead>
      <tbody>${arr.map((g, i) => `${sect(g)}<tr data-id="${g.id}">${x ? `<td class="num">${i + 1}</td>` : ''}${colCat ? `<td>${esc(catOf(g) ? catLabel(catOf(g)) : '–')}</td>` : ''}<td><b>${esc(g.name)}</b></td><td${x ? ' class="num"' : ''}>${g.members}</td><td class="num">${isOnline(g) ? '📱 Online' : cardsOf(g)}</td>${EV.map(e => cell(g, e.key)).join('')}</tr>`).join('')}</tbody>
      <tfoot>${x
        ? `<tr><td></td>${colCat ? '<td></td>' : ''}<td>Total guests</td><td class="num">${s.members}</td><td></td>${EV.map(e => `<td class="num">${s[e.key].guests}</td>`).join('')}</tr>
           <tr><td></td>${colCat ? '<td></td>' : ''}<td>Total cards (${s.groups} groups${s.online ? `, ${s.online} online` : ''})</td><td></td><td class="num">${s.cards}</td>${EV.map(e => `<td class="num">${s[e.key].cards}</td>`).join('')}</tr>`
        : `<tr>${colCat ? '<td></td>' : ''}<td>💳 ${s.cards} Cards${s.online ? `<br><small>📱 ${s.online} online</small>` : ''}</td><td>${s.members}</td><td class="num">${s.cards}</td>${EV.map(e => `<td>${s[e.key].cards} cards<br><small>${s[e.key].guests} guests</small></td>`).join('')}</tr>`}</tfoot></table>`;
  }

  $('#viewToggle').addEventListener('click', () => {
    view = view === 'table' ? 'list' : 'table';
    store.set('swcc-view2', view);
    closeSheet('menu'); renderList();
  });

  function groupById(id) { return S.groups.find(g => g.id === id); }

  function onRowTap(e) {
    if (e.target.closest('[data-drag]')) return;
    const row = e.target.closest('[data-id]');
    if (!row) return;
    const id = +row.dataset.id;
    if (selectMode) { sel.has(id) ? sel.delete(id) : sel.add(id); row.classList.toggle('sel'); updateSelbar(); return; }
    if (canEdit()) openGroup(groupById(id));
  }
  $('#list').addEventListener('click', onRowTap);
  $('#tableView').addEventListener('click', onRowTap);

  /* ---------------- Selection mode ---------------- */
  function setSelectMode(on) {
    selectMode = on;
    if (!on) sel.clear();
    document.body.classList.toggle('selecting', on);
    $('#bulkTop').hidden = !on; $('#selbar').hidden = !on;
    if (on && view === 'table') { view = 'list'; }
    renderList(); updateSelbar();
  }
  function updateSelbar() { $('#selCount').textContent = `${sel.size} selected`; }
  $('#selectBtn').addEventListener('click', () => setSelectMode(!selectMode));
  $('#selClose').addEventListener('click', () => setSelectMode(false));
  $('#selAll').addEventListener('click', () => { visibleGroups().forEach(g => sel.add(g.id)); renderList(); updateSelbar(); });
  $('#selNone').addEventListener('click', () => { sel.clear(); renderList(); updateSelbar(); });
  $('#selDelete').addEventListener('click', async () => {
    if (!sel.size) return toast('Select some groups first');
    if (!confirm(`Delete ${sel.size} group(s)? This cannot be undone.`)) return;
    const d = await api('delete', { ids: [...sel] });
    toast(d.msg); if (d.ok) setSelectMode(false);
  });

  /* ---------------- Sheets ---------------- */
  function openSheet(name) {
    $$('.sheet-backdrop').forEach(s => { if (s.dataset.sheet !== name) s.hidden = true; });
    const el = $(`[data-sheet="${name}"]`);
    el.hidden = false;
    document.body.style.overflow = 'hidden';
    if (name === 'invite') renderInvite();
    if (name === 'members') renderMembers();
    if (name === 'bulkEdit') prepareBulkEdit();
    if (name === 'bulk') { updateBulkCount(); if (catF !== 'all') $('#bulkCat').value = catF === '_none' ? '' : catF; }
    if (name === 'categories') renderCatList();
    pushDraft(true);
  }
  function closeSheet(name) {
    const el = name ? $(`[data-sheet="${name}"]`) : null;
    const ld = $('[data-sheet="liveDraft"]'), ldWasOpen = !ld.hidden;
    (el ? [el] : $$('.sheet-backdrop')).forEach(s => (s.hidden = true));
    if ($$('.sheet-backdrop').every(s => s.hidden)) document.body.style.overflow = '';
    if (ldWasOpen && ld.hidden) ldDismissed = true;   // watcher closed the live popup: wait for the next one
    pushDraft(true);
  }
  document.addEventListener('click', e => {
    const o = e.target.closest('[data-open]');
    if (o) { e.preventDefault(); openSheet(o.dataset.open); return; }
    const c = e.target.closest('[data-close]');
    if (c) { closeSheet(c.closest('.sheet-backdrop').dataset.sheet); return; }
    if (e.target.classList.contains('sheet-backdrop')) closeSheet(e.target.dataset.sheet);
    if (e.target.closest('[data-add]')) openGroup(null);
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSheet(); });

  /* ---------------- Add / Edit group (one popup, ‹ › to move between records) ---------------- */
  const gForm = $('#groupForm');
  const fName = $('#f_name'), fMembers = $('#f_members'), fCards = $('#f_cards');
  const canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  let lastMembers = 1;
  let snapshot = '';            // form state when loaded → detects unsaved changes
  let busy = false;
  const evState = {};           // key → { on, count }

  // Each function: name (tap = All ↔ No) and a smart counter: No < 0 < 1 … members
  function buildEvRows() {
    $('#evRows').innerHTML = EV.map(e => `
    <div class="row ev-row ${e.cls}" data-event="${e.key}">
      <button type="button" class="row-name ev-name" data-ev-toggle="${e.key}" title="Tap: All ↔ No"><span>${esc(e.emoji)}</span>${esc(e.label)}</button>
      <div class="stepper">
        <button type="button" data-ev-step="-1" aria-label="Less">−</button>
        <input type="text" inputmode="numeric" autocomplete="off" class="ev-val" id="f_${e.key}" data-ev-input="${e.key}" aria-label="${esc(e.label)} guests">
        <button type="button" data-ev-step="1" aria-label="More">+</button>
      </div>
    </div>`).join('');
    EV.forEach(e => { if (!evState[e.key]) evState[e.key] = { on: false, count: 0 }; renderEv(e.key); });
  }

  const members = () => Math.max(1, parseInt(fMembers.value, 10) || 1);
  // Cards: 1…1000 printed, 0 = invitation sent online (shown as "Online")
  const cards = () => {
    const v = fCards.value.trim(), n = parseInt(v, 10);
    return isNaN(n) ? (/^(o|no|0)/i.test(v) ? 0 : 1) : clamp(n, 0, 1000);
  };
  function showCards() {
    const n = cards();
    fCards.value = n ? n : 'Online';
    $('#cardsRow').classList.toggle('is-off', !n);
  }
  const gMsg = (t, type) => { const m = $('#gMsg'); m.textContent = t || ''; m.className = 'form-msg ' + (type || ''); };
  const curId = () => +$('#f_id').value;

  function renderEv(k) {
    const st = evState[k], input = $(`#f_${k}`);
    if (document.activeElement !== input || !st.on) input.value = st.on ? st.count : 'No';
    $(`.ev-row[data-event="${k}"]`).classList.toggle('is-off', !st.on);
  }
  function setEv(k, on, count) {
    evState[k] = { on: !!on, count: on ? clamp(count | 0, 0, members()) : 0 };
    renderEv(k);
  }

  // Remember which functions the last saved group had, so the next new group starts the same way
  function lastPattern() {
    try { return JSON.parse(store.get('swcc-pattern')) || {}; } catch (e) { return {}; }
  }

  function formData() {
    const d = { id: curId(), name: fName.value.trim(), members: members(), cards: cards(), cat: $('#f_cat').value };
    EV.forEach(e => { d[e.key + '_on'] = evState[e.key].on ? 1 : 0; d[e.key + '_count'] = evState[e.key].count; });
    return d;
  }
  const isDirty = () => JSON.stringify(formData()) !== snapshot;

  function fillGroup(g) {
    $('#f_id').value = g ? g.id : 0;
    fName.value = g ? g.name : '';
    fMembers.value = lastMembers = g ? g.members : 1;
    fCards.value = g ? cardsOf(g) : 1;
    showCards();
    // new group: the category being viewed, else the one used last
    const lastCat = store.get('swcc-cat') || '';
    $('#f_cat').value = g ? catOf(g) : catF !== 'all' && catF !== '_none' ? catF : CATS.some(c => c.k === lastCat) ? lastCat : '';
    const pat = lastPattern();
    EV.forEach(e => {
      if (g) setEv(e.key, g[e.key + '_on'], g[e.key + '_count']);
      else setEv(e.key, pat[e.key] !== false, members());   // new group: everyone, unless last group had No
    });
    snapshot = JSON.stringify(formData());
    checkDup();
    updateHead();
    pushDraft(true);
  }

  function order() { return visibleGroups().map(g => g.id); }

  function updateHead() {
    const id = curId(), ids = order(), i = ids.indexOf(id);
    $('#gTitle').textContent = id ? `Edit · ${i + 1} / ${ids.length}` : 'New Group';
    $('#gDelete').hidden = !id;
    $('#gNew').hidden = !id;
    $('#gPrev').disabled = $('#gNextRec').disabled = !ids.length;
  }

  function openGroup(g) {
    if (!canEdit()) return;
    fillGroup(g); gMsg('');
    openSheet('group');
    if (canHover && !g) setTimeout(() => fName.focus(), 150);
  }

  function checkDup() {
    const n = fName.value.trim().toLowerCase(), id = curId();
    $('#dupWarn').hidden = !n || !S.groups.some(g => g.id !== id && g.name.toLowerCase() === n);
  }
  fName.addEventListener('input', checkDup);
  fName.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); fName.blur(); } });

  // Members stepper
  $$('[data-stepper]').forEach(st => {
    const input = st.querySelector('input');
    st.querySelectorAll('[data-step]').forEach(btn => btn.addEventListener('click', () => {
      input.value = clamp((parseInt(input.value, 10) || 0) + +btn.dataset.step, +(st.dataset.min || 1), +(st.dataset.max || 100000));
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }));
  });
  fMembers.addEventListener('input', () => {
    const m = members();
    // functions that had "everyone" follow the new member count; others are capped
    EV.forEach(e => { const s = evState[e.key]; if (s.on) setEv(e.key, true, s.count === lastMembers ? m : s.count); });
    lastMembers = m;
  });
  fCards.addEventListener('change', showCards);
  fCards.addEventListener('input', () => { if (document.activeElement !== fCards) showCards(); });   // +/- buttons
  fCards.addEventListener('focus', () => { if (!cards()) fCards.value = ''; });
  fCards.addEventListener('blur', showCards);
  $('#cardsToggle').addEventListener('click', () => {                 // tap "Cards": printed ↔ Online
    fCards.value = cards() ? 0 : 1; showCards();
    fCards.dispatchEvent(new Event('input', { bubbles: true }));
  });

  // Function counters
  $('#evRows').addEventListener('click', e => {
    const t = e.target.closest('[data-ev-toggle]');
    if (t) {                                     // tap name: All ↔ No
      const k = t.dataset.evToggle, s = evState[k];
      if (s.on && s.count === members()) setEv(k, false); else setEv(k, true, members());
      return;
    }
    const b = e.target.closest('[data-ev-step]');
    if (!b) return;
    const k = b.closest('.ev-row').dataset.event, s = evState[k], dir = +b.dataset.evStep;
    if (dir < 0) { if (s.on && s.count > 0) setEv(k, true, s.count - 1); else setEv(k, false); }
    else { if (!s.on) setEv(k, true, 0); else setEv(k, true, s.count + 1); }
  });
  const evRowsEl = $('#evRows');
  evRowsEl.addEventListener('focusin', ev => {
    const input = ev.target.closest('[data-ev-input]'); if (!input) return;
    if (!evState[input.dataset.evInput].on) input.value = '';
    setTimeout(() => input.select(), 0);
  });
  evRowsEl.addEventListener('input', ev => {
    const input = ev.target.closest('[data-ev-input]'); if (!input) return;
    const k = input.dataset.evInput, v = input.value.trim();
    if (/^\d+$/.test(v)) {
      const c = clamp(+v, 0, members());
      evState[k] = { on: true, count: c };
      if (String(c) !== v) input.value = c;
      $(`.ev-row[data-event="${k}"]`).classList.remove('is-off');
    }
  });
  evRowsEl.addEventListener('focusout', ev => {
    const input = ev.target.closest('[data-ev-input]'); if (!input) return;
    const k = input.dataset.evInput;
    if (!/^\d+$/.test(input.value.trim())) setEv(k, false);
    renderEv(k);
  });

  /** Save the form if it changed. Returns true when it's fine to move on. */
  async function saveIfNeeded(requireName) {
    const data = formData();
    const untouchedNew = !data.id && !data.name;
    if ((!isDirty() && !requireName) || (untouchedNew && !requireName)) return true;
    if (!data.name) { gMsg('Please enter a group name', 'err'); fName.focus(); return false; }
    busy = true;
    $('#btnNext').disabled = $('#btnClose').disabled = true;
    const d = await api('save', data);
    $('#btnNext').disabled = $('#btnClose').disabled = false;
    busy = false;
    if (!d.ok) { gMsg(d.msg, 'err'); return false; }
    // keep local copy fresh so moving back shows the new values right away
    if (data.id) { const g = groupById(data.id); if (g) Object.assign(g, data); }
    const pat = {}; EV.forEach(e => (pat[e.key] = !!data[e.key + '_on'])); store.set('swcc-pattern', JSON.stringify(pat));
    store.set('swcc-cat', data.cat);
    snapshot = JSON.stringify(formData());
    gMsg('✅ ' + d.msg, 'ok');
    return true;
  }

  /** Move to the previous (-1) / next (+1) record in the list's current order; past the end opens a new form. */
  async function step(dir) {
    if (busy) return;
    const fromId = curId();
    gMsg('');
    if (!(await saveIfNeeded(false))) return;
    const ids = order();
    if (!ids.length) return;
    let target;
    if (!fromId) target = dir > 0 ? ids[0] : ids[ids.length - 1];
    else {
      const i = ids.indexOf(fromId);
      const ni = (i < 0 ? -1 : i) + dir;
      target = ni >= 0 && ni < ids.length ? ids[ni] : 0;
    }
    const msg = $('#gMsg').textContent;
    fillGroup(target ? groupById(target) : null);
    gMsg(msg, msg ? 'ok' : '');
    if (!target && canHover) fName.focus();
  }
  $('#gPrev').addEventListener('click', () => step(-1));
  $('#gNextRec').addEventListener('click', () => step(1));
  $('#gNew').addEventListener('click', async () => { gMsg(''); if (await saveIfNeeded(false)) { fillGroup(null); if (canHover) fName.focus(); } });
  document.addEventListener('keydown', e => {
    if ($('[data-sheet="group"]').hidden || !e.altKey) return;
    if (e.key === 'ArrowLeft') { e.preventDefault(); step(-1); }
    if (e.key === 'ArrowRight') { e.preventDefault(); step(1); }
  });

  gForm.addEventListener('submit', async e => {
    e.preventDefault();
    if (busy) return;
    if (document.activeElement) document.activeElement.blur();
    const after = (e.submitter && e.submitter.value) || 'close';
    gMsg('');
    if (after === 'next') {
      if (!curId()) {                                  // adding: save, then a fresh form for the next one
        if (!(await saveIfNeeded(true))) return;
        const msg = $('#gMsg').textContent;
        fillGroup(null); gMsg(msg + ' — add next', 'ok');
        if (canHover) fName.focus();
      } else {
        step(1);                                       // editing: save and go to the next record
      }
      return;
    }
    if (await saveIfNeeded(false)) { const m = $('#gMsg').textContent; closeSheet('group'); if (m) toast(m); }
  });

  $('#gDelete').addEventListener('click', async () => {
    const id = curId(), g = groupById(id);
    if (!g || !confirm(`Delete “${g.name}”?`)) return;
    const ids = order(), next = ids[ids.indexOf(id) + 1];
    const d = await api('delete', { ids: [id] });
    if (!d.ok) return gMsg(d.msg, 'err');
    S.groups = S.groups.filter(x => x.id !== id);
    if (next) { fillGroup(groupById(next)); gMsg('🗑️ ' + d.msg, 'ok'); } else { closeSheet('group'); toast(d.msg); }
  });

  /* ---------------- Live: share my open Add / Edit popup with everyone watching ---------------- */
  let draftSent = 'null', draftT = null;
  function pushDraft(now) {
    clearTimeout(draftT);
    draftT = setTimeout(sendDraft, now ? 0 : 250);
  }
  async function sendDraft() {
    const open = liveMine() && !$('[data-sheet="group"]').hidden && evState[EV[0].key];
    const d = open ? Object.assign(formData(), { pos: $('#gTitle').textContent }) : null;
    const j = JSON.stringify(d);
    if (j === draftSent) return;
    draftSent = j;
    try {
      await fetch(`api.php?a=draft&w=${B.wid}`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': B.csrf }, body: JSON.stringify({ draft: d }),
      });
    } catch (e) { draftSent = ''; }   // resend on the next change
  }
  ['input', 'click', 'focusout'].forEach(t => gForm.addEventListener(t, () => pushDraft()));

  /* ---------------- Live: watchers see the host's popup in real time ---------------- */
  let ldDismissed = false, ldPrev = null;
  function buildLdRows() {
    $('#ldRows').innerHTML = EV.map(e => `
    <div class="row ev-row ${e.cls}" data-ld="${e.key}">
      <div class="row-name"><span>${esc(e.emoji)}</span>${esc(e.label)}</div>
      <b class="ld-val"></b>
    </div>`).join('');
    ldPrev = null;
  }

  function renderLiveDraft() {
    const sheet = $('[data-sheet="liveDraft"]');
    const d = S.live && !liveMine() ? S.live.draft : null;
    if (!d) {
      if (!sheet.hidden) closeSheet('liveDraft');
      ldDismissed = false; ldPrev = null;
      return;
    }
    if (sheet.hidden) {
      if (ldDismissed) return;
      if ($$('.sheet-backdrop').some(x => !x.hidden)) return;   // don't cover the watcher's own popup
      openSheet('liveDraft');
      ldPrev = null;
    }
    $('#ldTitle').textContent = `🔴 ${S.live.name} is ${d.id ? 'editing' : 'adding a group'}`;
    $('#ldSub').textContent = d.id ? d.pos : 'New Group';
    const mark = (el, changed) => { if (changed) { el.classList.toggle('ld-changed', false); void el.offsetWidth; el.classList.add('ld-changed'); } };
    $('#ldName').textContent = d.name;
    mark($('.ld-name'), ldPrev && ldPrev.name !== d.name);
    $('#ldMembers').textContent = d.members;
    $('#ldCards').textContent = (d.cards | 0) > 0 ? d.cards | 0 : '📱 Online';
    mark($('#ldCardsRow'), ldPrev && ldPrev.cards !== d.cards);
    $('#ldCat').textContent = catLabel(d.cat || '');
    mark($('#ldCatRow'), ldPrev && ldPrev.cat !== d.cat);
    mark($('#ldMembersRow'), ldPrev && ldPrev.members !== d.members);
    EV.forEach(e => {
      const row = $(`[data-ld="${e.key}"]`), on = !!d[e.key + '_on'];
      row.classList.toggle('is-off', !on);
      row.querySelector('.ld-val').textContent = on ? d[e.key + '_count'] : 'No';
      mark(row, ldPrev && (ldPrev[e.key + '_on'] !== d[e.key + '_on'] || ldPrev[e.key + '_count'] !== d[e.key + '_count']));
    });
    ldPrev = d;
  }

  /* ---------------- Paste many / CSV ---------------- */
  function buildBulkUI() {
    const keep = {};
    $$('#bulkDefaults input').forEach(i => (keep[i.value] = i.checked));
    $('#bulkDefaults').innerHTML = EV.map(e => `
    <label class="chip-check ${e.cls}"><input type="checkbox" value="${e.key}" ${keep[e.key] === false ? '' : 'checked'}><span>${esc(e.emoji)} ${esc(e.label)}</span></label>`).join('');
    $('#bulkCols').textContent = EV.map(e => e.label).join(', ');
  }
  const bulkText = $('#bulkText');
  function updateBulkCount() {
    const n = bulkText.value.split(/\r?\n/).filter(l => l.trim()).length;
    $('#bulkCount').textContent = `${n} line${n === 1 ? '' : 's'}`;
    $('#bulkSave').textContent = n ? `⬆️ Add ${n} Group${n === 1 ? '' : 's'}` : '⬆️ Add Groups';
  }
  bulkText.addEventListener('input', updateBulkCount);
  $('#bulkFile').addEventListener('change', e => {
    const f = e.target.files[0];
    if (!f) return;
    if (f.size > 2 * 1024 * 1024) return toast('File too big (max 2 MB)');
    const rd = new FileReader();
    rd.onload = () => { bulkText.value = String(rd.result).replace(/^﻿/, ''); updateBulkCount(); };
    rd.readAsText(f);
    e.target.value = '';
  });
  $('#bulkForm').addEventListener('submit', async e => {
    e.preventDefault();
    const msg = $('#bulkMsg');
    if (!bulkText.value.trim()) { msg.textContent = 'Paste at least one line'; msg.className = 'form-msg err'; return; }
    const defaults = {};
    $$('#bulkDefaults input').forEach(i => (defaults[i.value] = i.checked));
    const existing = $('#bulkExisting input:checked').value;
    $('#bulkSave').disabled = true;
    const d = await api('import', { text: bulkText.value, defaults, existing, category: $('#bulkCat').value });
    $('#bulkSave').disabled = false;
    if (!d.ok) { msg.textContent = d.msg; msg.className = 'form-msg err'; return; }
    bulkText.value = ''; updateBulkCount(); msg.textContent = '';
    closeSheet('bulk'); toast('✅ ' + d.msg);
  });

  /* ---------------- Bulk function change ---------------- */
  function buildBeRows() {
    $('#beRows').innerHTML = EV.map(e => `
    <div class="row ev-row ${e.cls}">
      <div class="row-name"><span>${esc(e.emoji)}</span>${esc(e.label)}</div>
      <div class="seg sm">
        <label><input type="radio" name="be_${e.key}" value="" checked><span>Keep</span></label>
        <label><input type="radio" name="be_${e.key}" value="all"><span>Yes (all)</span></label>
        <label><input type="radio" name="be_${e.key}" value="none"><span>No</span></label>
      </div>
    </div>`).join('');
  }
  function prepareBulkEdit() {
    $('#beTitle').textContent = `Change ${sel.size} group${sel.size === 1 ? '' : 's'}`;
    $$('#beRows input[value=""]').forEach(i => (i.checked = true));
    $('#beCat').value = '__keep';
    $('#beMsg').textContent = '';
  }
  $('#bulkEditForm').addEventListener('submit', async e => {
    e.preventDefault();
    if (!sel.size) { closeSheet('bulkEdit'); return toast('Select some groups first'); }
    const changes = {};
    EV.forEach(ev => { const v = $(`#beRows input[name="be_${ev.key}"]:checked`).value; if (v) changes[ev.key] = v; });
    const cat = $('#beCat').value, body = { ids: [...sel], changes };
    if (cat !== '__keep') body.category = cat;
    if (!Object.keys(changes).length && cat === '__keep') { $('#beMsg').textContent = 'Choose at least one change'; $('#beMsg').className = 'form-msg err'; return; }
    const d = await api('bulk_update', body);
    if (!d.ok) { $('#beMsg').textContent = d.msg; $('#beMsg').className = 'form-msg err'; return; }
    closeSheet('bulkEdit'); toast('✅ ' + d.msg); setSelectMode(false);
  });

  /* ---------------- Invite (QR) ---------------- */
  let qrFor = '';
  function renderInvite() {
    if (!S.wedding) return;
    const url = S.wedding.invite;
    $('#invName').textContent = S.wedding.name;
    $('#invLink').textContent = url || '';
    if (!url || url === qrFor) return;
    qrFor = url;
    const box = $('#qr');
    box.innerHTML = '';
    if (window.QRCode) {
      new QRCode(box, { text: url, width: 220, height: 220, colorDark: '#5e1530', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.M });
    } else {
      box.innerHTML = '<p class="muted">QR could not load (no internet). Share the link below instead.</p>';
    }
  }
  $('#invCopy').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(S.wedding.invite); toast('📋 Link copied'); } catch (e) { prompt('Copy this link', S.wedding.invite); }
  });
  $('#invShare').addEventListener('click', async () => {
    const text = `Join "${S.wedding.name}" on Smart Wedding Cards Calculator`;
    if (navigator.share) { try { await navigator.share({ title: 'Wedding Cards Invite', text, url: S.wedding.invite }); } catch (e) {} }
    else { try { await navigator.clipboard.writeText(text + '\n' + S.wedding.invite); toast('📋 Invite copied'); } catch (e) {} }
  });
  $('#invReset').addEventListener('click', async () => {
    if (!confirm('Create a new QR? The old QR and link will stop working.')) return;
    const d = await api('reset_invite');
    toast(d.msg);
  });

  /* ---------------- Members & permissions (owner decides who can add/edit, print, go live) ---------------- */
  const PERMS = [['edit', '✏️ Add / Edit'], ['print', '🖨️ Print'], ['live', '🔴 Live']];
  function renderMembers() {
    const owner = isOwner();
    $('#mlist').innerHTML = S.members.map(m => {
      const badge = m.role === 'owner' ? '👑 Owner' : m.edit ? '⭐ Host' : '👀 Viewer';
      const me = m.id === B.me.id ? ' <small class="muted">(you)</small>' : '';
      const icons = PERMS.filter(([k]) => m[k]).map(([, l]) => l.split(' ')[0]).join('');
      if (owner && m.role !== 'owner') {
        return `<div class="mrow perm-row"><span class="online ${m.online ? 'on' : ''}"></span>
          <div class="m-main"><b>${esc(m.name)}${me}</b><small>${badge}</small></div>
          <button class="icon-btn xs" data-remove="${m.id}" aria-label="Remove">✖️</button>
          <div class="perms">${PERMS.map(([k, l]) => `<button class="perm ${m[k] ? 'on' : ''}" data-perm="${k}" data-uid="${m.id}" aria-pressed="${m[k] ? 'true' : 'false'}" title="${m[k] ? 'Allowed — tap to stop' : 'Not allowed — tap to allow'}">${l}</button>`).join('')}</div>
        </div>`;
      }
      return `<div class="mrow"><span class="online ${m.online ? 'on' : ''}"></span>
        <div class="m-main"><b>${esc(m.name)}${me}</b><small>${badge}</small></div>
        <span class="perm-icons" title="Permissions">${icons || '👀'}</span></div>`;
    }).join('');
  }
  $('#mlist').addEventListener('click', async e => {
    const p = e.target.closest('[data-perm]'), x = e.target.closest('[data-remove]');
    if (p) {
      const on = !p.classList.contains('on');
      p.disabled = true;
      const d = await api('perm', { user_id: +p.dataset.uid, perm: p.dataset.perm, on });
      p.disabled = false;
      if (d.ok) p.classList.toggle('on', on);
      toast(d.msg);
    }
    if (x) {
      const m = S.members.find(mm => mm.id === +x.dataset.remove);
      if (m && confirm(`Remove ${m.name} from this list?`)) { const d = await api('remove_member', { user_id: m.id }); toast(d.msg); }
    }
  });

  /* ---------------- Menu actions ---------------- */
  $('#renameBtn').addEventListener('click', async () => {
    const name = prompt('List name', S.wedding.name);
    if (!name || !name.trim()) return;
    const d = await api('rename', { name: name.trim() });
    toast(d.msg);
  });
  $('#leaveBtn').addEventListener('click', async () => {
    if (!confirm(`Leave “${S.wedding.name}”? You will need a new QR to join again.`)) return;
    const d = await api('leave');
    if (d.ok) location.href = 'dashboard.php?w=0'; else toast(d.msg);
  });
  $('#shareBtn').addEventListener('click', async () => {
    const s = stats();
    let text = `💌 ${S.wedding.name}\n\n💳 Total Cards: ${s.cards}${s.online ? `\n📱 Sent online: ${s.online} group${s.online === 1 ? '' : 's'}` : ''}\n👥 Total Members: ${s.members}\n\n`;
    EV.forEach(e => (text += `${e.emoji} ${e.label}: ${s[e.key].cards} cards · ${s[e.key].guests} guests\n`));
    if (CATS.length) {
      text += '\n';
      CATS.map(c => c.k).concat(['']).forEach(k => {
        const gs = S.groups.filter(g => catOf(g) === k);
        if (gs.length) text += `${catLabel(k)}: ${gs.reduce((t, g) => t + cardsOf(g), 0)} cards · ${gs.reduce((t, g) => t + g.members, 0)} members\n`;
      });
    }
    if (navigator.share) { try { await navigator.share({ title: 'Wedding Cards Summary', text }); return; } catch (e) { if (e.name === 'AbortError') return; } }
    try { await navigator.clipboard.writeText(text); toast('📋 Summary copied'); } catch (e) { alert(text); }
  });

  /* ---------------- Functions: built-in + custom (menu → 🎉 Functions) ---------------- */
  function renderFnList() {
    $('#fnList').innerHTML = EV.map(e => `
      <div class="fn-row ${e.cls}">
        <span class="fn-ico">${esc(e.emoji)}</span><b>${esc(e.label)}</b>
        ${e.custom
          ? `<button type="button" class="icon-btn xs" data-fn-edit="${e.key}" aria-label="Edit ${esc(e.label)}">✏️</button>
             <button type="button" class="icon-btn xs" data-fn-del="${e.key}" aria-label="Delete ${esc(e.label)}">🗑️</button>`
          : '<small class="muted">Default</small>'}
      </div>`).join('');
  }
  const fnMsg = (t, type) => { const m = $('#fnMsg'); m.textContent = t || ''; m.className = 'form-msg ' + (type || ''); };
  $('#fnForm').addEventListener('submit', async e => {
    e.preventDefault();
    const label = $('#fnLabel').value.trim(), emoji = $('#fnEmoji').value.trim() || '🎉';
    if (!label) { fnMsg('Please type a function name', 'err'); $('#fnLabel').focus(); return; }
    const d = await api('fn_add', { label, emoji });
    if (!d.ok) return fnMsg(d.msg, 'err');
    $('#fnLabel').value = ''; $('#fnEmoji').value = '🎉';
    fnMsg('✅ ' + d.msg, 'ok');
  });
  $('#fnList').addEventListener('click', async e => {
    const ed = e.target.closest('[data-fn-edit]'), del = e.target.closest('[data-fn-del]');
    const f = EV.find(x => x.key === (ed || del || {}).dataset?.[ed ? 'fnEdit' : 'fnDel']);
    if (!f) return;
    if (ed) {
      const label = prompt('Function name', f.label);
      if (label === null || !label.trim()) return;
      const emoji = prompt('Icon (one emoji)', f.emoji);
      if (emoji === null) return;
      const d = await api('fn_edit', { key: f.key, label: label.trim(), emoji: emoji.trim() || f.emoji });
      fnMsg(d.ok ? '✅ ' + d.msg : d.msg, d.ok ? 'ok' : 'err');
    } else {
      if (!confirm(`Delete “${f.label}”? Its guest numbers will be removed from every group. This cannot be undone.`)) return;
      const d = await api('fn_delete', { key: f.key });
      fnMsg(d.ok ? '🗑️ ' + d.msg : d.msg, d.ok ? 'ok' : 'err');
    }
  });

  /** (Re)build every place that lists the functions. */
  function buildEvUI() {
    document.documentElement.style.setProperty('--evn', EV.length);
    $('#legend').innerHTML = EV.map(e => `<span title="${esc(e.label)}">${esc(e.emoji)}</span>`).join('');
    buildEvRows(); buildLdRows(); buildBulkUI(); buildBeRows(); renderFnList();
    if (S.loaded) { renderStats(); renderFilters(); renderList(); renderLiveDraft(); }
  }

  /* ---------------- Categories ---------------- */
  function catOptions(sel, extra) {
    const keep = sel.value;
    sel.innerHTML = (extra || '') + CATS.map(c => `<option value="${c.k}">${esc(c.e)} ${esc(c.l)}</option>`).join('') + '<option value="">📭 No category</option>';
    if ([...sel.options].some(o => o.value === keep)) sel.value = keep;
  }
  function renderCatFilters() {
    const el = $('#catFilters');
    const none = S.groups.filter(g => !catOf(g)).length;
    el.hidden = !CATS.length;
    el.innerHTML = [`<button class="chip ${catF === 'all' ? 'active' : ''}" data-c="all">📂 All</button>`]
      .concat(CATS.map(c => `<button class="chip ${catF === c.k ? 'active' : ''}" data-c="${c.k}">${esc(c.e)} ${esc(c.l)} ${S.groups.filter(g => g.cat === c.k).length}</button>`))
      .concat(none ? [`<button class="chip ${catF === '_none' ? 'active' : ''}" data-c="_none">📭 ${none}</button>`] : []).join('');
  }
  $('#catFilters').addEventListener('click', e => {
    const b = e.target.closest('[data-c]');
    if (!b) return;
    catF = catF === b.dataset.c || b.dataset.c === 'all' ? 'all' : b.dataset.c;
    limit = 200; renderCatFilters(); renderList();
  });
  function renderCatList() {
    $('#catList').innerHTML = CATS.length ? CATS.map(c => `
      <div class="fn-row cat-item" data-k="${c.k}">
        <span class="drag" data-drag title="Drag to move" aria-label="Drag to move">⠿</span>
        <span class="fn-ico">${esc(c.e)}</span><b>${esc(c.l)}</b>
        <small class="muted">${S.groups.filter(g => g.cat === c.k).length}</small>
        <button type="button" class="icon-btn xs" data-cat-edit="${c.k}" aria-label="Edit ${esc(c.l)}">✏️</button>
        <button type="button" class="icon-btn xs" data-cat-del="${c.k}" aria-label="Delete ${esc(c.l)}">🗑️</button>
      </div>`).join('') : '<p class="muted small">No categories yet — add one below.</p>';
  }
  function buildCatUI() {
    catOptions($('#f_cat'));
    catOptions($('#bulkCat'));
    catOptions($('#beCat'), '<option value="__keep">Keep as is</option>');
    if (!$('[data-sheet="categories"]').hidden) renderCatList();
    if (S.loaded) { renderCatFilters(); renderList(); }
  }
  const catMsg = (t, type) => { const m = $('#catMsg'); m.textContent = t || ''; m.className = 'form-msg ' + (type || ''); };
  $('#catForm').addEventListener('submit', async e => {
    e.preventDefault();
    const label = $('#catLabel').value.trim(), emoji = $('#catEmoji').value.trim() || '📂';
    if (!label) { catMsg('Please type a category name', 'err'); $('#catLabel').focus(); return; }
    const d = await api('cat_add', { label, emoji });
    if (!d.ok) return catMsg(d.msg, 'err');
    $('#catLabel').value = ''; $('#catEmoji').value = '📂';
    catMsg('✅ ' + d.msg, 'ok');
  });
  $('#catList').addEventListener('click', async e => {
    const ed = e.target.closest('[data-cat-edit]'), del = e.target.closest('[data-cat-del]');
    if (!ed && !del) return;
    const c = CATS.find(x => x.k === (ed ? ed.dataset.catEdit : del.dataset.catDel));
    if (!c) return;
    if (ed) {
      const label = prompt('Category name', c.l);
      if (label === null || !label.trim()) return;
      const emoji = prompt('Icon (one emoji)', c.e);
      if (emoji === null) return;
      const d = await api('cat_edit', { key: c.k, label: label.trim(), emoji: emoji.trim() || c.e });
      catMsg(d.ok ? '✅ ' + d.msg : d.msg, d.ok ? 'ok' : 'err');
    } else {
      if (!confirm(`Delete category “${c.l}”? Its groups are kept and move to “No category”.`)) return;
      const d = await api('cat_delete', { key: c.k });
      catMsg(d.ok ? '🗑️ ' + d.msg : d.msg, d.ok ? 'ok' : 'err');
    }
  });

  /* ---------------- Drag & drop (mouse + touch): grab ⠿ and move ---------------- */
  function sortable(container, itemSel, targetSel, onDrop) {
    container.addEventListener('pointerdown', e => {
      const h = e.target.closest('[data-drag]');
      if (!h || !container.contains(h) || (e.pointerType === 'mouse' && e.button !== 0)) return;
      const item = h.closest(itemSel);
      if (!item) return;
      e.preventDefault();
      const before = [...container.children];
      let y = e.clientY, scrollT = null;
      dragging = true;
      item.classList.add('dragging'); container.classList.add('drag-on');
      const place = () => {
        const cands = $$(targetSel, container).filter(x => x !== item);
        const next = cands.find(c => { const r = c.getBoundingClientRect(); return y < r.top + r.height / 2; });
        if (next) { if (item.nextElementSibling !== next) container.insertBefore(item, next); }
        else if (cands.length) { const last = cands[cands.length - 1]; if (last.nextElementSibling !== item) last.after(item); }
        // never above the first section header
        const first = container.querySelector('.cat-head');
        if (first && item.compareDocumentPosition(first) & Node.DOCUMENT_POSITION_FOLLOWING) first.after(item);
      };
      const edgeScroll = () => {
        const v = y < 90 ? -14 : y > innerHeight - 130 ? 14 : 0;
        if (v) { window.scrollBy(0, v); place(); }
        scrollT = requestAnimationFrame(edgeScroll);
      };
      scrollT = requestAnimationFrame(edgeScroll);
      // listen on window: moving the row in the page would drop pointer capture on the handle
      const move = ev => { if (ev.pointerId !== e.pointerId) return; ev.preventDefault(); y = ev.clientY; place(); };
      const up = ev => {
        if (ev.pointerId !== e.pointerId) return;
        cancelAnimationFrame(scrollT);
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', up);
        window.removeEventListener('pointercancel', up);
        item.classList.remove('dragging'); container.classList.remove('drag-on');
        dragging = false;
        const moved = [...container.children].some((el, i) => el !== before[i]);
        onDrop(moved);
      };
      window.addEventListener('pointermove', move, { passive: false });
      window.addEventListener('pointerup', up);
      window.addEventListener('pointercancel', up);
    });
  }

  // Groups: order + category come from where each row sits under the section headers
  sortable($('#list'), '.grow[data-id]', '.grow[data-id], .cat-head, .cat-empty', async moved => {
    if (!moved) { if (pendingRender) { pendingRender = false; renderList(); } return; }
    let cur = '';
    const items = [];
    for (const el of $('#list').children) {
      if (el.classList.contains('cat-head')) cur = el.dataset.cat;
      else if (el.dataset.id) items.push([+el.dataset.id, cur]);
    }
    items.forEach(([id, cat], i) => { const g = groupById(id); if (g) { g.pos = i + 1; g.cat = cat; } });
    pendingRender = false;
    renderStats(); renderCatFilters(); renderList();
    const d = await api('reorder', { items });
    if (!d.ok) toast(d.msg || 'Could not save the order');
  });

  // Categories: drag in the Categories popup
  sortable($('#catList'), '.cat-item', '.cat-item', async moved => {
    if (!moved) return;
    const keys = $$('#catList .cat-item').map(el => el.dataset.k);
    CATS = keys.map(k => CATS.find(c => c.k === k));
    buildCatUI();
    const d = await api('cat_order', { keys });
    catMsg(d.ok ? '✅ ' + d.msg : d.msg, d.ok ? 'ok' : 'err');
  });

  /* ---------------- Print: 🎨 default or 📊 table only (Excel-like) ---------------- */
  let printMode = 'default';
  function printTitle() {
    const f = filter === 'all' && !query ? '' : ` · filtered (${visibleGroups().length} of ${S.groups.length})`;
    $('#printTitle').textContent = `${S.wedding ? S.wedding.name : ''} — ${new Date().toLocaleDateString()}${f}`;
  }
  $$('[data-print]').forEach(b => b.addEventListener('click', () => {
    printMode = b.dataset.print;
    closeSheet('print');
    setTimeout(() => window.print(), 150);   // let the popup close first
  }));
  window.addEventListener('beforeprint', () => {
    if (!canPrint()) return;
    document.body.classList.toggle('print-table', printMode === 'table');
    printTitle();
    renderTable(visibleGroups(), printMode);
  });
  window.addEventListener('afterprint', () => {
    document.body.classList.remove('print-table');
    printMode = 'default';                    // Ctrl+P / browser menu always prints the default design
    renderList();
  });

  /* ---------------- Start ---------------- */
  buildEvUI();
  buildCatUI();
  sync();
})();
