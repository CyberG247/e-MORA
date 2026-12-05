const { EventEmitter } = require('node:events');

const tallyEvents = new EventEmitter();
tallyEvents.setMaxListeners(200);

const PARTY_META = [
  {
    code: 'APC',
    name: 'All Progressives Congress',
    color: '#3BA656',
    bgSoft: 'rgba(59, 166, 86, 0.16)',
    border: '#3BA656',
    logo: '/assets/apc-logo.png',
  },
  {
    code: 'PDP',
    name: 'Peoples Democratic Party',
    color: '#E62B34',
    bgSoft: 'rgba(230, 43, 52, 0.15)',
    border: '#E62B34',
  },
  {
    code: 'ADC',
    name: 'African Democratic Congress',
    color: '#10B981',
    bgSoft: 'rgba(16, 185, 129, 0.15)',
    border: '#34D399',
  },
  {
    code: 'NDC',
    name: 'National Democratic Congress',
    color: '#8B5CF6',
    bgSoft: 'rgba(139, 92, 246, 0.15)',
    border: '#A78BFA',
  },
  {
    code: 'NNPP',
    name: 'New Nigeria Peoples Party',
    color: '#1E9FD0',
    bgSoft: 'rgba(93, 196, 231, 0.16)',
    border: '#5DC4E7',
  },
  {
    code: 'APM',
    name: 'Allied Peoples Movement',
    color: '#F59E0B',
    bgSoft: 'rgba(245, 158, 11, 0.16)',
    border: '#FBBF24',
  },
  {
    code: 'ACCORD',
    name: 'Accord Party',
    color: '#EC4899',
    bgSoft: 'rgba(236, 72, 153, 0.15)',
    border: '#F472B6',
  },
];

const PARTY_CODES = ['APC', 'PDP', 'ADC', 'NDC', 'NNPP', 'APM', 'ACCORD'];
const KNOWN_CODES = new Set(PARTY_CODES);

function emptyPartyCounts() {
  return { APC: 0, PDP: 0, ADC: 0, NDC: 0, NNPP: 0, APM: 0, ACCORD: 0 };
}

function parsePartyTallies(rawJson) {
  const counts = emptyPartyCounts();
  if (!rawJson) return counts;
  try {
    let parsed = typeof rawJson === 'string' ? JSON.parse(rawJson) : rawJson;
    if (typeof parsed === 'string') parsed = JSON.parse(parsed);
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return counts;
    for (const [k, v] of Object.entries(parsed)) {
      const code = String(k || '').trim().toUpperCase();
      const val = Math.max(0, Math.round(Number(v) || 0));
      if (KNOWN_CODES.has(code)) {
        counts[code] += val;
      }
    }
  } catch (_) {}
  return counts;
}

function getWatTimeString(date = new Date()) {
  try {
    return new Intl.DateTimeFormat('en-NG', {
      timeZone: 'Africa/Lagos',
      hour12: false,
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    }).format(date);
  } catch (_) {
    return date.toISOString().slice(11, 19);
  }
}

