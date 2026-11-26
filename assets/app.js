/* Smart Wedding Cards Calculator — UI behaviour */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const EVENTS = ['manja', 'sanchak', 'shadi', 'valima'];

  /* ---------- Login page ---------- */
  $$('[data-toggle-pin]').forEach(btn => btn.addEventListener('click', () => {
    const input = btn.parentElement.querySelector('input');
    input.type = input.type === 'password' ? 'text' : 'password';
    btn.textContent = input.type === 'password' ? '👁️' : '🙈';
  }));
  $$('input[name="pin"], input[name="pin2"]').forEach(i =>
    i.addEventListener('input', () => { i.value = i.value.replace(/\D/g, '').slice(0, 6); }));

  /* ---------- Delete confirm ---------- */
  $$('form[data-confirm]').forEach(f => f.addEventListener('submit', e => {
    if (!confirm(f.dataset.confirm)) e.preventDefault();
  }));

  /* ---------- Count-up on total ---------- */
  $$('[data-count]').forEach(el => {
    const target = +el.dataset.count;
    if (!target) return;
    let n = 0;
    const step = Math.max(1, Math.ceil(target / 25));
    const t = setInterval(() => { n = Math.min(target, n + step); el.textContent = n; if (n >= target) clearInterval(t); }, 25);
  });

  /* ---------- Add / Edit sheet ---------- */
  const sheet = $('#sheet');
  if (!sheet) return;
  const form = $('#groupForm');
  const nameInput = $('#f_name');
  const membersInput = $('#f_members');
  const msg = $('#formMsg');
  const btnNext = $('#btnNext');
  const btnClose = $('#btnClose');
  const canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  let savedSomething = false;
  let lastMembers = 1;

  const clamp = (v, min, max) => Math.max(min, Math.min(max, v));
  const members = () => Math.max(1, parseInt(membersInput.value, 10) || 1);
  const ev = k => ({ row: $(`.ev-row[data-event="${k}"]`), on: $(`#f_${k}_on`), count: $(`#f_${k}_count`) });

  function syncRow(k) {
    const { row, on, count } = ev(k);
    row.classList.toggle('is-off', !on.checked);
    row.querySelector('.stepper').classList.toggle('disabled', !on.checked);
    count.max = members();
    count.value = on.checked ? clamp(parseInt(count.value, 10) || 0, 0, members()) : 0;
  }
  const syncAll = () => EVENTS.forEach(syncRow);

  function setMsg(text, type) { msg.textContent = text || ''; msg.className = 'form-msg ' + (type || ''); }

  function fill(data) {
    form.reset();
    $('#f_id').value = data ? data.id : 0;
    nameInput.value = data ? data.name : '';
    membersInput.value = lastMembers = data ? data.members : 1;
    EVENTS.forEach(k => {
      const { on, count } = ev(k);
      on.checked = data ? !!data[`${k}_on`] : false;
      count.value = data ? data[`${k}_count`] : 0;
    });
    syncAll();
  }

  function openForm(data) {
    fill(data);
    setMsg('');
    $('#sheetTitle').textContent = data ? 'Edit Group' : 'New Group';
    // Editing: one "Save" button. Adding: Save & Next + Save & Close
    btnNext.hidden = !!data;
    btnClose.textContent = data ? '✔️ Save' : '✔️ Save & Close';
    form.querySelector('.sheet-btns').classList.toggle('single', !!data);
    sheet.hidden = false;
    document.body.style.overflow = 'hidden';
    if (canHover) setTimeout(() => nameInput.focus(), 200);
  }

  function closeForm() {
    sheet.hidden = true;
    document.body.style.overflow = '';
    if (savedSomething) location.reload();
  }

  $$('[data-open-form]').forEach(b => b.addEventListener('click', () => openForm(null)));
  $$('[data-edit]').forEach(b => b.addEventListener('click', () => openForm(JSON.parse(b.dataset.edit))));
  $$('[data-close-form]').forEach(b => b.addEventListener('click', closeForm));
  sheet.addEventListener('click', e => { if (e.target === sheet) closeForm(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !sheet.hidden) closeForm(); });

  // Enter in the name field just closes the phone keyboard instead of submitting
  nameInput.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); nameInput.blur(); } });

  // +/- steppers
  $$('[data-stepper]').forEach(st => {
    const input = st.querySelector('input');
    st.querySelectorAll('[data-step]').forEach(btn => btn.addEventListener('click', () => {
      const min = +input.min || 0;
      const max = input.max ? +input.max : 100000;
      input.value = clamp((parseInt(input.value, 10) || 0) + +btn.dataset.step, min, max);
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }));
  });

  // Members change: functions that had "everyone" follow the new number
  membersInput.addEventListener('input', () => {
    const m = members();
    EVENTS.forEach(k => {
      const { on, count } = ev(k);
      if (on.checked && +count.value === lastMembers) count.value = m;
    });
    lastMembers = m;
    syncAll();
  });

  EVENTS.forEach(k => {
    const { on, count } = ev(k);
    // Switching a function on starts with all members coming
    on.addEventListener('change', () => { if (on.checked) count.value = members(); syncRow(k); });
    count.addEventListener('change', () => syncRow(k));
  });

  // Save (AJAX) — "next" keeps the form open and empty, "close" reloads the dashboard
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const after = (e.submitter && e.submitter.value) || 'close';
    if (!nameInput.value.trim()) { setMsg('Please enter a group name', 'err'); nameInput.focus(); return; }
    syncAll();

    const fd = new FormData(form);
    fd.set('after', after);
    btnNext.disabled = btnClose.disabled = true;
    try {
      const res = await fetch('dashboard.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } });
      const data = await res.json();
      if (!data.ok) { setMsg(data.msg, 'err'); return; }
      savedSomething = true;
      if (after === 'next') {
        fill(null);
        setMsg('✅ ' + data.msg + ' — add next', 'ok');
        if (canHover) nameInput.focus();
      } else {
        location.reload();
      }
    } catch (err) {
      setMsg('Could not save. Check your connection and try again.', 'err');
    } finally {
      btnNext.disabled = btnClose.disabled = false;
    }
  });

  if (sheet.hasAttribute('data-autoopen')) openForm(null);

  /* ---------- Search ---------- */
  const search = $('#search');
  if (search) search.addEventListener('input', () => {
    const q = search.value.trim().toLowerCase();
    let visible = 0;
    $$('.group-card').forEach(c => { const m = c.dataset.name.includes(q); c.hidden = !m; if (m) visible++; });
    $$('.gtable tbody tr').forEach(r => { r.hidden = !r.dataset.name.includes(q); });
    $('#noResults').hidden = visible > 0;
  });

  /* ---------- Card / table view (remembered) ---------- */
  function setView(v) {
    $$('.vt').forEach(b => b.classList.toggle('active', b.dataset.view === v));
    const cards = $('#view-cards'), table = $('#view-table');
    if (cards) cards.hidden = v !== 'cards';
    if (table) table.hidden = v !== 'table';
    try { localStorage.setItem('swcc-view', v); } catch (e) {}
  }
  $$('.vt').forEach(b => b.addEventListener('click', () => setView(b.dataset.view)));
  try { const v = localStorage.getItem('swcc-view'); if (v) setView(v); } catch (e) {}

  /* ---------- Share summary ---------- */
  const shareBtn = $('#shareBtn');
  if (shareBtn) shareBtn.addEventListener('click', async () => {
    const text = shareBtn.dataset.summary;
    if (navigator.share) {
      try { await navigator.share({ title: 'Wedding Cards Summary', text }); return; } catch (e) { if (e.name === 'AbortError') return; }
    }
    try {
      await navigator.clipboard.writeText(text);
      shareBtn.textContent = '✅';
      setTimeout(() => (shareBtn.textContent = '📤'), 1500);
    } catch (e) { alert(text); }
  });
})();
