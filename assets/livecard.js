/* Weds Card — edit the invitation right on the live card (no form).
   Tap any line and type; dates and times open a picker; Hijri follows the date; everything saves to the account
   automatically, so every design in the shop shows the same wording.
   cfg (window.LC): { theme, side, content, themes: {key: name}, saveUrl, csrf, shopUrl } */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const cfg = window.LC || {};
  const stage = $('#lcCard'), wrap = $('#lcWrap'), bubble = $('#lcBubble'), status = $('#lcStatus');
  if (!stage || !window.WCard) return;
  const esc = WCard.esc;

  /* ---------- defaults & wording that changes with the side / language ---------- */
  const SIDE_WORDS = {
    en: { bride: { title: 'Marriage Ceremony', relation: 'of our daughter' }, groom: { title: 'Valima Ceremony', relation: 'of our son' } },
    ur: { bride: { title: 'تقریبِ عقدِ مسنون', relation: 'ہماری دختر' }, groom: { title: 'دعوتِ ولیمہ', relation: 'ہمارے فرزند' } },
  };
  /** Same line in English ↔ Urdu: switching the language swaps any line the user kept as suggested. */
  const PAIRS = [
    ['In the name of Allah\nThe most beneficent and merciful', 'بسم اللہ الرحمٰن الرحیم'],
    ['In the name of\nAllah\nThe most beneficent and merciful', 'بسم اللہ الرحمٰن الرحیم'],
    ['Under the Guardianship of :', 'زیرِ سرپرستی :'], ['With the Blessings of :', 'بہ دعائے :'],
    ['Solicit your gracious presence on the auspicious occasion of the', 'بصد مسرت آپ کو مدعو کرتے ہیں'],
    ['Marriage Ceremony', 'تقریبِ عقدِ مسنون'], ['Nikah Ceremony', 'تقریبِ نکاح'], ['Valima Ceremony', 'دعوتِ ولیمہ'], ['Vidai Ceremony', 'تقریبِ رخصتی'],
    ['of our daughter', 'ہماری دختر'], ['of our son', 'ہمارے فرزند'], ['of their', 'اپنی'],
    ['After Namaz-e-Zohar', 'بعد نمازِ ظہر'], ['After Namaz-e-Asr', 'بعد نمازِ عصر'], ['After Namaz-e-Maghrib', 'بعد نمازِ مغرب'],
    ['After Namaz-e-Isha', 'بعد نمازِ عشاء'], ['After Namaz-e-Juma', 'بعد نمازِ جمعہ'],
    ['With Best Compliments From : Near & Dear', 'منجانب : جملہ اعزاء و احباب'], ['Duas & Regards : All Family Members', 'طالبِ دعا : جملہ افرادِ خاندان'],
    ['Daughter', 'دختر'],
  ];
  const FN = () => ({ date: '', hijri: '', hoff: -1, time: '', venue: '', address: '', dinner: '', dvenue: '', daddress: '' });
  function defaults(side, lang) {
    const ur = lang === 'ur';
    return Object.assign({
      side, lang, top: ur ? 'بسم اللہ الرحمٰن الرحیم' : 'In the name of Allah\nThe most beneficent and merciful',
      guard_label: ur ? 'زیرِ سرپرستی :' : 'Under the Guardianship of :', guardians: '',
      hosts: '', invite: ur ? 'بصد مسرت آپ کو مدعو کرتے ہیں' : 'Solicit your gracious presence on the auspicious occasion of the',
      bride: '', bride_q: '', bride_parent: '', groom: '', groom_q: '', groom_parent: '',
      insha: 1, box: 1, nikah: Object.assign(FN(), { time: ur ? 'بعد نمازِ ظہر' : 'After Namaz-e-Zohar' }), valima: FN(),
      closing: ur ? 'منجانب : جملہ اعزاء و احباب' : 'With Best Compliments From : Near & Dear', rsvp: '',
    }, SIDE_WORDS[lang][side]);
  }

  /* ---------- ready-made cards (from real printed invitations) ---------- */
  const fn = o => Object.assign(FN(), o);
  const TEMPLATES = [
    { id: 'nikah-en', label: 'Nikah card', sub: 'Ivory · English', theme: 'noor', inv: {
      side: 'bride', lang: 'en', top: 'In the name of\nAllah\nThe most beneficent and merciful',
      guard_label: 'Under the Guardianship of :',
      guardians: 'Hazrath Syed Mehraj Hussain Qadri Sharfi Sahab Qibla\n&\nMrs. Gousiya Begum Saheba (Dadi)\nW/o. Late Mohammed Iqbal Hussain Sahab',
      hosts: 'Mrs. & Mr. Mohammed Aleem Hussain', invite: 'Solicit your gracious presence on the auspicious occasion of the',
      title: 'Marriage Ceremony', relation: 'of our daughter',
      bride: 'Maryam Begum', bride_q: '', bride_parent: '', groom: 'Gulam Fahad Ahmed', groom_q: 'MBA', groom_parent: 'Mr. Gulam Maqbool Ahmed Sahab',
      insha: 1, box: 1,
      nikah: fn({ date: '2026-12-26', time: 'After Namaz-e-Zohar', venue: 'Jama Masjid Mahmoodia', address: 'Jalal Baba Nagar, MM Pahdi, Rajendra Nagar, Hyderabad.',
        dinner: '21:00', dvenue: 'Marital Function Hall', daddress: 'Pillar No. 240, Opp. Fisheries Dept, Dairy Farm,\nAttapur, Hyderabad' }),
      valima: fn({ date: '2026-12-28', dinner: '21:00', venue: 'O.S. Palace', address: 'Hashamabad, Chandrayangutta, Hyderabad.' }),
      closing: 'With Best Compliments From : Near & Dear', rsvp: '' } },
    { id: 'nikah-ur', label: 'نکاح کارڈ', sub: 'Ivory · اردو', theme: 'noor', inv: {
      side: 'bride', lang: 'ur', top: 'بسم اللہ الرحمٰن الرحیم',
      guard_label: 'زیرِ سرپرستی :',
      guardians: 'حضرت سید معراج حسین قادری شرفی صاحب قبلہ\nو\nمحترمہ غوثیہ بیگم صاحبہ (دادی)\nزوجہ مرحوم محمد اقبال حسین صاحب',
      hosts: 'محترمہ و جناب محمد علیم حسین صاحب', invite: 'بصد مسرت آپ کو مدعو کرتے ہیں',
      title: 'تقریبِ عقدِ مسنون', relation: 'ہماری دختر',
      bride: 'مریم بیگم', bride_q: '', bride_parent: '', groom: 'غلام فہد احمد', groom_q: 'ایم بی اے', groom_parent: 'جناب غلام مقبول احمد صاحب',
      insha: 1, box: 1,
      nikah: fn({ date: '2026-12-26', time: 'بعد نمازِ ظہر', venue: 'جامع مسجد محمودیہ', address: 'جلال بابا نگر، ایم ایم پہاڑی، راجندر نگر، حیدرآباد',
        dinner: '21:00', dvenue: 'میریٹل فنکشن ہال', daddress: 'پلر نمبر ۲۴۰، روبرو محکمہ ماہی پروری، ڈیری فارم، عطاپور، حیدرآباد' }),
      valima: fn({ date: '2026-12-28', dinner: '21:00', venue: 'او ایس پیالس', address: 'ہاشم آباد، چندرائن گٹہ، حیدرآباد' }),
      closing: 'منجانب : جملہ اعزاء و احباب', rsvp: '' } },
    { id: 'vidai-en', label: 'Vidai card', sub: 'Mint roses · English', theme: 'gulab', inv: {
      side: 'bride', lang: 'en', top: 'In the name of\nthe most beneficent, the most merciful.',
      guard_label: 'With the Blessings of :', guardians: 'Late Mrs. & Mr. Shaik Jaffer Bin Abdullah Bawazeer Sahab',
      hosts: 'Mrs. & Mr.\nShaik Mohammed Bin Jaffer Bawazeer', invite: 'Solicit your gracious presence on the\nauspicious occasion of the',
      title: 'Vidai Ceremony', relation: 'of their',
      bride: 'Daughter', bride_q: '', bride_parent: '', groom: 'Hamad Bin Ateef Al Jabri', groom_q: '', groom_parent: 'Mr. Shaik Abdullah Bin Ateef Al Jabri Sahab',
      insha: 1, box: 0,
      nikah: fn({ date: '2026-12-03', dinner: '21:00', dvenue: 'Unique Palace', daddress: 'Near Noori Shah Dargah Road, Errakunta, Hyd.' }),
      valima: fn({}),
      closing: 'With best compliments from :\nBawazeer Family', rsvp: '' } },
    { id: 'vidai-ur', label: 'رخصتی کارڈ', sub: 'Mint roses · اردو', theme: 'gulab', inv: {
      side: 'bride', lang: 'ur', top: 'بسم\nالرحمٰن الرحیم',
      guard_label: 'بہ دعائے :', guardians: 'مرحومہ و مرحوم شیخ جعفر بن عبداللہ باوزیر صاحب',
      hosts: 'محترمہ و جناب\nشیخ محمد بن جعفر باوزیر', invite: 'آپ کی گرانقدر موجودگی کے متمنی ہیں بموقع',
      title: 'تقریبِ رخصتی', relation: 'اپنی',
      bride: 'دختر', bride_q: '', bride_parent: '', groom: 'حمد بن عاطف الجابری', groom_q: '', groom_parent: 'جناب شیخ عبداللہ بن عاطف الجابری صاحب',
      insha: 1, box: 0,
      nikah: fn({ date: '2026-12-03', dinner: '21:00', dvenue: 'یونیک پیالس', daddress: 'نزد نوری شاہ درگاہ روڈ، ایراکنٹہ، حیدرآباد' }),
      valima: fn({}),
      closing: 'منجانب :\nباوزیر خاندان', rsvp: '' } },
  ];

  /* ---------- tap-a-line suggestions ---------- */
  const SUG = {
    en: {
      top: ['In the name of Allah\nThe most beneficent and merciful', 'In the name of\nAllah\nThe most beneficent and merciful', 'Bismillah-ir-Rahman-ir-Raheem', '786'],
      guard_label: ['Under the Guardianship of :', 'With the Blessings of :', 'With the Duas of :'],
      invite: ['Solicit your gracious presence on the auspicious occasion of the', 'Request the pleasure of your company on the auspicious occasion of the', 'Cordially invite you to the'],
      title: ['Marriage Ceremony', 'Nikah Ceremony', 'Vidai Ceremony', 'Valima Ceremony', 'Valima Dinner'],
      relation: ['of our daughter', 'of our son', 'of their', 'of our grand daughter', 'of our grand son'],
      time: ['After Namaz-e-Zohar', 'After Namaz-e-Asr', 'After Namaz-e-Maghrib', 'After Namaz-e-Isha', 'After Namaz-e-Juma'],
      q: ['MBA', 'B.Tech', 'M.Tech', 'MBBS', 'B.Com', 'M.Sc', 'Hafiz', 'Aalima'],
      hosts: ['Mrs. & Mr. ', 'Mrs. & Mr.\n'],
      parent: ['Mr. ', 'Late Mr. '],
      closing: ['With Best Compliments From : Near & Dear', 'Duas & Regards : All Family Members', 'With best compliments from :\n… Family', 'Awaiting your gracious presence'],
    },
    ur: {
      top: ['بسم اللہ الرحمٰن الرحیم', 'بسم\nالرحمٰن الرحیم', '۷۸۶'],
      guard_label: ['زیرِ سرپرستی :', 'بہ دعائے :', 'زیرِ سایہ :'],
      invite: ['بصد مسرت آپ کو مدعو کرتے ہیں', 'آپ کی گرانقدر موجودگی کے متمنی ہیں بموقع'],
      title: ['تقریبِ عقدِ مسنون', 'تقریبِ نکاح', 'تقریبِ رخصتی', 'دعوتِ ولیمہ'],
      relation: ['ہماری دختر', 'ہمارے فرزند', 'اپنی', 'ہماری پوتی', 'ہمارے پوتے'],
      time: ['بعد نمازِ ظہر', 'بعد نمازِ عصر', 'بعد نمازِ مغرب', 'بعد نمازِ عشاء', 'بعد نمازِ جمعہ'],
      q: ['ایم بی اے', 'بی ٹیک', 'ایم بی بی ایس', 'حافظ', 'عالمہ'],
      hosts: ['محترمہ و جناب '],
      parent: ['جناب ', 'مرحوم جناب '],
      closing: ['منجانب : جملہ اعزاء و احباب', 'طالبِ دعا : جملہ افرادِ خاندان', 'منجانب :\n… خاندان'],
    },
  };
  const LABEL = {
    top: '🕋 Top line', guard_label: 'Heading', guardians: '👴 Elders / guardians — one per line', hosts: "👪 Parents' names",
    invite: '✉️ Invitation line', title: '🎉 Occasion', relation: 'Relation', bride: '👰 Bride', groom: '🤵 Groom',
    bride_q: '🎓 Bride qualification', groom_q: '🎓 Groom qualification', bride_parent: "👰 Bride's father", groom_parent: "🤵 Groom's father",
    'nikah.date': '📅 Nikah date', 'valima.date': '📅 Valima date', 'nikah.hijri': '🌙 Hijri date', 'valima.hijri': '🌙 Hijri date',
    'nikah.time': '🕌 Nikah time', 'nikah.venue': '🕌 Masjid / place', 'nikah.address': '📍 Masjid address',
    'nikah.dinner': '🍽️ Dinner time', 'nikah.dvenue': '🏛️ Dinner venue', 'nikah.daddress': '📍 Venue address',
    'valima.dinner': '🍽️ Dinner time', 'valima.venue': '🏛️ Venue', 'valima.address': '📍 Venue address', 'valima.time': '🕘 Time / note',
    closing: '🙏 Closing line', rsvp: '📞 Contact',
  };
  const MULTI = /^(top|guardians|hosts|invite|closing|(nikah|valima)\.(address|daddress))$/;
  function sugFor(p) {
    const s = SUG[inv.lang] || SUG.en;
    if (/\.time$/.test(p)) return s.time;
    if (/_q$/.test(p)) return s.q;
    if (/_parent$/.test(p)) return s.parent;
    return s[p] || [];
  }

  /* ---------- state ---------- */
  let content = cfg.content || {};
  if (!(content.inv && content.inv.side)) {
    try { const d = JSON.parse(localStorage.getItem('wc_details') || 'null'); if (d && d.content && d.content.inv) content = d.content; } catch (e) { /* blocked */ }
  }
  const side0 = (content.inv && content.inv.side) || (cfg.side === 'groom' ? 'groom' : 'bride');
  let inv = normalise(Object.assign(defaults(side0, (content.inv && content.inv.lang) || 'en'), content.inv || {}));
  let theme = cfg.theme || 'noor';
  try { const t = localStorage.getItem('wc_lc_theme'); if (t && cfg.themes[t] && !cfg.themeFromUrl) theme = t; } catch (e) { /* ignore */ }
  let showAll = false, preview = false, history = [], lastSnap = '';

  function normalise(v) {
    v.nikah = Object.assign(FN(), v.nikah || {}); v.valima = Object.assign(FN(), v.valima || {});
    v.lang = v.lang === 'ur' ? 'ur' : 'en';
    for (const k of ['nikah', 'valima']) if (v[k].date && !v[k].hijri) v[k].hijri = WCard.hijri(v[k].date, v[k].hoff, v.lang);
    return v;
  }
  const get = p => p.split('.').reduce((o, k) => (o == null ? '' : o[k]), inv);
  function set(p, val) { const ks = p.split('.'); const last = ks.pop(); ks.reduce((o, k) => o[k], inv)[last] = val; }

  /* ---------- drawing ---------- */
  function render(keepPath) {
    WCard.render(stage, { theme, content: WCard.invContent(inv, content), edit: preview ? null : { all: showAll } });
    tools();
    if (keepPath) { const el = $(`[data-e="${keepPath}"]`, stage); if (el) { el.focus(); caretEnd(el); } }
  }
  function caretEnd(el) {
    if (el.dataset.pick) return;
    const r = document.createRange(); r.selectNodeContents(el); r.collapse(false);
    const s = getSelection(); s.removeAllRanges(); s.addRange(r);
  }
  function tools() {
    $$('[data-side]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.side === inv.side)));
    $$('[data-lang]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.lang === inv.lang)));
    $$('[data-tog]').forEach(b => {
      const k = b.dataset.tog, on = k === 'all' ? showAll : k === 'preview' ? preview : !!+inv[k];
      b.setAttribute('aria-pressed', String(on));
    });
    $$('#lcDesigns [data-theme]').forEach(b => b.classList.toggle('on', b.dataset.theme === theme));
    const u = $('#lcUndo'); if (u) u.disabled = history.length < 2;
  }

  /* ---------- the other designs show the same wording (live) ---------- */
  let stripT;
  function drawStrip() {
    const box = $('#lcDesigns'); if (!box) return;
    const c = WCard.invContent(inv, {});
    box.innerHTML = Object.entries(cfg.themes || {}).map(([k, name]) =>
      `<button type="button" class="lc-design${k === theme ? ' on' : ''}" data-theme="${k}" title="${esc(name)}">
        <div class="lc-mini wc-thumb">${WCard.html({ theme: k, content: c })}</div><small>${esc(name)}</small></button>`).join('');
    WCard.fit(box);
  }
  function drawTemplates() {
    const box = $('#lcTpl'); if (!box) return;
    box.innerHTML = TEMPLATES.map(t => `<button type="button" class="lc-tpl-card" data-tpl="${t.id}">
        <div class="lc-mini wc-thumb">${WCard.html({ theme: t.theme, content: WCard.invContent(normalise(JSON.parse(JSON.stringify(t.inv))), {}) })}</div>
        <b${t.inv.lang === 'ur' ? ' lang="ur"' : ''}>${esc(t.label)}</b><small>${esc(t.sub)}</small></button>`).join('');
  }

  /* ---------- saving ---------- */
  let serverT, lastSent = '', snapT;
  function changed(opts) {
    content = WCard.invContent(inv, content);
    clearTimeout(stripT); stripT = setTimeout(drawStrip, 450);
    try { localStorage.setItem('wc_details', JSON.stringify({ content, theme })); } catch (e) { /* ignore */ }
    if (cfg.saveUrl) { clearTimeout(serverT); serverT = setTimeout(saveServer, 900); say('…', 'busy'); }
    clearTimeout(snapT);
    if (opts && opts.snap) snap(); else snapT = setTimeout(snap, 900);
  }
  function snap() {
    const s = JSON.stringify(inv);
    if (s === lastSnap) return;
    history.push(s); if (history.length > 60) history.shift();
    lastSnap = s; tools();
  }
  function say(txt, cls) { if (status) { status.textContent = txt; status.className = 'lc-status ' + (cls || ''); } }
  function saveServer() {
    const body = JSON.stringify(content);
    if (body === lastSent) { say('✓ Saved', 'ok'); return; }
    const fd = new FormData(); fd.append('ajax', '1'); fd.append('csrf', cfg.csrf); fd.append('content', body);
    fetch(cfg.saveUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(r => r.json()).then(j => { if (j.ok) lastSent = body; say(j.ok ? '✓ Saved · all designs updated' : '⚠️ ' + (j.msg || 'Not saved'), j.ok ? 'ok' : 'err'); })
      .catch(() => say('⚠️ Offline — saved on this phone, will sync on the next change', 'err'));
  }

  /* ---------- smart touches ---------- */
  function autoHijri(k) { inv[k].hijri = inv[k].date ? WCard.hijri(inv[k].date, inv[k].hoff, inv.lang) : ''; }
  const titleCase = s => s.replace(/(^|[\s.(&-])([a-z])/g, (m, a, b) => a + b.toUpperCase());
  function tidy(p) {
    let v = get(p); if (typeof v !== 'string') return;
    const before = v;
    v = v.replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
    if (/_parent$/.test(p)) v = WCard.noRel(v);                                   // "S/o Mr. …" → "Mr. …" (the card adds S/o)
    if (inv.lang === 'en' && /^(bride|groom|hosts|bride_parent|groom_parent)$/.test(p) && v === v.toLowerCase()) v = titleCase(v);   // "maryam begum" → "Maryam Begum"
    if (v !== before) { set(p, v); return true; }
  }
  function switchSide(side) {
    if (side === inv.side) return;
    const old = SIDE_WORDS[inv.lang][inv.side];
    inv.side = side;
    for (const k of ['title', 'relation']) if (!inv[k] || inv[k] === old[k]) inv[k] = SIDE_WORDS[inv.lang][side][k];
    render(); changed({ snap: true });
  }
  function switchLang(lang) {
    if (lang === inv.lang) return;
    const from = inv.lang === 'ur' ? 1 : 0, to = 1 - from;
    const swap = s => { const p = PAIRS.find(x => x[from] === s); return p ? p[to] : s; };
    for (const k of ['top', 'guard_label', 'invite', 'title', 'relation', 'closing', 'bride', 'groom']) inv[k] = swap(inv[k]);
    inv.nikah.time = swap(inv.nikah.time); inv.valima.time = swap(inv.valima.time);
    inv.lang = lang;
    autoHijri('nikah'); autoHijri('valima');
    render(); changed({ snap: true });
  }
  function applyTemplate(id) {
    const t = TEMPLATES.find(x => x.id === id); if (!t) return;
    const mine = (inv.bride || inv.groom) && !TEMPLATES.some(x => x.inv.groom === inv.groom);
    if (mine && !confirm('Replace the wording on your card with this ready-made card?\n(You can press ↶ Undo afterwards.)')) return;
    inv = normalise(JSON.parse(JSON.stringify(t.inv)));
    theme = t.theme; rememberTheme();
    render(); changed({ snap: true }); pop();
    say('✨ Template applied — tap any line to change it', 'ok');
  }
  function rememberTheme() { try { localStorage.setItem('wc_lc_theme', theme); } catch (e) { /* ignore */ } }
  function pop() { stage.classList.remove('pop'); void stage.offsetWidth; stage.classList.add('pop'); }

  /* ---------- typing on the card ---------- */
  stage.addEventListener('input', e => {
    const el = e.target.closest('[data-e]'); if (!el || el.dataset.pick) return;
    const p = el.dataset.e;
    if (el.dataset.line != null) {
      inv.top = $$('[data-e="top"]', stage).map(x => x.innerText.replace(/\n/g, ' ')).join('\n').replace(/\n+$/, '');
    } else {
      set(p, el.innerText.replace(/\n$/, ''));
    }
    if (el.innerText.trim() === '') el.innerHTML = '';   // let the hint show again
    mirror(); changed();
  });
  stage.addEventListener('keydown', e => {
    const el = e.target.closest('[data-e]'); if (!el) return;
    if (el.dataset.pick && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openBubble(el); return; }
    if (e.key === 'Escape') { el.blur(); return; }
    if (e.key === 'Enter' && !e.shiftKey && (!MULTI.test(el.dataset.e) || el.dataset.line != null)) { e.preventDefault(); step(el, 1); return; }
    if (e.key === 'Enter') { e.preventDefault(); if (!document.execCommand('insertLineBreak')) document.execCommand('insertText', false, '\n'); }
    if (e.key === 'Tab') { e.preventDefault(); step(el, e.shiftKey ? -1 : 1); }
  });
  stage.addEventListener('paste', e => {
    const el = e.target.closest('[data-e]'); if (!el) return;
    e.preventDefault();
    const txt = (e.clipboardData || window.clipboardData).getData('text');
    document.execCommand('insertText', false, MULTI.test(el.dataset.e) ? txt : txt.replace(/\s*\n\s*/g, ' '));
  });
  stage.addEventListener('focusin', e => { const el = e.target.closest('[data-e]'); if (el) openBubble(el); });
  stage.addEventListener('click', e => {
    const el = e.target.closest('[data-pick]');
    if (el) { openBubble(el); const i = $('input[type="date"],input[type="time"]', bubble); if (i && i.showPicker) try { i.showPicker(); } catch (x) { /* needs a gesture */ } }
  });
  // leaving the card (not into the helper bubble) tidies the text and redraws
  document.addEventListener('focusout', e => { if (stage.contains(e.target) || bubble.contains(e.target)) setTimeout(() => {
    const a = document.activeElement;
    if (stage.contains(a) || bubble.contains(a)) return;
    if (current) { const p = current.dataset.e; tidy(p); }
    closeBubble();
    render(); changed();
  }, 0); });
  function step(el, dir) {
    const all = $$('[data-e]', stage); const i = all.indexOf(el);
    const p = el.dataset.e; if (tidy(p)) el.textContent = get(p);
    const nx = all[i + dir];
    if (nx) { nx.focus(); caretEnd(nx); } else el.blur();
  }

  /* ---------- helper bubble: suggestions, pickers, big input on phones ---------- */
  let current = null;
  function openBubble(el) {
    if (current && current !== el) { $$('.we.on', stage).forEach(x => x.classList.remove('on')); const p = current.dataset.e; if (current.isConnected && tidy(p)) current.textContent = get(p); }
    current = el; el.classList.add('on');
    const p = el.dataset.e, kind = el.dataset.pick, k = p.split('.')[0];
    const ur = inv.lang === 'ur';
    let body = '';
    if (kind === 'date') {
      body = `<input type="date" class="lc-in" value="${esc(get(p))}" data-b="date">
        ${k === 'nikah' && !inv.valima.date ? '<small class="lc-hint">💡 Valima will be set 2 days later — change it any time</small>' : ''}
        <small class="lc-hint">🌙 Hijri date fills in by itself</small>`;
    } else if (kind === 'time') {
      body = `<input type="time" class="lc-in" value="${esc(get(p))}" data-b="time">
        <div class="lc-chips">${['19:30', '20:00', '20:30', '21:00', '21:30'].map(t => `<button type="button" data-tv="${t}">${WCard.t12(t, true, inv.lang)}</button>`).join('')}</div>`;
    } else {
      const val = el.dataset.line != null ? get('top') : get(p);
      const multi = MULTI.test(p) || el.dataset.line != null;
      const field = el.dataset.line != null ? 'top' : p;
      body = `<${multi ? 'textarea rows="3"' : 'input'} class="lc-in lc-mirror" data-b="text" data-f="${field}"${ur ? ' dir="rtl"' : ''}>${multi ? esc(val) : ''}${multi ? '</textarea>' : ''}`;
      if (/\.hijri$/.test(p)) body += `<div class="lc-chips"><button type="button" data-hoff="-1">−1 day</button><button type="button" data-hoff="1">+1 day</button><button type="button" data-hoff="0">↺ Auto</button></div><small class="lc-hint">Fix by a day for your local moon sighting</small>`;
      const sg = sugFor(p);
      if (sg.length) body += `<div class="lc-chips"${ur ? ' dir="rtl"' : ''}>${sg.map(s => `<button type="button" data-sv="${esc(s)}">${esc(s.replace(/\n/g, ' · '))}</button>`).join('')}</div>`;
    }
    bubble.innerHTML = `<div class="lc-b-head"><b>${esc(LABEL[p] || '✏️ Edit')}</b>
        <span><button type="button" class="lc-nav" data-step="-1" aria-label="Previous line">↑</button><button type="button" class="lc-nav" data-step="1" aria-label="Next line">↓</button><button type="button" class="lc-done" data-done>✓ Done</button></span></div>${body}`;
    const mi = $('.lc-mirror', bubble); if (mi && mi.tagName === 'INPUT') mi.value = el.dataset.line != null ? get('top') : get(p);
    bubble.hidden = false;
    place(el);
    if (mi && matchMedia('(max-width: 760px)').matches) setTimeout(() => { mi.focus(); const n = mi.value.length; try { mi.setSelectionRange(n, n); } catch (x) { /* ignore */ } }, 30);
  }
  function place(el) {
    if (matchMedia('(max-width: 760px)').matches) { bubble.style.left = bubble.style.top = ''; return; }
    const w = wrap.getBoundingClientRect(), r = el.getBoundingClientRect();
    const bw = bubble.offsetWidth;
    let left = r.left - w.left + r.width / 2 - bw / 2;
    left = Math.max(-40, Math.min(w.width - bw + 40, left));
    bubble.style.left = left + 'px';
    bubble.style.top = (r.bottom - w.top + 10) + 'px';
  }
  function closeBubble() { bubble.hidden = true; $$('.we.on', stage).forEach(x => x.classList.remove('on')); current = null; }
  function mirror() {
    const mi = $('.lc-mirror', bubble); if (!mi || !current || document.activeElement === mi) return;
    mi.value = mi.dataset.f === 'top' ? get('top') : get(current.dataset.e);
  }
  bubble.addEventListener('mousedown', e => { if (!e.target.closest('input,textarea')) e.preventDefault(); });   // keep the caret on the card
  bubble.addEventListener('input', e => {
    const i = e.target; if (!current) return;
    const p = current.dataset.e;
    if (i.dataset.b === 'text') {
      if (i.dataset.f === 'top') { inv.top = i.value; $$('[data-e="top"]', stage).forEach((x, n) => { x.textContent = inv.top.split('\n')[n] || ''; }); }
      else { set(p, i.value); current.textContent = i.value; }
      changed();
    }
  });
  bubble.addEventListener('change', e => {
    const i = e.target; if (!current) return;
    const p = current.dataset.e, k = p.split('.')[0];
    if (i.dataset.b === 'date') {
      set(p, i.value); autoHijri(k);
      if (k === 'nikah' && i.value && !inv.valima.date && inv.box) {
        const d = new Date(i.value + 'T12:00'); d.setDate(d.getDate() + 2);
        inv.valima.date = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); autoHijri('valima');
      }
      done(p);
    } else if (i.dataset.b === 'time') { set(p, i.value); done(p); }
  });
  bubble.addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b || !current) return;
    const p = current.dataset.e, k = p.split('.')[0];
    if (b.dataset.sv != null) {
      const v = b.dataset.sv;
      if (current.dataset.line != null) inv.top = v; else set(p, v);
      const keep = /[ \n]$/.test(v) ? p : null;       // "Mrs. & Mr. " → keep typing the name
      render(keep); changed({ snap: true });
      if (!keep) closeBubble();
      return;
    }
    if (b.dataset.tv) { set(p, b.dataset.tv); done(p); return; }
    if (b.dataset.hoff != null) {
      const d = +b.dataset.hoff;
      inv[k].hoff = d === 0 ? -1 : Math.max(-2, Math.min(2, (inv[k].hoff | 0) + d));
      autoHijri(k); render(p); changed({ snap: true }); return;
    }
    if (b.dataset.step) { const el = current; if (el.isConnected) step(el, +b.dataset.step); return; }
    if (b.hasAttribute('data-done')) { const el = current; tidy(p); closeBubble(); if (el.blur) el.blur(); render(); changed(); }
  });
  function done(p) { closeBubble(); render(); changed({ snap: true }); pop(); }

  /* ---------- toolbar, designs, templates, undo ---------- */
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-side],[data-lang],[data-tog],[data-theme],[data-tpl],#lcUndo');
    if (!b || stage.contains(b)) return;
    if (b.dataset.side) switchSide(b.dataset.side);
    else if (b.dataset.lang) switchLang(b.dataset.lang);
    else if (b.dataset.tog) {
      const k = b.dataset.tog;
      if (k === 'all') showAll = !showAll; else if (k === 'preview') preview = !preview;
      else { inv[k] = +inv[k] ? 0 : 1; changed({ snap: true }); }
      render();
    } else if (b.dataset.theme) { theme = b.dataset.theme; rememberTheme(); render(); pop(); stage.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    else if (b.dataset.tpl) applyTemplate(b.dataset.tpl);
    else if (b.id === 'lcUndo' && history.length > 1) {
      history.pop(); lastSnap = history[history.length - 1];
      inv = normalise(JSON.parse(lastSnap)); render(); changed({ snap: true }); say('↶ Undone', 'ok');
    }
  });
  window.addEventListener('resize', () => { if (current) place(current); });

  render(); drawStrip(); drawTemplates();
  lastSent = cfg.saveUrl && cfg.content && cfg.content.inv ? JSON.stringify(WCard.invContent(inv, content)) : '';
  snap();
  if (!lastSent && cfg.saveUrl) changed();   // first visit: save the starting card so the shop shows it straight away
  else say('✓ Saved', 'ok');
})();
