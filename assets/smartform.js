/* Weds Card — smart Muslim invitation details form.
   Bride side → the card invites to the Nikah (Valima in the small side box);
   groom side → the card invites to the Valima (Nikah in the side box).
   Keeps input[name=content] + the live preview in sync, and exposes window.EDITOR like editor.js.
   cfg (window.ED): { theme, image, side, draftKey, preferDraft, saveUrl, csrf } */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const cfg = window.ED || {};
  const hidden = $('#contentJson'), form = $('#smartForm');
  if (!hidden || !form) return;

  const BY_SIDE = {
    bride: { title: 'Marriage Ceremony', relation: 'of our daughter' },
    groom: { title: 'Valima Ceremony', relation: 'of our son' },
  };
  const FN = () => ({ date: '', hijri: '', hoff: -1, time: '', venue: '', address: '', dinner: '', dvenue: '', daddress: '' });
  function defaults(side) {
    return Object.assign({
      side, top: 'In the name of Allah\nThe most beneficent and merciful', guard_label: 'Under the Guardianship of :', guardians: '',
      hosts: '', invite: 'Solicit your gracious presence on the auspicious occasion of the',
      bride: '', bride_q: '', bride_parent: '', groom: '', groom_q: '', groom_parent: '',
      insha: 1, box: 1, nikah: Object.assign(FN(), { time: 'After Namaz-e-Zohar' }), valima: FN(),
      closing: 'With Best Compliments From : Near & Dear', rsvp: '',
    }, BY_SIDE[side]);
  }

  /* ---------- starting data: page content → saved draft (guests) → defaults ---------- */
  let content = {};
  try { content = JSON.parse(hidden.value || '{}') || {}; } catch (e) { content = {}; }
  if (!(content.inv && content.inv.side)) {   // typed before logging in? pick it up
    try {
      const d = JSON.parse(localStorage.getItem(cfg.draftKey || 'wc_details') || 'null');
      if (d && d.content && d.content.inv) { content = d.content; if (d.theme) setTheme(d.theme); }
    } catch (e) { /* storage blocked */ }
  }
  const side0 = (content.inv && content.inv.side) || (BY_SIDE[cfg.side] ? cfg.side : form.dataset.side) || 'bride';
  let inv = Object.assign(defaults(side0), content.inv || {});
  inv.nikah = Object.assign(FN(), inv.nikah || {});
  inv.valima = Object.assign(FN(), inv.valima || {});

  function theme() { const r = $('input[name="theme"]:checked'); return r ? r.value : (cfg.theme || 'pearl'); }
  function setTheme(t) { const r = $(`input[name="theme"][value="${t}"]`); if (r) r.checked = true; }

  /* ---------- reading / writing dotted paths ("nikah.date") ---------- */
  const get = p => p.split('.').reduce((o, k) => (o == null ? '' : o[k]), inv);
  function set(p, v) { const ks = p.split('.'); const last = ks.pop(); ks.reduce((o, k) => o[k], inv)[last] = v; }
  function fill() {
    $$('[data-i]', form).forEach(el => {
      const v = get(el.dataset.i);
      if (el.type === 'checkbox') el.checked = !!+v; else el.value = v == null ? '' : v;
    });
    $$('input[name="inv_side"]', form).forEach(r => { r.checked = r.value === inv.side; });
  }

  /* ---------- side: changes the main function, the side box and the wording ---------- */
  function applySide() {
    const b = inv.side === 'bride';
    form.dataset.side = inv.side;
    const t = (k, s) => $$(`[data-sl="${k}"]`, form).forEach(el => { el.textContent = s; });
    t('hosts', b ? "Bride's parents (who invite)" : "Groom's parents (who invite)");
    t('hostsLbl', b ? 'Names as printed — e.g. Mrs. & Mr. Mohammed Aleem Hussain' : 'Names as printed — e.g. Mrs. & Mr. Gulam Maqbool Ahmed');
    t('brideLbl', b ? 'Bride — your daughter' : 'Bride');
    t('groomLbl', b ? 'Groom' : 'Groom — your son');
    t('nikahT', b ? 'Nikah — main function on your card' : 'Nikah — small side box');
    t('valimaT', b ? 'Valima — small side box' : 'Valima — main function on your card');
    $$('.sf-fn', form).forEach(bl => {
      const main = bl.dataset.fn === (b ? 'nikah' : 'valima');
      bl.classList.toggle('sf-main', main);
      bl.querySelector('.ed-title > span').textContent = main ? '5' : '6';
      bl.classList.toggle('sf-off', !main && !inv.box);
    });
  }
  function switchSide(side) {
    if (!BY_SIDE[side] || side === inv.side) return;
    const old = BY_SIDE[inv.side];
    inv.side = side;
    // swap the side-dependent wording only where the user kept our suggestion
    for (const k of ['title', 'relation']) if (!inv[k] || inv[k] === old[k]) inv[k] = BY_SIDE[side][k];
    fill(); applySide(); update();
  }
  $$('input[name="inv_side"]', form).forEach(r => r.addEventListener('change', () => switchSide(r.value)));

  /* ---------- Hijri date follows the Gregorian date (with a ±1 day fix for local moon sighting) ---------- */
  function autoHijri(k) {
    const f = inv[k];
    f.hijri = f.date ? WCard.hijri(f.date, f.hoff) : '';
    const el = $(`[data-i="${k}.hijri"]`, form); if (el) el.value = f.hijri;
  }
  form.addEventListener('click', e => {
    const h = e.target.closest('[data-hoff]');
    if (h) {
      const [k, d] = h.dataset.hoff.split(':');
      if (!inv[k].date) return;
      inv[k].hoff = Math.max(-2, Math.min(2, (inv[k].hoff | 0) + +d));
      autoHijri(k); update(); return;
    }
    const c = e.target.closest('.sf-chips [data-v]');
    if (c) {
      const p = c.closest('.sf-chips').dataset.for;
      set(p, c.dataset.v);
      const el = $(`[data-i="${p}"]`, form); if (el) el.value = c.dataset.v;
      update();
    }
  });

  /* ---------- typing ---------- */
  form.addEventListener('input', e => {
    const el = e.target, p = el.dataset && el.dataset.i;
    if (!p) return;
    if (el.type === 'checkbox') {
      set(p, el.checked ? 1 : 0);
      if (p === 'box') { $$('[data-i="box"]', form).forEach(x => { x.checked = el.checked; }); applySide(); }
    } else set(p, el.value);
    const m = p.match(/^(nikah|valima)\.date$/);
    if (m) {
      autoHijri(m[1]);
      // the Valima is usually a day or two after the Nikah: suggest it once
      if (m[1] === 'nikah' && el.value && !inv.valima.date) {
        const d = new Date(el.value + 'T12:00'); d.setDate(d.getDate() + 2);
        inv.valima.date = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        $('[data-i="valima.date"]', form).value = inv.valima.date; autoHijri('valima');
      }
    }
    update();
  });
  $$('input[name="theme"]').forEach(r => r.addEventListener('change', update));

  /* ---------- content for the card renderer, orders and the 3D viewer ---------- */
  function build() {
    const b = inv.side === 'bride', strip = WCard.noRel;
    const ev = (name, f) => ({ name, date: f.date, time: f.dinner, venue: f.venue || f.dvenue, address: f.address || f.daddress });
    const evs = [];
    if (inv.nikah.date || inv.nikah.venue) evs.push(ev('Nikah', inv.nikah));
    if (inv.valima.date || inv.valima.venue) evs.push(ev('Valima', inv.valima));
    if (!b) evs.reverse();
    content = Object.assign(content, {
      inv: JSON.parse(JSON.stringify(inv)),
      headline: inv.top, hosts: inv.hosts, intro: [inv.invite, inv.title, inv.relation].filter(Boolean).join(' '),
      bride: inv.bride, groom: inv.groom,
      bride_family: inv.bride_parent ? 'D/o ' + strip(inv.bride_parent) : '',
      groom_family: inv.groom_parent ? 'S/o ' + strip(inv.groom_parent) : '',
      blessing: inv.guardians.replace(/\n+/g, ' '), message: '', events: evs, closing: inv.closing, rsvp: inv.rsvp,
    });
    return content;
  }

  let saveT, serverT, lastSent = '';
  const status = $('#sfStatus');
  function update() {
    build();
    hidden.value = JSON.stringify(content);
    WCard.render($('#cardPreview'), { theme: theme(), content, image: cfg.image });
    clearTimeout(saveT);
    if (cfg.draftKey) saveT = setTimeout(() => { try { localStorage.setItem(cfg.draftKey, JSON.stringify({ content, theme: theme() })); } catch (e) { /* ignore */ } }, 300);
    if (cfg.saveUrl) { clearTimeout(serverT); serverT = setTimeout(saveServer, 1200); if (status) status.textContent = '…'; }
    document.dispatchEvent(new CustomEvent('wc:change', { detail: { content, theme: theme() } }));
  }
  /** Signed-in users: details are saved to the account, so every design in the shop shows them. */
  function saveServer() {
    const body = JSON.stringify(content);
    if (body === lastSent) { if (status) status.textContent = '✓ Saved'; return; }
    const fd = new FormData(); fd.append('ajax', '1'); fd.append('csrf', cfg.csrf); fd.append('content', body);
    fetch(cfg.saveUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(r => r.json()).then(j => { if (j.ok) lastSent = body; if (status) status.textContent = j.ok ? '✓ Saved to your account' : '⚠️ ' + (j.msg || 'Not saved'); })
      .catch(() => { if (status) status.textContent = '⚠️ Offline — will save on the next change'; });
  }
  window.EDITOR = {
    get content() { return content; }, theme, update,
    missing() {
      if (!inv.bride || !inv.groom) return $(`[data-i="${inv.side === 'bride' ? 'bride' : 'groom'}"]`, form);
      const own = inv.side === 'bride' ? 'nikah' : 'valima';
      if (!inv[own].date) return $(`[data-i="${own}.date"]`, form);
      return null;
    },
    clearDraft() { try { localStorage.removeItem(cfg.draftKey); } catch (e) { /* ignore */ } },
  };

  $$('[data-preview-open]').forEach(b => b.addEventListener('click', () => document.body.classList.add('show-preview')));
  $$('[data-preview-close]').forEach(b => b.addEventListener('click', () => document.body.classList.remove('show-preview')));

  for (const k of ['nikah', 'valima']) if (inv[k].date && !inv[k].hijri) inv[k].hijri = WCard.hijri(inv[k].date, inv[k].hoff);
  fill(); applySide();
  build(); lastSent = cfg.saveUrl && content.inv ? JSON.stringify(content) : '';
  update();
})();
