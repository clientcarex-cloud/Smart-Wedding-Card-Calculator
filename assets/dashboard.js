/* Smart Wedding Cards Calculator — live dashboard */
(function () {
  'use strict';
  const B = window.BOOT;
  const EV = B.events;                       // [{key,label,emoji,cls}]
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
  let filter = 'all', sortBy = store.get('swcc-sort') || 'new', query = '', limit = 200;
  let view = store.get('swcc-view2') || 'list';
  let selectMode = false;
  const sel = new Set();
  const canEdit = () => !!(S.wedding && S.wedding.can_edit);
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
    timer = setTimeout(sync, S.live ? 1500 : 4000);
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) sync(); });

  function applyLight(d) {
    const actionChanged = S.loaded && d.action && d.action !== S.action;
    S.live = d.live; S.watching = d.watching;
    if (actionChanged && !d.action.includes(B.me.name)) toast(d.action);
    S.action = d.action;
    S.v = d.v;
    renderLive();
  }

  function applyFull(d) {
    const first = !S.loaded;
    S.wedding = d.wedding; S.groups = d.groups; S.members = d.members;
    const changed = new Set();
    if (!first) d.groups.forEach(g => { if (prevU.get(g.id) !== g.u) changed.add(g.id); });
    prevU = new Map(d.groups.map(g => [g.id, g.u]));
    S.loaded = true;
    // drop selections of deleted groups
    for (const id of sel) if (!prevU.has(id)) sel.delete(id);

    document.body.classList.toggle('can-edit', canEdit());
    document.body.classList.toggle('is-owner', isOwner());
    $('#wedName').textContent = S.wedding.name;
    $('#wedRole').textContent = isOwner() ? '👑 Owner' : canEdit() ? '⭐ Host' : '👀 Viewer';
    document.title = S.wedding.name + ' · Wedding Cards';
    if (!canEdit() && selectMode) setSelectMode(false);

    renderStats(); renderFilters(); renderList(changed); renderMembers(); renderLive();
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
      $('#liveText').innerHTML = `${who}${S.watching > 1 ? ` · ${S.watching} watching` : ''}${S.action && !S.action.startsWith('🔴') ? ` · <i>${esc(S.action)}</i>` : ''}`;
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
  function stats() {
    const s = { cards: S.groups.length, members: 0 };
    EV.forEach(e => (s[e.key] = { cards: 0, guests: 0 }));
    for (const g of S.groups) {
      s.members += g.members;
      for (const e of EV) if (g[e.key + '_on']) { s[e.key].cards++; s[e.key].guests += g[e.key + '_count']; }
    }
    return s;
  }
  function renderStats() {
    const s = stats();
    $('#sCards').textContent = s.cards;
    $('#sMembers').textContent = s.members;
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
    if (filter !== 'all') {
      const not = filter.startsWith('no_'), k = not ? filter.slice(3) : filter;
      arr = arr.filter(g => not ? !g[k + '_on'] : !!g[k + '_on']);
    }
    arr = arr.slice();
    if (sortBy === 'az') arr.sort((a, b) => a.name.localeCompare(b.name));
    else if (sortBy === 'big') arr.sort((a, b) => b.members - a.members || a.name.localeCompare(b.name));
    else arr.sort((a, b) => b.id - a.id);
    return arr;
  }

  /* ---------------- List (fast for 500+) ---------------- */
  $('#legend').innerHTML = EV.map(e => `<span title="${esc(e.label)}">${e.emoji}</span>`).join('');

  function rowHtml(g, flash) {
    const badges = EV.map(e => g[e.key + '_on']
      ? `<span class="b ${e.cls}" title="${esc(e.label)}: Yes (${g[e.key + '_count']})">${g[e.key + '_count']}</span>`
      : `<span class="b off" title="${esc(e.label)}: No">–</span>`).join('');
    return `<div class="grow${sel.has(g.id) ? ' sel' : ''}${flash ? ' flash' : ''}" data-id="${g.id}">
      <span class="ck"></span>
      <div class="g-main"><b>${esc(g.name)}</b><small>👥 ${g.members}</small></div>
      <div class="g-ev">${badges}</div>
    </div>`;
  }

  function renderList(changed) {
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
    const shown = arr.slice(0, limit);
    $('#list').innerHTML = shown.map(g => rowHtml(g, changed && changed.has(g.id))).join('')
      + (total && !arr.length ? '<p class="no-results">No groups found</p>' : '');
    $('#more').hidden = arr.length <= limit;
    $('#more').textContent = `Show more (${arr.length - limit} left)`;
  }
  $('#more').addEventListener('click', () => { limit += 300; renderList(); });

  function renderTable(arr) {
    const s = stats();
    $('#tableView').innerHTML = `<table class="gtable"><thead><tr><th>Member Group Name</th><th>Members</th>${EV.map(e => `<th>${e.emoji} ${esc(e.label)}</th>`).join('')}</tr></thead>
      <tbody>${arr.map(g => `<tr data-id="${g.id}"><td><b>${esc(g.name)}</b></td><td>${g.members}</td>${EV.map(e => g[e.key + '_on'] ? `<td class="yes">Yes (${g[e.key + '_count']})</td>` : '<td class="no">No</td>').join('')}</tr>`).join('')}</tbody>
      <tfoot><tr><td>💳 ${s.cards} Cards</td><td>${s.members}</td>${EV.map(e => `<td>${s[e.key].cards} cards<br><small>${s[e.key].guests} guests</small></td>`).join('')}</tr></tfoot></table>`;
  }

  $('#viewToggle').addEventListener('click', () => {
    view = view === 'table' ? 'list' : 'table';
    store.set('swcc-view2', view);
    closeSheet('menu'); renderList();
  });

  function groupById(id) { return S.groups.find(g => g.id === id); }

  function onRowTap(e) {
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
    if (name === 'bulk') updateBulkCount();
  }
  function closeSheet(name) {
    const el = name ? $(`[data-sheet="${name}"]`) : null;
    (el ? [el] : $$('.sheet-backdrop')).forEach(s => (s.hidden = true));
    if ($$('.sheet-backdrop').every(s => s.hidden)) document.body.style.overflow = '';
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

  /* ---------------- Add / Edit group ---------------- */
  const gForm = $('#groupForm');
  const fName = $('#f_name'), fMembers = $('#f_members');
  const canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  let lastMembers = 1;

  $('#evRows').innerHTML = EV.map(e => `
    <div class="row ev-row ${e.cls}" data-event="${e.key}">
      <label class="row-name ev-toggle">
        <span class="switch"><input type="checkbox" id="f_${e.key}_on"><span class="slider"></span></span>
        <span>${e.emoji}</span>${esc(e.label)}
      </label>
      <div class="stepper" data-stepper>
        <button type="button" data-step="-1" aria-label="Less">−</button>
        <input type="number" id="f_${e.key}_count" value="0" min="0" inputmode="numeric" aria-label="${esc(e.label)} guests">
        <button type="button" data-step="1" aria-label="More">+</button>
      </div>
    </div>`).join('');

  const members = () => Math.max(1, parseInt(fMembers.value, 10) || 1);
  const evEl = k => ({ row: $(`.ev-row[data-event="${k}"]`), on: $(`#f_${k}_on`), count: $(`#f_${k}_count`) });
  function syncRow(k) {
    const { row, on, count } = evEl(k);
    row.classList.toggle('is-off', !on.checked);
    row.querySelector('.stepper').classList.toggle('disabled', !on.checked);
    count.max = members();
    count.value = on.checked ? clamp(parseInt(count.value, 10) || 0, 0, members()) : 0;
  }
  const syncAllRows = () => EV.forEach(e => syncRow(e.key));
  const gMsg = (t, type) => { const m = $('#gMsg'); m.textContent = t || ''; m.className = 'form-msg ' + (type || ''); };

  function fillGroup(g) {
    $('#f_id').value = g ? g.id : 0;
    fName.value = g ? g.name : '';
    fMembers.value = lastMembers = g ? g.members : 1;
    EV.forEach(e => {
      const { on, count } = evEl(e.key);
      on.checked = g ? !!g[e.key + '_on'] : false;
      count.value = g ? g[e.key + '_count'] : 0;
    });
    syncAllRows(); checkDup();
  }

  function openGroup(g) {
    if (!canEdit()) return;
    fillGroup(g); gMsg('');
    $('#gTitle').textContent = g ? 'Edit Group' : 'New Group';
    $('#gDelete').hidden = !g;
    $('#btnNext').hidden = !!g;
    $('#gBulkLink').hidden = !!g;
    $('#btnClose').textContent = g ? '✔️ Save' : '✔️ Save & Close';
    $('#gBtns').classList.toggle('single', !!g);
    openSheet('group');
    if (canHover) setTimeout(() => fName.focus(), 150);
  }

  function checkDup() {
    const n = fName.value.trim().toLowerCase(), id = +$('#f_id').value;
    $('#dupWarn').hidden = !n || !S.groups.some(g => g.id !== id && g.name.toLowerCase() === n);
  }
  fName.addEventListener('input', checkDup);
  fName.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); fName.blur(); } });

  $$('[data-stepper]').forEach(st => bindStepper(st));
  function bindStepper(st) {
    const input = st.querySelector('input');
    st.querySelectorAll('[data-step]').forEach(btn => btn.addEventListener('click', () => {
      const min = +input.min || 0, max = input.max ? +input.max : 100000;
      input.value = clamp((parseInt(input.value, 10) || 0) + +btn.dataset.step, min, max);
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }));
  }
  fMembers.addEventListener('input', () => {
    const m = members();
    EV.forEach(e => { const { on, count } = evEl(e.key); if (on.checked && +count.value === lastMembers) count.value = m; });
    lastMembers = m; syncAllRows();
  });
  EV.forEach(e => {
    const { on, count } = evEl(e.key);
    on.addEventListener('change', () => { if (on.checked) count.value = members(); syncRow(e.key); });
    count.addEventListener('change', () => syncRow(e.key));
  });

  gForm.addEventListener('submit', async e => {
    e.preventDefault();
    const after = (e.submitter && e.submitter.value) || 'close';
    if (!fName.value.trim()) { gMsg('Please enter a group name', 'err'); fName.focus(); return; }
    syncAllRows();
    const data = { id: +$('#f_id').value, name: fName.value.trim(), members: members() };
    EV.forEach(ev => { data[ev.key + '_on'] = evEl(ev.key).on.checked ? 1 : 0; data[ev.key + '_count'] = +evEl(ev.key).count.value; });
    $('#btnNext').disabled = $('#btnClose').disabled = true;
    const d = await api('save', data);
    $('#btnNext').disabled = $('#btnClose').disabled = false;
    if (!d.ok) return gMsg(d.msg, 'err');
    if (after === 'next') {
      fillGroup(null); gMsg('✅ ' + d.msg + ' — add next', 'ok');
      if (canHover) fName.focus();
    } else { closeSheet('group'); toast('✅ ' + d.msg); }
  });

  $('#gDelete').addEventListener('click', async () => {
    const id = +$('#f_id').value, g = groupById(id);
    if (!g || !confirm(`Delete “${g.name}”?`)) return;
    const d = await api('delete', { ids: [id] });
    if (d.ok) { closeSheet('group'); toast(d.msg); } else gMsg(d.msg, 'err');
  });

  /* ---------------- Paste many / CSV ---------------- */
  $('#bulkDefaults').innerHTML = EV.map(e => `
    <label class="chip-check ${e.cls}"><input type="checkbox" value="${e.key}" checked><span>${e.emoji} ${esc(e.label)}</span></label>`).join('');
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
    const d = await api('import', { text: bulkText.value, defaults, existing });
    $('#bulkSave').disabled = false;
    if (!d.ok) { msg.textContent = d.msg; msg.className = 'form-msg err'; return; }
    bulkText.value = ''; updateBulkCount(); msg.textContent = '';
    closeSheet('bulk'); toast('✅ ' + d.msg);
  });

  /* ---------------- Bulk function change ---------------- */
  $('#beRows').innerHTML = EV.map(e => `
    <div class="row ev-row ${e.cls}">
      <div class="row-name"><span>${e.emoji}</span>${esc(e.label)}</div>
      <div class="seg sm">
        <label><input type="radio" name="be_${e.key}" value="" checked><span>Keep</span></label>
        <label><input type="radio" name="be_${e.key}" value="all"><span>Yes (all)</span></label>
        <label><input type="radio" name="be_${e.key}" value="none"><span>No</span></label>
      </div>
    </div>`).join('');
  function prepareBulkEdit() {
    $('#beTitle').textContent = `Change ${sel.size} group${sel.size === 1 ? '' : 's'}`;
    $$('#beRows input[value=""]').forEach(i => (i.checked = true));
    $('#beMsg').textContent = '';
  }
  $('#bulkEditForm').addEventListener('submit', async e => {
    e.preventDefault();
    if (!sel.size) { closeSheet('bulkEdit'); return toast('Select some groups first'); }
    const changes = {};
    EV.forEach(ev => { const v = $(`#beRows input[name="be_${ev.key}"]:checked`).value; if (v) changes[ev.key] = v; });
    if (!Object.keys(changes).length) { $('#beMsg').textContent = 'Choose at least one change'; $('#beMsg').className = 'form-msg err'; return; }
    const d = await api('bulk_update', { ids: [...sel], changes });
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

  /* ---------------- Members ---------------- */
  function renderMembers() {
    const owner = isOwner();
    $('#mlist').innerHTML = S.members.map(m => {
      const badge = m.role === 'owner' ? '👑 Owner' : m.role === 'host' ? '⭐ Host' : '👀 Viewer';
      const me = m.id === B.me.id ? ' <small class="muted">(you)</small>' : '';
      const ctrl = owner && m.role !== 'owner'
        ? `<button class="chip" data-role="${m.id}" data-to="${m.role === 'host' ? 'viewer' : 'host'}">${m.role === 'host' ? '👀 Make viewer' : '⭐ Make host'}</button>
           <button class="icon-btn xs" data-remove="${m.id}" aria-label="Remove">✖️</button>`
        : `<span class="role">${badge}</span>`;
      return `<div class="mrow"><span class="online ${m.online ? 'on' : ''}"></span>
        <div class="m-main"><b>${esc(m.name)}${me}</b>${owner && m.role !== 'owner' ? `<small>${badge}</small>` : ''}</div>${ctrl}</div>`;
    }).join('');
  }
  $('#mlist').addEventListener('click', async e => {
    const r = e.target.closest('[data-role]'), x = e.target.closest('[data-remove]');
    if (r) { const d = await api('role', { user_id: +r.dataset.role, role: r.dataset.to }); toast(d.msg); }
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
    let text = `💌 ${S.wedding.name}\n\n💳 Total Cards: ${s.cards}\n👥 Total Members: ${s.members}\n\n`;
    EV.forEach(e => (text += `${e.emoji} ${e.label}: ${s[e.key].cards} cards · ${s[e.key].guests} guests\n`));
    if (navigator.share) { try { await navigator.share({ title: 'Wedding Cards Summary', text }); return; } catch (e) { if (e.name === 'AbortError') return; } }
    try { await navigator.clipboard.writeText(text); toast('📋 Summary copied'); } catch (e) { alert(text); }
  });

  // Printing always uses the full table
  window.addEventListener('beforeprint', () => renderTable(visibleGroups()));

  /* ---------------- Start ---------------- */
  sync();
})();
