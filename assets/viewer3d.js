/* Weds Card — 3D printed-card viewer.
   Draws the real card format (flat / folded / gatefold / boxed) plus its envelope in CSS 3D:
   drag to turn it all the way round, open & close it, zoom in, and see the gold foil catch the light.
   Real photos (gallery) and a 360° photo spin (turntable frames) get their own tabs.
   Needs assets/cards.js (WCard). Usage: WView.mount(el, data) → { update(content, theme) } */
(function (root) {
  'use strict';
  const esc = s => WCard.esc(s);
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------- colours per theme: paper, deep, ink, foil, motif ---------- */
  const PAL = {
    pearl:    { bg: '#e6f0e2', bg2: '#cfe0c8', ink: '#7d1934', foil: 'gold', motif: 'roses', petal: '#ffffff', petal2: '#d9e4c8', leaf: '#93b07e' },
    blush:    { bg: '#fdeef2', bg2: '#f6cfdc', ink: '#8a2f52', foil: 'rose', motif: 'roses', petal: '#fff6f8', petal2: '#f5c2d2', leaf: '#c7d6b0' },
    royal:    { bg: '#6d1a39', bg2: '#3a0a1d', ink: '#f3d79a', foil: 'gold', motif: 'ornate' },
    emerald:  { bg: '#12604a', bg2: '#0a3328', ink: '#f0d898', foil: 'gold', motif: 'jaali' },
    midnight: { bg: '#1b2440', bg2: '#0a0e1b', ink: '#e6c98d', foil: 'gold', motif: 'stars' },
    marigold: { bg: '#ffd25a', bg2: '#ffa92a', ink: '#6b2a07', foil: 'copper', motif: 'ornate' },
    lotus:    { bg: '#fff1df', bg2: '#ffd9ae', ink: '#8a3412', foil: 'copper', motif: 'ornate' },
    peacock:  { bg: '#0f6b73', bg2: '#073a40', ink: '#f6d27a', foil: 'gold', motif: 'jaali' },
    ivory:    { bg: '#fdfaf3', bg2: '#efe6d3', ink: '#3d3a35', foil: 'gold', motif: 'minimal' },
    noor:     { bg: '#f7f1e5', bg2: '#ebe0cc', ink: '#6b4430', foil: 'copper', motif: 'roses', petal: '#fbf8f1', petal2: '#efe6d6', leaf: '#e6dccb' },
    gulab:    { bg: '#e6eedf', bg2: '#d3e0c9', ink: '#8c1d3a', foil: 'gold', motif: 'roses', petal: '#ffffff', petal2: '#eef1e4', leaf: '#cdd9bf' },
  };
  const FOIL = {
    gold:   'linear-gradient(115deg,#8a6420 0%,#e9c873 22%,#fff1c2 32%,#c79a3e 46%,#f4dc95 62%,#9c7429 80%,#e8c977 100%)',
    rose:   'linear-gradient(115deg,#9b5a4d 0%,#e7b1a1 25%,#fde3d8 35%,#c98676 50%,#f0c4b6 66%,#a8695a 100%)',
    copper: 'linear-gradient(115deg,#7a3a12 0%,#d98a4a 25%,#ffd6a8 35%,#b2602a 50%,#e8a46a 66%,#8a4518 100%)',
  };
  const FOILC = { gold: '#b98b2c', rose: '#c98676', copper: '#b2602a' };
  const pal = t => PAL[t] || PAL.royal;

  /* ---------- decorative pieces ---------- */
  function medallion(text, foil) {
    const g = `url(#mg${foil})`;
    const half = `<path d="M100 8c10 14 6 24-4 30 14-2 26 6 24 20-10-8-20-6-26 2 18 0 34 10 40 26 8-6 18-6 24 2-10 0-16 6-16 14 14 4 22 14 22 26H100z" fill="#2a2116" stroke="${g}" stroke-width="2.4"/>
      <path d="M100 26c6 8 4 14-2 18M118 60c8 4 14 10 16 18M150 92c6 2 10 6 12 12" fill="none" stroke="${g}" stroke-width="1.6"/>
      <circle cx="132" cy="92" r="3" fill="${g}"/><circle cx="112" cy="50" r="2.4" fill="${g}"/>`;
    return `<svg class="v-medal" viewBox="0 0 200 250" aria-hidden="true"><defs><linearGradient id="mg${foil}" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="#8a6420"/><stop offset=".35" stop-color="#ffe9a8"/><stop offset=".6" stop-color="#b98a32"/><stop offset="1" stop-color="#f0d38a"/></linearGradient></defs>
      <g>${half}</g><g transform="translate(200 0) scale(-1 1)">${half}</g>
      <g transform="translate(0 250) scale(1 -1)">${half}</g><g transform="translate(200 250) scale(-1 -1)">${half}</g>
      <rect x="10" y="108" width="180" height="34" rx="4" fill="${g}" stroke="#2a2116" stroke-width="3"/>
      <rect x="16" y="113" width="168" height="24" rx="2" fill="none" stroke="#5b4416" stroke-width=".8" stroke-dasharray="2 2"/>
      </svg><span class="v-plate" style="--len:${Math.max(10, text.length)}">${esc(text)}</span>`;
  }
  const corner = c => `<svg viewBox="0 0 100 100" class="v-corner v-corner-${c}" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.6">
    <path d="M4 60V12q0-8 8-8h48"/><path d="M14 52V20q0-6 6-6h32"/><path d="M20 30c10 0 14-6 14-14M30 20c0 8 6 14 16 12"/>
    <circle cx="22" cy="22" r="3" fill="currentColor"/></g></svg>`;

  function roseImg(p, foil, corner, size, seed) {
    return `<img class="v-rose v-rose-${corner}" style="--s:${size}" alt="" src="${WCard.rosesURL({ corner, seed, count: 5, petal: p.petal, petal2: p.petal2, leaf: p.leaf, line: FOILC[foil], sw: 2 })}">`;
  }

  /** Paper with the theme's motif. Used for covers, inner flaps and backs. */
  function paper(theme, kind, opt) {
    const p = pal(theme), foil = p.foil;
    let art = '';
    if (p.motif === 'roses') {
      if (kind === 'cover') art = roseImg(p, foil, 'tl', .62, 5) + roseImg(p, foil, 'tr', .62, 9) + roseImg(p, foil, 'bl', .62, 13) + roseImg(p, foil, 'br', .62, 17);
      else if (kind === 'flap') art = roseImg(p, foil, opt === 'r' ? 'tr' : 'tl', .9, 21) + roseImg(p, foil, opt === 'r' ? 'br' : 'bl', .9, 27);
      else if (kind === 'back') art = roseImg(p, foil, 'br', .5, 31);
      else art = roseImg(p, foil, 'tl', .42, 35) + roseImg(p, foil, 'br', .42, 39);
    } else if (p.motif !== 'minimal') {
      art = ['tl', 'tr', 'bl', 'br'].map(corner).join('');
    }
    return `<div class="v-paper v-m-${p.motif} v-${kind}" style="--bg:${p.bg};--bg2:${p.bg2};--ink:${p.ink};--foilc:${FOILC[foil]}">${art}<i class="v-tex"></i></div>`;
  }

  function names(c) { return [c.bride, c.groom].filter(Boolean).map(s => s.split(' ')[0]).join(' & ') || 'Your Names'; }
  function plateText(c) { return c.groom && c.bride ? `${names(c)} Invitation` : 'Wedding Invitation'; }

  function coverArt(theme, c, withFoil) {
    const p = pal(theme);
    return `<div class="v-cover">${paper(theme, 'cover')}
      <div class="v-medal-wrap">${medallion(plateText(c), p.foil)}</div>
      ${withFoil ? `<i class="v-foil" style="--foil:${FOIL[p.foil]}"></i>` : ''}</div>`;
  }

  function insert(theme, c, image) { return `<div class="v-insert">${WCard.html({ theme, content: c, image })}</div>`; }

  function backCover(theme, c) {
    const p = pal(theme);
    return `<div class="v-back">${paper(theme, 'back')}<div class="v-back-in" style="color:${p.ink}">
      <span class="v-mono">${esc((c.bride || 'A')[0] || 'A')}<i>&amp;</i>${esc((c.groom || 'F')[0] || 'F')}</span>
      <small>${esc(c.closing || 'With best compliments')}</small><em>Weds Card</em></div></div>`;
  }

  function envelope(theme, c, side) {
    const p = pal(theme);
    if (side === 'back') {
      return `<div class="v-env v-env-back">${paper(theme, 'plain')}<svg class="v-envflap" viewBox="0 0 100 70" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 0h100L56 52q-6 5-12 0z" fill="${p.bg2}" stroke="${FOILC[p.foil]}" stroke-width=".5"/></svg>
        <span class="v-seal" style="--foil:${FOIL[p.foil]}">${esc((c.bride || 'A')[0])}${esc((c.groom || 'F')[0])}</span></div>`;
    }
    const from = c.hosts || c.closing || 'The family';
    return `<div class="v-env">${paper(theme, 'plain')}<div class="v-env-in" style="color:${p.ink}">
      <div class="v-env-title"><b>Wedding</b><span>Invitation</span></div>
      <div class="v-env-to"><span>To,</span><i></i><i></i></div>
      <div class="v-env-from"><small>From :</small><b>${esc(from)}</b>${c.rsvp ? `<small>${esc(c.rsvp)}</small>` : ''}</div>
    </div></div>`;
  }

  /* ---------- models (px sizes so faces line up) ---------- */
  function face(cls, inner, tf) { return `<div class="v-f ${cls}" style="transform:${tf || 'none'}">${inner}</div>`; }

  function model(fmt, d, W, H) {
    const t = d.theme, c = d.content || {};
    if (fmt === 'gatefold') {
      const half = (side) => `<div class="v-slice" style="width:${W}px;left:${side === 'l' ? 0 : -W / 2}px">${coverArt(t, c, true)}</div>`;
      return `<div class="v-obj v-gate" style="width:${W}px;height:${H}px">
        <div class="v-panel v-base">${face('v-front', paper(t, 'inside') + insert(t, c, d.image))}${face('v-backf', backCover(t, c), 'rotateY(180deg)')}</div>
        <div class="v-door v-l" style="width:${W / 2}px">${face('v-front', half('l'))}${face('v-backf', paper(t, 'flap', 'l'), 'rotateY(180deg)')}</div>
        <div class="v-door v-r" style="width:${W / 2}px">${face('v-front', half('r'))}${face('v-backf', paper(t, 'flap', 'r'), 'rotateY(180deg)')}</div>
      </div>`;
    }
    if (fmt === 'folded') {
      return `<div class="v-obj v-book" style="width:${W}px;height:${H}px">
        <div class="v-panel v-base">${face('v-front', paper(t, 'inside') + insert(t, c, d.image))}${face('v-backf', backCover(t, c), 'rotateY(180deg)')}</div>
        <div class="v-door v-cov" style="width:${W}px">${face('v-front', coverArt(t, c, true))}${face('v-backf', paper(t, 'flap', 'l') + blessingPage(t, c), 'rotateY(180deg)')}</div>
      </div>`;
    }
    if (fmt === 'boxed') {
      const D = Math.round(W * .16), L = Math.round(W * .05);
      return `<div class="v-obj v-box" style="width:${W}px;height:${H}px">
        ${cuboid(W, H, D, 'v-tray', { back: backCover(t, c), front: paper(t, 'inside') + insert(t, c, d.image), side: paper(t, 'plain') }, D / 2, true)}
        <div class="v-lid" style="transform-origin:50% 0 ${D}px">${cuboid(W + 6, H + 6, L, 'v-lidbox', { front: coverArt(t, c, true), back: paper(t, 'plain'), side: paper(t, 'plain') }, D + L / 2)}</div>
      </div>`;
    }
    // flat
    return `<div class="v-obj v-flat" style="width:${W}px;height:${H}px">
      ${cuboid(W, H, 4, 'v-slab', { front: insert(t, c, d.image), back: backCover(t, c), side: paper(t, 'plain') }, 0)}
    </div>`;
  }

  function blessingPage(t, c) {
    const p = pal(t);
    return `<div class="v-bless" style="color:${p.ink}"><b>${esc(c.headline || 'With the blessings of the Almighty')}</b>
      ${c.blessing ? `<span>With the blessings of</span><em>${esc(c.blessing)}</em>` : ''}
      ${c.message ? `<p>${esc(c.message)}</p>` : ''}</div>`;
  }

  /** A box: front at +d/2 … (or an open tray: no front face, the 'front' content becomes its floor). */
  function cuboid(w, h, d, cls, f, z, open) {
    const side = f.side || '';
    const faces = [
      open ? face('v-floor', f.front, `translateZ(${-d / 2 + 1}px)`) : face('v-front', f.front, `translateZ(${d / 2}px)`),
      face('v-backf', f.back, `rotateY(180deg) translateZ(${d / 2}px)`),
      `<div class="v-f v-side" style="width:${d}px;left:${(w - d) / 2}px;transform:rotateY(90deg) translateZ(${w / 2}px)">${side}</div>`,
      `<div class="v-f v-side" style="width:${d}px;left:${(w - d) / 2}px;transform:rotateY(-90deg) translateZ(${w / 2}px)">${side}</div>`,
      `<div class="v-f v-side" style="height:${d}px;top:${(h - d) / 2}px;transform:rotateX(90deg) translateZ(${h / 2}px)">${side}</div>`,
      `<div class="v-f v-side" style="height:${d}px;top:${(h - d) / 2}px;transform:rotateX(-90deg) translateZ(${h / 2}px)">${side}</div>`,
    ];
    if (open) { // inner walls so the open tray looks solid from the front
      faces.push(`<div class="v-f v-side v-in" style="width:${d}px;left:${(w - d) / 2}px;transform:rotateY(-90deg) translateZ(${-w / 2 + 2}px)">${side}</div>`,
        `<div class="v-f v-side v-in" style="width:${d}px;left:${(w - d) / 2}px;transform:rotateY(90deg) translateZ(${-w / 2 + 2}px)">${side}</div>`);
    }
    return `<div class="v-cub ${cls}" style="width:${w}px;height:${h}px;margin:${-h / 2}px 0 0 ${-w / 2}px;transform:translateZ(${z}px)">${faces.join('')}</div>`;
  }

  /* ---------- the viewer ---------- */
  const VIEWS = {
    flat:     [['front', '🃏 Front'], ['back', '↩️ Back'], ['envelope', '✉️ Envelope'], ['spin', '🔄 Spin']],
    folded:   [['closed', '📕 Cover'], ['open', '📖 Open'], ['inside', '🔍 Inside'], ['back', '↩️ Back'], ['envelope', '✉️ Envelope'], ['spin', '🔄 Spin']],
    gatefold: [['closed', '🚪 Closed'], ['open', '✨ Open'], ['inside', '🔍 Inside'], ['back', '↩️ Back'], ['envelope', '✉️ Envelope'], ['spin', '🔄 Spin']],
    boxed:    [['closed', '🎁 Box'], ['open', '✨ Open lid'], ['inside', '🔍 Inside'], ['back', '↩️ Bottom'], ['spin', '🔄 Spin']],
  };

  function mount(el, data) {
    const d = Object.assign({ format: 'flat', theme: 'royal', content: {}, gallery: [], spin: [], features: [] }, data);
    const hasEnv = d.format !== 'boxed' && (d.features || []).includes('envelope');
    const views = VIEWS[d.format].filter(([k]) => k !== 'envelope' || hasEnv);
    const tabs = [['3d', '🧊 3D view']];
    if (d.gallery.length) tabs.push(['photos', `📷 Real photos (${d.gallery.length})`]);
    if (d.spin.length > 3) tabs.push(['spin360', '🔄 360° photo']);

    el.classList.add('v3d');
    el.innerHTML = `
      ${tabs.length > 1 ? `<div class="v-tabs" role="tablist">${tabs.map(([k, l], i) => `<button type="button" role="tab" data-tab="${k}" class="${i ? '' : 'on'}">${l}</button>`).join('')}</div>` : ''}
      <div class="v-pane v-pane-3d" data-pane="3d">
        <div class="v-stage" tabindex="0" aria-label="3D card. Drag to turn, use the buttons to open it.">
          <div class="v-glow"></div><div class="v-rig"></div><div class="v-shadow"></div>
          <div class="v-hint">👆 Drag to turn · ✌️ pinch to zoom</div>
        </div>
        <div class="v-ctrl">${views.map(([k, l]) => `<button type="button" class="chip" data-view="${k}">${l}</button>`).join('')}</div>
      </div>
      ${d.gallery.length ? `<div class="v-pane v-photos" data-pane="photos" hidden>
        <figure class="v-main"><img alt="" src="${esc(d.gallery[0].src)}"><figcaption>${esc(d.gallery[0].label || '')}</figcaption><span class="v-zoomhint">🔍 Tap to zoom</span></figure>
        <div class="v-thumbs">${d.gallery.map((g, i) => `<button type="button" data-ph="${i}" class="${i ? '' : 'on'}"><img alt="${esc(g.label)}" src="${esc(g.src)}" loading="lazy"><small>${esc(g.label)}</small></button>`).join('')}</div>
      </div>` : ''}
      ${d.spin.length > 3 ? `<div class="v-pane v-spin" data-pane="spin360" hidden>
        <div class="v-spin-stage"><img alt="360° view" draggable="false"><div class="v-spin-load">Loading 0%</div></div>
        <div class="v-ctrl"><button type="button" class="chip" data-spinplay>▶️ Auto rotate</button><small class="muted">Drag left / right to turn the real card</small></div>
      </div>` : ''}`;

    const stage = el.querySelector('.v-stage'), rig = el.querySelector('.v-rig');
    const st = { ry: -24, rx: 8, z: 1, vy: 0, open: false, obj: 'card', auto: false, drag: null, view: '' };
    let W = 0, H = 0, fit = 1;

    function build() {
      const sw = stage.clientWidth, sh = stage.clientHeight;
      H = Math.round(Math.min(sh * .76, (sw * .6) * 7 / 5));
      W = Math.round(H * 5 / 7);
      const spread = d.format === 'boxed' || d.format === 'flat' ? 1.2 : 2.1;
      fit = Math.min(1, (sw * .94) / (W * spread));
      rig.innerHTML = st.obj === 'envelope'
        ? `<div class="v-obj v-envobj" style="width:${W}px;height:${H}px">${cuboid(W, H, 3, 'v-slab', { front: envelope(d.theme, d.content, 'front'), back: envelope(d.theme, d.content, 'back'), side: paper(d.theme, 'plain') }, 0)}</div>`
        : model(d.format, d, W, H);
      rig.style.width = W + 'px'; rig.style.height = H + 'px';
      rig.style.marginLeft = -W / 2 + 'px'; rig.style.marginTop = -H / 2 + 'px';
      el.classList.toggle('is-open', st.open);
      apply();
    }
    function apply() {
      const open = st.open && st.obj === 'card';
      const sc = st.z * (open ? fit : Math.min(1, fit * 1.6));
      const tx = open && d.format === 'folded' ? W / 2 : 0;
      rig.style.transform = `translateX(${tx * sc}px) scale(${sc}) rotateX(${st.rx}deg) rotateY(${st.ry}deg)`;
      const a = ((st.ry % 360) + 360) % 360;
      rig.style.setProperty('--shine', (a / 360 * 260 - 80).toFixed(1) + '%');
      el.querySelector('.v-shadow').style.transform = `translateX(-50%) scaleX(${(open ? 1.9 : 1) * sc * (0.75 + 0.25 * Math.abs(Math.cos(a * Math.PI / 180)))})`;
    }
    function setOpen(o) { st.open = o; el.classList.toggle('is-open', o); apply(); }
    function tween(to, ms = 900) {
      const from = { ry: st.ry, rx: st.rx, z: st.z }, t0 = performance.now();
      // turn the short way round
      let dy = (to.ry ?? from.ry) - from.ry; dy = ((dy + 540) % 360) - 180;
      const ease = k => 1 - Math.pow(1 - k, 3);
      cancelAnimationFrame(st.tw);
      const step = now => {
        const k = reduce ? 1 : Math.min(1, (now - t0) / ms), e = ease(k);
        st.ry = from.ry + dy * e; st.rx = from.rx + ((to.rx ?? from.rx) - from.rx) * e; st.z = from.z + ((to.z ?? from.z) - from.z) * e;
        apply(); if (k < 1) st.tw = requestAnimationFrame(step);
      };
      st.tw = requestAnimationFrame(step);
    }
    function go(view) {
      st.view = view; st.auto = view === 'spin';
      el.querySelectorAll('[data-view]').forEach(b => b.classList.toggle('on', b.dataset.view === view));
      const wantObj = view === 'envelope' ? 'envelope' : 'card';
      if (wantObj !== st.obj) { st.obj = wantObj; st.open = false; build(); }
      if (view === 'spin') { st.vy = 0; return; }
      if (view === 'envelope') { setOpen(false); tween({ ry: -18, rx: 6, z: 1 }); return; }
      if (view === 'back') { setOpen(false); tween({ ry: 180, rx: 6, z: 1 }); return; }
      if (view === 'open') { tween({ ry: 0, rx: 4, z: 1 }); setTimeout(() => setOpen(true), 120); return; }
      if (view === 'inside') { tween({ ry: 0, rx: 0, z: d.format === 'boxed' ? 1.25 : 1.55 }); setOpen(true); return; }
      setOpen(false); tween({ ry: view === 'front' ? 0 : -24, rx: 8, z: 1 });
    }

    /* drag / inertia / zoom */
    const pts = new Map();
    stage.addEventListener('pointerdown', e => {
      stage.setPointerCapture(e.pointerId); pts.set(e.pointerId, e);
      st.drag = { x: e.clientX, y: e.clientY, t: performance.now() }; st.auto = false; st.vy = 0; cancelAnimationFrame(st.tw);
      el.classList.add('v-touched'); el.querySelectorAll('[data-view="spin"]').forEach(b => b.classList.remove('on'));
    });
    stage.addEventListener('pointermove', e => {
      if (!pts.has(e.pointerId)) return;
      if (pts.size === 2) {
        const [a, b] = [...pts.values()], d0 = Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);
        pts.set(e.pointerId, e);
        const [a2, b2] = [...pts.values()], d1 = Math.hypot(a2.clientX - b2.clientX, a2.clientY - b2.clientY);
        st.z = Math.max(.6, Math.min(2.4, st.z * (d1 / (d0 || d1)))); apply(); return;
      }
      pts.set(e.pointerId, e);
      if (!st.drag) return;
      const dx = e.clientX - st.drag.x, dy = e.clientY - st.drag.y, now = performance.now();
      st.ry += dx * .45; st.rx = Math.max(-35, Math.min(35, st.rx - dy * .25));
      st.vy = dx * .45 / Math.max(8, now - st.drag.t) * 16;
      st.drag = { x: e.clientX, y: e.clientY, t: now }; apply();
    });
    const up = e => { pts.delete(e.pointerId); if (!pts.size) st.drag = null; };
    stage.addEventListener('pointerup', up); stage.addEventListener('pointercancel', up);
    stage.addEventListener('wheel', e => { if (!e.ctrlKey && !e.metaKey && Math.abs(e.deltaY) < 40) return; e.preventDefault(); st.z = Math.max(.6, Math.min(2.4, st.z * (e.deltaY > 0 ? .92 : 1.08))); apply(); }, { passive: false });
    stage.addEventListener('dblclick', () => go(st.open ? 'closed' : 'open'));
    stage.addEventListener('keydown', e => {
      if (e.key === 'ArrowLeft') { st.ry -= 15; apply(); } else if (e.key === 'ArrowRight') { st.ry += 15; apply(); }
      else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(st.open ? 'closed' : 'open'); }
    });
    (function loop() {
      if (!st.drag) {
        if (st.auto && !reduce) { st.ry += .35; apply(); }
        else if (Math.abs(st.vy) > .05) { st.ry += st.vy; st.vy *= .94; apply(); }
      }
      requestAnimationFrame(loop);
    })();

    el.querySelectorAll('[data-view]').forEach(b => b.addEventListener('click', () => go(b.dataset.view)));

    /* tabs */
    el.querySelectorAll('[data-tab]').forEach(b => b.addEventListener('click', () => {
      el.querySelectorAll('[data-tab]').forEach(x => x.classList.toggle('on', x === b));
      el.querySelectorAll('[data-pane]').forEach(p => (p.hidden = p.dataset.pane !== b.dataset.tab));
      if (b.dataset.tab === 'spin360') spin360();
      if (b.dataset.tab === '3d') build();
    }));

    /* real photos */
    const main = el.querySelector('.v-main');
    if (main) {
      el.querySelectorAll('[data-ph]').forEach(b => b.addEventListener('click', () => {
        const g = d.gallery[+b.dataset.ph];
        main.classList.remove('zoom'); main.querySelector('img').src = g.src; main.querySelector('figcaption').textContent = g.label || '';
        el.querySelectorAll('[data-ph]').forEach(x => x.classList.toggle('on', x === b));
      }));
      main.addEventListener('click', e => {
        const r = main.getBoundingClientRect(), img = main.querySelector('img');
        img.style.transformOrigin = `${(e.clientX - r.left) / r.width * 100}% ${(e.clientY - r.top) / r.height * 100}%`;
        main.classList.toggle('zoom');
      });
      main.addEventListener('pointermove', e => {
        if (!main.classList.contains('zoom')) return;
        const r = main.getBoundingClientRect();
        main.querySelector('img').style.transformOrigin = `${(e.clientX - r.left) / r.width * 100}% ${(e.clientY - r.top) / r.height * 100}%`;
      });
    }

    /* 360° photo spin (turntable frames) */
    let spun = false;
    function spin360() {
      if (spun) return; spun = true;
      const box = el.querySelector('.v-spin-stage'), img = box.querySelector('img'), load = box.querySelector('.v-spin-load');
      const frames = d.spin; let i = 0, ok = 0, play = false, sx = null;
      frames.forEach(src => { const im = new Image(); im.onload = im.onerror = () => { ok++; load.textContent = `Loading ${Math.round(ok / frames.length * 100)}%`; if (ok === frames.length) load.hidden = true; }; im.src = src; });
      const show = () => { img.src = frames[((i % frames.length) + frames.length) % frames.length]; };
      show();
      box.addEventListener('pointerdown', e => { box.setPointerCapture(e.pointerId); sx = e.clientX; play = false; });
      box.addEventListener('pointermove', e => { if (sx === null) return; const step = Math.max(4, box.clientWidth / frames.length / 1.5); while (Math.abs(e.clientX - sx) >= step) { i += e.clientX > sx ? -1 : 1; sx += e.clientX > sx ? step : -step; } show(); });
      box.addEventListener('pointerup', () => (sx = null));
      const pb = el.querySelector('[data-spinplay]');
      pb.addEventListener('click', () => { play = !play; pb.textContent = play ? '⏸️ Pause' : '▶️ Auto rotate'; });
      setInterval(() => { if (play && !reduce) { i++; show(); } }, 90);
    }

    let rT; new ResizeObserver(() => { clearTimeout(rT); rT = setTimeout(build, 60); }).observe(stage);
    build();
    go(d.format === 'flat' ? 'front' : 'closed');
    st.ry = -55; apply(); tween({ ry: -22, rx: 8, z: 1 }, 1400);   // gentle intro turn

    return {
      update(content, theme) { d.content = content; if (theme) d.theme = theme; build(); },
      go,
    };
  }

  /** Small card for the shop grid: closed cover that peeks open on hover. */
  function thumb(el, data) {
    const d = Object.assign({ format: 'flat', theme: 'royal', content: {} }, data);
    const W = 200, H = 280;
    el.classList.add('v-thumb3d');
    el.innerHTML = `<div class="v-tscale"><div class="v-rig v-trig" style="width:${W}px;height:${H}px">${model(d.format, d, W, H)}</div></div>`;
    const fitT = () => { const s = el.clientWidth / W; el.style.height = H * s + 'px'; el.firstElementChild.style.transform = `scale(${s})`; };
    new ResizeObserver(fitT).observe(el); fitT();
  }

  root.WView = { mount, thumb, envelope, coverArt };
})(window);
