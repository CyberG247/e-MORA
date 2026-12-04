window.EmoraAlarmMonitor = (function () {
  let audioCtx = null;
  let alarmLoopId = null;
  let pollTimerId = null;
  let activeAlerts = [];
  let isMuted = false;
  let currentUser = null;
  let onAlertsUpdated = null;

  function ensureAudioContext() {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return null;
    if (!audioCtx) audioCtx = new Ctx();
    if (audioCtx.state === 'suspended') {
      audioCtx.resume().catch(() => {});
    }
    return audioCtx;
  }

  function playHugeEmergencyBeep(isTest = false) {
    if (isMuted && !isTest) return;
    const ctx = ensureAudioContext();
    const statusLabel = document.getElementById('emora-alarm-status-label');
    if (!ctx || ctx.state !== 'running') {
      if (statusLabel) {
        statusLabel.textContent = 'Click "Enable / Test Beep" to Arm Alarm';
        statusLabel.style.color = '#FDE047';
      }
      return;
    }

    if (statusLabel) {
      statusLabel.textContent = activeAlerts.length > 0 ? 'ALARM SOUNDING' : 'SOS Alarm Armed';
      statusLabel.style.color = activeAlerts.length > 0 ? '#FCA5A5' : '#6EE7B7';
    }

    const compressor = ctx.createDynamicsCompressor();
    compressor.connect(ctx.destination);
    const master = ctx.createGain();
    master.gain.value = isTest ? 0.45 : 0.88;
    master.connect(compressor);

    const pulses = isTest
      ? [[0.0, 0.18, 960], [0.22, 0.22, 1320]]
      : [[0.0, 0.24, 960], [0.28, 0.24, 1440], [0.56, 0.24, 960], [0.84, 0.3, 1440], [1.2, 0.35, 1180]];

    const now = ctx.currentTime;
    pulses.forEach(([offset, duration, freq]) => {
      const oscA = ctx.createOscillator();
      const oscB = ctx.createOscillator();
      const gain = ctx.createGain();
      oscA.type = 'square';
      oscB.type = 'sawtooth';
      oscA.frequency.setValueAtTime(freq, now + offset);
      oscB.frequency.setValueAtTime(freq * 1.015, now + offset);
      gain.gain.setValueAtTime(0.001, now + offset);
      gain.gain.exponentialRampToValueAtTime(0.95, now + offset + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.001, now + offset + duration);
      oscA.connect(gain);
      oscB.connect(gain);
      gain.connect(master);
      oscA.start(now + offset);
      oscB.start(now + offset);
      oscA.stop(now + offset + duration + 0.02);
      oscB.stop(now + offset + duration + 0.02);
    });
  }

  function esc(v) {
    return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function syncAudioLoop() {
    if (activeAlerts.length > 0 && !isMuted) {
      if (!alarmLoopId) {
        playHugeEmergencyBeep(false);
        alarmLoopId = window.setInterval(() => {
          if (activeAlerts.length > 0 && !isMuted) playHugeEmergencyBeep(false);
        }, 2200);
      }
    } else if (alarmLoopId) {
      window.clearInterval(alarmLoopId);
      alarmLoopId = null;
    }
  }

  function renderOverlay() {
    const overlay = document.getElementById('emora-emergency-alarm-overlay');
    const listEl = document.getElementById('emora-alarm-list');
    const countEl = document.getElementById('emora-alarm-count');
    const statusLabel = document.getElementById('emora-alarm-status-label');
    if (!overlay || !listEl || !countEl) return;

    if (activeAlerts.length === 0) {
      overlay.style.display = 'none';
      listEl.innerHTML = '';
      if (statusLabel) {
        statusLabel.textContent = isMuted ? 'Alarm Muted' : 'SOS Alarm Armed';
        statusLabel.style.color = isMuted ? '#FDE047' : '#6EE7B7';
      }
      syncAudioLoop();
      return;
    }

    const canAck = currentUser && currentUser.role !== 'auditor' && currentUser.role !== 'management_viewer';
    countEl.textContent = String(activeAlerts.length);
    overlay.style.display = 'block';
    listEl.innerHTML = activeAlerts.map((a) => `
      <div style="background:rgba(17,24,39,0.75);border:1px solid rgba(255,255,255,0.28);border-radius:10px;padding:10px 12px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;">
        <div style="font-size:12px;line-height:1.45;">
          <div style="font-weight:800;font-size:13px;color:#5DC4E7;">${esc(a.type_label)} &bull; ${esc(a.reference_code)}</div>
          <div><strong>${esc(a.lga_name)}</strong> / ${esc(a.ward_name || 'Ward')} / ${esc(a.polling_unit_name || 'PU')} &bull; Agent: <strong>${esc(a.reporter_name)}</strong> (${esc(a.observer_code || 'Agent')})</div>
          <div style="color:#FECACA;">${esc(a.summary)}</div>
        </div>
        ${canAck ? `<button type="button" data-ack-id="${esc(a.public_id)}" class="apc-btn apc-btn-green" style="padding:7px 12px;font-size:12px;">Acknowledge &amp; Silence</button>` : ''}
      </div>
    `).join('');

    listEl.querySelectorAll('[data-ack-id]').forEach((btn) => {
      btn.addEventListener('click', () => acknowledgeAlert(btn.getAttribute('data-ack-id')));
    });

    syncAudioLoop();
  }

  async function pollActiveAlerts() {
    try {
      const res = await fetch('/api/v1/emergency-alerts/active', { headers: { Accept: 'application/json' } });
      if (!res.ok) return;
      const payload = await res.json();
      activeAlerts = Array.isArray(payload.data) ? payload.data : [];
      renderOverlay();
      if (typeof onAlertsUpdated === 'function') onAlertsUpdated(activeAlerts);
    } catch (_) {}
  }

  async function acknowledgeAlert(publicId) {
    const res = await fetch(`/api/v1/emergency-alerts/${encodeURIComponent(publicId)}/acknowledge`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ notes: 'Acknowledged from Control Room live SOS alarm banner.' }),
    });
    if (res.ok) await pollActiveAlerts();
  }

  function start(user, callback) {
    currentUser = user;
    onAlertsUpdated = callback;
    const unlockBtn = document.getElementById('emora-dock-unlock-btn');
    const muteBtn = document.getElementById('emora-dock-mute-btn');
    const overlayMuteBtn = document.getElementById('emora-overlay-mute-btn');

    const unlockHandler = () => {
      ensureAudioContext();
      if (activeAlerts.length > 0 && !isMuted) playHugeEmergencyBeep(false);
    };
    document.addEventListener('click', unlockHandler, { once: true });

    unlockBtn?.addEventListener('click', () => {
      isMuted = false;
      if (muteBtn) muteBtn.textContent = 'Mute';
      if (overlayMuteBtn) overlayMuteBtn.textContent = 'Mute Beep';
      playHugeEmergencyBeep(true);
    });

    const toggleMute = () => {
      isMuted = !isMuted;
      if (muteBtn) muteBtn.textContent = isMuted ? 'Unmute' : 'Mute';
      if (overlayMuteBtn) overlayMuteBtn.textContent = isMuted ? 'Unmute Beep' : 'Mute Beep';
      renderOverlay();
    };
    muteBtn?.addEventListener('click', toggleMute);
    overlayMuteBtn?.addEventListener('click', toggleMute);

    pollActiveAlerts();
    if (!pollTimerId) pollTimerId = window.setInterval(pollActiveAlerts, 4000);
  }

  function stop() {
    if (pollTimerId) clearInterval(pollTimerId);
    if (alarmLoopId) clearInterval(alarmLoopId);
    pollTimerId = null;
    alarmLoopId = null;
    activeAlerts = [];
    renderOverlay();
  }

  return { start, stop, acknowledgeAlert, pollActiveAlerts, playTestBeep: () => playHugeEmergencyBeep(true) };
})();
