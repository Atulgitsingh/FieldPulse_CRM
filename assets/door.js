/* LOG IN / LOG OUT door button + post-login "verified" splash. Login and logout share the exact same timing. */
(() => {
  'use strict';
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const wait = ms => new Promise(r => setTimeout(r, ms));
  // One shared timeline (ms) so LOG IN and LOG OUT feel identical.
  const T = {fadeLabel: 300, appear: 250, walk: 1400, doorOpen: 450, enter: 550, doorClose: 450, hold: 350};

  async function play(btn) {
    if (btn.classList.contains('is-playing')) return;
    btn.classList.add('is-playing');
    const man = btn.querySelector('.stickman'), door = btn.querySelector('.door');
    btn.classList.add('label-out'); await wait(T.fadeLabel);
    btn.classList.add('track-on'); await wait(T.appear);
    man.classList.add('walking', 'at-door'); await wait(T.walk);
    man.classList.remove('walking');
    door.classList.add('open'); await wait(T.doorOpen);
    man.classList.add('entering'); await wait(T.enter);
    door.classList.remove('open'); await wait(T.doorClose);
    await wait(T.hold);
  }

  document.querySelectorAll('.door-btn').forEach(btn => {
    const kind = btn.dataset.door;
    if (kind === 'logout') {
      btn.addEventListener('click', async e => {
        e.preventDefault();
        if (reduce) { location.href = btn.href; return; }
        await play(btn); location.href = btn.href;
      });
    } else if (kind === 'login') {
      const form = btn.closest('form');
      let busy = false;
      const go = async () => {
        if (busy) return;
        if (!form.reportValidity()) return;
        busy = true;
        if (!reduce) await play(btn);
        form.submit(); // native submit, does not re-trigger the handler below
      };
      btn.addEventListener('click', go);
      form.addEventListener('submit', e => { e.preventDefault(); go(); });
    }
  });

  /* ---------- post-login verified splash (lock + orbiting digits -> check) ---------- */
  const sp = document.getElementById('verifySplash');
  if (sp) {
    const title = document.getElementById('vsTitle'), sub = document.getElementById('vsSub'), btn = document.getElementById('vsContinue');
    const digits = sp.querySelectorAll('.vs-digit');
    digits.forEach(d => { d.textContent = Math.floor(Math.random() * 9) + 1; });
    document.body.classList.add('splash-open');
    let closed = false;
    const close = () => { if (closed) return; closed = true; sp.classList.add('is-leaving'); document.body.classList.remove('splash-open'); setTimeout(() => sp.remove(), 600); };
    const verified = () => {
      sp.classList.add('is-verified');
      title.textContent = 'Verified';
      sub.textContent = 'Welcome in, ' + (sp.dataset.name || '') + '.';
      btn.classList.add('show');
      setTimeout(close, 2200);
    };
    btn.addEventListener('click', close);
    sp.addEventListener('click', e => { if (e.target === sp) close(); });
    if (reduce) { verified(); }
    else {
      setTimeout(() => sp.classList.add('is-orbiting'), 500);   // digits fly out of the lock and orbit it
      setTimeout(() => sp.classList.add('is-collapsing'), 2300); // digits collapse into the lock
      setTimeout(verified, 3000);
    }
  }
})();
