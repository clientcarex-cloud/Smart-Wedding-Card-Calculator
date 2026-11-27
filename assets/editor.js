/* Weds Card — content editor with live preview (shop customiser + free e-invite editor). */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const cfg = window.ED || {};
  const hidden = $('#contentJson');
  if (!hidden) return;
  const esc = WCard.esc;

  let content = {};
  try { content = JSON.parse(hidden.value || '{}') || {}; } catch (e) { content = {}; }
  if (cfg.draftKey) {
    try {
      const d = JSON.parse(localStorage.getItem(cfg.draftKey) || 'null');
      if (d && d.content && (cfg.preferDraft || !hasText(content))) { content = d.content; if (d.theme && !cfg.forceTheme) setTheme(d.theme); }
    } catch (e) { /* storage blocked: fine */ }
  }
  content.events = Array.isArray(content.events) ? content.events : [];
  let variant = 0;

  function hasText(c) { return !!(c && (c.bride || c.groom || c.message || (c.events || []).length)); }
  function theme() { const r = $('input[name="theme"]:checked'); return r ? r.value : (cfg.theme || 'royal'); }
  function setTheme(t) { const r = $(`input[name="theme"][value="${t}"]`); if (r) r.checked = true; }

  /* ---------- fields ---------- */
  $$('[data-c]').forEach(el => {
    el.value = content[el.dataset.c] || '';
    el.addEventListener('input', () => { content[el.dataset.c] = el.value; update(); });
  });
  $$('input[name="theme"]').forEach(r => r.addEventListener('change', update));

  /* ---------- functions (events) ---------- */
  const box = $('#edEvents');
  function drawEvents() {
    box.innerHTML = content.events.map((ev, i) => `
      <div class="ed-ev" data-i="${i}">
        <div class="ed-ev-head">
          <input class="ed-ev-name" data-k="name" value="${esc(ev.name)}" placeholder="Function name" maxlength="40" aria-label="Function name">
          <button type="button" class="icon-btn sm" data-mv="-1" aria-label="Move up" ${i ? '' : 'disabled'}>↑</button>
          <button type="button" class="icon-btn sm danger" data-rm aria-label="Remove">🗑️</button>
        </div>
        <div class="ed-grid2">
          <label class="ed-f"><small>Date</small><input type="date" data-k="date" value="${esc(ev.date)}"></label>
          <label class="ed-f"><small>Time</small><input type="time" data-k="time" value="${esc(ev.time)}"></label>
        </div>
        <label class="ed-f"><small>Venue</small><input data-k="venue" value="${esc(ev.venue)}" maxlength="120" placeholder="Hall / lawn name"></label>
        ${cfg.address ? `<label class="ed-f"><small>Address <i>(for the map link)</i></small><input data-k="address" value="${esc(ev.address)}" maxlength="200" placeholder="Street, city"></label>` : ''}
      </div>`).join('');
    drawQuick();
  }
  box.addEventListener('input', e => {
    const row = e.target.closest('.ed-ev'); if (!row || !e.target.dataset.k) return;
    content.events[+row.dataset.i][e.target.dataset.k] = e.target.value; update();
  });
  box.addEventListener('click', e => {
    const row = e.target.closest('.ed-ev'); if (!row) return;
    const i = +row.dataset.i;
    if (e.target.closest('[data-rm]')) content.events.splice(i, 1);
    else if (e.target.closest('[data-mv]') && i > 0) [content.events[i - 1], content.events[i]] = [content.events[i], content.events[i - 1]];
    else return;
    drawEvents(); update();
  });
  function addEvent(name) {
    if (content.events.length >= 8) return;
    const last = content.events[content.events.length - 1];
    let date = '';
    if (last && last.date) { const d = new Date(last.date + 'T00:00'); d.setDate(d.getDate() + 1); date = d.toISOString().slice(0, 10); }
    content.events.push({ name: name || '', date, time: '', venue: last ? last.venue || '' : '', address: last ? last.address || '' : '' });
    drawEvents(); update();
    const inputs = $$('.ed-ev-name', box); if (!name && inputs.length) inputs[inputs.length - 1].focus();
  }
  $('#edAddEv').addEventListener('click', () => addEvent(''));
  function drawQuick() {
    const st = WCard.WORDING[$('#edStyle').value] || WCard.WORDING.modern;
    const have = content.events.map(e => (e.name || '').toLowerCase());
    const left = st.events.filter(n => !have.includes(n.toLowerCase()));
    $('#edQuick').innerHTML = left.length && content.events.length < 8 ? '<small>Quick add:</small> ' + left.map(n => `<button type="button" class="chip" data-q="${esc(n)}">＋ ${esc(n)}</button>`).join('') : '';
  }
  $('#edQuick').addEventListener('click', e => { const b = e.target.closest('[data-q]'); if (b) addEvent(b.dataset.q); });

  /* ---------- smart wording ---------- */
  function generate(next) {
    if (next) variant++;
    const s = WCard.suggest($('#edStyle').value, content, variant);
    Object.assign(content, s);
    $$('[data-c]').forEach(el => { if (el.dataset.c in s) el.value = content[el.dataset.c] || ''; });
    if (!content.events.length) WCard.WORDING[$('#edStyle').value].events.slice(0, 3).forEach(n => content.events.push({ name: n, date: '', time: '', venue: '', address: '' }));
    drawEvents(); update();
    const p = $('#cardPreview'); if (p) { p.classList.remove('pop'); void p.offsetWidth; p.classList.add('pop'); }
  }
  $('#edGen').addEventListener('click', () => generate(false));
  $('#edNext').addEventListener('click', () => generate(true));
  $('#edStyle').addEventListener('change', () => { drawQuick(); if (content.message || content.headline) generate(false); });

  /* ---------- preview + save ---------- */
  let saveT;
  function update() {
    hidden.value = JSON.stringify(content);
    WCard.render($('#cardPreview'), { theme: theme(), content, image: cfg.image });
    if (cfg.draftKey) {
      clearTimeout(saveT);
      saveT = setTimeout(() => { try { localStorage.setItem(cfg.draftKey, JSON.stringify({ content, theme: theme() })); } catch (e) { /* ignore */ } }, 300);
    }
    document.dispatchEvent(new CustomEvent('wc:change', { detail: { content, theme: theme() } }));
  }
  window.EDITOR = { get content() { return content; }, theme, update, clearDraft() { try { localStorage.removeItem(cfg.draftKey); } catch (e) { /* ignore */ } } };

  // preview modal on phones
  $$('[data-preview-open]').forEach(b => b.addEventListener('click', () => document.body.classList.add('show-preview')));
  $$('[data-preview-close]').forEach(b => b.addEventListener('click', () => document.body.classList.remove('show-preview')));

  drawEvents(); update();
})();
