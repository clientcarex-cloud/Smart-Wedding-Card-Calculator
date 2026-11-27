/* Weds Card — digital invitation: doors & wax seal, music box, falling petals, scratch-to-reveal,
   countdown, timeline, lazy map, add-to-calendar, RSVP, three languages. Original art drawn in SVG. */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const I = window.INV, C = I.content || {};
  const body = document.body;
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (window.self !== window.top) body.classList.add('dv-embed');
  const cs = getComputedStyle(body);
  const V = k => cs.getPropertyValue(k).trim();

  /* ================= art ================= */
  const ROSE = {
    pearl: { petal: '#ffffff', petal2: '#d9e4c8', leaf: '#93b07e', line: '#b98b2c', sw: 1.6 },
    blush: { petal: '#fff6f8', petal2: '#f2b6c9', leaf: '#b9cc9e', line: '#c08a5a', sw: 1.4 },
  };
  const svgNS = 'xmlns="http://www.w3.org/2000/svg"';
  const flourish = `<svg ${svgNS} viewBox="0 0 240 40" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.3"><path d="M4 20h70M166 20h70"/><path d="M74 20c10-12 22-12 28 0-6 10-16 10-20 2M166 20c-10-12-22-12-28 0 6 10 16 10 20 2"/></g><path d="M120 4c8 8 8 24 0 32-8-8-8-24 0-32z" fill="currentColor"/><circle cx="104" cy="20" r="3" fill="currentColor"/><circle cx="136" cy="20" r="3" fill="currentColor"/></svg>`;
  const cornerSVG = `<svg ${svgNS} viewBox="0 0 120 120" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.4"><path d="M6 80V18Q6 6 18 6h62"/><path d="M18 70V26q0-8 8-8h44"/><path d="M26 42c14 0 20-8 20-20M42 26c0 12 8 18 22 16"/><path d="M6 100c10-6 14-16 12-28M100 6c-6 10-16 14-28 12"/></g><circle cx="30" cy="30" r="4" fill="currentColor"/></svg>`;
  const arch = `<svg ${svgNS} viewBox="0 0 400 600" preserveAspectRatio="none" aria-hidden="true"><g fill="none" stroke="currentColor"><path stroke-width="2" d="M20 600V250C20 150 110 70 200 20 290 70 380 150 380 250v350"/><path stroke-width="1" d="M40 600V256C40 168 120 96 200 50 280 96 360 168 360 256v344"/><path stroke-width="1" opacity=".6" d="M56 600V262C56 182 128 118 200 78 272 118 344 182 344 262v338"/></g><g fill="currentColor"><circle cx="200" cy="14" r="5"/><path d="M200 0l4 10h-8z"/></g></svg>`;
  const crescent = `<svg ${svgNS} viewBox="0 0 100 100" aria-hidden="true"><path d="M62 12a38 38 0 1 0 26 58A32 32 0 1 1 62 12z" fill="currentColor"/><path d="M78 26l3 8 8 1-6 5 2 8-7-4-7 4 2-8-6-5 8-1z" fill="currentColor"/></svg>`;
  const lantern = `<svg ${svgNS} viewBox="0 0 40 200" aria-hidden="true"><g stroke="currentColor" fill="none" stroke-width="1.2"><path d="M20 0v120"/><path d="M12 128h16l6 14-6 34H12l-6-34z" fill="rgba(255,220,140,.25)"/><path d="M14 124h12M20 176v14"/><path d="M8 142h24M10 160h20"/></g><circle cx="20" cy="150" r="5" fill="rgba(255,226,150,.9)"/></svg>`;
  const lotus = `<svg ${svgNS} viewBox="0 0 200 110" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.5"><path d="M100 8c14 18 14 44 0 66-14-22-14-48 0-66z"/><path d="M100 74c-12-14-34-24-54-20 8 18 32 24 54 20zM100 74c12-14 34-24 54-20-8 18-32 24-54 20z"/><path d="M100 74c-22-4-46-20-56-44 26 0 46 18 56 44zM100 74c22-4 46-20 56-44-26 0-46 18-56 44z"/><path d="M20 86h160M40 96h120"/></g></svg>`;
  const feather = `<svg ${svgNS} viewBox="0 0 120 220" aria-hidden="true"><path d="M60 220V60" stroke="currentColor" stroke-width="1.4"/><g fill="none" stroke="currentColor" stroke-width="1"><path d="M60 200C20 160 10 90 60 20c50 70 40 140 0 180z"/><path d="M60 180C34 150 30 100 60 50c30 50 26 100 0 130z" opacity=".7"/></g><ellipse cx="60" cy="80" rx="16" ry="22" fill="#2a7d84" stroke="currentColor"/><ellipse cx="60" cy="82" rx="9" ry="13" fill="#1f3f8a"/><ellipse cx="60" cy="84" rx="4" ry="6" fill="#0b1a3a"/></svg>`;
  function garland(w) {   // marigold toran
    let s = `<svg ${svgNS} viewBox="0 0 ${w} 120" preserveAspectRatio="none" aria-hidden="true"><path d="M0 6h${w}" stroke="#6b8f2a" stroke-width="3"/>`;
    const n = Math.round(w / 60);
    for (let i = 0; i < n; i++) {
      const x0 = i * w / n, x1 = (i + 1) * w / n;
      for (let k = 0; k <= 10; k++) {
        const t = k / 10, x = x0 + (x1 - x0) * t, y = 8 + Math.sin(t * Math.PI) * 50;
        s += `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="7" fill="${k % 2 ? '#ff9f1c' : '#ffcf33'}" stroke="#d0621a" stroke-width=".8"/>`;
      }
      const xm = (x0 + x1) / 2;
      for (let k = 0; k < 5; k++) s += `<circle cx="${xm}" cy="${70 + k * 9}" r="6" fill="${k % 2 ? '#ff9f1c' : '#ffcf33'}" stroke="#d0621a" stroke-width=".8"/>`;
      s += `<path d="M${xm - 6} 118l6-10 6 10z" fill="#6b8f2a"/>`;
    }
    return s + '</svg>';
  }
  const img = (src, css) => `<img alt="" src="${src}" style="${css}">`;
  const svg = (code, css) => `<span class="dv-svg" style="position:absolute;color:var(--gold);${css}">${code.replace('<svg ', '<svg style="width:100%;height:100%;display:block" ')}</span>`;

  function roseURL(corner, seed) { return WCard.rosesURL(Object.assign({ corner, seed, count: 5 }, ROSE[I.theme] || ROSE.pearl)); }

  function heroArt(m) {
    if (m === 'rose' || m === 'petals') {
      const S = 'width:min(46vw,280px);filter:drop-shadow(0 6px 8px rgba(40,60,30,.18));';
      return img(roseURL('tl', 3), S + 'top:-10px;left:-14px') + img(roseURL('tr', 14), S + 'top:-10px;right:-14px')
        + img(roseURL('bl', 25), S + 'bottom:-10px;left:-14px') + img(roseURL('br', 36), S + 'bottom:-10px;right:-14px');
    }
    if (m === 'mughal') return svg(arch, 'inset:22px 10px 0;opacity:.75') + svg(cornerSVG, 'width:90px;height:90px;left:16px;bottom:16px;transform:scaleY(-1)') + svg(cornerSVG, 'width:90px;height:90px;right:16px;bottom:16px;transform:scale(-1)');
    if (m === 'crescent') return svg(arch, 'inset:22px 10px 0;opacity:.6') + svg(crescent, 'width:56px;height:56px;left:calc(50% - 28px);top:58px')
      + svg(lantern, 'width:34px;height:170px;left:8%;top:0') + svg(lantern, 'width:28px;height:130px;left:20%;top:0;opacity:.8')
      + svg(lantern, 'width:34px;height:170px;right:8%;top:0') + svg(lantern, 'width:28px;height:130px;right:20%;top:0;opacity:.8');
    if (m === 'stars') {
      let s = svg(cornerSVG, 'width:110px;height:110px;left:12px;top:60px') + svg(cornerSVG, 'width:110px;height:110px;right:12px;top:60px;transform:scaleX(-1)')
        + svg(cornerSVG, 'width:110px;height:110px;left:12px;bottom:12px;transform:scaleY(-1)') + svg(cornerSVG, 'width:110px;height:110px;right:12px;bottom:12px;transform:scale(-1)');
      for (let i = 0; i < 40; i++) s += `<i class="dv-star" style="left:${Math.random() * 100}%;top:${Math.random() * 100}%;animation-delay:${(Math.random() * 4).toFixed(2)}s;--s:${(1 + Math.random() * 2.5).toFixed(1)}px"></i>`;
      return s;
    }
    if (m === 'marigold') return `<span style="position:absolute;left:-18px;right:-18px;top:0;height:120px">${garland(720)}</span>`;
    if (m === 'lotus') return svg(lotus, 'width:220px;height:120px;left:calc(50% - 110px);bottom:30px;opacity:.85') + svg(cornerSVG, 'width:90px;height:90px;left:14px;top:60px') + svg(cornerSVG, 'width:90px;height:90px;right:14px;top:60px;transform:scaleX(-1)');
    if (m === 'peacock') return svg(feather, 'width:110px;height:200px;left:-10px;top:40px;transform:rotate(-24deg)') + svg(feather, 'width:110px;height:200px;right:-10px;top:40px;transform:rotate(24deg)')
      + svg(feather, 'width:90px;height:160px;left:0;bottom:10px;transform:rotate(-160deg);opacity:.7') + svg(feather, 'width:90px;height:160px;right:0;bottom:10px;transform:rotate(160deg);opacity:.7');
    return `<span style="position:absolute;inset:60px 6px 6px;border:1px solid var(--line);outline:1px solid var(--line);outline-offset:-8px"></span>`;
  }
  function doorArt(m, side) {
    const r = side === 'r';
    if (m === 'rose' || m === 'petals') {
      const S = 'width:min(80vw,420px);filter:drop-shadow(0 6px 8px rgba(40,60,30,.2));';
      return img(roseURL(r ? 'tr' : 'tl', r ? 41 : 7), S + `top:-30px;${r ? 'right' : 'left'}:-40px`) + img(roseURL(r ? 'br' : 'bl', r ? 52 : 19), S + `bottom:-30px;${r ? 'right' : 'left'}:-40px`);
    }
    const pat = `<span style="position:absolute;inset:0;opacity:.55;background-image:radial-gradient(circle,var(--gold) 1.2px,transparent 1.5px),radial-gradient(circle,color-mix(in srgb,var(--gold) 40%,transparent) 1px,transparent 1.3px);background-size:22px 22px,22px 22px;background-position:0 0,11px 11px"></span>`;
    const c = `transform:${r ? 'scaleX(-1)' : 'none'}`;
    let extra = svg(cornerSVG, `width:120px;height:120px;top:24px;${r ? 'right' : 'left'}:24px;${c}`) + svg(cornerSVG, `width:120px;height:120px;bottom:24px;${r ? 'right' : 'left'}:24px;transform:${r ? 'scale(-1)' : 'scaleY(-1)'}`);
    if (m === 'marigold') extra += `<span style="position:absolute;left:0;right:0;top:0;height:110px">${garland(360)}</span>`;
    if (m === 'crescent') extra += svg(lantern, `width:40px;height:200px;top:0;${r ? 'left' : 'right'}:22%`);
    if (m === 'peacock') extra += svg(feather, `width:150px;height:270px;bottom:40px;${r ? 'right' : 'left'}:6%;transform:rotate(${r ? 14 : -14}deg)`);
    if (m === 'lotus') extra += svg(lotus, `width:180px;height:100px;bottom:40px;${r ? 'right' : 'left'}:10%`);
    return (m === 'minimal' ? '' : pat) + extra;
  }

  // paint the art
  const m = I.motif;
  $('.dv-hero-art').innerHTML = heroArt(m);
  $$('.dv-door-art').forEach((el, i) => (el.innerHTML = doorArt(m, i ? 'r' : 'l')));
  $$('.dv-orn').forEach(el => (el.innerHTML = flourish));
  // heart clip path for scratch card (scales with the box)
  document.body.insertAdjacentHTML('beforeend', `<svg width="0" height="0" style="position:absolute" aria-hidden="true"><clipPath id="dvHeart" clipPathUnits="objectBoundingBox"><path d="M.5 .92C.2 .7 .03 .5 .03 .31.03 .15 .15 .04 .3 .04c.09 0 .16 .05 .2 .13C.54 .09 .61 .04 .7 .04c.15 0 .27 .11 .27 .27 0 .19-.17 .39-.47 .61z"/></clipPath></svg>`);
  if (m === 'rose' || m === 'petals') $('#scratch') && $('#scratch').style.setProperty('--shape', 'url(#dvHeart)');
  const starCss = document.createElement('style');
  starCss.textContent = '.dv-star{position:absolute;width:var(--s);height:var(--s);border-radius:50%;background:#fff;box-shadow:0 0 6px #fff,0 0 12px var(--gold);animation:dvTw 3.5s ease-in-out infinite}@keyframes dvTw{0%,100%{opacity:.2;transform:scale(.6)}50%{opacity:1;transform:scale(1.2)}}';
  document.head.appendChild(starCss);

  /* ================= language ================= */
  const T = {
    ur: { tap: 'کھولنے کے لیے ٹیپ کریں', invited: 'آپ مدعو ہیں', blessing: 'بہ دعائے', scratch: 'تاریخ دیکھنے کے لیے کھرچیں', save: 'تاریخ محفوظ کریں',
      countdown: 'الٹی گنتی', days: 'دن', hours: 'گھنٹے', minutes: 'منٹ', seconds: 'سیکنڈ', program: 'پروگرام', venue: 'مقام', map: 'نقشہ', calendar: 'کیلنڈر میں شامل کریں',
      showmap: 'نقشہ دکھائیں', gmaps: 'گوگل میپ میں کھولیں', dress: 'لباس', women: 'خواتین', men: 'حضرات', travel: 'سفر', stay: 'قیام', gifts: 'تحائف',
      join: 'کیا آپ تشریف لائیں گے؟', yes: 'جی ہاں، ان شاء اللہ', no: 'معذرت، حاضری ممکن نہیں', guests: 'مہمان', send: 'جواب بھیجیں', share: 'واٹس ایپ پر شیئر کریں',
      name: 'آپ کا نام', mobile: 'موبائل (اختیاری)', wishes: 'دعائیں اور نیک خواہشات (اختیاری)' },
    hi: { tap: 'खोलने के लिए टैप करें', invited: 'आप आमंत्रित हैं', blessing: 'आशीर्वाद', scratch: 'तारीख़ देखने के लिए खुरचें', save: 'तारीख़ सहेजें',
      countdown: 'उलटी गिनती', days: 'दिन', hours: 'घंटे', minutes: 'मिनट', seconds: 'सेकंड', program: 'कार्यक्रम', venue: 'स्थल', map: 'नक्शा', calendar: 'कैलेंडर में जोड़ें',
      showmap: 'नक्शा दिखाएँ', gmaps: 'गूगल मैप में खोलें', dress: 'ड्रेस कोड', women: 'महिलाएँ', men: 'पुरुष', travel: 'यात्रा', stay: 'ठहरना', gifts: 'उपहार',
      join: 'क्या आप आएँगे?', yes: 'हाँ, ज़रूर', no: 'माफ़ कीजिए, नहीं आ पाएँगे', guests: 'मेहमान', send: 'जवाब भेजें', share: 'व्हाट्सऐप पर शेयर करें',
      name: 'आपका नाम', mobile: 'मोबाइल (वैकल्पिक)', wishes: 'दंपति के लिए शुभकामनाएँ (वैकल्पिक)' },
  };
  const EN = {};
  $$('[data-i18n]').forEach(el => (EN[el.dataset.i18n] = el.textContent));
  $$('[data-i18n-ph]').forEach(el => (EN[el.dataset.i18nPh] = el.placeholder));
  const LOC = { en: 'en-IN', ur: 'ur-PK', hi: 'hi-IN' };
  let lang = 'en';
  function setLang(l) {
    lang = T[l] ? l : 'en';
    body.setAttribute('lang', lang);
    const dict = T[lang] || EN;
    $$('[data-i18n]').forEach(el => { el.textContent = dict[el.dataset.i18n] || EN[el.dataset.i18n]; el.dir = lang === 'ur' ? 'rtl' : 'auto'; });
    $$('[data-i18n-ph]').forEach(el => { el.placeholder = dict[el.dataset.i18nPh] || EN[el.dataset.i18nPh]; });
    $$('[data-lang]').forEach(b => b.classList.toggle('on', b.dataset.lang === lang));
    dates();
    try { localStorage.setItem('wc_lang', lang); } catch (e) { /* ignore */ }
  }
  function dates() {
    const loc = LOC[lang];
    const D = s => { const [y, mo, d] = s.split('-').map(Number); return new Date(y, mo - 1, d); };
    const f = (o) => new Intl.DateTimeFormat(loc, o);
    $$('[data-date-long]').forEach(el => (el.textContent = f({ day: 'numeric', month: 'long', year: 'numeric' }).format(D(el.dataset.dateLong))));
    $$('[data-date-day]').forEach(el => (el.textContent = f({ weekday: 'long' }).format(D(el.dataset.dateDay))));
    $$('[data-date-short]').forEach(el => (el.textContent = f({ weekday: 'short', day: 'numeric', month: 'short' }).format(D(el.dataset.dateShort))));
    $$('[data-time]').forEach(el => { const [h, mi] = el.dataset.time.split(':').map(Number); el.textContent = f({ hour: 'numeric', minute: '2-digit' }).format(new Date(2000, 0, 1, h, mi)); });
  }
  $$('[data-lang]').forEach(b => b.addEventListener('click', () => setLang(b.dataset.lang)));
  let saved = 'en'; try { saved = localStorage.getItem('wc_lang') || 'en'; } catch (e) { /* ignore */ }
  setLang(saved);

  /* ================= music box (original melody, made live with Web Audio) ================= */
  const music = (() => {
    let ctx, master, timer, on = false, step = 0;
    const N = n => 440 * Math.pow(2, (n - 69) / 12);
    // MIDI notes, 0 = rest. 3/4 time, 32 steps.
    const mel = [76, 79, 84, 0, 83, 79, 76, 0, 77, 81, 86, 0, 84, 83, 79, 0, 76, 79, 84, 88, 86, 84, 81, 0, 77, 76, 74, 79, 72, 0, 0, 0];
    const bass = [48, 0, 0, 45, 0, 0, 41, 0, 0, 43, 0, 0, 48, 0, 0, 45, 0, 0, 41, 0, 0, 43, 0, 0, 41, 0, 0, 43, 0, 0, 48, 0];
    function bell(t, f, g, len) {
      [[1, 1], [2.01, .32], [3.02, .12], [4.2, .05]].forEach(([k, a]) => {
        const o = ctx.createOscillator(), e = ctx.createGain();
        o.type = 'sine'; o.frequency.value = f * k;
        e.gain.setValueAtTime(0, t); e.gain.linearRampToValueAtTime(g * a, t + .008); e.gain.exponentialRampToValueAtTime(.0001, t + len / k);
        o.connect(e).connect(master); o.start(t); o.stop(t + len);
      });
    }
    function tick() {
      const t = ctx.currentTime + .05;
      if (mel[step]) bell(t, N(mel[step]), .22, 2.2);
      if (bass[step]) bell(t, N(bass[step]), .12, 3);
      step = (step + 1) % mel.length;
    }
    function start() {
      if (on) return;
      try {
        ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
        if (!master) {
          master = ctx.createGain(); master.gain.value = .5;
          const dl = ctx.createDelay(), fb = ctx.createGain(), wet = ctx.createGain(), lp = ctx.createBiquadFilter();
          dl.delayTime.value = .33; fb.gain.value = .32; wet.gain.value = .35; lp.type = 'lowpass'; lp.frequency.value = 2600;
          master.connect(ctx.destination); master.connect(dl); dl.connect(lp).connect(fb).connect(dl); lp.connect(wet).connect(ctx.destination);
        }
        ctx.resume(); on = true; timer = setInterval(tick, 400);
      } catch (e) { on = false; }
      ui();
    }
    function stop() { on = false; clearInterval(timer); ui(); }
    function ui() { const b = $('#musicBtn'); b.textContent = on ? '🎵' : '🔈'; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on); }
    $('#musicBtn').addEventListener('click', () => (on ? stop() : start()));
    document.addEventListener('visibilitychange', () => { if (document.hidden && on) { stop(); music.wasOn = true; } });
    return { start, stop };
  })();

  /* ================= petals ================= */
  const petals = (() => {
    const cv = $('#petals'), g = cv.getContext('2d');
    let W = 0, H = 0, items = [], running = false;
    const kinds = {
      rose: ['#ffffff', '#f1f6ea', '#e3ecd6'], petals: ['#ffe3ec', '#f7b6ca', '#ffd2df'], marigold: ['#ffb000', '#ff8c1a', '#ffd23f'],
      lotus: ['#ffc2a8', '#ff9e7a', '#ffd9c7'], stars: ['#fff1c4', '#e8c98a', '#ffffff'], mughal: ['#f3d27a', '#ffe9b0', '#d9a441'],
      crescent: ['#f3d27a', '#ffe9b0', '#ffffff'], peacock: ['#f6d27a', '#7fd1c7', '#ffe9b0'], minimal: ['#d8cdb8', '#efe7d6', '#c8b99c'],
    }[m] || ['#fff'];
    const sparkle = ['stars', 'mughal', 'crescent', 'peacock', 'minimal'].includes(m);
    function size() { const r = devicePixelRatio || 1; W = cv.width = innerWidth * r; H = cv.height = innerHeight * r; g.setTransform(1, 0, 0, 1, 0, 0); }
    function add(burst) {
      const r = devicePixelRatio || 1;
      items.push({ x: Math.random() * W, y: burst ? H * (.3 + Math.random() * .3) : -20 * r, vx: (Math.random() - .5) * (burst ? 6 : .6) * r, vy: (burst ? -3 - Math.random() * 4 : .6 + Math.random() * .8) * r,
        s: (sparkle ? 2 + Math.random() * 3 : 6 + Math.random() * 7) * r, a: Math.random() * 6.28, va: (Math.random() - .5) * .08, c: kinds[(Math.random() * kinds.length) | 0], life: 0, burst });
    }
    function frame() {
      g.clearRect(0, 0, W, H);
      const r = devicePixelRatio || 1;
      items.forEach(p => {
        p.life++; p.a += p.va; p.x += p.vx + Math.sin(p.life / 30) * .5 * r; p.y += p.vy;
        if (p.burst) { p.vy += .12 * r; p.vx *= .99; }
        g.save(); g.translate(p.x, p.y); g.rotate(p.a); g.fillStyle = p.c;
        if (sparkle) { g.globalAlpha = .55 + .45 * Math.sin(p.life / 9); g.beginPath(); for (let k = 0; k < 4; k++) { g.rotate(Math.PI / 2); g.lineTo(0, -p.s * 2); g.lineTo(p.s * .4, -p.s * .4); } g.fill(); }
        else { g.globalAlpha = .9; g.beginPath(); g.ellipse(0, 0, p.s, p.s * .55, 0, 0, 6.28); g.fill(); g.globalAlpha = .08; g.fillStyle = '#000'; g.beginPath(); g.ellipse(p.s * .2, 0, p.s * .5, p.s * .12, 0, 0, 6.28); g.fill(); }
        g.restore();
      });
      items = items.filter(p => p.y < H + 40 && p.life < 2000);
      if (running && items.length < (innerWidth < 600 ? 18 : 30) && Math.random() < .08) add(false);
      if (items.length || running) requestAnimationFrame(frame);
    }
    addEventListener('resize', size); size();
    return {
      start() { if (reduce || running) return; running = true; frame(); setTimeout(() => (running = false), 40000); },
      burst(n = 40) { if (reduce) return; for (let i = 0; i < n; i++) add(true); if (!running) { running = true; frame(); setTimeout(() => (running = false), 30000); } },
    };
  })();

  /* ================= reveal on scroll ================= */
  const io = 'IntersectionObserver' in window ? new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }), { threshold: .12 }) : null;
  function watch() { $$('.rv').forEach((el, i) => { if (io) { el.style.transitionDelay = el.closest('.dv-hero') ? (i * .12) + 's' : '0s'; io.observe(el); } else el.classList.add('in'); }); }

  /* ================= gate ================= */
  const gate = $('#gate');
  if (gate && !gate.hidden) {
    body.classList.add('dv-lock');
    $('#openGate').addEventListener('click', () => {
      music.start();
      gate.classList.add('opening');
      setTimeout(() => { gate.classList.add('gone'); body.classList.remove('dv-lock'); watch(); petals.burst(46); petals.start(); }, reduce ? 50 : 1300);
      setTimeout(() => { gate.hidden = true; }, reduce ? 100 : 1900);
    }, { once: true });
  } else { watch(); petals.start(); }

  /* ================= scratch to reveal ================= */
  const sc = $('#scratch');
  if (sc) {
    const cv = sc.querySelector('canvas'), g = cv.getContext('2d');
    let done = false, moves = 0, last = null;
    function paint() {
      const r = devicePixelRatio || 1, w = sc.clientWidth, h = sc.clientHeight;
      cv.width = w * r; cv.height = h * r; g.scale(r, r);
      const gr = g.createLinearGradient(0, 0, w, h);
      gr.addColorStop(0, V('--gold2') || '#f3dc9a'); gr.addColorStop(.45, V('--gold') || '#b98b2c'); gr.addColorStop(.55, V('--gold2') || '#f3dc9a'); gr.addColorStop(1, V('--gold') || '#b98b2c');
      g.fillStyle = gr; g.fillRect(0, 0, w, h);
      for (let i = 0; i < 160; i++) { g.fillStyle = `rgba(255,255,255,${Math.random() * .5})`; g.fillRect(Math.random() * w, Math.random() * h, 1.5, 1.5); }
      g.fillStyle = 'rgba(60,35,0,.55)'; g.textAlign = 'center'; g.font = `600 ${Math.round(w / 16)}px Cinzel, serif`;
      g.fillText('✦ SCRATCH ✦', w / 2, h * .48); g.font = `${Math.round(w / 22)}px Poppins, sans-serif`; g.fillText('👆', w / 2, h * .62);
      g.globalCompositeOperation = 'destination-out';
    }
    function scratch(x, y) {
      g.lineWidth = Math.max(34, sc.clientWidth / 7); g.lineCap = 'round';
      g.beginPath(); g.moveTo(last ? last.x : x, last ? last.y : y); g.lineTo(x, y); g.stroke();
      last = { x, y };
      if (++moves % 12 === 0) check();
    }
    function check() {
      const d = g.getImageData(0, 0, cv.width, cv.height).data; let clear = 0, n = 0;
      for (let i = 3; i < d.length; i += 4 * 40) { n++; if (d[i] < 40) clear++; }
      if (clear / n > .42) finish();
    }
    function finish() { if (done) return; done = true; sc.classList.add('done'); petals.burst(50); if (navigator.vibrate) navigator.vibrate(30); }
    const pos = e => { const r = cv.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; };
    cv.addEventListener('pointerdown', e => { cv.setPointerCapture(e.pointerId); last = null; const p = pos(e); scratch(p.x, p.y); });
    cv.addEventListener('pointermove', e => { if (e.buttons || e.pointerType === 'touch') { const p = pos(e); scratch(p.x, p.y); } });
    cv.addEventListener('pointerup', () => { last = null; check(); });
    cv.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') finish(); });
    cv.tabIndex = 0;
    paint();
  }

  /* ================= countdown ================= */
  const evs = (C.events || []).filter(e => e.date).map(e => ({ e, t: new Date(`${e.date}T${e.time || '12:00'}`) }));
  const next = evs.filter(x => x.t > new Date()).sort((a, b) => a.t - b.t)[0];
  if (next && $('#countBox')) {
    $('#countBox').hidden = false;
    const set = (id, v) => { const el = $(id); if (el.textContent !== String(v)) { el.textContent = v; el.classList.remove('tick'); void el.offsetWidth; el.classList.add('tick'); } };
    const tick = () => {
      let s = Math.max(0, Math.floor((next.t - new Date()) / 1000));
      set('#cdD', Math.floor(s / 86400)); s %= 86400; set('#cdH', Math.floor(s / 3600)); s %= 3600; set('#cdM', Math.floor(s / 60)); set('#cdS', s % 60);
    };
    tick(); setInterval(tick, 1000);
  }

  /* ================= calendar (.ics) ================= */
  const pad = n => String(n).padStart(2, '0');
  const stamp = d => `${d.getFullYear()}${pad(d.getMonth() + 1)}${pad(d.getDate())}T${pad(d.getHours())}${pad(d.getMinutes())}00`;
  const icsEsc = s => String(s || '').replace(/([,;\\])/g, '\\$1').replace(/\n/g, '\\n');
  $$('[data-ics]').forEach(b => b.addEventListener('click', () => {
    const e = C.events[+b.dataset.ics]; if (!e) return;
    const start = new Date(`${e.date}T${e.time || '12:00'}`), end = new Date(start.getTime() + 3 * 3600e3);
    const ics = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//WedsCard//EN', 'BEGIN:VEVENT', `UID:${Date.now()}@wedscard`, `DTSTAMP:${stamp(new Date())}`,
      `DTSTART:${stamp(start)}`, `DTEND:${stamp(end)}`, `SUMMARY:${icsEsc((e.name || 'Wedding') + ' — ' + I.names)}`,
      `LOCATION:${icsEsc([e.venue, e.address].filter(Boolean).join(', '))}`, `DESCRIPTION:${icsEsc(I.link)}`, 'END:VEVENT', 'END:VCALENDAR'].join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([ics], { type: 'text/calendar' }));
    a.download = (e.name || 'wedding').replace(/\W+/g, '-') + '.ics';
    a.click();
  }));

  /* ================= map (loads only when asked: no tracking before that) ================= */
  $$('.dv-map').forEach(box => box.querySelector('button').addEventListener('click', () => {
    box.innerHTML = `<iframe title="Map" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://maps.google.com/maps?q=${encodeURIComponent(box.dataset.map)}&z=15&output=embed"></iframe>`;
  }));

  /* ================= RSVP ================= */
  const gf = $('#guestsField');
  $$('input[name="attending"]').forEach(r => r.addEventListener('change', () => { if (gf) gf.hidden = r.value === '0' && r.checked; }));
  $$('[data-g]').forEach(b => b.addEventListener('click', () => { const i = $('input[name="guests"]'); i.value = Math.max(1, Math.min(50, (+i.value || 1) + +b.dataset.g)); }));
  const form = $('#rsvpForm');
  if (form && form.dataset.demo) form.addEventListener('submit', e => {
    e.preventDefault();
    form.insertAdjacentHTML('beforebegin', '<div class="dv-done">🎉 This is a preview — on your real invitation, replies come straight to your RSVP list.</div>');
    form.hidden = true; petals.burst(30);
  });
})();
