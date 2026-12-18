(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  let activeStream = null;

  function stopActiveCamera() {
    if (activeStream) {
      activeStream.getTracks().forEach(track => track.stop());
      activeStream = null;
    }
  }

  /* ---------- GPS + reverse geocoding (auto-starts on page open) ---------- */
  const gpsBox = () => $('gpsStatus');
  const setGpsMsg = (t, cls) => { const el = gpsBox(); if (!el) return; el.textContent = t; el.classList.remove('is-ok', 'is-bad', 'is-wait'); if (cls) el.classList.add(cls); };
  let gpsRunning = false, gpsHasFix = false, watchId = null, bestAcc = Infinity;
  const addr = $('address');
  if (addr) addr.addEventListener('input', () => { addr.dataset.auto = '0'; }); // user edited -> never overwrite


  // Local reverse-geocode cache: addresses successfully looked up online on
  // this device can be reused for nearby GPS points while offline.
  const GEO_DB='fieldpulse-geo-cache-v1', GEO_STORE='places';
  function geoDb(){return new Promise((resolve,reject)=>{const q=indexedDB.open(GEO_DB,1);q.onupgradeneeded=()=>{if(!q.result.objectStoreNames.contains(GEO_STORE))q.result.createObjectStore(GEO_STORE,{keyPath:'key'});};q.onsuccess=()=>resolve(q.result);q.onerror=()=>reject(q.error);});}
  async function saveGeo(lat,lng,address){
    if(!address||!window.indexedDB)return;
    try{const db=await geoDb();await new Promise((resolve,reject)=>{const tx=db.transaction(GEO_STORE,'readwrite');tx.objectStore(GEO_STORE).put({key:lat.toFixed(4)+','+lng.toFixed(4),lat,lng,address,saved:Date.now()});tx.oncomplete=resolve;tx.onerror=()=>reject(tx.error);});}catch(_){}
  }
  async function cachedGeo(lat,lng){
    if(!window.indexedDB)return '';
    try{
      const db=await geoDb();
      const rows=await new Promise((resolve,reject)=>{const q=db.transaction(GEO_STORE).objectStore(GEO_STORE).getAll();q.onsuccess=()=>resolve(q.result||[]);q.onerror=()=>reject(q.error);});
      const rad=x=>x*Math.PI/180;let best='',bestDist=Infinity;
      rows.forEach(row=>{const a=Math.sin(rad(row.lat-lat)/2)**2+Math.cos(rad(lat))*Math.cos(rad(row.lat))*Math.sin(rad(row.lng-lng)/2)**2;const dist=6371000*2*Math.atan2(Math.sqrt(a),Math.sqrt(1-a));if(dist<bestDist){bestDist=dist;best=row.address;}});
      return bestDist<=1500?best:'';
    }catch(_){return '';}
  }

  async function reverseGeocode(lat, lng) {
    if (!navigator.onLine) return '';
    const tryJson = async (url, pick) => {
      const ctl = new AbortController(); const t = setTimeout(() => ctl.abort(), 9000);
      try { const r = await fetch(url, {signal: ctl.signal}); if (!r.ok) throw 0; return pick(await r.json()); } finally { clearTimeout(t); }
    };
    try { const a = await tryJson(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&zoom=18&accept-language=en`, d => d.display_name); if (a) { await saveGeo(lat,lng,a); return a; } } catch (_) {}
    try { // fallback provider, no API key needed
      const a = await tryJson(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${lat}&longitude=${lng}&localityLanguage=en`,
        d => [d.locality, d.city, d.principalSubdivision, d.countryName].filter((v, i, arr) => v && arr.indexOf(v) === i).join(', '));
      if (a) { await saveGeo(lat,lng,a); return a; }
    } catch (_) {}
    return '';
  }

  async function applyFix(position, final) {
    const {latitude: lat, longitude: lng, accuracy} = position.coords;
    if (accuracy >= bestAcc && gpsHasFix) return;              // keep the most accurate reading
    bestAcc = accuracy; gpsHasFix = true;
    $('latitude').value = lat; $('longitude').value = lng;
    $('coords').textContent = `GPS ${lat.toFixed(6)}, ${lng.toFixed(6)} · Accuracy ±${Math.round(accuracy)}m`;
    setGpsMsg('✓ Location found. Loading the address…', 'is-ok');
    let address = await reverseGeocode(lat, lng);
    let fromCache = false;
    if (!address) { address = await cachedGeo(lat, lng); fromCache = !!address; }
    if (addr && (!addr.value.trim() || addr.dataset.auto === '1')) {
      addr.value = address || `Lat ${lat.toFixed(5)}, Lng ${lng.toFixed(5)}`; addr.dataset.auto = '1';
    }
    setGpsMsg(address ? (fromCache ? '✓ Address filled from this device’s offline location cache.' : '✓ GPS and address captured automatically.') : '✓ GPS captured. No offline address is cached for this area; please enter the address manually.', 'is-ok');
  }

  function gpsError(error) {
    const m = {
      1: 'Location permission is blocked. Tap the lock/ⓘ icon in the address bar → Site settings → Location → Allow, then tap "Get location".',
      2: 'No GPS signal. Turn Location ON in your phone settings (High accuracy), then tap "Get location".',
      3: 'GPS is taking too long. Move to an open area and tap "Get location".'
    };
    setGpsMsg(m[error && error.code] || 'Could not get your location. Tap "Get location".', 'is-bad');
  }

  function stopWatch() { if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; } }

  function fetchGps() {
    if (!navigator.geolocation) { setGpsMsg('This browser does not support GPS.', 'is-bad'); return; }
    if (!window.isSecureContext && !['localhost', '127.0.0.1'].includes(location.hostname)) {
      setGpsMsg('⚠ Phone browsers block location on plain HTTP sites. Open the website over HTTPS (https://) so automatic location can work.', 'is-bad'); return;
    }
    if (gpsRunning) return;
    gpsRunning = true; stopWatch(); setGpsMsg('📍 Looking for your location… tap "Allow" if the browser asks.', 'is-wait');
    const done = () => { gpsRunning = false; };
    const highAcc = {enableHighAccuracy: true, timeout: 15000, maximumAge: 0};
    const lowAcc = {enableHighAccuracy: false, timeout: 20000, maximumAge: 120000};
    navigator.geolocation.getCurrentPosition(pos => {
      applyFix(pos); done();
      // keep listening briefly so a better satellite fix replaces the first rough one
      watchId = navigator.geolocation.watchPosition(p => { applyFix(p); if (p.coords.accuracy <= 25) stopWatch(); }, () => {}, highAcc);
      setTimeout(stopWatch, 20000);
    }, err => {
      if (err.code === 1) { gpsError(err); done(); return; }
      // high accuracy failed (timeout / no GPS): retry with network location, which is usually instant
      navigator.geolocation.getCurrentPosition(pos => { applyFix(pos); done(); }, e2 => { gpsError(e2); done(); }, lowAcc);
    }, highAcc);
  }

  // Start automatically when the page opens, and again when the user comes back from turning Location on.
  if ($('gpsStatus')) {
    fetchGps();
    document.addEventListener('visibilitychange', () => { if (!document.hidden && !gpsHasFix) fetchGps(); });
    if (navigator.permissions && navigator.permissions.query) {
      navigator.permissions.query({name: 'geolocation'}).then(st => { st.onchange = () => { if (st.state === 'granted' && !gpsHasFix) fetchGps(); }; }).catch(() => {});
    }
  }

  /* ---------- Generic camera block (selfie or store/road) ---------- */
  function setupCamera(cfg) {
    const video = $(cfg.video), preview = $(cfg.preview), canvas = $(cfg.canvas);
    const placeholder = $(cfg.placeholder), open = $(cfg.open), capture = $(cfg.capture);
    const retake = $(cfg.retake), file = $(cfg.file);
    const box = video.closest('.camera-box');

    function showPhoto(src) {
      preview.src = src; preview.hidden = false;
      video.hidden = true; placeholder.hidden = true;
      capture.disabled = true; retake.hidden = false; open.hidden = true;
      cfg.onDone && cfg.onDone();
    }

    const msg = $(cfg.msg);
    const say = (t, bad) => { if (!msg) return; msg.textContent = t || ''; msg.hidden = !t; msg.classList.toggle('is-bad', !!bad); };
    const sleep = ms => new Promise(r => setTimeout(r, ms));

    // Try progressively simpler constraints; phones often reject the fancy ones or keep the last camera locked for a moment.
    async function getStream() {
      const size = cfg.facing === 'user' ? {width: {ideal: 1280}, height: {ideal: 720}} : {width: {ideal: 1920}, height: {ideal: 1080}};
      const tries = [{facingMode: {ideal: cfg.facing}, ...size}, {facingMode: cfg.facing}, true];
      let last;
      for (const v of tries) {
        try { return await navigator.mediaDevices.getUserMedia({video: v, audio: false}); }
        catch (e) { last = e; if (e.name === 'NotAllowedError' || e.name === 'SecurityError') break; await sleep(500); }
      }
      throw last;
    }

    async function openCamera(auto) {
      stopActiveCamera(); // Android browsers often keep a camera locked until its stream is stopped.
      say('');
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        say('The live camera is not available on this connection (HTTPS is required). Opening your phone camera app instead…', true);
        if (!auto) file.click();
        return;
      }
      try {
        capture.disabled = true; open.disabled = true;
        activeStream = await getStream();
        video.muted = true; video.setAttribute('playsinline', '');
        video.srcObject = activeStream;
        video.hidden = false; preview.hidden = true; placeholder.hidden = true; retake.hidden = true; open.hidden = true;
        await video.play();
        if (!video.videoWidth) await new Promise(res => { video.onloadedmetadata = res; setTimeout(res, 2500); });
        capture.disabled = false;
      } catch (error) {
        stopActiveCamera(); video.srcObject = null;
        video.hidden = true; placeholder.hidden = !preview.hidden; open.hidden = false; open.disabled = false;
        const denied = error && (error.name === 'NotAllowedError' || error.name === 'SecurityError');
        const busy = error && (error.name === 'NotReadableError' || error.name === 'AbortError');
        say(denied ? 'Camera permission is blocked. Tap the lock icon in the address bar → Camera → Allow, then try again.'
          : busy ? 'The camera is being used by another app or tab. Close it and try again.'
          : 'The camera could not be opened. Try again or use your phone camera app.', true);
        // Native camera/file picker fallback — only on an explicit tap (browsers block it otherwise).
        if (!auto && !denied) file.click();
      } finally { open.disabled = false; }
    }

    open.addEventListener('click', () => openCamera(false));
    capture.addEventListener('click', () => {
      if (!video.videoWidth || !activeStream) return;
      canvas.width = video.videoWidth; canvas.height = video.videoHeight;
      canvas.getContext('2d').drawImage(video, 0, 0); // saved un-mirrored, exactly as the lens saw it
      canvas.toBlob(blob => {
        if (!blob) return;
        const imageFile = new File([blob], cfg.filename, {type: 'image/jpeg'});
        const transfer = new DataTransfer();
        transfer.items.add(imageFile); file.files = transfer.files;
        box.classList.add('flash'); setTimeout(() => box.classList.remove('flash'), 450);
        stopActiveCamera(); video.srcObject = null;
        showPhoto(URL.createObjectURL(blob));
      }, 'image/jpeg', .9);
    });
    retake.addEventListener('click', () => {
      preview.hidden = true; placeholder.hidden = false; file.value = '';
      cfg.onReset && cfg.onReset();
      openCamera(false);
    });
    file.addEventListener('change', () => {
      if (!file.files || !file.files[0]) return;
      stopActiveCamera(); video.srcObject = null;
      showPhoto(URL.createObjectURL(file.files[0]));
    });
    return {open: () => openCamera(true), el: {open, file}};
  }

  /* ---------- Flow: 1) details form  ->  Next  ->  2) selfie  ->  3) store / road photo  ->  Save ---------- */
  const form = $('leadForm');
  const stepper = $('stepper'), step2 = $('step2');
  const detailsBox = $('stepDetails'), cameraBox = $('stepCamera');
  const nextBtn = $('nextBtn'), backBtn = $('backBtn'), saveBtn = $('saveBtn'), dupBox = $('dupBox');
  const setStep = n => stepper && stepper.querySelectorAll('li').forEach(li => {
    const i = +li.dataset.step;
    li.classList.toggle('is-active', i === n);
    li.classList.toggle('is-done', i < n);
  });
  const hasPerson = () => $('personPhoto').files.length > 0;
  const hasPlace = () => $('photo').files.length > 0;
  const refreshSave = () => { saveBtn.disabled = !(hasPerson() && hasPlace()); };

  let placeCam, personCam, cameraStarted = false;
  personCam = setupCamera({
    video: 'personVideo', preview: 'personPreview', canvas: 'personCanvas', placeholder: 'personPlaceholder',
    msg: 'personMsg', open: 'personOpen', capture: 'personCapture', retake: 'personRetake', file: 'personPhoto',
    facing: 'user', filename: 'person-photo.jpg',
    onDone() {
      step2.classList.remove('is-locked'); step2.classList.add('is-active');
      $('openCamera').disabled = false;
      $('step2Hint').textContent = 'Now take a photo of the store or road (back camera).';
      $('step1').classList.add('is-complete');
      setStep(hasPlace() ? 3 : 2); refreshSave();
      if (!hasPlace()) { step2.scrollIntoView({behavior: 'smooth', block: 'center'}); setTimeout(() => placeCam.open(), 800); }
    },
    onReset() { $('step1').classList.remove('is-complete'); setStep(2); refreshSave(); }
  });
  placeCam = setupCamera({
    video: 'video', preview: 'preview', canvas: 'canvas', placeholder: 'cameraPlaceholder',
    msg: 'camMsg', open: 'openCamera', capture: 'capture', retake: 'retake', file: 'photo',
    facing: 'environment', filename: 'place-photo.jpg',
    onDone() { setStep(3); refreshSave(); saveBtn.scrollIntoView({behavior: 'smooth', block: 'center'}); },
    onReset() { setStep(2); refreshSave(); }
  });

  function showCameraStep() {
    detailsBox.hidden = true; cameraBox.hidden = false; setStep(hasPerson() ? (hasPlace() ? 3 : 2) : 2);
    window.scrollTo({top: 0, behavior: 'smooth'});
    if (!cameraStarted && !hasPerson()) { cameraStarted = true; setTimeout(() => personCam.open(), 500); }
  }

  const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  function renderDuplicates(matches) {
    dupBox.innerHTML = '<div class="dup-head">⚠ This business was already visited at this place</div>' + matches.map(m =>
      `<div class="dup-item"><b>${esc(m.business)}</b> · ${esc(m.person)} · ${esc(m.mobile)} <em>(${esc(m.reason)})</em><br>` +
      `Saved by ${esc(m.saved_by)} on ${esc(m.saved_on)} · status: ${esc(m.status)}<br>` +
      `<strong>${m.followups}</strong> follow-up${m.followups === 1 ? '' : 's'} so far` + (m.last_followup ? ` · last on <strong>${esc(m.last_followup)}</strong>` : ' · no follow-up recorded yet') + '</div>').join('') +
      '<div class="dup-actions"><button type="button" class="btn btn-light btn-sm" id="dupEdit">Edit details</button><button type="button" class="btn btn-primary btn-sm" id="dupGo">Continue anyway →</button></div>';
    dupBox.hidden = false;
    $('dupEdit').onclick = () => { dupBox.hidden = true; $('business_name').focus(); };
    $('dupGo').onclick = () => { dupBox.hidden = true; showCameraStep(); };
    dupBox.scrollIntoView({behavior: 'smooth', block: 'center'});
  }

  nextBtn?.addEventListener('click', async () => {
    dupBox.hidden = true;
    if (!form.reportValidity()) return;
    nextBtn.disabled = true; const label = nextBtn.textContent; nextBtn.textContent = 'Checking…';
    let matches = [];
    try {
      const fd = new FormData();
      ['csrf_token', 'business_name', 'address', 'latitude', 'longitude'].forEach(k => fd.append(k, form.elements[k].value));
      const r = await fetch('check_duplicate.php', {method: 'POST', body: fd, credentials: 'same-origin'});
      if (r.ok) { const d = await r.json(); if (d.found) matches = d.matches; }
    } catch (_) { /* a failed check must never block the user */ }
    nextBtn.disabled = false; nextBtn.textContent = label;
    if (matches.length) renderDuplicates(matches); else showCameraStep();
  });
  backBtn?.addEventListener('click', () => { stopActiveCamera(); cameraStarted = false; cameraBox.hidden = true; detailsBox.hidden = false; setStep(1); window.scrollTo({top: 0, behavior: 'smooth'}); });

  // Store / Road toggle only changes the label shown in the preview.
  document.querySelectorAll('input[name="place_type"]').forEach(r => r.addEventListener('change', () => {
    const road = r.value === 'road';
    if (!r.checked) return;
    const ph = $('cameraPlaceholder');
    ph.querySelector('.ph-ico').textContent = road ? '🛣️' : '🏪';
    $('placeLabel').textContent = road ? 'Road / Area camera preview' : 'Store / Shop camera preview';
  }));

  $('refreshGps')?.addEventListener('click', () => { gpsRunning = false; gpsHasFix = false; bestAcc = Infinity; fetchGps(); });
  form?.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && !detailsBox.hidden) { e.preventDefault(); nextBtn.click(); } });
  form?.addEventListener('submit', event => {
    if (!hasPerson()) { event.preventDefault(); showCameraStep(); alert('Please take your own photo (selfie) first.'); }
    else if (!hasPlace()) { event.preventDefault(); showCameraStep(); alert('Now take the store or road photo.'); }
  });
  window.addEventListener('pagehide', stopActiveCamera);
})();
