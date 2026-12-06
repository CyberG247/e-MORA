(function () {
  let currentUser = null;
  let floatingForum = null;

  const loginSec = document.getElementById('admin-login-section');
  const workspaceEl = document.getElementById('admin-workspace');
  const logoutBtn = document.getElementById('admin-logout-btn');
  const roleSub = document.getElementById('admin-role-sub');
  const alarmDock = document.getElementById('emora-alarm-dock');

  function esc(v) {
    return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function switchTab(tabName) {
    if (tabName === 'forum') {
      if (floatingForum) floatingForum.open();
      return;
    }

    document.querySelectorAll('.cr-nav-btn').forEach((b) => b.classList.toggle('active', b.getAttribute('data-tab') === tabName));
    document.querySelectorAll('.cr-tab').forEach((t) => t.classList.toggle('active', t.id === `tab-${tabName}`));

    if (tabName === 'dashboard') loadDashboard();
    if (tabName === 'gis') window.EmoraGisMap.init('emora-gis-map');
    if (tabName === 'sos') loadSosTable();
    if (tabName === 'incidents') loadIncidents();
    if (tabName === 'observations') loadObservations();
    if (tabName === 'evidence') loadEvidence();
    if (tabName === 'results') loadResults();
    if (tabName === 'geography') loadObservers();
    if (tabName === 'audit') loadAudit();
  }

  async function loadDashboard() {
    const res = await fetch('/api/v1/dashboard/summary');
    if (!res.ok) return;
    const d = (await res.json()).data;
    document.getElementById('dash-heading').textContent = `${currentUser.role.replace(/_/g, ' ').toUpperCase()} — Executive Command`;
    document.getElementById('dash-kpis').innerHTML = [
      ['Jigawa LGAs', d.geography.participating_lgas, '#3BA656'],
      ['Wards Covered', d.geography.participating_wards, '#1E9FD0'],
      ['Polling Units', d.geography.polling_units.toLocaleString(), '#3BA656'],
      ['Active Observers', `${d.observers.active} / ${d.observers.total}`, '#267D3E'],
      ['Observations Received', d.observations.received, '#1E9FD0'],
      ['Open Incidents', d.incidents.open, '#885623'],
      ['Critical Incidents', d.incidents.critical, '#E62B34'],
      ['Active Emergency SOS', d.incidents.active_sos, '#E62B34'],
    ].map(([label, val, col]) => `
      <div class="kpi-card" style="border-top:4px solid ${col};">
        <div style="font-size:11.5px;font-weight:700;color:#526071;">${label}</div>
        <div class="kpi-val" style="color:${col};">${val}</div>
      </div>
    `).join('');

    document.getElementById('dash-lga-bars').innerHTML = (d.incidents_by_lga || []).map((r) => `
      <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #F1F5F9;font-size:13px;">
        <span>${esc(r.name)}</span><strong>${r.count}</strong>
      </div>
    `).join('');

    document.getElementById('dash-recent').innerHTML = (d.recent_activity || []).length
      ? d.recent_activity.map((r) => `
          <div style="padding:6px 0;border-bottom:1px solid #F1F5F9;font-size:12.5px;">
            <strong>${esc(r.actor)}</strong> (${esc(r.lga_name)}) &bull; ${esc(r.label)}
          </div>
        `).join('')
      : '<p style="font-size:13px;color:#526071;">No recent field observations yet.</p>';
  }

  async function loadSosTable() {
    const res = await fetch('/api/v1/emergency-alerts');
    if (!res.ok) return;
    const rows = (await res.json()).data || [];
    const wrap = document.getElementById('sos-table-wrap');
    if (!rows.length) {
      wrap.innerHTML = '<p style="color:#526071;">No emergency SOS alerts recorded.</p>';
      return;
    }
    wrap.innerHTML = `<table class="apc-table"><thead><tr><th>Ref</th><th>Type</th><th>Status</th><th>LGA / Ward / PU</th><th>Agent</th><th>Action</th></tr></thead><tbody>` +
      rows.map((a) => `
        <tr>
          <td><strong>${esc(a.reference_code)}</strong></td>
          <td><span class="apc-pill apc-pill-red">${esc(a.type_label)}</span></td>
          <td><span class="apc-pill ${a.status === 'active' ? 'apc-pill-red' : 'apc-pill-green'}">${esc(a.status.toUpperCase())}</span></td>
          <td>${esc(a.lga_name)} / ${esc(a.ward_name || '-')} / ${esc(a.polling_unit_name || '-')}</td>
          <td>${esc(a.reporter_name)} (${esc(a.observer_code || 'Agent')})</td>
          <td>${a.status === 'active' && currentUser.role !== 'auditor' ? `<button type="button" data-ack="${esc(a.public_id)}" class="apc-btn apc-btn-green" style="padding:5px 10px;font-size:12px;">Acknowledge</button>` : esc(a.acknowledged_by_name || 'Done')}</td>
        </tr>
      `).join('') + '</tbody></table>';

    wrap.querySelectorAll('[data-ack]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        await window.EmoraAlarmMonitor.acknowledgeAlert(btn.getAttribute('data-ack'));
        loadSosTable();
      });
    });
  }

  async function loadIncidents() {
    const res = await fetch('/api/v1/incidents');
    const wrap = document.getElementById('incidents-table-wrap');
    if (!res.ok) { wrap.textContent = 'Access restricted for current role.'; return; }
    const rows = (await res.json()).data || [];
    wrap.innerHTML = rows.length ? `<table class="apc-table"><thead><tr><th>Ref</th><th>Title</th><th>LGA</th><th>Severity</th><th>Status</th><th>Action</th></tr></thead><tbody>` +
      rows.map((r) => `
        <tr>
          <td><strong>${esc(r.reference_code)}</strong></td>
          <td>${esc(r.title)}</td>
          <td>${esc(r.lga_name)}</td>
          <td><span class="apc-pill ${r.severity === 'critical' ? 'apc-pill-red' : 'apc-pill-blue'}">${esc(r.severity)}</span></td>
          <td>${esc(r.lifecycle_status)} / ${esc(r.verification_status)}</td>
          <td><button type="button" data-ai="${esc(r.public_id)}" class="apc-btn apc-btn-blue" style="padding:4px 10px;font-size:11.5px;">AI Summary</button></td>
        </tr>
      `).join('') + '</tbody></table>' : '<p>No incidents reported.</p>';

    wrap.querySelectorAll('[data-ai]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const resAi = await fetch(`/api/v1/incidents/${btn.getAttribute('data-ai')}/ai-advisory`, { method: 'POST' });
        const d = (await resAi.json()).data;
        alert(`AI Advisory (Human Review Required):\nCategory: ${d.suggested_category}\nSummary: ${d.summary}`);
      });
    });
  }

  let obsFormInitialized = false;

  async function initObservationForm() {
    if (obsFormInitialized) return;
    const lgaSel = document.getElementById('obs-lga-select');
    const puSel = document.getElementById('obs-pu-select');
    const form = document.getElementById('obs-submit-form');
    const statusEl = document.getElementById('obs-submit-status');
    if (!lgaSel || !puSel || !form) return;
    obsFormInitialized = true;

    async function loadObsPusForLga(lgaId) {
      const qs = lgaId ? `?lga_id=${encodeURIComponent(lgaId)}` : '';
      const r = await fetch(`/api/v1/geography/polling-units${qs}`);
      if (!r.ok) return;
      const pus = (await r.json()).data || [];
      puSel.innerHTML = pus.slice(0, 120).map((p) => `<option value="${p.id}">${esc(p.name)} (${esc(p.code)})</option>`).join('');
    }

    const lgaRes = await fetch('/api/v1/geography/lgas');
    if (lgaRes.ok) {
      const lgas = (await lgaRes.json()).data || [];
      lgaSel.innerHTML = lgas.map((l) => `<option value="${l.id}">${esc(l.name)}</option>`).join('');
      if (lgas[0]) await loadObsPusForLga(lgas[0].id);
    }

    lgaSel.addEventListener('change', () => loadObsPusForLga(lgaSel.value));

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const descEl = document.getElementById('obs-description');
      const description = String(descEl?.value || '').trim();
      if (description.length < 3) {
        if (statusEl) {
          statusEl.style.color = '#E62B34';
          statusEl.textContent = 'Please enter an observation description (at least 3 characters).';
        }
        return;
      }
      if (statusEl) {
        statusEl.style.color = '#526071';
        statusEl.textContent = 'Submitting observation...';
      }
      const res = await fetch('/api/v1/observations', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          lga_id: lgaSel.value ? Number(lgaSel.value) : undefined,
          polling_unit_id: puSel.value ? Number(puSel.value) : undefined,
          category: document.getElementById('obs-category').value,
          urgency: document.getElementById('obs-urgency').value,
          description,
        }),
      });
      if (res.ok) {
        if (descEl) descEl.value = '';
        if (statusEl) {
          statusEl.style.color = '#267D3E';
          statusEl.textContent = 'Observation recorded cleanly.';
        }
        await Promise.all([loadObservations(), loadDashboard()]);
      } else {
        const d = await res.json().catch(() => ({}));
        if (statusEl) {
          statusEl.style.color = '#E62B34';
          statusEl.textContent = d.message || 'Unable to submit observation.';
        }
      }
    });
  }

  async function loadObservations() {
    initObservationForm();
    const res = await fetch('/api/v1/observations');
    const wrap = document.getElementById('observations-table-wrap');
    if (!res.ok) { wrap.textContent = 'Access restricted.'; return; }
    const rows = (await res.json()).data || [];
    wrap.innerHTML = rows.length ? `<table class="apc-table"><thead><tr><th>Observer</th><th>LGA</th><th>Category</th><th>Urgency</th><th>Description</th><th>Status</th><th>Captured</th></tr></thead><tbody>` +
      rows.map((r) => `<tr><td>${esc(r.observer_name)}</td><td>${esc(r.lga_name)}</td><td>${esc(r.category)}</td><td><span class="apc-pill ${r.urgency === 'critical' || r.urgency === 'high' ? 'apc-pill-red' : 'apc-pill-blue'}">${esc(String(r.urgency || '').toUpperCase())}</span></td><td>${esc(r.description)}</td><td><span class="apc-pill apc-pill-green">${esc(String(r.verification_status || 'submitted').toUpperCase())}</span></td><td style="font-size:11.5px;white-space:nowrap;">${esc(String(r.received_at || r.created_at || '').replace('T', ' ').slice(0, 19))}</td></tr>`).join('') + '</tbody></table>' : '<p>No observations yet.</p>';
  }

  let evidenceFormInitialized = false;

  function initEvidenceUploadForm() {
    if (evidenceFormInitialized) return;
    const form = document.getElementById('evidence-upload-form');
    const fileInput = document.getElementById('ev-file-input');
    const fileMeta = document.getElementById('ev-file-meta');
    const descSel = document.getElementById('ev-description-select');
    const customWrap = document.getElementById('ev-custom-note-wrap');
    const customNote = document.getElementById('ev-custom-note');
    const statusEl = document.getElementById('ev-upload-status');
    if (!form || !fileInput || !descSel) return;
    evidenceFormInitialized = true;

    fileInput.addEventListener('change', () => {
      const f = fileInput.files && fileInput.files[0];
      if (!fileMeta) return;
      if (!f) {
        fileMeta.textContent = '';
        return;
      }
      const sizeTxt = f.size >= 1024 * 1024
        ? `${(f.size / (1024 * 1024)).toFixed(1)} MB`
        : `${Math.max(1, Math.round(f.size / 1024))} KB`;
      fileMeta.textContent = `Selected: ${f.name} (${sizeTxt})`;
    });

    descSel.addEventListener('change', () => {
      if (customWrap) {
        customWrap.style.display = descSel.value === 'Other Supporting Field Evidence' ? 'block' : 'none';
      }
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const file = fileInput.files && fileInput.files[0];
      if (!file) {
        if (statusEl) {
          statusEl.style.color = '#E62B34';
          statusEl.textContent = 'Please select a JPEG, PNG, PDF, or MP4 file before uploading.';
        }
        return;
      }
      const baseDesc = descSel.value;
      const note = String(customNote?.value || '').trim();
      const description = baseDesc === 'Other Supporting Field Evidence' && note
        ? `${baseDesc} — ${note}`
        : baseDesc;

      if (statusEl) {
        statusEl.style.color = '#526071';
        statusEl.textContent = 'Uploading & verifying SHA-256 custody hash...';
      }

      const fd = new FormData();
      fd.append('file', file);
      fd.append('description', description);
      fd.append('captured_at', new Date().toISOString());

      const res = await fetch('/api/v1/evidence', { method: 'POST', body: fd });
      if (res.ok) {
        const body = await res.json().catch(() => ({}));
        const sha = body?.data?.sha256_hash ? `${String(body.data.sha256_hash).slice(0, 16)}...` : '';
        fileInput.value = '';
        if (fileMeta) fileMeta.textContent = '';
        if (customNote) customNote.value = '';
        if (statusEl) {
          statusEl.style.color = '#267D3E';
          statusEl.textContent = `Evidence uploaded & SHA-256 verified (${sha})`;
        }
        await loadEvidence();
      } else {
        const err = await res.json().catch(() => ({}));
        if (statusEl) {
          statusEl.style.color = '#E62B34';
          statusEl.textContent = err.message || 'Evidence upload failed.';
        }
      }
    });
  }

  async function loadEvidence() {
    initEvidenceUploadForm();
    const res = await fetch('/api/v1/evidence');
    const wrap = document.getElementById('evidence-table-wrap');
    if (!res.ok) { wrap.textContent = 'Access restricted.'; return; }
    const rows = (await res.json()).data || [];
    wrap.innerHTML = rows.length ? `<table class="apc-table"><thead><tr><th>Filename</th><th>Description</th><th>SHA-256</th><th>Uploader</th><th>LGA</th></tr></thead><tbody>` +
      rows.map((r) => `<tr><td>${esc(r.original_filename)}</td><td>${esc(r.description || 'Field evidence')}</td><td><code>${esc(r.sha256_hash.slice(0, 16))}...</code></td><td>${esc(r.uploader_name)}</td><td>${esc(r.lga_name)}</td></tr>`).join('') + '</tbody></table>' : '<p>No evidence uploads yet.</p>';
  }

  let resultsFormInitialized = false;

  function formatNumericInputValue(raw) {
    const digits = String(raw || '').replace(/[^0-9]/g, '');
    if (!digits) return '';
    const normalized = digits.length > 1 ? digits.replace(/^0+(?=\d)/, '') : digits;
    return normalized.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  }

  function parseNumericInputValue(raw) {
    const digits = String(raw || '').replace(/[^0-9]/g, '');
    return digits ? Number(digits) : 0;
  }

  function bindCommaNumericInput(el) {
    if (!el) return;
    if (el.value) el.value = formatNumericInputValue(el.value);
    el.addEventListener('input', () => {
      const raw = el.value;
      const selEnd = typeof el.selectionEnd === 'number' ? el.selectionEnd : raw.length;
      const digitsRight = raw.slice(selEnd).replace(/[^0-9]/g, '').length;
      const formatted = formatNumericInputValue(raw);
      el.value = formatted;
      if (typeof el.setSelectionRange === 'function') {
        let pos = formatted.length;
        if (digitsRight > 0) {
          let seen = 0;
          for (let i = formatted.length - 1; i >= 0; i -= 1) {
            if (formatted[i] >= '0' && formatted[i] <= '9') {
              seen += 1;
              if (seen === digitsRight) {
                pos = i;
                break;
              }
            }
          }
        }
        el.setSelectionRange(pos, pos);
      }
    });
  }

  async function initResultsEntryForm() {
    if (resultsFormInitialized) return;
    const lgaSel = document.getElementById('res-lga-select');
    const puSel = document.getElementById('res-pu-select');
    const form = document.getElementById('res-submit-form');
    const statusEl = document.getElementById('res-submit-status');
    if (!lgaSel || !puSel || !form) return;
    resultsFormInitialized = true;

    ['res-accredited', 'res-apc', 'res-pdp', 'res-adc', 'res-ndc', 'res-nnpp', 'res-apm', 'res-accord']
      .forEach((id) => bindCommaNumericInput(document.getElementById(id)));

    async function loadPusForLga(lgaId) {
      const qs = lgaId ? `?lga_id=${encodeURIComponent(lgaId)}` : '';
      const r = await fetch(`/api/v1/geography/polling-units${qs}`);
      if (!r.ok) return;
      const pus = (await r.json()).data || [];
      puSel.innerHTML = pus.slice(0, 120).map((p) => `<option value="${p.id}">${esc(p.name)} (${esc(p.code)})</option>`).join('');
    }

    const lgaRes = await fetch('/api/v1/geography/lgas');
    if (lgaRes.ok) {
      const lgas = (await lgaRes.json()).data || [];
      lgaSel.innerHTML = lgas.map((l) => `<option value="${l.id}">${esc(l.name)}</option>`).join('');
      if (lgas[0]) await loadPusForLga(lgas[0].id);
    }

    lgaSel.addEventListener('change', () => loadPusForLga(lgaSel.value));

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (statusEl) statusEl.textContent = 'Submitting tally...';
      const apc = parseNumericInputValue(document.getElementById('res-apc').value);
      const pdp = parseNumericInputValue(document.getElementById('res-pdp').value);
      const adc = parseNumericInputValue(document.getElementById('res-adc').value);
      const ndc = parseNumericInputValue(document.getElementById('res-ndc').value);
      const nnpp = parseNumericInputValue(document.getElementById('res-nnpp').value);
      const apm = parseNumericInputValue(document.getElementById('res-apm').value);
      const accord = parseNumericInputValue(document.getElementById('res-accord').value);
      const total = apc + pdp + adc + ndc + nnpp + apm + accord;
      const res = await fetch('/api/v1/result-documents', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          polling_unit_id: Number(puSel.value),
          election_type: document.getElementById('res-election-type').value,
          accredited_voters_observed: parseNumericInputValue(document.getElementById('res-accredited').value),
          total_valid_votes_observed: total,
          party_tallies: { APC: apc, PDP: pdp, ADC: adc, NDC: ndc, NNPP: nnpp, APM: apm, ACCORD: accord },
        }),
      });
      if (res.ok) {
        if (statusEl) {
          statusEl.style.color = '#267D3E';
          statusEl.textContent = `Tally saved (${total.toLocaleString('en-US')} valid votes) — Landing Page (/) digital vote counters updated live!`;
        }
        await loadResults();
      } else {
        const d = await res.json().catch(() => ({}));
        if (statusEl) {
          statusEl.style.color = '#E62B34';
          statusEl.textContent = d.message || 'Unable to submit tally.';
        }
      }
    });
  }

  async function loadResults() {
    initResultsEntryForm();
    const res = await fetch('/api/v1/result-documents');
    const wrap = document.getElementById('results-table-wrap');
    if (!res.ok) { wrap.textContent = 'Access restricted.'; return; }
    const rows = (await res.json()).data || [];
    wrap.innerHTML = rows.length ? `<table class="apc-table"><thead><tr><th>Polling Unit</th><th>Type</th><th>Votes</th><th>Discrepancy</th></tr></thead><tbody>` +
      rows.map((r) => `<tr><td>${esc(r.pu_name)} (${esc(r.pu_code)})</td><td>${esc(r.election_type)}</td><td>${Number(r.total_valid_votes_observed || 0).toLocaleString('en-US')}</td><td>${r.discrepancy_flag ? '<span class="apc-pill apc-pill-red">Discrepancy Flagged</span>' : 'Aligned'}</td></tr>`).join('') + '</tbody></table>' : '<p>No result submissions yet.</p>';
  }

  async function loadObservers() {
    const res = await fetch('/api/v1/observers');
    const wrap = document.getElementById('observers-table-wrap');
    if (!res.ok) { wrap.textContent = 'Access restricted.'; return; }
    const rows = (await res.json()).data || [];
    wrap.innerHTML = `<table class="apc-table"><thead><tr><th>Code</th><th>Name</th><th>LGA</th><th>Ward</th><th>Status</th></tr></thead><tbody>` +
      rows.map((r) => `<tr><td><strong>${esc(r.observer_code)}</strong></td><td>${esc(r.name)}</td><td>${esc(r.lga_name)}</td><td>${esc(r.ward_name || '-')}</td><td>${esc(r.operational_status)}</td></tr>`).join('') + '</tbody></table>';
  }

  async function loadAudit() {
    const res = await fetch('/api/v1/audit-logs');
    const wrap = document.getElementById('audit-table-wrap');
    if (!res.ok) { wrap.textContent = 'Audit Ledger restricted to Security Admin / Auditor / Legal / State Director.'; return; }
    const rows = (await res.json()).data || [];
    wrap.innerHTML = `<table class="apc-table"><thead><tr><th>Action</th><th>Actor</th><th>Hash</th><th>Timestamp</th></tr></thead><tbody>` +
      rows.map((r) => `<tr><td><strong>${esc(r.action)}</strong></td><td>${esc(r.actor_name || 'System')}</td><td><code>${esc(r.entry_hash.slice(0, 16))}...</code></td><td>${esc(r.created_at)}</td></tr>`).join('') + '</tbody></table>';
  }

  document.querySelectorAll('.cr-nav-btn').forEach((btn) => {
    btn.addEventListener('click', () => switchTab(btn.getAttribute('data-tab')));
  });

  document.getElementById('refresh-dash-btn')?.addEventListener('click', loadDashboard);
  document.getElementById('sos-reload-btn')?.addEventListener('click', loadSosTable);
  document.getElementById('demo-sos-trigger-btn')?.addEventListener('click', async () => {
    const res = await fetch('/api/v1/emergency-alerts', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        emergency_type: 'ballot_box_snatching',
        description: 'Demo Presentation SOS: Unauthorised persons attempting to disrupt polling unit gate in Dutse.',
        location_consent_granted: true,
        latitude: 11.7562,
        longitude: 9.3389,
      }),
    });
    if (res.ok) {
      await loadSosTable();
      await window.EmoraAlarmMonitor.pollActiveAlerts();
    }
  });
  document.getElementById('verify-audit-btn')?.addEventListener('click', async () => {
    const res = await fetch('/api/v1/audit-logs/verify-chain', { method: 'POST' });
    const d = (await res.json()).data;
    document.getElementById('audit-verify-status').textContent = d.valid
      ? `SHA-256 Chain VERIFIED CLEANLY (${d.checked} entries checked).`
      : `TAMPER DETECTED at entry #${d.broken_id}`;
  });

  async function runCsvImport(dryRun) {
    const res = await fetch('/api/v1/geography/import-csv', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ csv: document.getElementById('csv-import-box').value, dry_run: dryRun }),
    });
    const d = (await res.json()).data || {};
    document.getElementById('csv-import-status').textContent = `Valid rows: ${d.valid_rows || 0}, Imported PUs: ${d.imported_polling_units || 0}${(d.errors || []).length ? ' | Errors: ' + d.errors.join('; ') : ''}`;
  }
  document.getElementById('csv-dryrun-btn')?.addEventListener('click', () => runCsvImport(true));
  document.getElementById('csv-commit-btn')?.addEventListener('click', () => runCsvImport(false));

  async function boot() {
    const res = await fetch('/api/v1/auth/me', { headers: { Accept: 'application/json' } });
    if (!res.ok) {
      loginSec.style.display = 'block';
      workspaceEl.style.display = 'none';
      logoutBtn.style.display = 'none';
      alarmDock.style.display = 'none';
      return;
    }
    const u = (await res.json()).data;
    if (!u.can_access_admin) {
      loginSec.style.display = 'block';
      document.getElementById('admin-login-err').textContent = 'Field observers should use the Emergency SOS (/emergency) and Agents Forum (/forum) portals.';
      document.getElementById('admin-login-err').style.display = 'block';
      return;
    }
    currentUser = u;
    roleSub.textContent = `${u.name} (${u.role.replace(/_/g, ' ').toUpperCase()})`;
    loginSec.style.display = 'none';
    workspaceEl.style.display = 'grid';
    logoutBtn.style.display = 'inline-flex';
    alarmDock.style.display = 'flex';

    window.EmoraAlarmMonitor.start(u, (active) => {
      const badge = document.getElementById('nav-sos-badge');
      if (badge) {
        badge.style.display = active.length > 0 ? 'inline-flex' : 'none';
        badge.textContent = String(active.length);
      }
    });

    floatingForum = window.EmoraForumWidget.mountFloating({
      bottomOffset: '74px',
      allowGuestLogin: false,
    });

    if (location.pathname.includes('gis-operational-map')) switchTab('gis');
    else if (location.pathname.includes('polling-agents-forum')) {
      switchTab('dashboard');
      floatingForum.open();
    } else switchTab('dashboard');
  }

  document.getElementById('admin-login-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const err = document.getElementById('admin-login-err');
    err.style.display = 'none';
    const res = await fetch('/api/v1/auth/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        email: document.getElementById('admin-email').value,
        password: document.getElementById('admin-password').value,
      }),
    });
    if (!res.ok) {
      const d = await res.json().catch(() => ({}));
      err.textContent = d.message || 'Sign-in failed.';
      err.style.display = 'block';
      return;
    }
    boot();
  });

  logoutBtn.addEventListener('click', async () => {
    window.EmoraAlarmMonitor.stop();
    if (floatingForum) {
      floatingForum.destroy();
      floatingForum = null;
    }
    await fetch('/api/v1/auth/logout', { method: 'POST' });
    location.reload();
  });

  boot();
})();
