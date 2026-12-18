(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const packets = window.FP_PACKETS || [];
  let chan = 'whatsapp', cat = '', activeId = '';
  const msg = $('message'), subject = $('subject'), toEmail = $('to_email');
  const esc = t => String(t).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

  function renderList() {
    const q = $('pktSearch').value.trim().toLowerCase();
    const list = packets.filter(p => (!cat || p.cat === cat) && (!q || (p.title + ' ' + p.body).toLowerCase().includes(q)));
    $('pktCount').textContent = list.length + ' messages';
    $('pktList').innerHTML = list.map(p => `<button type="button" class="pkt${p.id === activeId ? ' is-on' : ''}" data-id="${esc(p.id)}"><span class="pkt-cat">${esc(p.cat)}</span><b>${esc(p.title)}</b><small>${esc(p.body || 'Start from a blank message')}</small></button>`).join('') || '<div class="muted small">No messages match.</div>';
  }
  function preview() {
    const text = msg.value;
    $('charCount').textContent = text.length ? '(' + text.length + ' / 4000)' : '';
    $('waBubble').firstElementChild.outerHTML = text ? `<span class="wa-text">${esc(text).replace(/\n/g, '<br>')}</span>` : '<span class="wa-empty">Your message appears here</span>';
    $('waTime').textContent = new Date().toLocaleTimeString('en-US', {hour: 'numeric', minute: '2-digit'});
    $('mpTo').textContent = toEmail.value || '—';
    $('mpSubject').textContent = subject.value || '—';
    $('mpBody').innerHTML = text ? esc(text).replace(/\n/g, '<br>') : '<span class="wa-empty">Your email appears here</span>';
  }
  function setChan(c) {
    chan = c; $('channel').value = c;
    document.querySelectorAll('.chan').forEach(b => b.classList.toggle('is-on', b.dataset.chan === c));
    const email = c === 'email';
    $('mailFields').hidden = !email; $('mailPreview').hidden = !email; $('waPreview').hidden = email;
    toEmail.required = email; subject.required = false;
    $('sendBtn').textContent = email ? 'Send Email Now' : 'Send on WhatsApp';
    $('sendBtn').className = 'btn btn-block ' + (email ? 'btn-primary' : 'btn-green');
    $('sendHint').textContent = email ? 'The email is sent directly from the CRM when you press the button. Sent emails are saved to your activity log.' : 'WhatsApp opens with this message ready. Press Send inside WhatsApp. The action is saved to your activity log.';
    preview();
  }

  $('pktList').addEventListener('click', e => {
    const b = e.target.closest('.pkt'); if (!b) return;
    const p = packets.find(x => x.id === b.dataset.id); if (!p) return;
    activeId = p.id; msg.value = p.body; subject.value = p.subject;
    renderList(); preview(); msg.focus();
  });
  $('pktCats').addEventListener('click', e => {
    const b = e.target.closest('.chip'); if (!b) return;
    cat = b.dataset.cat; document.querySelectorAll('.chip').forEach(c => c.classList.toggle('is-on', c === b)); renderList();
  });
  $('pktSearch').addEventListener('input', renderList);
  document.querySelectorAll('.chan').forEach(b => b.addEventListener('click', () => setChan(b.dataset.chan)));
  [msg, subject, toEmail].forEach(el => el.addEventListener('input', preview));

  const showDone = (ok, title, text) => {
    $('sdCheck').textContent = ok ? '✓' : '!'; $('sdCheck').style.background = ok ? '' : '#e5484d';
    $('sdTitle').textContent = title; $('sdText').textContent = text; $('sendDone').hidden = false;
  };
  $('sdClose').addEventListener('click', () => { $('sendDone').hidden = true; });

  $('sendForm').addEventListener('submit', async e => {
    const form = $('sendForm');
    if (chan === 'whatsapp') {                 // WhatsApp cannot be sent by a server without the paid Business API: opens wa.me in a new tab
      form.target = '_blank';
      $('sdCheck').textContent = '✓'; $('sdCheck').style.background = '';
      $('sdTitle').textContent = 'Saved to your activity log';
      $('sdText').textContent = 'WhatsApp opened in a new tab. Press Send there to deliver it.';
      setTimeout(() => { $('sendDone').hidden = false; }, 700);
      return;
    }
    e.preventDefault();                        // email: the server sends it for real
    const btn = $('sendBtn'), label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Sending…';
    try {
      const fd = new FormData(form); fd.append('ajax', '1');
      const r = await fetch('send_message.php', {method: 'POST', body: fd, credentials: 'same-origin'});
      let d = null; try { d = await r.json(); } catch (_) {}
      if (r.ok && d && d.ok) showDone(true, 'Email sent', 'Delivered to the mail server for ' + d.to + '. Saved to your activity log.');
      else showDone(false, 'Email NOT sent', (d && d.error) || 'The email could not be sent. Please try again.');
    } catch (_) { showDone(false, 'Email NOT sent', 'Network problem. Please check your connection and try again.'); }
    btn.disabled = false; btn.textContent = label;
  });

  renderList(); setChan('whatsapp'); preview();
})();
