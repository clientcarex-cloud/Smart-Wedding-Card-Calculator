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

  /* ---------- Muslim invitation helpers (dates, Hijri, times) — English & Urdu ---------- */
  const MON3 = ['Jan.', 'Feb.', 'Mar.', 'Apr.', 'May', 'Jun.', 'Jul.', 'Aug.', 'Sep.', 'Oct.', 'Nov.', 'Dec.'];
  const HMONTHS = ['Muharram-ul-Haram', 'Safar-ul-Muzaffar', 'Rabi-ul-Awwal', 'Rabi-us-Sani', 'Jamadi-ul-Awwal', 'Jamadi-us-Sani',
    'Rajab-ul-Murajjab', 'Shaban-ul-Muazzam', 'Ramzan-ul-Mubarak', 'Shawwal-ul-Mukarram', 'Zil-Qadah', 'Zil-Hijjah'];
  const UR_DIG = '۰۱۲۳۴۵۶۷۸۹';
  const urd = s => String(s).replace(/\d/g, d => UR_DIG[d]);
  const UR_MONTHS = ['جنوری', 'فروری', 'مارچ', 'اپریل', 'مئی', 'جون', 'جولائی', 'اگست', 'ستمبر', 'اکتوبر', 'نومبر', 'دسمبر'];
  const UR_DAYS = ['اتوار', 'پیر', 'منگل', 'بدھ', 'جمعرات', 'جمعہ', 'ہفتہ'];
  const UR_HMONTHS = ['محرم الحرام', 'صفر المظفر', 'ربیع الاول', 'ربیع الثانی', 'جمادی الاول', 'جمادی الثانی',
    'رجب المرجب', 'شعبان المعظم', 'رمضان المبارک', 'شوال المکرم', 'ذیقعدہ', 'ذی الحجہ'];
  /** Fixed words printed on the card, per language. */
  const LBL = {
    en: { nikah: 'Nikah', valima: 'Valima', at: 'At', dinner: 'Dinner', venue: 'Venue', on: 'On', with: 'with', son: 'S/o', dau: 'D/o', insha: 'IN SHA ALLAH', bride: 'Bride', groom: 'Groom' },
    ur: { nikah: 'نکاح', valima: 'ولیمہ', at: 'بمقام', dinner: 'طعام', venue: 'مقام', on: 'بروز', with: 'ہمراہ', son: 'فرزند', dau: 'دختر', insha: 'ان شاء اللہ', bride: 'دلہن', groom: 'دولہا' },
  };
  const ord = n => n + (n % 100 >= 11 && n % 100 <= 13 ? 'th' : ['th', 'st', 'nd', 'rd'][n % 10] || 'th');
  function ymd(d) { if (!/^\d{4}-\d{2}-\d{2}$/.test(d || '')) return null; const [y, m, day] = d.split('-').map(Number); return new Date(y, m - 1, day, 12); }
  /** "Saturday", "26th December 2026", "26th Dec. 2026", "26", "Dec. 2026" (Urdu: بروز ہفتہ ۲۶ دسمبر ۲۰۲۶ء) */
  function dparts(d, lang) {
    const dt = ymd(d); if (!dt) return null;
    const n = dt.getDate(), m = dt.getMonth(), y = dt.getFullYear(), dd = String(n).padStart(2, '0');
    if (lang === 'ur') {
      const long = `${urd(n)} ${UR_MONTHS[m]} ${urd(y)}ء`;
      return { wd: UR_DAYS[dt.getDay()], long, short: long, dd: urd(dd), my: `${UR_MONTHS[m]} ${urd(y)}ء` };
    }
    return { wd: DAYS[dt.getDay()], long: `${ord(n)} ${MONTHS[m]} ${y}`, short: `${ord(n)} ${MON3[m]} ${y}`, dd, my: `${MON3[m]} ${y}` };
  }
  /** Hijri date for a Gregorian date. off = days to shift (India / Pakistan moon sighting is usually 1 day after Saudi). */
  function hijri(d, off, lang) {
    const dt = ymd(d); if (!dt) return '';
    dt.setDate(dt.getDate() + (off | 0));
    let parts = null;
    for (const cal of ['islamic-umalqura', 'islamic-civil', 'islamic']) {
      try { parts = new Intl.DateTimeFormat('en-u-ca-' + cal, { day: 'numeric', month: 'numeric', year: 'numeric' }).formatToParts(dt); break; } catch (e) { /* next */ }
    }
    if (!parts) return '';
    const g = t => parseInt((parts.find(p => p.type === t) || {}).value, 10);
    const day = g('day'), mon = g('month'), yr = g('year') || g('relatedYear');
    if (!day || !mon) return '';
    return lang === 'ur' ? `${urd(day)} ${UR_HMONTHS[mon - 1]} ${urd(yr)}ھ` : `${ord(day)} ${HMONTHS[mon - 1]} ${yr} Hijri`;
  }
  /** "21:00" → "9:00 p.m." (short: "9 pm"; Urdu: "رات ۹ بجے") */
  function t12(t, short, lang) {
    if (!/^\d{2}:\d{2}$/.test(t || '')) return '';
    let [h, m] = t.split(':').map(Number);
    if (lang === 'ur') {
      const part = h < 4 || h >= 20 ? 'رات' : h < 12 ? 'صبح' : h < 16 ? 'دوپہر' : 'شام';
      h = h % 12 || 12;
      return `${part} ${urd(h)}${m ? ':' + urd(String(m).padStart(2, '0')) : ''} بجے`;
    }
    const ap = h >= 12 ? 'p.m.' : 'a.m.'; h = h % 12 || 12;
    return short ? `${h}${m ? ':' + String(m).padStart(2, '0') : ''} ${ap.replace(/\./g, '')}` : `${h}:${String(m).padStart(2, '0')} ${ap}`;
  }
  const noRel = s => String(s || '').replace(/^\s*(s\s*\/\s*o|d\s*\/\s*o|son of|daughter of|فرزند|دختر|ولد|بنت)[.:\s]*/i, '').trim();

  /* ---------- design art for the Islamic templates (inline SVG, coloured by currentColor) ---------- */
  function fan(cx, cy, r, n, a0, a1) {   // little dandelion / wildflower head
    let s = '';
    for (let i = 0; i < n; i++) {
      const a = (a0 + (a1 - a0) * i / (n - 1)) * Math.PI / 180, x = cx + Math.cos(a) * r, y = cy + Math.sin(a) * r;
      s += `<path d="M${cx} ${cy}L${x.toFixed(1)} ${y.toFixed(1)}"/><circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="1.4" fill="currentColor"/>`;
    }
    return s;
  }
  function bloom(cx, cy, r) {           // five-petal line flower
    let s = '';
    for (let i = 0; i < 5; i++) s += `<ellipse cx="${cx}" cy="${cy - r}" rx="${(r * .55).toFixed(1)}" ry="${r}" transform="rotate(${i * 72} ${cx} ${cy})"/>`;
    return s + `<circle cx="${cx}" cy="${cy}" r="${(r * .35).toFixed(1)}" fill="currentColor"/>`;
  }
  const ART = {
    /** Teardrop medallion with "الله" (Gulab Mint) */
    allah: '<svg viewBox="0 0 64 84" aria-hidden="true"><circle cx="32" cy="4" r="2.6" fill="currentColor"/><path d="M32 8C36 18 56 30 56 52A24 24 0 0 1 8 52C8 30 28 18 32 8Z" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M32 16C35 24 49 34 49 52A17 17 0 0 1 15 52C15 34 29 24 32 16Z" fill="none" stroke="currentColor" stroke-width="1"/><text x="32" y="60" text-anchor="middle" font-family="Amiri, \'Noto Naskh Arabic\', serif" font-size="21" font-weight="700" fill="currentColor">الله</text></svg>',
    /** Double rule with end dots under the Bismillah row */
    rule: '<svg viewBox="0 0 300 10" preserveAspectRatio="none" aria-hidden="true"><circle cx="5" cy="5" r="4" fill="currentColor"/><circle cx="295" cy="5" r="4" fill="currentColor"/><path d="M9 3.5h282M9 6.8h282" stroke="currentColor" stroke-width="1"/></svg>',
    /** Maroon tulip scroll for both sides of the title (Gulab Mint) */
    tulip: '<svg viewBox="0 0 80 200" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-linecap="round"><path d="M42 196C18 172 62 150 40 122C24 100 54 82 40 52" stroke-width="3.4"/><path d="M38 118C12 118 8 92 24 90C34 89 36 101 28 103" stroke-width="2.6"/><path d="M45 160C70 160 76 134 60 131C50 129 48 141 56 142" stroke-width="2.6"/><path d="M40 84C58 80 66 64 60 56" stroke-width="2.2"/></g><g fill="currentColor"><path d="M40 22C29 28 27 46 40 54C53 46 51 28 40 22Z"/><path d="M40 54C27 52 21 40 24 30C30 38 35 45 40 54Z"/><path d="M40 54C53 52 59 40 56 30C50 38 45 45 40 54Z"/><path d="M60 56C50 52 50 40 56 34C60 40 63 47 60 56Z"/><path d="M24 90C14 86 12 74 18 68C23 74 26 82 24 90Z"/><path d="M60 131C70 124 72 112 66 106C60 112 58 122 60 131Z"/><path d="M40 140C22 140 14 128 16 120C26 124 36 130 40 140Z"/><path d="M44 178C62 176 70 166 68 158C58 160 48 168 44 178Z"/><path d="M38 72C26 70 20 62 22 56C30 58 36 64 38 72Z"/></g></svg>',
    /** Scroll bracket beside the boxed title (Gulab Mint) */
    bracket: '<svg viewBox="0 0 60 20" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"><path d="M2 10h22"/><path d="M24 10c4-7 12-7 12 0s-8 7-8 1"/><path d="M36 10c3-5 9-6 12-2"/><path d="M36 10c3 5 9 6 12 2"/></g><path d="M50 10l5-4 5 4-5 4z" fill="currentColor"/></svg>',
    /** Flower knot on the title rule (Noor Ivory) */
    knot: '<svg viewBox="0 0 30 20" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.1">' + bloom(15, 10, 4.5) + '</g></svg>',
    /** Line-art wildflower sprig (Noor Ivory) */
    sprig: '<svg viewBox="0 0 70 140" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"><path d="M34 138C34 110 32 76 36 26"/><path d="M34 98C22 88 16 76 14 62"/><path d="M35 76C44 66 50 58 52 46"/><path d="M34 114C44 108 52 104 56 94"/>' + fan(36, 24, 13, 9, -160, -20) + fan(14, 60, 8, 6, -170, -40) + bloom(52, 42, 4) + bloom(57, 90, 3.4) + '</g><g fill="currentColor"><path d="M34 120C24 118 18 110 18 104C26 106 32 112 34 120Z"/><path d="M35 86C44 82 48 74 48 68C42 72 36 78 35 86Z"/></g></svg>',
    /** Vintage crest above the side box (Noor Ivory) */
    crest: '<svg viewBox="0 0 120 34" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"><path d="M60 32C52 22 36 16 24 22C14 27 18 38 28 33C34 30 30 23 24 26"/><path d="M60 32C68 22 84 16 96 22C106 27 102 38 92 33C86 30 90 23 96 26"/><path d="M4 32h112"/></g><g fill="currentColor"><path d="M60 2C54 10 54 20 60 28C66 20 66 10 60 2Z"/><circle cx="46" cy="16" r="2.2"/><circle cx="74" cy="16" r="2.2"/></g></svg>',
    /** Curved banner line under "The most beneficent and merciful" (Noor Ivory) */
    ribbon: '<svg viewBox="0 0 220 26" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.2"><path d="M14 22Q110 -2 206 22"/><path d="M14 22l-10 2 6-6M206 22l10 2-6-6"/></g></svg>',
  };

  /** Inside of a Muslim card: bride side → Nikah is the main function (Valima in the side box); groom side → the other way round.
   *  ed (edit mode) = { all } → every line becomes a tap-to-type span; empty lines show a hint (all: also the optional ones). */
  function musHTML(c, orn, t, ed) {
    const v = c.inv, isB = v.side === 'bride', lang = v.lang === 'ur' ? 'ur' : 'en', T = LBL[lang];
    const ownK = isB ? 'nikah' : 'valima', othK = isB ? 'valima' : 'nikah';
    const own = v[ownK] || {}, oth = v[othK] || {};
    const kidK = isB ? 'bride' : 'groom', mateK = isB ? 'groom' : 'bride';
    const dOwn = dparts(own.date, lang), dOth = dparts(oth.date, lang);
    const ur = lang === 'ur';
    const val = p => { const x = p.split('.').reduce((o, k) => (o == null ? '' : o[k]), v); return x == null ? '' : String(x); };
    const has = p => val(p).trim() !== '';
    const need = p => has(p) || !!ed;               // essential line: shown with a hint while editing
    const opt = p => has(p) || !!(ed && ed.all);     // optional line: hint only with "More lines"
    /** text of a field; in edit mode a contenteditable span */
    const F = (p, hint, disp) => {
      const s = disp ? disp(val(p)) : val(p);
      return ed ? `<span class="we" data-e="${p}" data-ph="${esc(hint)}" contenteditable="true" spellcheck="false">${esc(s)}</span>` : nl(s);
    };
    /** date / time: opens a picker */
    const P = (p, kind, text, hint) => ed
      ? `<span class="we we-pick" data-e="${p}" data-pick="${kind}" tabindex="0" role="button" data-ph="${esc(hint)}">${text}</span>` : text;

    /* top (Bismillah) — one span per line */
    const tl = (v.top || '').split('\n');
    const topLines = (ed && !has('top') ? [''] : (has('top') ? tl : [])).map((s, i) => ed
      ? `<span class="we wcm-tl" data-e="top" data-line="${i}" data-ph="${ur ? 'بسم اللہ…' : 'In the name of Allah…'}" contenteditable="true" spellcheck="false">${esc(s)}</span>`
      : `<span class="wcm-tl">${esc(s)}</span>`);
    let top = '';
    if (t === 'gulab') {
      top = `<div class="wcm-top wcm-top-allah"><div class="wcm-tl-a">${topLines.slice(0, 1).join('')}</div><i class="wcm-allah">${ART.allah}</i><div class="wcm-tl-b">${topLines.slice(1).join('')}</div></div><i class="wcm-rule">${ART.rule}</i>`;
    } else if (topLines.length) {
      top = `<div class="wcm-top">${topLines.join('')}</div>${t === 'noor' ? `<i class="wcm-ribbon">${ART.ribbon}</i>` : ''}`;
    }

    let box = '';
    if (v.box && (ed || oth.date || oth.venue || oth.time || oth.dinner)) {
      const bDate = dOth ? `<span>${T.on} ${dOth.wd}</span><span>${esc(dOth.short)}</span>` : '';
      box = `<div class="wcm-box">${t === 'noor' ? `<i class="wcm-crest">${ART.crest}</i>` : ''}<b class="wcm-box-t">${T[othK]}</b>
        ${dOth || ed ? P(othK + '.date', 'date', bDate, ur ? 'تاریخ' : '📅 Date') : ''}
        ${isB ? (oth.dinner || ed ? `<span>${T.dinner} : ${P(othK + '.dinner', 'time', oth.dinner ? t12(oth.dinner, true, lang) : '', ur ? 'وقت' : 'time')}</span>` : '')
              : (opt(othK + '.time') ? `<span>${F(othK + '.time', ur ? 'بعد نمازِ…' : 'After Namaz-e-…')}</span>` : '')}
        ${need(othK + '.venue') ? `<span>${T[isB ? 'venue' : 'at']} :</span><span class="wcm-box-v">${F(othK + '.venue', ur ? 'مقام' : 'Venue')}</span>` : ''}
        ${opt(othK + '.address') ? `<small>${F(othK + '.address', ur ? 'پتہ' : 'Address')}</small>` : ''}</div>`;
    }

    let main = '';
    const venueLine = (p, hint) => `<div class="wcm-venue"><span class="wcm-vl">${T.venue} :</span> <span class="wcm-vn">${F(p, hint)}</span></div>`;
    const dinnerLine = p => `<div class="wcm-dinner">${T.dinner} : ${P(p, 'time', val(p) ? t12(val(p), false, lang) : '', ur ? 'وقت' : 'Dinner time')}</div>`;
    if (isB) {
      const nt = opt('nikah.time'), nv = opt('nikah.venue');
      if (nt || nv) main += `<div class="wcm-row">${nt ? `<b>${T.nikah} :</b> ${F('nikah.time', ur ? 'بعد نمازِ ظہر' : 'After Namaz-e-Zohar')}` : `<b>${T.nikah}</b>`}${nv ? ` &nbsp; <b>${T.at} :</b> ${F('nikah.venue', ur ? 'مسجد' : 'Masjid')}` : ''}</div>`;
      if (opt('nikah.address')) main += `<div class="wcm-row wcm-sm">${F('nikah.address', ur ? 'مسجد کا پتہ' : 'Masjid address')}</div>`;
      if (need('nikah.dinner')) main += dinnerLine('nikah.dinner');
      if (need('nikah.dvenue')) main += venueLine('nikah.dvenue', ur ? 'فنکشن ہال' : 'Function hall');
      if (opt('nikah.daddress')) main += `<div class="wcm-row wcm-sm">${F('nikah.daddress', ur ? 'ہال کا پتہ' : 'Hall address')}</div>`;
    } else {
      if (opt('valima.time')) main += `<div class="wcm-row">${F('valima.time', ur ? 'وقت' : 'Time / note')}</div>`;
      if (need('valima.dinner')) main += dinnerLine('valima.dinner');
      if (need('valima.venue')) main += venueLine('valima.venue', ur ? 'فنکشن ہال' : 'Function hall');
      if (opt('valima.address')) main += `<div class="wcm-row wcm-sm">${F('valima.address', ur ? 'پتہ' : 'Hall address')}</div>`;
    }

    const nm = (k, fallback) => `<div class="wcm-nm"><span class="wc-n">${ed ? F(k, fallback) : esc(v[k] || fallback)}</span>${opt(k + '_q') ? `<span class="wcm-q">${F(k + '_q', ur ? 'تعلیم' : '+ degree')}</span>` : ''}</div>`;
    const deco = (side) => t === 'gulab' ? ART.bracket : t === 'noor' ? ART.knot : '';
    const dateHTML = !dOwn ? '' : t === 'gulab'
      ? `<span class="wcm-dw">${T.on} ${dOwn.wd}</span><b class="wcm-dd">${dOwn.dd}</b><span class="wcm-dw">${dOwn.my}</span>`
      : `${T.on} ${dOwn.wd} ${esc(dOwn.long)}`;
    const mateRel = isB ? T.son : T.dau;
    return `<div class="wcm${box ? ' wcm-has-box' : ''}"${ur ? ' dir="rtl" lang="ur"' : ''}>
      ${top}
      ${opt('guardians') ? `<div class="wcm-guard">${opt('guard_label') || has('guardians') ? `<small>${F('guard_label', ur ? 'زیرِ سرپرستی :' : 'Under the Guardianship of :')}</small>` : ''}${F('guardians', ur ? 'بزرگوں کے نام' : 'Elders / guardians')}</div>` : ''}
      ${need('hosts') ? `<div class="wcm-hosts">${F('hosts', ur ? 'والدین کے نام' : "Parents' names")}</div>` : ''}
      ${need('invite') ? `<div class="wcm-invite">${F('invite', ur ? 'دعوت کی سطر' : 'Invitation line')}</div>` : ''}
      ${need('title') ? `<div class="wcm-title"><i>${deco()}</i><span>${F('title', ur ? 'تقریب' : 'Ceremony')}</span><i>${deco()}</i></div>` : ''}
      ${need('relation') ? `<div class="wcm-rel">${F('relation', ur ? 'رشتہ' : 'of our daughter')}</div>` : ''}
      <div class="wcm-mid">${box}
        <div class="wcm-couple">
          ${nm(kidK, ed ? (ur ? 'نام' : (isB ? "Bride's name" : "Groom's name")) : T[kidK])}
          <i class="wcm-with">${T.with}</i>
          ${nm(mateK, ed ? (ur ? 'نام' : (isB ? "Groom's name" : "Bride's name")) : T[mateK])}
          ${need(mateK + '_parent') ? `<div class="wcm-par">${mateRel} ${F(mateK + '_parent', ur ? 'والد کا نام' : "Father's name", noRel)}</div>` : ''}
        </div>
      </div>
      ${v.insha ? `<div class="wcm-insha"><i></i>${T.insha}<i></i></div>` : ''}
      ${dOwn || ed ? `<div class="wcm-date${t === 'gulab' ? ' wcm-date-big' : ''}">${P(ownK + '.date', 'date', dateHTML, ur ? '📅 تاریخ منتخب کریں' : '📅 Tap to pick the date')}</div>` : ''}
      ${need(ownK + '.hijri') ? `<div class="wcm-hijri">(${F(ownK + '.hijri', ur ? 'ہجری تاریخ' : 'Hijri date')})</div>` : ''}
      ${main}
      <div class="wc-orn wcm-orn">${orn}</div>
      ${need('closing') ? `<div class="wcm-closing">${F('closing', ur ? 'منجانب…' : 'With best compliments from…')}</div>` : ''}
      ${opt('rsvp') ? `<div class="wcm-rsvp">${F('rsvp', ur ? 'رابطہ' : 'Contact / RSVP')}</div>` : ''}
    </div>`;
  }

  /** Flat card fields (names, events, wording) from the structured Muslim details — used by orders, e-invites and the 3D viewer. */
  function invContent(inv, base) {
    const b = inv.side === 'bride', lang = inv.lang === 'ur' ? 'ur' : 'en', T = LBL[lang];
    const ev = (name, f) => ({ name, date: f.date, time: f.dinner, venue: f.venue || f.dvenue, address: f.address || f.daddress });
    const evs = [];
    if (inv.nikah.date || inv.nikah.venue || inv.nikah.dvenue) evs.push(ev(T.nikah, inv.nikah));
    if (inv.valima.date || inv.valima.venue) evs.push(ev(T.valima, inv.valima));
    if (!b) evs.reverse();
    return Object.assign(base || {}, {
      inv: JSON.parse(JSON.stringify(inv)),
      headline: inv.top, hosts: inv.hosts, intro: [inv.invite, inv.title, inv.relation].filter(Boolean).join(' '),
      bride: inv.bride, groom: inv.groom,
      bride_family: inv.bride_parent ? T.dau + ' ' + noRel(inv.bride_parent) : '',
      groom_family: inv.groom_parent ? T.son + ' ' + noRel(inv.groom_parent) : '',
      blessing: (inv.guardians || '').replace(/\n+/g, ' '), message: '', events: evs, closing: inv.closing, rsvp: inv.rsvp,
    });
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
  const THEME_ORN = { royal: 'flourish', blush: 'floral', emerald: 'arch', marigold: 'floral', midnight: 'line', ivory: 'line', lotus: 'lotus', peacock: 'feather', pearl: 'flourish', noor: 'flourish', gulab: 'line' };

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
    const rose = (k, i, o) => `<img class="wc-rose wc-rose-${k}" alt="" src="${rosesURL(Object.assign({ corner: k, seed: 3 + i * 11, count: k[0] === 't' ? 5 : 4 }, o))}">`;
    let corners = '';
    if (t === 'pearl') corners = ['tl', 'tr', 'bl', 'br'].map((k, i) => rose(k, i)).join('');
    else if (t === 'gulab') corners = ['tl', 'tr', 'bl', 'br'].map((k, i) => rose(k, i, { petal: '#ffffff', petal2: '#dde6d2', line: '#a99c72', leaf: '#c9d6b8', sw: .8, count: k[0] === 't' ? 4 : 3 })).join('')
      + `<i class="wc-tulip wc-tulip-l">${ART.tulip}</i><i class="wc-tulip wc-tulip-r">${ART.tulip}</i>`;
    else if (t === 'noor') corners = rose('tr', 2, { petal: '#fbf8f1', petal2: '#eadfcb', line: '#7a5a42', leaf: '#ece2d0', sw: 1, count: 3 })
      + rose('bl', 5, { petal: '#fbf8f1', petal2: '#efe6d6', line: '#8b6a50', leaf: '#efe7d8', sw: .8, count: 2 })
      + `<i class="wc-sprig">${ART.sprig}</i>`;
    const mus = c.inv && c.inv.side;
    const ed = mus && data.edit ? data.edit : null;
    return `<div class="wc wc-${esc(t)}${data.image ? ' wc-has-img' : ''}${evs.length > 3 ? ' wc-many' : ''}${mus ? ' wc-mus' : ''}${mus && c.inv.lang === 'ur' ? ' wc-ur' : ''}${ed ? ' wc-edit' : ''}"${img}>
      <div class="wc-bg"></div>${corners}
      <div class="wc-frame">
        <div class="wc-corner tl"></div><div class="wc-corner tr"></div><div class="wc-corner bl"></div><div class="wc-corner br"></div>
        <div class="wc-in">${mus ? musHTML(c, orn, t, ed) : `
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

  function render(el, data) { if (el) { el.innerHTML = html(data); fit(el); } }
  /** Long wording (Urdu, many elders, long names): shrink the Muslim card's text just enough to fit the card. */
  function fit(root) {
    if (!root) return;
    root.querySelectorAll('.wc-mus .wc-in > .wcm').forEach(m => {
      m.style.zoom = '';
      const box = m.parentElement, need = m.scrollHeight, have = box.clientHeight;
      if (have && need > have) m.style.zoom = Math.max(.6, (have / need) * .98).toFixed(3);
    });
  }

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

  root.WCard = { html, render, suggest, roses, rosesURL, WORDING, fmtDate, fmtTime, esc, hijri, dparts, t12, noRel, invContent, LBL, urd, fit };
})(window);
