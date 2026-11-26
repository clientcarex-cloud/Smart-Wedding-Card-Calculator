/* Smart Wedding Cards Calculator — UI behaviour */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const EVENTS = ['manja', 'sanchak', 'shadi', 'valima'];

  /* ---------- Show/hide PIN ---------- */
  $$('[data-toggle-pin]').forEach(btn => btn.addEventListener('click', () => {
    const input = btn.parentElement.querySelector('input');
    input.type = input.type === 'password' ? 'text' : 'password';
    btn.textContent = input.type === 'password' ? '👁️' : '🙈';
  }));

  // Digits only for PIN fields
  $$('input[name="pin"], input[name="pin2"]').forEach(i =>
    i.addEventListener('input', () => { i.value = i.value.replace(/\D/g, '').slice(0, 6); }));

  /* ---------- Count-up animation on hero ---------- */
  $$('[data-count]').forEach(el => {
    const target = +el.dataset.count;
    if (!target) return;
    let n = 0;
    const step = Math.max(1, Math.ceil(target / 30));
    const t = setInterval(() => {
      n = Math.min(target, n + step);
      el.textContent = n;
      if (n >= target) clearInterval(t);
    }, 25);
  });

  /* ---------- Form sheet ---------- */
  const sheet = $('#sheet');
  if (!sheet) return;
  const form = $('#groupForm');
  const membersInput = $('#f_members');

  const clamp = (v, min, max) => Math.max(min, Math.min(max, v));
  const members = () => Math.max(1, parseInt(membersInput.value, 10) || 1);

  function syncRow(k) {
    const row = $(`.ev-row[data-event="${k}"]`);
    const on = $(`#f_${k}_on`).checked;
    const count = $(`#f_${k}_count`);
    row.classList.toggle('is-off', !on);
    row.querySelector('.stepper').classList.toggle('disabled', !on);
    count.max = members();
    count.value = on ? clamp(parseInt(count.value, 10) || 0, 0, members()) : 0;
  }

  function updatePreview() {
    const parts = EVENTS
      .filter(k => $(`#f_${k}_on`).checked)
      .map(k => `${$(`.ev-row[data-event="${k}"] .ev-row-name`).textContent.trim()} ${$(`#f_${k}_count`).value}`);
    $('#preview').innerHTML = '💳 This group = <b>1 card</b>' +
      (parts.length ? `<br><small>${parts.join(' · ')}</small>` : '<br><small>Turn on the functions this group is invited to</small>');
  }

  function syncAll() { EVENTS.forEach(syncRow); updatePreview(); }

  function openForm(data) {
    form.reset();
    $('#f_id').value = data ? data.id : 0;
    $('#f_name').value = data ? data.name : '';
    membersInput.value = data ? data.members : 1;
    EVENTS.forEach(k => {
      $(`#f_${k}_on`).checked = data ? !!data[`${k}_on`] : false;
      $(`#f_${k}_count`).value = data ? data[`${k}_count`] : 0;
    });
    $('#sheetTitle').textContent = data ? '✏️ Edit Member Group' : '➕ Add Member Group';
    $('#saveBtn').textContent = data ? '💾 Update Group' : '💾 Save Group';
    syncAll();
    sheet.hidden = false;
    document.body.style.overflow = 'hidden';
    setTimeout(() => $('#f_name').focus(), 250);
  }

  function closeForm() { sheet.hidden = true; document.body.style.overflow = ''; }

  $$('[data-open-form]').forEach(b => b.addEventListener('click', () => openForm(null)));
  $$('[data-edit]').forEach(b => b.addEventListener('click', () => openForm(JSON.parse(b.dataset.edit))));
  $$('[data-close-form]').forEach(b => b.addEventListener('click', closeForm));
  sheet.addEventListener('click', e => { if (e.target === sheet) closeForm(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !sheet.hidden) closeForm(); });

  // Steppers
  $$('[data-stepper]').forEach(st => {
    const input = st.querySelector('input');
    st.querySelectorAll('[data-step]').forEach(btn => btn.addEventListener('click', () => {
      const min = +input.min || 0;
      const max = input.max ? +input.max : 100000;
      input.value = clamp((parseInt(input.value, 10) || 0) + +btn.dataset.step, min, max);
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }));
  });

  membersInput.addEventListener('input', syncAll);
  EVENTS.forEach(k => {
    const toggle = $(`#f_${k}_on`);
    const count = $(`#f_${k}_count`);
    toggle.addEventListener('change', () => {
      // Turning an event on defaults to all members
      if (toggle.checked && (+count.value || 0) === 0) count.value = members();
      syncRow(k); updatePreview();
    });
    count.addEventListener('input', updatePreview);
    count.addEventListener('change', () => { syncRow(k); updatePreview(); });
  });
  $$('[data-all]').forEach(b => b.addEventListener('click', () => {
    const k = b.closest('.ev-row').dataset.event;
    $(`#f_${k}_count`).value = members();
    syncRow(k); updatePreview();
  }));

  form.addEventListener('submit', () => { syncAll(); $('#saveBtn').disabled = true; });

  /* ---------- Search ---------- */
  const search = $('#search');
  if (search) search.addEventListener('input', () => {
    const q = search.value.trim().toLowerCase();
    let visible = 0;
    $$('.group-card').forEach(c => { const m = c.dataset.name.includes(q); c.hidden = !m; if (m) visible++; });
    $$('.gtable tbody tr').forEach(r => { r.hidden = !r.dataset.name.includes(q); });
    $('#noResults').hidden = visible > 0;
  });

  /* ---------- View toggle (remembered) ---------- */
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
      shareBtn.textContent = '✅ Copied!';
      setTimeout(() => (shareBtn.textContent = '📤 Share Summary'), 2000);
    } catch (e) { alert(text); }
  });
})();
