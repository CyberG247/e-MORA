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
  const simToggleEl = document.getElementById('tally-sim-toggle');

  if (!partyGridEl) return;

  const SIM_RACES = ['presidential', 'governorship', 'senatorial', 'house_of_reps', 'state_assembly'];
  const LIVE_TICK_RULES = [
    { code: 'APC', everySec: 4, amount: 7 },
    { code: 'PDP', everySec: 10, amount: 2 },
    { code: 'ADC', everySec: 12, amount: 2 },
    { code: 'NDC', everySec: 12, amount: 2 },
    { code: 'NNPP', everySec: 14, amount: 2 },
    { code: 'APM', everySec: 16, amount: 2 },
    { code: 'ACCORD', everySec: 18, amount: 2 },
  ];

  let currentElectionType = 'all';
  let lastPartyVotes = {};
  let activeDeltas = {};
  let lastTopFeedId = 0;
  let lastPayload = null;
  let serverBasePayload = null;
  let modalServerPayload = null;
  let eventSource = null;
  let countdown = 4;

  let simRunning = true;
  let simElapsedSec = 0;
  let simTickSeq = 0;
  let simVotesByParty = {};
  let simVotesByRaceAndParty = {};
  let simVotesByLgaAndParty = {};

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
        <div class="emora-party-card${p.is_leading ? ' is-leading' : ''}" data-party="${esc(p.code)}" role="button" tabindex="0" aria-label="View full election details for ${esc(p.name)}" style="border-top:4px solid ${p.color};">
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
          <div class="emora-card-cta">
            <span>Presidential &bull; Governorship &bull; 27 LGAs</span>
            <span>Full Details &rarr;</span>
          </div>
        </div>
      `;
    }).join('');

    partyGridEl.querySelectorAll('.emora-party-card[data-party]').forEach((card) => {
      const code = card.getAttribute('data-party');
      card.addEventListener('click', () => openPartyModal(code));
      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          openPartyModal(code);
        }
      });
    });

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

  // --- Full Election Details Modal (All 5 Races, 3 Senatorial Zones, 27 LGAs, PU Logs) ---
  const modalBackdropEl = document.getElementById('emora-party-detail-modal');
  const modalHeadEl = document.getElementById('modal-party-header-content');
  const modalBodyEl = document.getElementById('modal-party-body');
  const modalCloseBtn = document.getElementById('modal-party-close-btn');

  let modalPartyCode = null;
  let modalRaceFilter = 'all';
  let modalDetailsData = null;

  function closePartyModal() {
    modalPartyCode = null;
    if (modalBackdropEl) modalBackdropEl.classList.remove('open');
  }

  function renderModalLgaRows(rows) {
    const bodyEl = document.getElementById('modal-lga-tbody');
    const searchInput = document.getElementById('modal-lga-search');
    if (!bodyEl) return;
    const term = String(searchInput?.value || '').trim().toLowerCase();
    const list = term
      ? (rows || []).filter((r) => r.lga_name.toLowerCase().includes(term) || r.zone.toLowerCase().includes(term))
      : (rows || []);
    bodyEl.innerHTML = list.map((r) => {
      const marginTxt = r.total_valid_votes === 0
        ? '—'
        : r.is_leading
          ? `<span style="color:#6EE7B7;font-weight:800;">LEADING (+${r.margin_vs_top.toLocaleString()})</span>`
          : `<span style="color:#FCA5A5;">${r.margin_vs_top.toLocaleString()} (${esc(r.leading_party || '-')})</span>`;
      return `
        <tr>
          <td><strong>${esc(r.lga_name)}</strong></td>
          <td style="font-size:11px;color:#94A3B8;">${esc(r.zone.replace('Jigawa ', ''))}</td>
          <td>${r.polling_units_reported} / ${r.total_polling_units}</td>
          <td style="color:#FFFFFF;font-weight:900;">${Number(r.party_votes || 0).toLocaleString()}</td>
          <td>${r.share_pct}%</td>
          <td>${Number(r.total_valid_votes || 0).toLocaleString()}</td>
          <td>${marginTxt}</td>
        </tr>
      `;
    }).join('');
  }

  function getActiveLgaIds(payload) {
    const rows = payload?.lga_breakdown || [];
    const active = rows.filter((r) => Number(r.polling_units_reported || 0) > 0).map((r) => Number(r.lga_id));
    if (active.length) return active;
    return rows.length ? [Number(rows[0].lga_id)] : [1];
  }

  function addSimVote(code, amount) {
    const race = currentElectionType !== 'all'
      ? currentElectionType
      : SIM_RACES[simTickSeq % SIM_RACES.length];
    const activeLgas = getActiveLgaIds(serverBasePayload);
    const lgaId = activeLgas[simTickSeq % activeLgas.length];
    simTickSeq += 1;

    simVotesByParty[code] = (simVotesByParty[code] || 0) + amount;
    if (!simVotesByRaceAndParty[race]) simVotesByRaceAndParty[race] = {};
    simVotesByRaceAndParty[race][code] = (simVotesByRaceAndParty[race][code] || 0) + amount;

    const lgaKey = `${race}|${lgaId}`;
    if (!simVotesByLgaAndParty[lgaKey]) simVotesByLgaAndParty[lgaKey] = {};
    simVotesByLgaAndParty[lgaKey][code] = (simVotesByLgaAndParty[lgaKey][code] || 0) + amount;
  }

  function getSimDeltaForParty(code, electionType) {
    if (!electionType || electionType === 'all') {
      return Number(simVotesByParty[code] || 0);
    }
    return Number(simVotesByRaceAndParty[electionType]?.[code] || 0);
  }

  function getSimDeltaForLgaParty(lgaId, code, electionType) {
    if (!electionType || electionType === 'all') {
      return SIM_RACES.reduce(
        (sum, r) => sum + Number(simVotesByLgaAndParty[`${r}|${lgaId}`]?.[code] || 0),
        0
      );
    }
    return Number(simVotesByLgaAndParty[`${electionType}|${lgaId}`]?.[code] || 0);
  }

  function buildMergedPayload(base) {
    if (!base) return base;
    let addedValid = 0;
    const rawParties = (base.parties || []).map((p) => {
      const delta = getSimDeltaForParty(p.code, currentElectionType);
      addedValid += delta;
      return { ...p, votes: Number(p.votes || 0) + delta };
    });

    const baseValid = Number(base.totals?.valid_votes || 0);
    const totalValid = baseValid + addedValid;

    rawParties.sort((a, b) => (b.votes - a.votes) || a.code.localeCompare(b.code));
    const topVotes = rawParties[0]?.votes || 0;
    const secondVotes = rawParties[1]?.votes || 0;

    const parties = rawParties.map((p, idx) => ({
      ...p,
      share_pct: totalValid > 0 ? Number(((p.votes / totalValid) * 100).toFixed(1)) : 0,
      is_leading: idx === 0 && topVotes > 0,
      lead_margin: idx === 0 ? Math.max(0, p.votes - secondVotes) : 0,
    }));

    const accredited = Number(base.totals?.accredited_voters || 0);
    const totals = {
      ...(base.totals || {}),
      valid_votes: totalValid,
      turnout_pct: accredited > 0 ? Number(((totalValid / accredited) * 100).toFixed(1)) : 0,
    };

    const lga_breakdown = (base.lga_breakdown || []).map((row) => {
      const rowParties = { ...(row.parties || {}) };
      let rowAdded = 0;
      LIVE_TICK_RULES.forEach((rule) => {
        const d = getSimDeltaForLgaParty(row.lga_id, rule.code, currentElectionType);
        rowParties[rule.code] = Number(rowParties[rule.code] || 0) + d;
        rowAdded += d;
      });
      return {
        ...row,
        parties: rowParties,
        valid_votes: Number(row.valid_votes || 0) + rowAdded,
      };
    });

    return {
      ...base,
      parties,
      totals,
      lga_breakdown,
    };
  }

  function buildMergedModalData(base) {
    if (!base || !base.party) return base;
    const partyCode = base.party.code;
    const totalRaceDelta = LIVE_TICK_RULES.reduce(
      (s, rule) => s + getSimDeltaForParty(rule.code, modalRaceFilter),
      0
    );
    const partyDelta = getSimDeltaForParty(partyCode, modalRaceFilter);
    const mergedPartyVotes = Number(base.party.votes || 0) + partyDelta;
    const mergedValidVotes = Number(base.party.total_valid_votes || 0) + totalRaceDelta;
    const leaderDelta = base.party.leader_code
      ? getSimDeltaForParty(base.party.leader_code, modalRaceFilter)
      : 0;
    const nextMargin = base.party.is_leading
      ? Number(base.party.margin_vs_top || 0) + partyDelta
      : Number(base.party.margin_vs_top || 0) + (partyDelta - leaderDelta);

    const by_election_type = (base.by_election_type || []).map((r) => {
      const rPartyDelta = getSimDeltaForParty(partyCode, r.election_type);
      const rValidDelta = LIVE_TICK_RULES.reduce(
        (s, rule) => s + getSimDeltaForParty(rule.code, r.election_type),
        0
      );
      const rLeaderDelta = r.leader_code ? getSimDeltaForParty(r.leader_code, r.election_type) : 0;
      const pv = Number(r.party_votes || 0) + rPartyDelta;
      const tv = Number(r.total_valid_votes || 0) + rValidDelta;
      return {
        ...r,
        party_votes: pv,
        total_valid_votes: tv,
        share_pct: tv > 0 ? Number(((pv / tv) * 100).toFixed(1)) : 0,
        margin_vs_top: r.is_leading
          ? Number(r.margin_vs_top || 0) + rPartyDelta
          : Number(r.margin_vs_top || 0) + (rPartyDelta - rLeaderDelta),
      };
    });

    const lgaZoneDeltas = {};
    const lga_breakdown = (base.lga_breakdown || []).map((row) => {
      const pLgaDelta = getSimDeltaForLgaParty(row.lga_id, partyCode, modalRaceFilter);
      const totLgaDelta = LIVE_TICK_RULES.reduce(
        (s, rule) => s + getSimDeltaForLgaParty(row.lga_id, rule.code, modalRaceFilter),
        0
      );
      if (!lgaZoneDeltas[row.zone]) lgaZoneDeltas[row.zone] = { party: 0, total: 0 };
      lgaZoneDeltas[row.zone].party += pLgaDelta;
      lgaZoneDeltas[row.zone].total += totLgaDelta;

      const pv = Number(row.party_votes || 0) + pLgaDelta;
      const tv = Number(row.total_valid_votes || 0) + totLgaDelta;
      const lgaLeaderDelta = row.leading_party
        ? getSimDeltaForLgaParty(row.lga_id, row.leading_party, modalRaceFilter)
        : 0;
      return {
        ...row,
        party_votes: pv,
        total_valid_votes: tv,
        share_pct: tv > 0 ? Number(((pv / tv) * 100).toFixed(1)) : 0,
        margin_vs_top: row.is_leading
          ? Number(row.margin_vs_top || 0) + pLgaDelta
          : Number(row.margin_vs_top || 0) + (pLgaDelta - lgaLeaderDelta),
      };
    });

    const senatorial_zones = (base.senatorial_zones || []).map((z) => {
      const zd = lgaZoneDeltas[z.zone] || { party: 0, total: 0 };
      const pv = Number(z.party_votes || 0) + zd.party;
      const tv = Number(z.total_valid_votes || 0) + zd.total;
      return {
        ...z,
        party_votes: pv,
        total_valid_votes: tv,
        share_pct: tv > 0 ? Number(((pv / tv) * 100).toFixed(1)) : 0,
      };
    });

    return {
      ...base,
      party: {
        ...base.party,
        votes: mergedPartyVotes,
        total_valid_votes: mergedValidVotes,
        share_pct: mergedValidVotes > 0 ? Number(((mergedPartyVotes / mergedValidVotes) * 100).toFixed(1)) : 0,
        margin_vs_top: nextMargin,
      },
      by_election_type,
      senatorial_zones,
      lga_breakdown,
    };
  }

  function renderPartyModal(d) {
    if (!d || !modalHeadEl || !modalBodyEl) return;
    const prevSearchVal = document.getElementById('modal-lga-search')?.value || '';
    modalDetailsData = d;
    const p = d.party;
    const logoHtml = p.logo
      ? `<img src="${esc(p.logo)}" alt="${esc(p.code)}" style="width:42px;height:38px;border-radius:10px;object-fit:cover;border:1px solid rgba(255,255,255,0.22);" />`
      : `<span style="width:16px;height:16px;border-radius:999px;background:${p.color};display:inline-block;"></span>`;

    const activeRaceLabel = modalRaceFilter === 'all'
      ? 'All 5 Election Races Combined'
      : (d.by_election_type.find((r) => r.election_type === modalRaceFilter)?.label || modalRaceFilter) + ' Election';

    const statusBadge = p.is_leading
      ? `<span class="apc-pill apc-pill-green">RANK #1 &bull; LEADING (+${Number(p.margin_vs_top || 0).toLocaleString()})</span>`
      : `<span class="apc-pill apc-pill-blue">RANK #${p.rank} &bull; ${Number(p.margin_vs_top || 0).toLocaleString()} behind ${esc(p.leader_code || '')}</span>`;

    modalHeadEl.innerHTML = `
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        ${logoHtml}
        <div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <span class="emora-party-modal-title">${esc(p.code)} — ${esc(p.name)}</span>
            ${statusBadge}
          </div>
          <div class="emora-editorial" style="font-size:12px;color:#CBD5E1;margin-top:3px;">
            Viewing: <strong style="color:#5DC4E7;">${esc(activeRaceLabel)}</strong> &bull;
            <span class="emora-data-num">${Number(p.votes || 0).toLocaleString()}</span> votes (<strong>${p.share_pct}%</strong> of <span class="emora-data-num">${Number(p.total_valid_votes || 0).toLocaleString()}</span> valid) &bull;
            Leading in <strong>${p.lgas_led} / ${p.total_lgas}</strong> LGAs &bull;
            Turnout <strong>${p.turnout_pct}%</strong> &bull;
            <span style="color:#FCA5A5;">Non-Official Internal Tally</span>
          </div>
        </div>
      </div>
    `;

    const allRacesSelected = modalRaceFilter === 'all';
    const allVotesGrand = d.by_election_type.reduce((acc, r) => acc + Number(r.party_votes || 0), 0);
    const allValidGrand = d.by_election_type.reduce((acc, r) => acc + Number(r.total_valid_votes || 0), 0);
    const allShareGrand = allValidGrand > 0 ? Number(((allVotesGrand / allValidGrand) * 100).toFixed(1)) : 0;

    modalBodyEl.innerHTML = `
      <div>
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
          <h3 style="margin:0;font-size:14px;font-weight:800;color:#FFFFFF;text-transform:uppercase;letter-spacing:0.4px;">1. Performance Across All Election Races (Click Any Election to Filter Below)</h3>
          <button type="button" class="emora-etype-btn${allRacesSelected ? ' active' : ''}" data-modal-race="all">All 5 Races (${allVotesGrand.toLocaleString()} | ${allShareGrand}%)</button>
        </div>
        <div class="emora-race-grid">
          ${d.by_election_type.map((r) => `
            <button type="button" class="emora-race-card${modalRaceFilter === r.election_type ? ' active' : ''}" data-modal-race="${esc(r.election_type)}">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:4px;">
                <strong style="font-size:13px;color:#FFFFFF;">${esc(r.label)}</strong>
                <span class="apc-pill ${r.is_leading ? 'apc-pill-green' : 'apc-pill-blue'}" style="font-size:9.5px;padding:2px 6px;">${r.is_leading ? 'LEADING' : `#${r.rank}`}</span>
              </div>
              <div class="emora-editorial" style="font-size:10.5px;color:#94A3B8;margin-bottom:6px;">${esc(r.scope)}</div>
              <div class="emora-data-num" style="font-size:20px;font-weight:900;color:#6EE7B7;font-variant-numeric:tabular-nums;">${Number(r.party_votes || 0).toLocaleString()}</div>
              <div style="font-size:11px;color:#CBD5E1;margin-top:2px;">
                Share: <strong>${r.share_pct}%</strong> of ${Number(r.total_valid_votes || 0).toLocaleString()} &bull; LGAs Led: <strong>${r.lgas_led}</strong>
              </div>
              <div style="font-size:10.5px;color:${r.is_leading ? '#86EFAC' : '#FCA5A5'};margin-top:2px;">
                ${r.is_leading ? `Margin: +${Number(r.margin_vs_top || 0).toLocaleString()}` : `Margin: ${Number(r.margin_vs_top || 0).toLocaleString()} vs ${esc(r.leader_code || '')}`}
              </div>
            </button>
          `).join('')}
        </div>
      </div>

      <div>
        <h3 style="margin:0 0 10px;font-size:14px;font-weight:800;color:#FFFFFF;text-transform:uppercase;letter-spacing:0.4px;">2. Jigawa Senatorial Zones Breakdown (${esc(activeRaceLabel)})</h3>
        <div class="emora-zone-grid">
          ${d.senatorial_zones.map((z) => `
            <div class="emora-zone-card">
              <div class="emora-display" style="font-size:13.5px;font-weight:800;color:#5DC4E7;margin-bottom:4px;">${esc(z.zone)}</div>
              <div class="emora-data-num" style="font-size:20px;font-weight:900;color:#FFFFFF;font-variant-numeric:tabular-nums;">${Number(z.party_votes || 0).toLocaleString()} <span style="font-size:12px;color:#86EFAC;">(${z.share_pct}%)</span></div>
              <div style="font-size:11.5px;color:#CBD5E1;margin-top:4px;">
                LGAs Reporting: <strong>${z.lgas_reporting} / ${z.total_lgas}</strong> &bull; LGAs Led: <strong>${z.lgas_led}</strong>
              </div>
            </div>
          `).join('')}
        </div>
      </div>

      <div class="emora-deck-panel" style="padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
          <h3 style="margin:0;font-size:14px;font-weight:800;color:#FFFFFF;text-transform:uppercase;letter-spacing:0.4px;">3. All 27 Jigawa LGAs — ${esc(p.code)} Performance (${esc(activeRaceLabel)})</h3>
          <input id="modal-lga-search" type="search" placeholder="Filter LGA or Zone..." style="background:rgba(255,255,255,0.09);border:1px solid rgba(255,255,255,0.2);border-radius:8px;color:#FFFFFF;padding:5px 10px;font-size:12px;outline:none;width:185px;" />
        </div>
        <div style="max-height:240px;overflow:auto;">
          <table class="emora-dark-table">
            <thead>
              <tr>
                <th>LGA</th>
                <th>Zone</th>
                <th>PUs</th>
                <th style="color:#6EE7B7;">${esc(p.code)} Votes</th>
                <th>Share</th>
                <th>Valid Total</th>
                <th>LGA Standing / Margin</th>
              </tr>
            </thead>
            <tbody id="modal-lga-tbody"></tbody>
          </table>
        </div>
      </div>

      <div class="emora-deck-panel" style="padding:14px;">
        <h3 style="margin:0 0 10px;font-size:14px;font-weight:800;color:#FFFFFF;text-transform:uppercase;letter-spacing:0.4px;">4. Polling Unit Form EC8A Records (${esc(activeRaceLabel)})</h3>
        <div style="max-height:220px;overflow-y:auto;display:grid;gap:8px;">
          ${(d.recent_units || []).length
            ? d.recent_units.map((u) => `
              <div class="emora-feed-item" style="margin-bottom:0;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                  <strong style="font-size:12.5px;color:#FFFFFF;">${esc(u.pu_name)} (${esc(u.pu_code)})</strong>
                  <div style="display:flex;gap:6px;align-items:center;">
                    <span class="apc-pill apc-pill-blue" style="font-size:9.5px;padding:2px 7px;">${esc(u.election_label)}</span>
                    ${u.discrepancy_flag ? '<span class="apc-pill apc-pill-red" style="font-size:9.5px;padding:2px 7px;">FLAGGED</span>' : ''}
                  </div>
                </div>
                <div style="font-size:11px;color:#94A3B8;margin:2px 0 4px;">${esc(u.lga_name)} LGA &bull; ${esc(u.ward_name)} &bull; Accredited: ${u.accredited_voters.toLocaleString()} (${u.turnout_pct}% turnout)</div>
                <div style="font-size:12px;font-weight:800;color:#6EE7B7;">
                  ${esc(p.code)}: ${Number(u.party_votes || 0).toLocaleString()} (${u.party_share_pct}%)
                  <span style="color:#CBD5E1;font-weight:600;"> &bull; Valid Total: ${Number(u.total_valid_votes || 0).toLocaleString()}</span>
                </div>
              </div>
            `).join('')
            : '<div style="font-size:12.5px;color:#94A3B8;">No polling unit submissions recorded yet for this race filter.</div>'
          }
        </div>
      </div>
    `;

    const modalSearchEl = document.getElementById('modal-lga-search');
    if (modalSearchEl && prevSearchVal) {
      modalSearchEl.value = prevSearchVal;
    }
    renderModalLgaRows(d.lga_breakdown);
    modalSearchEl?.addEventListener('input', () => {
      if (modalDetailsData?.lga_breakdown) renderModalLgaRows(modalDetailsData.lga_breakdown);
    });
    modalBodyEl.querySelectorAll('[data-modal-race]').forEach((btn) => {
      btn.addEventListener('click', () => {
        modalRaceFilter = btn.getAttribute('data-modal-race') || 'all';
        loadModalPartyDetails();
      });
    });
  }

  function renderMergedModalIfOpen() {
    if (!modalPartyCode || !modalServerPayload) return;
    const activeSearch = document.getElementById('modal-lga-search');
    if (activeSearch && document.activeElement === activeSearch) return;
    renderPartyModal(buildMergedModalData(modalServerPayload));
  }

  async function loadModalPartyDetails() {
    if (!modalPartyCode) return;
    try {
      const qs = new URLSearchParams({ election_type: modalRaceFilter });
      const res = await fetch(`/api/v1/public/live-tally/party/${encodeURIComponent(modalPartyCode)}?${qs}`, {
        headers: { Accept: 'application/json' },
      });
      if (!res.ok) return;
      const body = await res.json();
      modalServerPayload = body.data;
      renderPartyModal(buildMergedModalData(modalServerPayload));
    } catch (_) {}
  }

  async function openPartyModal(partyCode) {
    modalPartyCode = String(partyCode || '').toUpperCase();
    modalRaceFilter = currentElectionType || 'all';
    modalServerPayload = null;
    if (modalHeadEl) modalHeadEl.innerHTML = `<div style="font-size:18px;font-weight:800;">Loading ${esc(modalPartyCode)} election details...</div>`;
    if (modalBodyEl) modalBodyEl.innerHTML = '<div style="padding:20px;color:#CBD5E1;">Fetching Presidential, Governorship, Senatorial, House of Reps, State Assembly &amp; 27-LGA breakdown...</div>';
    if (modalBackdropEl) modalBackdropEl.classList.add('open');
    await loadModalPartyDetails();
  }

  modalCloseBtn?.addEventListener('click', closePartyModal);
  modalBackdropEl?.addEventListener('click', (e) => {
    if (e.target === modalBackdropEl) closePartyModal();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && modalPartyCode) closePartyModal();
  });

  function renderScoreboard(data) {
    if (!data) return;
    lastPayload = data;
    renderParties(data.parties);
    renderMacro(data.totals);
    renderLgaTable(data.lga_breakdown);
    renderFeed(data.recent_feed);
  }

  function applyTallyPayload(data) {
    if (!data) return;
    serverBasePayload = data;
    renderScoreboard(buildMergedPayload(serverBasePayload));
    if (lastUpdatedEl) {
      lastUpdatedEl.textContent = `Updated ${data.server_time_wat || formatWatClock()}`;
    }
    if (modalPartyCode) {
      loadModalPartyDetails();
    }
    countdown = 4;
  }

  function updateSimToggleUi() {
    if (!simToggleEl) return;
    simToggleEl.textContent = simRunning ? 'Live Counter: ON' : 'Live Counter: PAUSED';
    simToggleEl.classList.toggle('active', simRunning);
  }

  simToggleEl?.addEventListener('click', () => {
    simRunning = !simRunning;
    updateSimToggleUi();
  });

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

  updateSimToggleUi();
  if (clockEl) clockEl.textContent = formatWatClock();
  window.setInterval(() => {
    if (clockEl) clockEl.textContent = formatWatClock();

    if (simRunning && serverBasePayload) {
      simElapsedSec += 1;
      let anyTicked = false;
      LIVE_TICK_RULES.forEach((rule) => {
        if (simElapsedSec % rule.everySec === 0) {
          addSimVote(rule.code, rule.amount);
          anyTicked = true;
        }
      });
      if (anyTicked) {
        renderScoreboard(buildMergedPayload(serverBasePayload));
        if (lastUpdatedEl) {
          lastUpdatedEl.textContent = `Updated ${formatWatClock()}`;
        }
        renderMergedModalIfOpen();
      }
    }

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
