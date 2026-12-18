/* FieldPulse UI effects — refined, dependency-free.
   Globe (login) · nav indicator · scroll reveal · cursor glow · count-up · loading buttons · toast · lightbox. */
(() => {
  'use strict';
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const hover = window.matchMedia('(hover:hover)').matches;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const mouse = {x: 0, y: 0, active: false};
  addEventListener('pointermove', e => { mouse.x = (e.clientX / innerWidth - .5) * 2; mouse.y = (e.clientY / innerHeight - .5) * 2; mouse.active = true; }, {passive: true});

  function fit(canvas) {
    const dpr = Math.min(devicePixelRatio || 1, 2);
    const r = canvas.getBoundingClientRect();
    canvas.width = Math.max(1, r.width * dpr); canvas.height = Math.max(1, r.height * dpr);
    const ctx = canvas.getContext('2d'); ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    return {ctx, w: r.width, h: r.height};
  }

  /* ---------- Login: dotted globe with live location pins ---------- */
  (function globe() {
    const c = $('#globe'); if (!c) return;
    let {ctx, w, h} = fit(c);
    addEventListener('resize', () => ({ctx, w, h} = fit(c)));
    const dots = [], N = 1100, ga = Math.PI * (3 - Math.sqrt(5));
    for (let i = 0; i < N; i++) { const y = 1 - (i / (N - 1)) * 2, r = Math.sqrt(1 - y * y), t = ga * i; dots.push([Math.cos(t) * r, y, Math.sin(t) * r]); }
    const ll = (lat, lon) => { const a = lat * Math.PI / 180, b = lon * Math.PI / 180; return [Math.cos(a) * Math.sin(b), Math.sin(a), Math.cos(a) * Math.cos(b)]; };
    const pins = [[28.6, 77.2], [19.1, 72.9], [13.1, 80.3], [22.6, 88.4], [12.97, 77.6], [23.0, 72.6], [17.4, 78.5], [26.9, 75.8]].map(([a, b]) => ll(a, b));
    let rotY = -1.35, rotX = .35, drag = null;
    c.style.touchAction = 'pan-y'; c.style.cursor = 'grab';
    c.addEventListener('pointerdown', e => { drag = {x: e.clientX, y: e.clientY}; c.setPointerCapture(e.pointerId); c.style.cursor = 'grabbing'; });
    c.addEventListener('pointermove', e => { if (!drag) return; rotY += (e.clientX - drag.x) * .008; rotX = Math.max(-.9, Math.min(.9, rotX + (e.clientY - drag.y) * .006)); drag = {x: e.clientX, y: e.clientY}; });
    ['pointerup', 'pointercancel'].forEach(t => c.addEventListener(t, () => { drag = null; c.style.cursor = 'grab'; }));
    function rot(p, ry, rx) {
      const cy = Math.cos(ry), sy = Math.sin(ry), cx = Math.cos(rx), sx = Math.sin(rx);
      const x = p[0] * cy + p[2] * sy, z = -p[0] * sy + p[2] * cy, y = p[1];
      return [x, y * cx - z * sx, y * sx + z * cx];
    }
    function frame(t) {
      t = t || 0;
      ctx.clearRect(0, 0, w, h);
      const R = Math.min(w, h) * .4, cx = w / 2, cy = h / 2;
      if (!drag && !reduce) rotY += .0035;
      const ry = rotY + (mouse.active ? mouse.x * .12 : 0), rx = rotX + (mouse.active ? mouse.y * .08 : 0);
      const g = ctx.createRadialGradient(cx, cy, R * .7, cx, cy, R * 1.3);
      g.addColorStop(0, 'rgba(99,102,241,0)'); g.addColorStop(.8, 'rgba(99,102,241,.2)'); g.addColorStop(1, 'rgba(99,102,241,0)');
      ctx.fillStyle = g; ctx.beginPath(); ctx.arc(cx, cy, R * 1.3, 0, 6.283); ctx.fill();
      const core = ctx.createRadialGradient(cx - R * .3, cy - R * .35, R * .1, cx, cy, R);
      core.addColorStop(0, 'rgba(55,65,160,.55)'); core.addColorStop(1, 'rgba(11,16,40,.85)');
      ctx.fillStyle = core; ctx.beginPath(); ctx.arc(cx, cy, R * .985, 0, 6.283); ctx.fill();
      for (const d of dots) {
        const [x, y, z] = rot(d, ry, rx);
        const a = z > 0 ? .2 + z * .7 : .05;
        ctx.fillStyle = z > 0 ? `rgba(${150 + z * 60},${160 + z * 50},255,${a})` : `rgba(140,150,220,${a})`;
        ctx.fillRect(cx + x * R, cy - y * R, z > 0 ? 1.7 : 1, z > 0 ? 1.7 : 1);
      }
      ctx.lineWidth = 1.2;
      for (let i = 0; i < pins.length; i++) {
        const a = pins[i], b = pins[(i + 3) % pins.length];
        ctx.beginPath(); let started = false;
        for (let k = 0; k <= 24; k++) {
          const f = k / 24; let m = [a[0] + (b[0] - a[0]) * f, a[1] + (b[1] - a[1]) * f, a[2] + (b[2] - a[2]) * f];
          const len = Math.hypot(...m) || 1, lift = 1 + Math.sin(f * Math.PI) * .22; m = m.map(v => v / len * lift);
          const [x, y, z] = rot(m, ry, rx);
          if (z < -.05) { started = false; continue; }
          started ? ctx.lineTo(cx + x * R, cy - y * R) : ctx.moveTo(cx + x * R, cy - y * R); started = true;
        }
        ctx.strokeStyle = 'rgba(94,234,212,.55)'; ctx.stroke();
      }
      pins.forEach((p, i) => {
        const [x, y, z] = rot(p, ry, rx); if (z < 0) return;
        const px = cx + x * R, py = cy - y * R, ph = ((t / 1000) + i * .37) % 1.8;
        ctx.strokeStyle = `rgba(165,180,252,${Math.max(0, .75 - ph / 1.8 * .75)})`; ctx.lineWidth = 1.6;
        ctx.beginPath(); ctx.arc(px, py, 3 + ph * 12, 0, 6.283); ctx.stroke();
        ctx.fillStyle = '#c7d2fe'; ctx.shadowColor = '#818cf8'; ctx.shadowBlur = 12; ctx.beginPath(); ctx.arc(px, py, 3.4, 0, 6.283); ctx.fill(); ctx.shadowBlur = 0;
      });
      if (!reduce) requestAnimationFrame(frame);
    }
    requestAnimationFrame(frame);
  })();

  /* ---------- hero image parallax (admin) ---------- */
  const hv = $('.hero-visual img');
  if (hv && !reduce && hover) addEventListener('pointermove', () => { hv.style.transform = `rotateY(${mouse.x * 6}deg) rotateX(${-mouse.y * 5}deg)`; }, {passive: true});

  /* ---------- count-up numbers ---------- */
  $$('.stat strong, .admin-stat strong, [data-count]').forEach(el => {
    const raw = el.textContent.trim(), suffix = el.dataset.suffix || '';
    const target = el.dataset.count !== undefined ? parseInt(el.dataset.count, 10) : parseInt(raw.replace(/,/g, ''), 10);
    if (el.dataset.count === undefined && !/^[\d,]+$/.test(raw)) return;
    const final = el.dataset.count !== undefined ? target.toLocaleString('en-US') + suffix : raw;
    if (reduce || isNaN(target) || target > 1e7) { el.textContent = final; return; }
    const delay = 250, dur = 1300, t0 = performance.now() + delay;
    el.textContent = '0' + suffix;
    (function step(t) {
      if (t < t0) return requestAnimationFrame(step);
      const p = Math.min(1, (t - t0) / dur), e = p === 1 ? 1 : 1 - Math.pow(2, -10 * p);
      el.textContent = Math.round(target * e).toLocaleString('en-US') + suffix;
      if (p < 1) requestAnimationFrame(step); else el.textContent = final;
    })(performance.now());
  });

  /* ---------- numeric-only inputs ---------- */
  $$('input[data-numeric]').forEach(inp => {
    const hint = inp.parentElement.querySelector('.num-hint');
    let timer;
    const warn = () => {
      inp.classList.remove('shake'); void inp.offsetWidth; inp.classList.add('shake');
      if (hint) { hint.hidden = false; clearTimeout(timer); timer = setTimeout(() => { hint.hidden = true; }, 1800); }
    };
    inp.addEventListener('beforeinput', e => {
      if (e.data && /\D/.test(e.data) && e.inputType && e.inputType.startsWith('insert') && e.inputType !== 'insertFromPaste') { e.preventDefault(); warn(); }
    });
    inp.addEventListener('input', () => {
      const clean = inp.value.replace(/\D/g, '').slice(0, +inp.maxLength > 0 ? +inp.maxLength : 15);
      if (clean !== inp.value) { inp.value = clean; warn(); }
    });
  });

  /* ---------- page leave: quick fade ---------- */
  document.addEventListener('click', e => {
    const a = e.target.closest && e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.button || a.target === '_blank' || a.hasAttribute('data-lightbox') || a.hasAttribute('download')) return;
    const u = new URL(a.href, location.href);
    if (u.origin !== location.origin || (u.pathname === location.pathname && u.search === location.search) || u.hash && u.pathname === location.pathname || !/\.php$|\/$/.test(u.pathname) || /\/(logout|export_log)\.php$/.test(u.pathname)) return;
    const w = $('.wrap'); if (!w || reduce || document.body.classList.contains('auth-page')) return;
    e.preventDefault(); w.classList.add('leaving'); setTimeout(() => { location.href = a.href; }, 170);
  });
  addEventListener('pageshow', e => {
    if (e.persisted) { const w = $('.wrap'); w && w.classList.remove('leaving'); $$('.btn.is-loading').forEach(b => b.classList.remove('is-loading')); }
  });

  /* ---------- table cells labelled for stacked mobile cards ---------- */
  $$('.team-table').forEach(t => {
    const heads = $$('thead th', t).map(th => th.textContent.trim().toLowerCase().replace(/^./, c => c.toUpperCase()));
    $$('tbody tr', t).forEach(tr => $$('td', tr).forEach((td, i) => { if (heads[i]) td.dataset.label = heads[i]; }));
  });

  /* ---------- button ripple ---------- */
  document.addEventListener('pointerdown', e => {
    const b = e.target.closest && e.target.closest('.btn'); if (!b || b.disabled || reduce) return;
    const r = b.getBoundingClientRect(), s = Math.max(r.width, r.height), sp = document.createElement('span');
    sp.className = 'ripple'; sp.style.cssText = `width:${s}px;height:${s}px;left:${e.clientX - r.left - s / 2}px;top:${e.clientY - r.top - s / 2}px`;
    b.appendChild(sp); setTimeout(() => sp.remove(), 650);
  });

  /* ---------- submit buttons show a spinner (blocks double-submit) ---------- */
  document.addEventListener('submit', e => {
    if (e.defaultPrevented) return;
    const f = e.target; if (!(f instanceof HTMLFormElement)) return;
    const b = (e.submitter && e.submitter.classList.contains('btn')) ? e.submitter : f.querySelector('button[type=submit].btn-primary, button.btn-primary:not([type=button]):not([type=reset])');
    if (!b) return;
    b.classList.add('is-loading');
    setTimeout(() => b.classList.remove('is-loading'), 8000);
  });

  /* ---------- photo lightbox ---------- */
  document.addEventListener('click', e => {
    const a = e.target.closest && e.target.closest('a[data-lightbox]'); if (!a) return;
    e.preventDefault();
    const lb = document.createElement('div'); lb.className = 'lb'; lb.innerHTML = '<img alt=""><button type="button" aria-label="Close">×</button>';
    lb.querySelector('img').src = a.href;
    const close = () => { lb.remove(); document.removeEventListener('keydown', esc); };
    const esc = ev => ev.key === 'Escape' && close();
    lb.addEventListener('click', ev => { if (ev.target !== lb.querySelector('img')) close(); });
    document.addEventListener('keydown', esc); document.body.appendChild(lb);
  });

  /* ---------- top bar: scroll shadow + sliding nav indicator ---------- */
  const bar = $('.topbar');
  if (bar) {
    const sc = () => bar.classList.toggle('is-scrolled', scrollY > 6);
    addEventListener('scroll', sc, {passive: true}); sc();
    const nav = $('.top-nav', bar);
    if (nav) {
      const links = $$('a:not(.mobile-logout)', nav);
      const here = location.pathname.split('/').pop() || 'index.php';
      let cur = links.find(a => { const u = new URL(a.href, location.href); return u.pathname.split('/').pop() === here && (!u.hash || u.hash === '#') && !/#/.test(a.getAttribute('href')); })
             || links.find(a => a.getAttribute('href').split('#')[0] === here);
      if (cur) cur.classList.add('is-current');
      const ind = document.createElement('span'); ind.className = 'nav-ind'; nav.prepend(ind);
      const place = a => {
        if (!a || getComputedStyle(ind).display === 'none') return;
        ind.style.width = a.offsetWidth + 'px'; ind.style.transform = `translateX(${a.offsetLeft}px)`; nav.classList.add('has-ind');
      };
      links.forEach(a => a.addEventListener('pointerenter', () => place(a)));
      nav.addEventListener('pointerleave', () => cur ? place(cur) : nav.classList.remove('has-ind'));
      if (cur) { ind.style.transition = 'none'; place(cur); requestAnimationFrame(() => { ind.style.transition = ''; }); }
      addEventListener('resize', () => cur && place(cur));
    }
  }

  /* ---------- load bar ---------- */
  if (!document.body.classList.contains('auth-page')) {
    const lb = document.createElement('div'); lb.className = 'load-bar'; document.body.appendChild(lb); setTimeout(() => lb.remove(), 1100);
  }

  /* ---------- staggered scroll reveal ---------- */
  if (!reduce && 'IntersectionObserver' in window) {
    const sel = '.stat,.admin-stat,.lead-card,.record-card,.area-tile,.audit-item,.activity-row,.emp-card,.pkt,.admin-section,.layout>.panel,.insights>.panel,.admin-insights>.panel';
    const io = new IntersectionObserver(es => es.forEach(en => {
      if (en.isIntersecting) { const t = en.target; t.classList.add('is-visible'); io.unobserve(t); setTimeout(() => { t.classList.remove('reveal', 'is-visible'); t.style.removeProperty('--d'); }, 1400); }
    }), {threshold: .05});
    $$(sel).forEach(el => {
      if (el.classList.contains('reveal')) return;
      const sibs = Array.from(el.parentElement.children).filter(c => c.matches(sel));
      el.style.setProperty('--d', Math.min(sibs.indexOf(el), 10) * 55 + 'ms');
      el.classList.add('reveal'); io.observe(el);
    });
  }

  /* ---------- cursor-follow glow on cards + hero spotlight ---------- */
  if (!reduce && hover) {
    $$('.lead-card,.record-card,.stat,.admin-stat,.emp-card,.area-tile,.insights>.panel,.admin-insights>.panel').forEach(el => {
      el.classList.add('glow'); const g = document.createElement('span'); g.className = 'glow-layer'; g.setAttribute('aria-hidden', 'true'); el.prepend(g);
      el.addEventListener('pointermove', e => { const r = el.getBoundingClientRect(); el.style.setProperty('--mx', e.clientX - r.left + 'px'); el.style.setProperty('--my', e.clientY - r.top + 'px'); });
    });
    $$('[data-spot]').forEach(el => {
      const s = document.createElement('span'); s.className = 'spot-layer'; s.setAttribute('aria-hidden', 'true'); el.prepend(s);
      el.addEventListener('pointermove', e => { const r = el.getBoundingClientRect(); el.style.setProperty('--mx', e.clientX - r.left + 'px'); el.style.setProperty('--my', e.clientY - r.top + 'px'); });
    });
  }

  /* ---------- highlight today's follow-ups ---------- */
  const today = new Date().toLocaleDateString('en-GB', {day: '2-digit', month: 'short'});
  $$('.date-pill').forEach(p => { if (p.textContent.trim().toLowerCase() === today.toLowerCase()) p.classList.add('is-today'); });

  /* ---------- success toast ---------- */
  const ts = $('[data-toast]');
  if (ts) {
    const t = document.createElement('div'); t.className = 'toast'; t.textContent = ts.dataset.toast.replace(/\s*✓\s*$/, ''); t.setAttribute('role', 'status'); document.body.appendChild(t);
    setTimeout(() => t.classList.add('show'), 350);
    setTimeout(() => { t.classList.remove('show'); setTimeout(() => t.remove(), 600); }, 4000);
  }
})();
