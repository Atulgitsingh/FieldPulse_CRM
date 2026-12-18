(() => {
  'use strict';

  // One GPS request at a time. Do not run watchPosition continuously.
  const overlay = document.createElement('section');
  overlay.className = 'gps-lock-overlay';
  overlay.setAttribute('role', 'dialog');
  overlay.setAttribute('aria-modal', 'true');
  overlay.innerHTML = `
    <div class="gps-lock-card">
      <div class="gps-lock-icon" aria-hidden="true">⌖</div>
      <h2>Enable Location to Continue</h2>
      <p>FieldPulse CRM requires your device location to be turned on while using the app. Please enable Location Services and allow location access in your browser to continue.</p>
      <div class="gps-lock-status" id="gpsGuardStatus" aria-live="polite">Verifying your location…</div>
      <button type="button" id="gpsGuardRetry">I’ve Turned On Location — Retry</button>
      <small class="gps-lock-help">Your workspace will become available automatically once your location is detected.</small>
    </div>`;
  document.body.appendChild(overlay);
  document.body.classList.add('gps-locked');

  const status = overlay.querySelector('#gpsGuardStatus');
  const retry = overlay.querySelector('#gpsGuardRetry');
  let unlocked = false;
  let checking = false;
  let lastFixAt = 0;
  let lastCheckStartedAt = 0;
  let queuedCheck = false;
  const VERIFY_INTERVAL = 60000; // Re-verify at most once per minute on return to the page.

  function lock(message) {
    unlocked = false;
    document.body.classList.add('gps-locked');
    overlay.style.display = 'flex';
    status.textContent = message;
  }

  function unlock(position) {
    unlocked = true;
    lastFixAt = Date.now();
    document.body.classList.remove('gps-locked');
    overlay.style.display = 'none';
    const lat = document.getElementById('latitude');
    const lng = document.getElementById('longitude');
    if (lat) lat.value = position.coords.latitude;
    if (lng) lng.value = position.coords.longitude;
  }

  function onError(error) {
    const messages = {
      1: 'Location permission is blocked. Please open your browser site settings, set Location to Allow, and try again.',
      2: 'Your device location is unavailable. Turn on Location Services in your phone settings, then try again.',
      3: 'Location verification timed out. Move to an area with a clearer signal and try again.'
    };
    lock(messages[error && error.code] || 'Location unavailable. GPS ON karke dobara try karein.');
  }

  function checkOnce(force = false) {
    if (!navigator.geolocation) {
      lock('Is browser mein GPS support nahi hai. Updated browser ya Android app use karein.');
      return;
    }
    if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
      lock('GPS ke liye HTTPS website zaroori hai. Website ko HTTPS par open karein.');
      return;
    }
    if (checking) {
      queuedCheck = true;
      return;
    }
    // Ignore duplicate focus/pageshow/visibility events after a recent successful fix.
    if (!force && unlocked && Date.now() - lastFixAt < VERIFY_INTERVAL) return;
    // Debounce multiple browser lifecycle events arriving together.
    if (!force && Date.now() - lastCheckStartedAt < 3000) return;

    checking = true;
    queuedCheck = false;
    lastCheckStartedAt = Date.now();
    retry.disabled = true;
    status.textContent = 'Verifying device location…';

    navigator.geolocation.getCurrentPosition(position => {
      checking = false;
      retry.disabled = false;
      unlock(position);
      if (queuedCheck) {
        queuedCheck = false;
        // A queued event is satisfied by this fresh location result.
      }
    }, error => {
      checking = false;
      retry.disabled = false;
      onError(error);
      queuedCheck = false;
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
  }

  retry.addEventListener('click', () => checkOnce(true));
  checkOnce(true);

  // Re-check only when returning after the last verification has become stale.
  function checkWhenStale() {
    if (document.hidden) return;
    if (!unlocked || Date.now() - lastFixAt >= VERIFY_INTERVAL) checkOnce(false);
  }
  document.addEventListener('visibilitychange', checkWhenStale);
  window.addEventListener('pageshow', checkWhenStale);
  window.addEventListener('focus', checkWhenStale);
  window.setInterval(checkWhenStale, VERIFY_INTERVAL);
})();
