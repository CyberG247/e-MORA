@if(auth()->check() && auth()->user()->can('incidents.view'))
    <style>
        @keyframes emora-sos-flash {
            0%, 100% {
                background-color: #991B1B;
                box-shadow: 0 10px 30px rgba(220, 38, 38, 0.55);
            }
            50% {
                background-color: #DC2626;
                box-shadow: 0 10px 36px rgba(239, 68, 68, 0.85);
            }
        }
        #emora-emergency-alarm-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 9999;
            color: #FFFFFF;
            padding: 14px 20px;
            border-bottom: 4px solid #FCD34D;
            animation: emora-sos-flash 0.9s ease-in-out infinite;
        }
        #emora-alarm-dock {
            position: fixed;
            bottom: 16px;
            right: 16px;
            z-index: 9998;
            display: flex;
            align-items: center;
            gap: 8px;
            background: #0B1510;
            color: #FFFFFF;
            border: 2px solid #008751;
            border-radius: 9999px;
            padding: 7px 14px;
            font-size: 12px;
            font-weight: 700;
            box-shadow: 0 6px 20px rgba(11, 21, 16, 0.35);
        }
        .emora-dock-btn {
            border: 0;
            border-radius: 9999px;
            padding: 4px 10px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            color: #FFFFFF;
        }
    </style>

    <div id="emora-emergency-alarm-overlay" style="display:none;" role="alert" aria-live="assertive">
        <div style="max-width:1280px;margin:0 auto;">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:8px;">
                <div style="display:flex;align-items:center;gap:10px;font-size:16px;font-weight:900;letter-spacing:0.3px;">
                    <span>EMERGENCY SOS ALARM ACTIVE (<span id="emora-alarm-count">0</span>)</span>
                    <span style="background:#FCD34D;color:#78350F;font-size:11px;padding:2px 8px;border-radius:999px;">NON-OFFICIAL FIELD SOS</span>
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                    <a href="/admin/gis-operational-map" style="background:#FFFFFF;color:#991B1B;padding:5px 10px;border-radius:6px;font-size:12px;font-weight:800;text-decoration:none;">Open GIS Map</a>
                    <button type="button" id="emora-overlay-mute-btn" style="background:rgba(0,0,0,0.35);color:#FFFFFF;border:1px solid #FFFFFF;padding:5px 10px;border-radius:6px;font-size:12px;font-weight:700;cursor:pointer;">Mute Beep</button>
                </div>
            </div>
            <div id="emora-alarm-list" style="display:grid;gap:8px;max-height:220px;overflow-y:auto;"></div>
        </div>
    </div>

    <div id="emora-alarm-dock">
        <span id="emora-alarm-status-label" style="color:#6EE7B7;">SOS Alarm Armed</span>
        <button type="button" id="emora-dock-unlock-btn" class="emora-dock-btn" style="background:#008751;">Enable / Test Beep</button>
        <button type="button" id="emora-dock-mute-btn" class="emora-dock-btn" style="background:#334155;">Mute</button>
    </div>

    <script>
        (function () {
            const activeUrl = @json(route('admin.emergency.active'));
            const ackBaseUrl = @json(url('/admin/emergency-alerts'));
            const csrfToken = @json(csrf_token());
            const canAcknowledge = @json(
                ! auth()->user()->hasRole('auditor')
                && (auth()->user()->can('incidents.update') || auth()->user()->can('incidents.review') || auth()->user()->can('incidents.assign'))
            );

            const overlay = document.getElementById('emora-emergency-alarm-overlay');
            const listEl = document.getElementById('emora-alarm-list');
            const countEl = document.getElementById('emora-alarm-count');
            const statusLabel = document.getElementById('emora-alarm-status-label');
            const unlockBtn = document.getElementById('emora-dock-unlock-btn');
            const muteDockBtn = document.getElementById('emora-dock-mute-btn');
            const muteOverlayBtn = document.getElementById('emora-overlay-mute-btn');

            let audioCtx = null;
            let alarmLoopId = null;
            let activeAlerts = [];
            let isMuted = false;

            function ensureAudioContext() {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (!Ctx) return null;
                if (!audioCtx) {
                    audioCtx = new Ctx();
                }
                if (audioCtx.state === 'suspended') {
                    audioCtx.resume().catch(function () {});
                }
                return audioCtx;
            }

            function playHugeEmergencyBeep(isTest) {
                if (isMuted && !isTest) return;
                const ctx = ensureAudioContext();
                if (!ctx || ctx.state !== 'running') {
                    statusLabel.textContent = 'Click "Enable / Test Beep" to Arm Loud Alarm';
                    statusLabel.style.color = '#FCD34D';
                    return;
                }

                statusLabel.textContent = activeAlerts.length > 0 ? 'ALARM SOUNDING' : 'SOS Alarm Armed';
                statusLabel.style.color = activeAlerts.length > 0 ? '#FCA5A5' : '#6EE7B7';

                const compressor = ctx.createDynamicsCompressor();
                compressor.connect(ctx.destination);

                const master = ctx.createGain();
                master.gain.value = isTest ? 0.45 : 0.88;
                master.connect(compressor);

                const pulses = isTest
                    ? [[0.0, 0.18, 960], [0.22, 0.22, 1320]]
                    : [
                        [0.00, 0.24, 960],
                        [0.28, 0.24, 1440],
                        [0.56, 0.24, 960],
                        [0.84, 0.30, 1440],
                        [1.20, 0.35, 1180]
                    ];

                const now = ctx.currentTime;
                pulses.forEach(function (spec) {
                    const offset = spec[0];
                    const duration = spec[1];
                    const freq = spec[2];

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

            function syncAudioLoop() {
                if (activeAlerts.length > 0 && !isMuted) {
                    if (!alarmLoopId) {
                        playHugeEmergencyBeep(false);
                        alarmLoopId = window.setInterval(function () {
                            if (activeAlerts.length > 0 && !isMuted) {
                                playHugeEmergencyBeep(false);
                            }
                        }, 2200);
                    }
                } else if (alarmLoopId) {
                    window.clearInterval(alarmLoopId);
                    alarmLoopId = null;
                }
            }

            function esc(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function renderOverlay() {
                if (activeAlerts.length === 0) {
                    overlay.style.display = 'none';
                    listEl.innerHTML = '';
                    statusLabel.textContent = isMuted ? 'Alarm Muted' : 'SOS Alarm Armed';
                    statusLabel.style.color = isMuted ? '#FCD34D' : '#6EE7B7';
                    syncAudioLoop();
                    return;
                }

                countEl.textContent = String(activeAlerts.length);
                overlay.style.display = 'block';
                listEl.innerHTML = activeAlerts.map(function (alert) {
                    const pu = alert.polling_unit_name ? `${alert.polling_unit_name} (${alert.polling_unit_code || ''})` : 'Polling Unit Unspecified';
                    const ackButton = canAcknowledge
                        ? `<button type="button" data-ack-id="${esc(alert.public_id)}" style="background:#008751;color:#FFFFFF;border:0;padding:6px 12px;border-radius:6px;font-size:12px;font-weight:800;cursor:pointer;">Acknowledge &amp; Silence</button>`
                        : '';
                    return `
                        <div style="background:rgba(11,21,16,0.68);border:1px solid rgba(255,255,255,0.28);border-radius:8px;padding:10px 12px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;">
                            <div style="font-size:12px;line-height:1.45;">
                                <div style="font-weight:800;font-size:13px;color:#FEF08A;">
                                    ${esc(alert.type_label)} &bull; ${esc(alert.reference_code)}
                                </div>
                                <div>
                                    <strong>${esc(alert.lga_name)}</strong> / ${esc(alert.ward_name || 'Ward N/A')} / ${esc(pu)}
                                    &bull; Reporter: <strong>${esc(alert.reporter_name)}</strong> (${esc(alert.observer_code || 'Agent')})
                                    &bull; ${esc(alert.triggered_ago || '')}
                                </div>
                                <div style="color:#FECACA;">${esc(alert.summary)}</div>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <a href="/admin/incidents/${esc(alert.incident_id)}" style="background:#FFFFFF;color:#0B1510;padding:6px 10px;border-radius:6px;font-size:12px;font-weight:700;text-decoration:none;">Open Incident</a>
                                ${ackButton}
                            </div>
                        </div>
                    `;
                }).join('');

                listEl.querySelectorAll('[data-ack-id]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        acknowledgeAlert(btn.getAttribute('data-ack-id'));
                    });
                });

                syncAudioLoop();
            }

            async function pollActiveAlerts() {
                try {
                    const res = await fetch(activeUrl, { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) return;
                    const payload = await res.json();
                    activeAlerts = Array.isArray(payload.data) ? payload.data : [];
                    renderOverlay();
                } catch (_) {
                    // Ignore transient network drops during polling.
                }
            }

            async function acknowledgeAlert(publicId) {
                try {
                    const res = await fetch(`${ackBaseUrl}/${encodeURIComponent(publicId)}/acknowledge`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({ notes: 'Acknowledged from Control Room live SOS alarm banner.' })
                    });
                    if (res.ok) {
                        await pollActiveAlerts();
                    }
                } catch (_) {
                    // Retry on next poll if network failed.
                }
            }

            function toggleMute() {
                isMuted = !isMuted;
                muteDockBtn.textContent = isMuted ? 'Unmute' : 'Mute';
                muteOverlayBtn.textContent = isMuted ? 'Unmute Beep' : 'Mute Beep';
                renderOverlay();
            }

            function unlockHandler() {
                ensureAudioContext();
                if (activeAlerts.length > 0 && !isMuted) {
                    playHugeEmergencyBeep(false);
                }
            }

            document.addEventListener('click', unlockHandler, { once: true });
            document.addEventListener('keydown', unlockHandler, { once: true });

            unlockBtn.addEventListener('click', function () {
                isMuted = false;
                muteDockBtn.textContent = 'Mute';
                muteOverlayBtn.textContent = 'Mute Beep';
                playHugeEmergencyBeep(true);
            });
            muteDockBtn.addEventListener('click', toggleMute);
            muteOverlayBtn.addEventListener('click', toggleMute);

            pollActiveAlerts();
            window.setInterval(pollActiveAlerts, 4000);
        })();
    </script>
@endif
