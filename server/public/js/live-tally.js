(function () {
  const clockEl = document.getElementById('tally-wat-clock');
  const syncCountdownEl = document.getElementById('tally-sync-countdown');
  const lastUpdatedEl = document.getElementById('tally-last-updated');
  const coveragePillEl = document.getElementById('tally-coverage-pill');
  const partyGridEl = document.getElementById('tally-party-grid');
  const macroGridEl = document.getElementById('tally-macro-grid');
  const lgaBodyEl = document.getElementById('tally-lga-body');
  const feedEl = document.getElementById('tally-recent-feed');
  const lgaSearchEl = document.getElementById('tally-lga-search');

  if (!partyGridEl) return;

  let currentElectionType = 'all';
  let lastPartyVotes = {};
  let activeDeltas = {};
  let lastTopFeedId = 0;
  let lastPayload = null;
  let eventSource = null;
  let countdown = 4;

  function esc(v) {
    return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function formatWatClock() {
    try {
      return `${new Intl.DateTimeFormat('en-NG', {
        timeZone: 'Africa/Lagos',
        hour12: false,
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
      }).format(new Date())} WAT`;
    } catch (_) {
      return `${new Date().toISOString().slice(11, 19)} WAT`;
    }
  }

  function renderFlipDigits(value, prevValue) {
    const formatted = Math.max(0, Number(value || 0)).toLocaleString('en-US');
    const prevFormatted = prevValue != null ? Math.max(0, Number(prevValue || 0)).toLocaleString('en-US') : formatted;

    // Pad prevFormatted on left for char comparison
    const maxLen = formatted.length;
    const prevPadded = prevFormatted.padStart(maxLen, ' ');

    return formatted.split('').map((ch, idx) => {
      if (ch === ',') {
        return '<span class="emora-digit-sep">,</span>';
      }
      const changed = prevValue != null && prevPadded[idx] !== ch;
      return `<span class="emora-digit-tile${changed ? ' flip' : ''}">${ch}</span>`;
    }).join('');
  }

  function renderParties(parties) {
    const now = Date.now();
    partyGridEl.innerHTML = (parties || []).map((p) => {
      const prev = lastPartyVotes[p.code];
      const diff = prev != null && p.votes > prev ? p.votes - prev : 0;
      if (diff > 0) {
        activeDeltas[p.code] = { delta: diff, until: now + 7000 };
      }
      const deltaInfo = activeDeltas[p.code] && activeDeltas[p.code].until > now
        ? `<span class="emora-delta-pop">+${activeDeltas[p.code].delta.toLocaleString()} NEW</span>`
        : '';
      const leadTag = p.is_leading
        ? `<span class="apc-pill apc-pill-green" style="font-size:10px;padding:2px 8px;">LEADING${p.lead_margin > 0 ? ` (+${p.lead_margin.toLocaleString()})` : ''}</span>`
        : '';

      const logoHtml = p.logo
        ? `<img src="${esc(p.logo)}" alt="${esc(p.code)}" style="width:28px;height:25px;border-radius:6px;object-fit:cover;border:1px solid rgba(255,255,255,0.2);" />`
        : `<span style="width:12px;height:12px;border-radius:999px;background:${p.color};display:inline-block;"></span>`;

      return `
        <div class="emora-party-card${p.is_leading ? ' is-leading' : ''}" data-party="${esc(p.code)}" style="border-top:4px solid ${p.color};">
          <div class="emora-party-header">
            <div style="display:flex;align-items:center;gap:8px;min-width:0;">
              ${logoHtml}
              <div style="min-width:0;">
                <div class="emora-party-code">${esc(p.code)}</div>
                <div class="emora-party-name">${esc(p.name)}</div>
              </div>
            </div>
            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;">
              ${leadTag}
              ${deltaInfo}
            </div>
          </div>

          <div class="emora-flip-digits" aria-label="${esc(p.code)} votes: ${p.votes}">
            ${renderFlipDigits(p.votes, prev)}
          </div>

          <div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;color:#CBD5E1;font-weight:700;">
            <span>Observed Share</span>
            <span style="color:#FFFFFF;font-weight:900;">${p.share_pct}%</span>
          </div>
          <div class="emora-share-track">
            <div class="emora-share-fill" style="width:${Math.min(100, Math.max(0, p.share_pct))}%;background:${p.color};"></div>
          </div>
        </div>
      `;
    }).join('');

    (parties || []).forEach((p) => {
      lastPartyVotes[p.code] = p.votes;
    });
  }

  function renderMacro(t) {
    if (!macroGridEl || !t) return;
    macroGridEl.innerHTML = `
      <div class="emora-macro-card">
        <div class="emora-macro-label">Total Valid Votes Observed</div>
        <div class="emora-macro-val" style="color:#6EE7B7;">${Number(t.valid_votes || 0).toLocaleString()}</div>
      </div>
      <div class="emora-macro-card">
        <div class="emora-macro-label">Accredited Voters (Turnout ${t.turnout_pct || 0}%)</div>
        <div class="emora-macro-val" style="color:#5DC4E7;">${Number(t.accredited_voters || 0).toLocaleString()}</div>
      </div>
      <div class="emora-macro-card">
        <div class="emora-macro-label">Polling Units Reported (${t.coverage_pct || 0}%)</div>
        <div class="emora-macro-val">${Number(t.polling_units_reported || 0).toLocaleString()} <span style="font-size:13px;color:#94A3B8;font-weight:600;">/ ${Number(t.total_polling_units || 4509).toLocaleString()}</span></div>
      </div>
      <div class="emora-macro-card">
        <div class="emora-macro-label">Jigawa LGAs Reporting</div>
        <div class="emora-macro-val">${Number(t.lgas_reporting || 0)} <span style="font-size:13px;color:#94A3B8;font-weight:600;">/ ${Number(t.total_lgas || 27)}</span>${t.discrepancy_units > 0 ? ` <span style="font-size:11px;color:#FCA5A5;">&bull; ${t.discrepancy_units} flagged</span>` : ''}</div>
      </div>
    `;
    if (coveragePillEl) {
      coveragePillEl.textContent = `${t.polling_units_reported.toLocaleString()} / ${t.total_polling_units.toLocaleString()} Polling Units Reporting • ${t.lgas_reporting} / ${t.total_lgas} LGAs`;
    }
  }

  function renderLgaTable(rows) {
    if (!lgaBodyEl) return;
    const term = String(lgaSearchEl?.value || '').trim().toLowerCase();
    const filtered = term ? (rows || []).filter((r) => r.lga_name.toLowerCase().includes(term)) : (rows || []);
    lgaBodyEl.innerHTML = filtered.map((r) => `
      <tr>
        <td><strong>${esc(r.lga_name)}</strong></td>
        <td>${r.polling_units_reported} / ${r.total_polling_units}</td>
        <td style="color:#6EE7B7;font-weight:800;">${Number(r.parties?.APC || 0).toLocaleString()}</td>
        <td style="color:#FCA5A5;">${Number(r.parties?.PDP || 0).toLocaleString()}</td>
        <td style="color:#34D399;">${Number(r.parties?.ADC || 0).toLocaleString()}</td>
        <td style="color:#C4B5FD;">${Number(r.parties?.NDC || 0).toLocaleString()}</td>
        <td style="color:#7DD3FC;">${Number(r.parties?.NNPP || 0).toLocaleString()}</td>
        <td style="color:#FCD34D;">${Number(r.parties?.APM || 0).toLocaleString()}</td>
        <td style="color:#F9A8D4;">${Number(r.parties?.ACCORD || 0).toLocaleString()}</td>
        <td><strong>${Number(r.valid_votes || 0).toLocaleString()}</strong></td>
      </tr>
    `).join('');
  }

  function renderFeed(feed) {
    if (!feedEl) return;
    if (!Array.isArray(feed) || feed.length === 0) {
      feedEl.innerHTML = '<div style="font-size:12.5px;color:#94A3B8;padding:12px 0;">Waiting for incoming Form EC8A polling unit submissions...</div>';
      return;
    }
    const maxId = Number(feed[0]?.id || 0);
    const hasNew = lastTopFeedId > 0 && maxId > lastTopFeedId;

    feedEl.innerHTML = feed.map((item, idx) => {
      const p = item.parties || {};
      const isNew = hasNew && idx === 0;
      return `
        <div class="emora-feed-item${isNew ? ' is-new' : ''}">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:3px;">
            <strong style="font-size:12.5px;color:#FFFFFF;">${esc(item.pu_name)}</strong>
            <span class="apc-pill ${item.discrepancy_flag ? 'apc-pill-red' : 'apc-pill-green'}" style="font-size:9.5px;padding:2px 7px;">
              ${item.discrepancy_flag ? 'FLAGGED REVIEW' : esc(String(item.election_type || '').toUpperCase())}
            </span>
          </div>
          <div style="font-size:11px;color:#94A3B8;margin-bottom:4px;">${esc(item.lga_name)} LGA &bull; ${esc(item.ward_name)} (${esc(item.pu_code)})</div>
          <div style="display:flex;flex-wrap:wrap;gap:8px;font-size:11px;font-weight:700;">
            <span style="color:#6EE7B7;">APC: ${Number(p.APC || 0).toLocaleString()}</span>
            <span style="color:#FCA5A5;">PDP: ${Number(p.PDP || 0).toLocaleString()}</span>
            <span style="color:#34D399;">ADC: ${Number(p.ADC || 0).toLocaleString()}</span>
            <span style="color:#C4B5FD;">NDC: ${Number(p.NDC || 0).toLocaleString()}</span>
            <span style="color:#7DD3FC;">NNPP: ${Number(p.NNPP || 0).toLocaleString()}</span>
            <span style="color:#FCD34D;">APM: ${Number(p.APM || 0).toLocaleString()}</span>
            <span style="color:#F9A8D4;">ACCORD: ${Number(p.ACCORD || 0).toLocaleString()}</span>
            <span style="margin-left:auto;color:#FFFFFF;">Valid: ${Number(item.total_valid_votes || 0).toLocaleString()}</span>
          </div>
        </div>
      `;
    }).join('');
    lastTopFeedId = maxId;
  }

  function applyTallyPayload(data) {
    if (!data) return;
    lastPayload = data;
    renderParties(data.parties);
    renderMacro(data.totals);
    renderLgaTable(data.lga_breakdown);
    renderFeed(data.recent_feed);
    if (lastUpdatedEl) {
      lastUpdatedEl.textContent = `Updated ${data.server_time_wat || formatWatClock()}`;
    }
    countdown = 4;
  }

  async function fetchSnapshot() {
    try {
      const qs = new URLSearchParams({ election_type: currentElectionType });
      const res = await fetch(`/api/v1/public/live-tally?${qs}`, { headers: { Accept: 'application/json' } });
      if (!res.ok) return;
      const body = await res.json();
      applyTallyPayload(body.data);
    } catch (_) {}
  }

  function connectStream() {
    if (eventSource) {
      eventSource.close();
      eventSource = null;
    }
    if (typeof EventSource === 'undefined') return;
    const qs = new URLSearchParams({ election_type: currentElectionType });
    eventSource = new EventSource(`/api/v1/public/live-tally/stream?${qs}`);
    eventSource.addEventListener('tally', (ev) => {
      try {
        const data = JSON.parse(ev.data);
        applyTallyPayload(data);
      } catch (_) {}
    });
  }

  document.querySelectorAll('[data-etype]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-etype]').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      currentElectionType = btn.getAttribute('data-etype') || 'all';
      lastPartyVotes = {};
      fetchSnapshot();
      connectStream();
    });
  });

  lgaSearchEl?.addEventListener('input', () => {
    if (lastPayload?.lga_breakdown) renderLgaTable(lastPayload.lga_breakdown);
  });

  if (clockEl) clockEl.textContent = formatWatClock();
  window.setInterval(() => {
    if (clockEl) clockEl.textContent = formatWatClock();
    countdown -= 1;
    if (countdown <= 0) {
      countdown = 4;
      fetchSnapshot();
    }
    if (syncCountdownEl) {
      syncCountdownEl.textContent = `Live Stream Active • Auto-sync in ${countdown}s`;
    }
  }, 1000);

  fetchSnapshot();
  connectStream();
})();
