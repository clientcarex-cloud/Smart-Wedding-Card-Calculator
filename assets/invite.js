/* Weds Card — public invitation page: envelope, countdown, add-to-calendar, RSVP toggles, confetti. */
(function () {
  'use strict';
  const $ = s => document.querySelector(s);
  const I = window.INV;
  WCard.render($('#invCard'), { theme: I.theme, content: I.content });

  document.querySelectorAll('[data-date]').forEach(el => (el.textContent = WCard.fmtDate(el.dataset.date)));
  document.querySelectorAll('[data-time]').forEach(el => (el.textContent = WCard.fmtTime(el.dataset.time)));

  /* envelope */
  const env = $('#envelope');
  if (env && !env.hidden) {
    document.body.classList.add('env-lock');
    $('#openEnv').addEventListener('click', () => {
      env.classList.add('opening');
      setTimeout(() => { env.hidden = true; document.body.classList.remove('env-lock'); confetti(); }, 700);
    });
  }

  /* countdown to the next function */
  const evs = (I.content.events || []).filter(e => e.date).map(e => ({ e, t: new Date(`${e.date}T${e.time || '12:00'}`) }));
  const next = evs.filter(x => x.t > new Date()).sort((a, b) => a.t - b.t)[0];
  if (next && $('#countBox')) {
    $('#countBox').hidden = false;
    $('#countLabel').textContent = `Counting down to ${next.e.name || 'the big day'}`;
    const tick = () => {
      let s = Math.max(0, Math.floor((next.t - new Date()) / 1000));
      $('#cdD').textContent = Math.floor(s / 86400); s %= 86400;
      $('#cdH').textContent = Math.floor(s / 3600); s %= 3600;
      $('#cdM').textContent = Math.floor(s / 60);
      $('#cdS').textContent = s % 60;
    };
    tick(); setInterval(tick, 1000);
  }

  /* add to calendar (.ics) */
  const pad = n => String(n).padStart(2, '0');
  const stamp = d => `${d.getFullYear()}${pad(d.getMonth() + 1)}${pad(d.getDate())}T${pad(d.getHours())}${pad(d.getMinutes())}00`;
  const icsEsc = s => String(s || '').replace(/([,;\\])/g, '\\$1').replace(/\n/g, '\\n');
  document.querySelectorAll('[data-ics]').forEach(b => b.addEventListener('click', () => {
    const e = I.content.events[+b.dataset.ics];
    const start = new Date(`${e.date}T${e.time || '12:00'}`), end = new Date(start.getTime() + 3 * 3600e3);
    const ics = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//WedsCard//EN', 'BEGIN:VEVENT',
      `UID:${Date.now()}@wedscard`, `DTSTAMP:${stamp(new Date())}`, `DTSTART:${stamp(start)}`, `DTEND:${stamp(end)}`,
      `SUMMARY:${icsEsc((e.name || 'Wedding') + ' — ' + I.names)}`, `LOCATION:${icsEsc([e.venue, e.address].filter(Boolean).join(', '))}`,
      `DESCRIPTION:${icsEsc(I.link)}`, 'END:VEVENT', 'END:VCALENDAR'].join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([ics], { type: 'text/calendar' }));
    a.download = (e.name || 'wedding').replace(/\W+/g, '-') + '.ics';
    a.click();
  }));

  /* RSVP: hide guests when not coming */
  const gf = $('#guestsField');
  document.querySelectorAll('input[name="attending"]').forEach(r => r.addEventListener('change', () => { if (gf) gf.hidden = r.value === '0' && r.checked; }));

  /* confetti */
  function confetti() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const box = document.createElement('div'); box.className = 'confetti';
    const bits = ['🌸', '✨', '💮', '🌺', '💖', '🎊'];
    for (let i = 0; i < 28; i++) {
      const s = document.createElement('span');
      s.textContent = bits[i % bits.length];
      s.style.left = Math.random() * 100 + '%';
      s.style.animationDelay = Math.random() * .8 + 's';
      s.style.animationDuration = 2.5 + Math.random() * 2 + 's';
      box.appendChild(s);
    }
    document.body.appendChild(box);
    setTimeout(() => box.remove(), 5500);
  }
})();
