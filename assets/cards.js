/* Weds Card — invitation card renderer + smart wording generator.
   Used by the shop customiser, the free e-invite editor, the public invite page and admin previews. */
(function (root) {
  'use strict';

  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const nl = s => esc(s).replace(/\n/g, '<br>');

  const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

  function fmtDate(d) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(d || '')) return '';
    const [y, m, day] = d.split('-').map(Number);
    const dt = new Date(y, m - 1, day);
    return `${DAYS[dt.getDay()]}, ${day} ${MONTHS[m - 1]} ${y}`;
  }
  function fmtTime(t) {
    if (!/^\d{2}:\d{2}$/.test(t || '')) return '';
    let [h, m] = t.split(':').map(Number);
    const ap = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return `${h}:${String(m).padStart(2, '0')} ${ap}`;
  }

  /* ---------- Muslim invitation helpers (dates, Hijri, times) ---------- */
  const MON3 = ['Jan.', 'Feb.', 'Mar.', 'Apr.', 'May', 'Jun.', 'Jul.', 'Aug.', 'Sep.', 'Oct.', 'Nov.', 'Dec.'];
  const HMONTHS = ['Muharram-ul-Haram', 'Safar-ul-Muzaffar', 'Rabi-ul-Awwal', 'Rabi-us-Sani', 'Jamadi-ul-Awwal', 'Jamadi-us-Sani',
    'Rajab-ul-Murajjab', 'Shaban-ul-Muazzam', 'Ramzan-ul-Mubarak', 'Shawwal-ul-Mukarram', 'Zil-Qadah', 'Zil-Hijjah'];
  const ord = n => n + (n % 100 >= 11 && n % 100 <= 13 ? 'th' : ['th', 'st', 'nd', 'rd'][n % 10] || 'th');
  function ymd(d) { if (!/^\d{4}-\d{2}-\d{2}$/.test(d || '')) return null; const [y, m, day] = d.split('-').map(Number); return new Date(y, m - 1, day, 12); }
  /** "Saturday", "26th December 2026", "26th Dec. 2026" */
  function dparts(d) {
    const dt = ymd(d); if (!dt) return null;
    const day = ord(dt.getDate());
    return { wd: DAYS[dt.getDay()], long: `${day} ${MONTHS[dt.getMonth()]} ${dt.getFullYear()}`, short: `${day} ${MON3[dt.getMonth()]} ${dt.getFullYear()}` };
  }
  /** Hijri date for a Gregorian date. off = days to shift (India / Pakistan moon sighting is usually 1 day after Saudi). */
  function hijri(d, off) {
    const dt = ymd(d); if (!dt) return '';
    dt.setDate(dt.getDate() + (off | 0));
    let parts = null;
    for (const cal of ['islamic-umalqura', 'islamic-civil', 'islamic']) {
      try { parts = new Intl.DateTimeFormat('en-u-ca-' + cal, { day: 'numeric', month: 'numeric', year: 'numeric' }).formatToParts(dt); break; } catch (e) { /* next */ }
    }
    if (!parts) return '';
    const g = t => parseInt((parts.find(p => p.type === t) || {}).value, 10);
    const day = g('day'), mon = g('month'), yr = g('year') || g('relatedYear');
    return day && mon ? `${ord(day)} ${HMONTHS[mon - 1]} ${yr} Hijri` : '';
  }
  /** "21:00" → "9:00 p.m." (short: "9 pm") */
  function t12(t, short) {
    if (!/^\d{2}:\d{2}$/.test(t || '')) return '';
    let [h, m] = t.split(':').map(Number);
    const ap = h >= 12 ? 'p.m.' : 'a.m.'; h = h % 12 || 12;
    return short ? `${h}${m ? ':' + String(m).padStart(2, '0') : ''} ${ap.replace(/\./g, '')}` : `${h}:${String(m).padStart(2, '0')} ${ap}`;
  }
  const noRel = s => String(s || '').replace(/^\s*(s\s*\/\s*o|d\s*\/\s*o|son of|daughter of)[.:\s]*/i, '').trim();

  /** Inside of a Muslim card: bride side → Nikah is the main function (Valima in the side box); groom side → the other way round. */
  function musHTML(c, orn) {
    const v = c.inv, isB = v.side === 'bride';
    const own = (isB ? v.nikah : v.valima) || {}, oth = (isB ? v.valima : v.nikah) || {};
    const kid = isB ? { n: v.bride, q: v.bride_q } : { n: v.groom, q: v.groom_q };
    const mate = isB ? { n: v.groom, q: v.groom_q, p: v.groom_parent, r: 'S/o' } : { n: v.bride, q: v.bride_q, p: v.bride_parent, r: 'D/o' };
    const dOwn = dparts(own.date), dOth = dparts(oth.date);
    const line = (lbl, val) => val ? `<b>${lbl}</b> ${esc(val)}` : '';

    let box = '';
    if (v.box && (oth.date || oth.venue || oth.time || oth.dinner)) {
      box = `<div class="wcm-box"><b class="wcm-box-t">${isB ? 'Valima' : 'Nikah'}</b>
        ${dOth ? `<span>On ${dOth.wd}</span><span>${esc(dOth.short)}</span>` : ''}
        ${isB ? (oth.dinner ? `<span>Dinner : ${t12(oth.dinner, true)}</span>` : '') : (oth.time ? `<span>${esc(oth.time)}</span>` : '')}
        ${oth.venue ? `<span>${isB ? 'Venue' : 'At'} :</span><span class="wcm-box-v">${esc(oth.venue)}</span>` : ''}
        ${oth.address ? `<small>${nl(oth.address)}</small>` : ''}</div>`;
    }
    let main = '';
    if (isB) {
      if (own.time || own.venue) main += `<div class="wcm-row">${own.time ? `<b>Nikah :</b> ${esc(own.time)}` : '<b>Nikah</b>'}${own.venue ? ` &nbsp; <b>At :</b> ${esc(own.venue)}` : ''}</div>`;
      if (own.address) main += `<div class="wcm-row wcm-sm">${nl(own.address)}</div>`;
      if (own.dinner) main += `<div class="wcm-dinner">Dinner : ${t12(own.dinner)}</div>`;
      if (own.dvenue) main += `<div class="wcm-venue">Venue : ${esc(own.dvenue)}</div>`;
      if (own.daddress) main += `<div class="wcm-row wcm-sm">${nl(own.daddress)}</div>`;
    } else {
      if (own.time) main += `<div class="wcm-row">${esc(own.time)}</div>`;
      if (own.dinner) main += `<div class="wcm-dinner">Dinner : ${t12(own.dinner)}</div>`;
      if (own.venue) main += `<div class="wcm-venue">Venue : ${esc(own.venue)}</div>`;
      if (own.address) main += `<div class="wcm-row wcm-sm">${nl(own.address)}</div>`;
    }
    const nm = (n, q, fallback) => `<div class="wcm-nm"><span class="wc-n">${esc(n || fallback)}</span>${q ? `<span class="wcm-q">${esc(q)}</span>` : ''}</div>`;
    return `<div class="wcm${box ? ' wcm-has-box' : ''}">
      ${v.top ? `<div class="wcm-top">${nl(v.top)}</div>` : ''}
      ${v.guardians ? `<div class="wcm-guard">${v.guard_label ? `<small>${esc(v.guard_label)}</small>` : ''}${nl(v.guardians)}</div>` : ''}
      ${v.hosts ? `<div class="wcm-hosts">${esc(v.hosts)}</div>` : ''}
      ${v.invite ? `<div class="wcm-invite">${nl(v.invite)}</div>` : ''}
      ${v.title ? `<div class="wcm-title"><i></i><span>${esc(v.title)}</span><i></i></div>` : ''}
      ${v.relation ? `<div class="wcm-rel">${esc(v.relation)}</div>` : ''}
      <div class="wcm-mid">${box}
        <div class="wcm-couple">
          ${nm(kid.n, kid.q, isB ? 'Bride' : 'Groom')}
          <i class="wcm-with">with</i>
          ${nm(mate.n, mate.q, isB ? 'Groom' : 'Bride')}
          ${mate.p ? `<div class="wcm-par">${mate.r} ${esc(noRel(mate.p))}</div>` : ''}
        </div>
      </div>
      ${v.insha ? '<div class="wcm-insha"><i></i>IN SHA ALLAH<i></i></div>' : ''}
      ${dOwn ? `<div class="wcm-date">On ${dOwn.wd} ${esc(dOwn.long)}</div>` : ''}
      ${own.hijri ? `<div class="wcm-hijri">(${esc(own.hijri)})</div>` : ''}
      ${main}
      <div class="wc-orn wcm-orn">${orn}</div>
      ${v.closing ? `<div class="wcm-closing">${esc(v.closing)}</div>` : ''}
      ${v.rsvp ? `<div class="wcm-rsvp">${esc(v.rsvp)}</div>` : ''}
    </div>`;
  }

  /* ---------- ornaments (inline SVG, coloured by the theme's accent) ---------- */
  const ORN = {
    flourish: '<svg viewBox="0 0 240 30" aria-hidden="true"><path d="M2 15h80M158 15h80" stroke="currentColor" stroke-width="1.2" fill="none"/><path d="M120 3c6 6 6 18 0 24-6-6-6-18 0-24z" fill="currentColor"/><circle cx="100" cy="15" r="3" fill="currentColor"/><circle cx="140" cy="15" r="3" fill="currentColor"/><path d="M82 15c6-8 12-8 15 0M158 15c-6-8-12-8-15 0" stroke="currentColor" stroke-width="1.2" fill="none"/></svg>',
    arch: '<svg viewBox="0 0 200 60" aria-hidden="true"><path d="M10 58V40C10 18 60 4 100 2c40 2 90 16 90 38v18" stroke="currentColor" stroke-width="1.5" fill="none"/><path d="M28 58V44c0-16 36-28 72-30 36 2 72 14 72 30v14" stroke="currentColor" stroke-width="1" fill="none" opacity=".7"/><circle cx="100" cy="2" r="2.5" fill="currentColor"/></svg>',
    floral: '<svg viewBox="0 0 200 50" aria-hidden="true"><g fill="currentColor"><circle cx="100" cy="25" r="6"/><ellipse cx="100" cy="11" rx="4" ry="8"/><ellipse cx="100" cy="39" rx="4" ry="8"/><ellipse cx="86" cy="25" rx="8" ry="4"/><ellipse cx="114" cy="25" rx="8" ry="4"/></g><path d="M20 25c20-14 40-14 58 0M122 25c18-14 38-14 58 0" stroke="currentColor" stroke-width="1.3" fill="none"/><g fill="currentColor" opacity=".7"><ellipse cx="44" cy="17" rx="6" ry="3" transform="rotate(-25 44 17)"/><ellipse cx="156" cy="17" rx="6" ry="3" transform="rotate(25 156 17)"/></g></svg>',
    lotus: '<svg viewBox="0 0 200 50" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.4"><path d="M100 6c10 12 10 26 0 38-10-12-10-26 0-38z"/><path d="M100 44c-8-8-22-14-34-12 6 10 20 14 34 12zM100 44c8-8 22-14 34-12-6 10-20 14-34 12z"/><path d="M100 44c-14-2-30-12-36-26 16 0 30 12 36 26zM100 44c14-2 30-12 36-26-16 0-30 12-36 26z"/><path d="M10 44h56M134 44h56"/></g></svg>',
    feather: '<svg viewBox="0 0 200 50" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.3"><ellipse cx="100" cy="22" rx="10" ry="14"/><ellipse cx="100" cy="22" rx="5" ry="7" fill="currentColor"/><path d="M100 36v12M20 30c30-10 50-10 68-6M180 30c-30-10-50-10-68-6"/></g></svg>',
    line: '<svg viewBox="0 0 200 12" aria-hidden="true"><path d="M20 6h70M110 6h70" stroke="currentColor" stroke-width="1"/><rect x="96" y="2" width="8" height="8" transform="rotate(45 100 6)" fill="currentColor"/></svg>',
  };
  const THEME_ORN = { royal: 'flourish', blush: 'floral', emerald: 'arch', marigold: 'floral', midnight: 'line', ivory: 'line', lotus: 'lotus', peacock: 'feather', pearl: 'flourish' };

  /* ---------- white rose clusters (SVG), used by the Pearl theme, the 3D print viewer and digital invites ---------- */
  let uid = 0;
  function rnd(seed) { let x = seed || 1; return () => (x = (x * 16807) % 2147483647) / 2147483647; }
  function rose(cx, cy, r, rot, o) {
    const rings = [[9, 1, .98], [8, .8, .9], [6, .6, .8], [5, .42, .7]];
    let out = `<g transform="translate(${cx.toFixed(1)} ${cy.toFixed(1)}) rotate(${rot.toFixed(0)})">`;
    rings.forEach(([n, k, sh], ri) => {
      for (let i = 0; i < n; i++) {
        const a = i * 360 / n + ri * 17;
        out += `<path d="M0 0 C ${(-r * .62 * k).toFixed(1)} ${(-r * .3 * k).toFixed(1)} ${(-r * .5 * k).toFixed(1)} ${(-r * k).toFixed(1)} 0 ${(-r * k).toFixed(1)} C ${(r * .5 * k).toFixed(1)} ${(-r * k).toFixed(1)} ${(r * .62 * k).toFixed(1)} ${(-r * .3 * k).toFixed(1)} 0 0Z" transform="rotate(${a.toFixed(0)})" fill="url(#${o.id}p)" fill-opacity="${sh}" stroke="${o.line}" stroke-width="${o.sw}"/>`;
      }
    });
    out += `<path d="M0 ${(-r * .22).toFixed(1)} C ${(r * .2).toFixed(1)} ${(-r * .22).toFixed(1)} ${(r * .22).toFixed(1)} ${(r * .14).toFixed(1)} 0 ${(r * .14).toFixed(1)} C ${(-r * .14).toFixed(1)} ${(r * .14).toFixed(1)} ${(-r * .14).toFixed(1)} ${(-r * .06).toFixed(1)} 0 ${(-r * .06).toFixed(1)}" fill="none" stroke="${o.line}" stroke-width="${o.sw * 1.3}"/>`;
    return out + '</g>';
  }
  /** Same art as an <img>-ready data URL (cached: the browser draws it once, the page stays light). */
  const RCACHE = {};
  function rosesURL(o) {
    const k = JSON.stringify(o || {});
    return RCACHE[k] || (RCACHE[k] = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(roses(o).replace('<svg ', '<svg xmlns="http://www.w3.org/2000/svg" ')));
  }
  /** A corner cluster of roses, leaves and baby's breath. corner: tl|tr|bl|br. */
  function roses(o) {
    o = Object.assign({ corner: 'tl', size: 200, petal: '#ffffff', petal2: '#e9efdf', line: '#c9a54a', leaf: '#a9bf98', sw: .9, seed: 7, count: 5 }, o || {});
    o.id = 'wr' + (++uid);
    const R = rnd(o.seed), S = o.size;
    const flip = { tl: '', tr: `translate(${S} 0) scale(-1 1)`, bl: `translate(0 ${S}) scale(1 -1)`, br: `translate(${S} ${S}) scale(-1 -1)` }[o.corner] || '';
    let leaves = '', dots = '', fl = '';
    for (let i = 0; i < 9; i++) {
      const a = R() * 90, d = S * (.25 + R() * .55), x = Math.cos(a * Math.PI / 180) * d, y = Math.sin(a * Math.PI / 180) * d;
      leaves += `<ellipse cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" rx="${(S * .09).toFixed(1)}" ry="${(S * .035).toFixed(1)}" transform="rotate(${(a + 30 + R() * 40).toFixed(0)} ${x.toFixed(1)} ${y.toFixed(1)})" fill="${o.leaf}" stroke="${o.line}" stroke-width="${o.sw * .6}" opacity=".85"/>`;
    }
    for (let i = 0; i < 46; i++) {
      const a = R() * 90, d = S * (.35 + R() * .6), x = Math.cos(a * Math.PI / 180) * d, y = Math.sin(a * Math.PI / 180) * d;
      dots += `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="${(S * (.008 + R() * .012)).toFixed(1)}" fill="${o.petal}" stroke="${o.line}" stroke-width="${o.sw * .4}"/>`;
    }
    const spots = [[.16, .16, .2], [.46, .1, .14], [.1, .46, .14], [.4, .38, .11], [.7, .06, .09], [.06, .72, .09], [.62, .26, .07]];
    spots.slice(0, o.count).forEach(([x, y, r]) => { fl += rose(x * S, y * S, r * S, R() * 360, o); });
    return `<svg viewBox="0 0 ${S} ${S}" aria-hidden="true" class="wc-roses-svg"><defs><radialGradient id="${o.id}p" cx="50%" cy="80%" r="80%"><stop offset="0" stop-color="${o.petal2}"/><stop offset=".55" stop-color="${o.petal}"/><stop offset="1" stop-color="${o.petal}"/></radialGradient></defs><g transform="${flip}">${leaves}${dots}${fl}</g></svg>`;
  }

  /** Render a card. data = {theme, content, image} → HTML string */
  function html(data) {
    const t = data.theme || 'royal';
    const c = data.content || {};
    const orn = ORN[THEME_ORN[t] || 'flourish'];
    const evs = (c.events || []).filter(e => e && (e.name || e.venue || e.date));
    const img = data.image ? ` style="--wc-img:url('${esc(data.image)}')"` : '';
    const names = (c.bride || c.groom)
      ? `<div class="wc-names"><span class="wc-n">${esc(c.bride || 'Bride')}</span><span class="wc-amp">&amp;</span><span class="wc-n">${esc(c.groom || 'Groom')}</span></div>`
      : `<div class="wc-names"><span class="wc-n">Your Names</span></div>`;
    const fam = (c.bride_family || c.groom_family)
      ? `<div class="wc-fam">${c.bride_family ? `<span>${nl(c.bride_family)}</span>` : ''}${c.bride_family && c.groom_family ? '<i>with</i>' : ''}${c.groom_family ? `<span>${nl(c.groom_family)}</span>` : ''}</div>` : '';
    const corners = t === 'pearl' ? ['tl', 'tr', 'bl', 'br'].map((k, i) => `<img class="wc-rose wc-rose-${k}" alt="" src="${rosesURL({ corner: k, seed: 3 + i * 11, count: k[0] === 't' ? 5 : 4 })}">`).join('') : '';
    const mus = c.inv && c.inv.side;
    return `<div class="wc wc-${esc(t)}${data.image ? ' wc-has-img' : ''}${evs.length > 3 ? ' wc-many' : ''}${mus ? ' wc-mus' : ''}"${img}>
      <div class="wc-bg"></div>${corners}
      <div class="wc-frame">
        <div class="wc-corner tl"></div><div class="wc-corner tr"></div><div class="wc-corner bl"></div><div class="wc-corner br"></div>
        <div class="wc-in">${mus ? musHTML(c, orn) : `
          ${c.headline ? `<div class="wc-headline">${nl(c.headline)}</div>` : ''}
          <div class="wc-orn">${orn}</div>
          ${c.blessing ? `<div class="wc-bless"><small>With the blessings of</small>${nl(c.blessing)}</div>` : ''}
          ${c.hosts ? `<div class="wc-hosts">${nl(c.hosts)}</div>` : ''}
          ${c.intro ? `<div class="wc-intro">${nl(c.intro)}</div>` : ''}
          ${names}
          ${fam}
          ${c.message ? `<div class="wc-msg">${nl(c.message)}</div>` : ''}
          ${evs.length ? `<div class="wc-events">${evs.map(e => `<div class="wc-ev">
              ${e.name ? `<b>${esc(e.name)}</b>` : ''}
              ${e.date || e.time ? `<span>${esc([fmtDate(e.date), fmtTime(e.time)].filter(Boolean).join(' · '))}</span>` : ''}
              ${e.venue ? `<span class="wc-venue">${esc(e.venue)}</span>` : ''}
            </div>`).join('')}</div>` : ''}
          ${c.rsvp ? `<div class="wc-rsvp">${nl(c.rsvp)}</div>` : ''}
          <div class="wc-orn wc-orn-b">${orn}</div>
          ${c.closing ? `<div class="wc-closing">${nl(c.closing)}</div>` : ''}
          ${c.hashtag ? `<div class="wc-tag">${esc(c.hashtag.startsWith('#') ? c.hashtag : '#' + c.hashtag)}</div>` : ''}`}
        </div>
      </div>
    </div>`;
  }

  function render(el, data) { if (el) el.innerHTML = html(data); }

  /* ---------- Smart wording ---------- */
  const B = c => c.bride || 'the bride', G = c => c.groom || 'the groom';
  const WORDING = {
    islamic: {
      label: '🌙 Islamic',
      headline: ['بسم الله الرحمن الرحيم\nIn the name of Allah, the Most Gracious, the Most Merciful', 'Bismillah ir-Rahman ir-Rahim', 'With the blessings of Allah (SWT)'],
      intro: ['Assalamu Alaikum. With immense joy and gratitude to Allah, we request the honour of your presence at the Nikah of', 'Together with their families, by the grace of Allah, we invite you to celebrate the blessed union of', 'We seek your presence and duas at the Nikah ceremony of'],
      message: [c => `Your presence and duas will make the union of ${B(c)} and ${G(c)} truly blessed.`, () => '"And among His signs is that He created for you mates from among yourselves, that you may dwell in tranquility with them." — Qur\'an 30:21', () => 'Kindly join us and bless the couple with your presence and prayers.'],
      closing: ['With best compliments from all relatives & friends', 'Duas & regards: Family and well-wishers', 'Awaiting your gracious presence'],
      events: ['Mehndi', 'Nikah', 'Walima'],
    },
    hindu: {
      label: '🪔 Hindu',
      headline: ['॥ श्री गणेशाय नमः ॥', 'Shubh Vivah', 'ॐ Vakratunda Mahakaya…'],
      intro: ['With the blessings of Lord Ganesha and our elders, we cordially invite you to the auspicious wedding of', 'Together with their families, we joyfully invite you to celebrate the sacred union of', 'Request the pleasure of your company at the shubh vivah of'],
      message: [c => `Please grace the occasion and bless ${B(c)} and ${G(c)} as they take the seven sacred vows.`, () => 'Your gracious presence will add to the joy of this auspicious occasion.', () => 'Come celebrate love, laughter and togetherness with us.'],
      closing: ['With best compliments from the entire family', 'Swagatotsuk: All relatives & friends', 'Awaiting your blessings'],
      events: ['Haldi', 'Mehndi', 'Sangeet', 'Wedding', 'Reception'],
    },
    christian: {
      label: '✝️ Christian',
      headline: ['"Love is patient, love is kind" — 1 Corinthians 13:4', 'Two hearts, one love', 'By the grace of God'],
      intro: ['Together with their families, request the honour of your presence at the Holy Matrimony of', 'With hearts full of joy, we invite you to witness the marriage of', 'Request the pleasure of your company as we unite in Holy Matrimony'],
      message: [c => `Please join us as ${B(c)} and ${G(c)} exchange vows before God and their loved ones.`, () => 'Reception to follow. Your presence is the greatest gift.', () => 'Celebrate with us the beginning of our forever.'],
      closing: ['With love and prayers from our families', 'God bless you', 'Kindly RSVP'],
      events: ['Wedding Ceremony', 'Reception'],
    },
    sikh: {
      label: '☬ Sikh',
      headline: ['ੴ Ik Onkar', 'Waheguru Ji Ka Khalsa, Waheguru Ji Ki Fateh', 'With the blessings of Waheguru'],
      intro: ['With the blessings of Waheguru, we request your gracious presence at the Anand Karaj of', 'Together with their families, we joyfully invite you to the Anand Karaj of', 'Please join us in celebrating the sacred union of'],
      message: [c => `Your presence will make the Anand Karaj of ${B(c)} and ${G(c)} truly special.`, () => 'Kindly join us for the Anand Karaj followed by Langar.', () => 'Your blessings are our greatest gift.'],
      closing: ['With best compliments from all family members', 'Awaiting your gracious presence', 'Sat Sri Akal'],
      events: ['Kurmai', 'Anand Karaj', 'Reception'],
    },
    modern: {
      label: '✨ Modern',
      headline: ['Save the Date', 'We\'re getting married!', 'Love, laughter & happily ever after'],
      intro: ['Together with our families, we invite you to celebrate the wedding of', 'Join us for the start of our forever —', 'Come party with us as we say "I do"'],
      message: [c => `${B(c)} & ${G(c)} can't wait to celebrate with you. Good food, great music and lots of love!`, () => 'Dress to impress, bring your dancing shoes and your biggest smile.', () => 'Your presence is all the present we need.'],
      closing: ['With love', 'See you there!', 'Can\'t wait to celebrate with you'],
      events: ['Mehndi', 'Sangeet', 'Wedding', 'Reception'],
    },
    formal: {
      label: '🎩 Formal',
      headline: ['Wedding Invitation', 'Request the honour of your presence', 'Cordially Invited'],
      intro: ['Mr. & Mrs. … request the honour of your presence at the marriage of their beloved children', 'The families request the pleasure of your company at the marriage ceremony of', 'You are cordially invited to the marriage of'],
      message: [() => 'Dinner will be served following the ceremony.', () => 'Your gracious presence is earnestly solicited.', c => `We would be honoured to have you witness the marriage of ${B(c)} and ${G(c)}.`],
      closing: ['With best compliments', 'R.S.V.P.', 'Regards, the families'],
      events: ['Wedding', 'Reception'],
    },
  };
  const STYLE_ALIASES = { traditional: 'hindu', floral: 'modern', islamic: 'islamic', modern: 'modern' };

  /** Wording suggestion n (cycles through combinations). Returns fields to merge into content. */
  function suggest(style, content, n) {
    const w = WORDING[style] || WORDING[STYLE_ALIASES[style]] || WORDING.modern;
    n = Math.abs(n | 0);
    const pick = (arr, k) => arr[(n + k) % arr.length];
    const msg = pick(w.message, 1);
    const b = (content.bride || '').split(' ')[0], g = (content.groom || '').split(' ')[0];
    return {
      headline: pick(w.headline, 0),
      intro: pick(w.intro, 2),
      message: typeof msg === 'function' ? msg(content || {}) : msg,
      closing: pick(w.closing, 0),
      hashtag: b && g ? `#${b}${n % 2 ? 'Weds' : 'And'}${g}` : (content.hashtag || ''),
    };
  }

  root.WCard = { html, render, suggest, roses, rosesURL, WORDING, fmtDate, fmtTime, esc, hijri, dparts, t12, noRel };
})(window);