function getLiveTally(db, { electionType = 'all' } = {}) {
  const normalizedType = String(electionType || 'all').trim().toLowerCase() || 'all';
  const filterByType = normalizedType !== 'all';

  const latestRows = db
    .prepare(`
      SELECT r.id, r.polling_unit_id, r.lga_id, r.ward_id, r.election_type,
             r.accredited_voters_observed, r.total_valid_votes_observed,
             r.party_tallies_json, r.discrepancy_flag, r.created_at
      FROM result_document_submissions r
      INNER JOIN (
        SELECT MAX(id) AS max_id
        FROM result_document_submissions
        WHERE (? = 0 OR election_type = ?)
        GROUP BY polling_unit_id, election_type
      ) latest ON latest.max_id = r.id
    `)
    .all(filterByType ? 1 : 0, normalizedType);

  const partyTotals = emptyPartyCounts();
  let totalValidVotes = 0;
  let totalAccredited = 0;
  let discrepancyUnits = 0;
  const reportingPuSet = new Set();
  const reportingLgaSet = new Set();
  const lgaAgg = new Map();

  for (const row of latestRows) {
    const parsed = parsePartyTallies(row.party_tallies_json);
    const parsedSum = PARTY_CODES.reduce((acc, c) => acc + (parsed[c] || 0), 0);
    const rowValid = Number(row.total_valid_votes_observed || 0) || parsedSum;

    for (const code of PARTY_CODES) {
      partyTotals[code] += parsed[code];
    }
    totalValidVotes += parsedSum > 0 ? parsedSum : rowValid;
    totalAccredited += Number(row.accredited_voters_observed || 0);
    if (row.discrepancy_flag) discrepancyUnits += 1;
    reportingPuSet.add(row.polling_unit_id);
    reportingLgaSet.add(row.lga_id);

    if (!lgaAgg.has(row.lga_id)) {
      lgaAgg.set(row.lga_id, {
        puSet: new Set(),
        valid_votes: 0,
        parties: emptyPartyCounts(),
      });
    }
    const entry = lgaAgg.get(row.lga_id);
    entry.puSet.add(row.polling_unit_id);
    entry.valid_votes += parsedSum > 0 ? parsedSum : rowValid;
    for (const code of PARTY_CODES) {
      entry.parties[code] += parsed[code];
    }
  }

  const grandPartySum = Object.values(partyTotals).reduce((a, b) => a + b, 0);
  const denom = grandPartySum > 0 ? grandPartySum : totalValidVotes;

  const sortedParties = PARTY_META.map((meta) => {
    const votes = partyTotals[meta.code] || 0;
    return {
      code: meta.code,
      name: meta.name,
      color: meta.color,
      bg_soft: meta.bgSoft,
      border: meta.border,
      logo: meta.logo || null,
      votes,
      share_pct: denom > 0 ? Number(((votes / denom) * 100).toFixed(1)) : 0,
      is_leading: false,
      lead_margin: 0,
    };
  }).sort((a, b) => b.votes - a.votes);

  if (sortedParties.length > 0 && sortedParties[0].votes > 0) {
    sortedParties[0].is_leading = true;
    const secondVotes = sortedParties[1]?.votes || 0;
    sortedParties[0].lead_margin = sortedParties[0].votes - secondVotes;
  }

  const totalPollingUnits =
    db.prepare('SELECT COUNT(*) as c FROM polling_units').get()?.c || 4509;
  const lgaRows = db
    .prepare(`
      SELECT l.id, l.name, COUNT(p.id) as total_pu
      FROM local_government_areas l
      LEFT JOIN wards w ON w.lga_id = l.id
      LEFT JOIN polling_units p ON p.ward_id = w.id
      GROUP BY l.id
      ORDER BY l.name ASC
    `)
    .all();

  const totalSubmissions =
    db
      .prepare(
        'SELECT COUNT(*) as c FROM result_document_submissions WHERE (? = 0 OR election_type = ?)'
      )
      .get(filterByType ? 1 : 0, normalizedType)?.c || 0;

  const lgaBreakdown = lgaRows.map((l) => {
    const agg = lgaAgg.get(l.id);
    const parties = agg ? agg.parties : emptyPartyCounts();
    let leadingParty = null;
    let topVotes = 0;
    for (const code of PARTY_CODES) {
      if ((parties[code] || 0) > topVotes) {
        topVotes = parties[code];
        leadingParty = code;
      }
    }
    return {
      lga_id: l.id,
      lga_name: l.name,
      total_polling_units: Number(l.total_pu || 0),
      polling_units_reported: agg ? agg.puSet.size : 0,
      valid_votes: agg ? agg.valid_votes : 0,
      parties,
      leading_party: leadingParty,
    };
  });

  lgaBreakdown.sort((a, b) => {
    if (b.valid_votes !== a.valid_votes) return b.valid_votes - a.valid_votes;
    return a.lga_name.localeCompare(b.lga_name);
  });

  const recentFeed = db
    .prepare(`
      SELECT r.id, r.election_type, r.accredited_voters_observed, r.total_valid_votes_observed,
             r.party_tallies_json, r.discrepancy_flag, r.created_at,
             l.name as lga_name, w.name as ward_name, p.name as pu_name, p.code as pu_code
      FROM result_document_submissions r
      JOIN local_government_areas l ON l.id = r.lga_id
      JOIN wards w ON w.id = r.ward_id
      JOIN polling_units p ON p.id = r.polling_unit_id
      WHERE (? = 0 OR r.election_type = ?)
      ORDER BY r.id DESC
      LIMIT 15
    `)
    .all(filterByType ? 1 : 0, normalizedType)
    .map((r) => ({
      id: r.id,
      election_type: r.election_type,
      lga_name: r.lga_name,
      ward_name: r.ward_name,
      pu_name: r.pu_name,
      pu_code: r.pu_code,
      accredited_voters: Number(r.accredited_voters_observed || 0),
      total_valid_votes: Number(r.total_valid_votes_observed || 0),
      parties: parsePartyTallies(r.party_tallies_json),
      discrepancy_flag: Boolean(r.discrepancy_flag),
      created_at: r.created_at,
    }));

  return {
    disclaimer:
      'INTERNAL PARTY OBSERVATION TALLY — NON-OFFICIAL DATA (NOT AFFILIATED WITH INEC)',
    election_type: normalizedType,
    updated_at: new Date().toISOString(),
    server_time_wat: getWatTimeString(),
    totals: {
      valid_votes: denom,
      accredited_voters: totalAccredited,
      turnout_pct:
        totalAccredited > 0
          ? Number(((denom / totalAccredited) * 100).toFixed(1))
          : 0,
      polling_units_reported: reportingPuSet.size,
      total_polling_units: totalPollingUnits,
      coverage_pct:
        totalPollingUnits > 0
          ? Number(((reportingPuSet.size / totalPollingUnits) * 100).toFixed(2))
          : 0,
      lgas_reporting: reportingLgaSet.size,
      total_lgas: lgaRows.length || 27,
      discrepancy_units: discrepancyUnits,
      submissions_count: totalSubmissions,
    },
    parties: sortedParties,
    lga_breakdown: lgaBreakdown,
    recent_feed: recentFeed,
  };
}

function broadcastTallyUpdate() {
  tallyEvents.emit('updated', { updated_at: new Date().toISOString() });
}

module.exports = {
  PARTY_CODES,
  PARTY_META,
  broadcastTallyUpdate,
  getLiveTally,
  parsePartyTallies,
  tallyEvents,
};
