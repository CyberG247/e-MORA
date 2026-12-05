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

const ELECTION_RACES = [
  { key: 'presidential', label: 'Presidential', scope: 'Jigawa State Aggregate' },
  { key: 'governorship', label: 'Governorship', scope: 'Jigawa State • 27 LGAs' },
  { key: 'senatorial', label: 'Senatorial', scope: '3 Jigawa Senatorial Districts' },
  { key: 'house_of_reps', label: 'House of Reps', scope: '11 Federal Constituencies' },
  { key: 'state_assembly', label: 'State Assembly', scope: '30 State Constituencies' },
];

const RACE_LABEL_MAP = Object.fromEntries(ELECTION_RACES.map((r) => [r.key, r.label]));

const SENATORIAL_ZONES = {
  'Jigawa North-West': ['BAB', 'BRW', 'GAG', 'GRK', 'GUM', 'GWI', 'KZR', 'MGT', 'RNG', 'RON', 'TUR', 'YNK'],
  'Jigawa North-East': ['AUY', 'GUR', 'HDJ', 'KFH', 'KGM', 'KKS', 'MMD'],
  'Jigawa South-West': ['BKD', 'BUJ', 'DUT', 'GWR', 'JHN', 'KYW', 'MIG'],
};

function zoneForLgaCode(code) {
  const upper = String(code || '').toUpperCase();
  for (const [zone, codes] of Object.entries(SENATORIAL_ZONES)) {
    if (codes.includes(upper)) return zone;
  }
  return 'Jigawa State';
}

function getPartyDetails(db, partyCode, { electionType = 'all' } = {}) {
  const code = String(partyCode || '').trim().toUpperCase();
  const meta = PARTY_META.find((m) => m.code === code);
  if (!meta) {
    const err = new Error(`Unknown political party: ${partyCode}`);
    err.statusCode = 404;
    throw err;
  }

  const activeTally = getLiveTally(db, { electionType });
  const partyRow = activeTally.parties.find((p) => p.code === code) || {
    ...meta,
    votes: 0,
    share_pct: 0,
    is_leading: false,
    lead_margin: 0,
  };
  const leader = activeTally.parties[0];
  const rank = activeTally.parties.findIndex((p) => p.code === code) + 1;
  const marginVsTop =
    leader && leader.code === code
      ? partyRow.lead_margin
      : leader
        ? partyRow.votes - leader.votes
        : 0;

  // All 5 Election Races breakdown
  const byElectionType = ELECTION_RACES.map((race) => {
    const rt = getLiveTally(db, { electionType: race.key });
    const rp = rt.parties.find((p) => p.code === code) || { votes: 0, share_pct: 0, is_leading: false, lead_margin: 0 };
    const rLeader = rt.parties[0];
    const rRank = rt.parties.findIndex((p) => p.code === code) + 1;
    const lgasLed = rt.lga_breakdown.filter((l) => l.leading_party === code).length;
    return {
      election_type: race.key,
      label: race.label,
      scope: race.scope,
      party_votes: rp.votes,
      total_valid_votes: rt.totals.valid_votes,
      share_pct: rp.share_pct,
      rank: rRank,
      is_leading: Boolean(rp.is_leading),
      margin_vs_top:
        rLeader && rLeader.code === code
          ? rp.lead_margin
          : rLeader
            ? rp.votes - rLeader.votes
            : 0,
      leader_code: rLeader?.code || null,
      accredited_voters: rt.totals.accredited_voters,
      turnout_pct: rt.totals.turnout_pct,
      polling_units_reported: rt.totals.polling_units_reported,
      lgas_reporting: rt.totals.lgas_reporting,
      lgas_led: lgasLed,
    };
  });

  // LGA code lookup & 27-LGA breakdown for active race
  const lgaCodeById = new Map(
    db.prepare('SELECT id, code FROM local_government_areas').all().map((r) => [r.id, r.code])
  );

  const zoneBuckets = {
    'Jigawa North-West': { zone: 'Jigawa North-West', total_lgas: 0, lgas_reporting: 0, lgas_led: 0, party_votes: 0, total_valid_votes: 0 },
    'Jigawa North-East': { zone: 'Jigawa North-East', total_lgas: 0, lgas_reporting: 0, lgas_led: 0, party_votes: 0, total_valid_votes: 0 },
    'Jigawa South-West': { zone: 'Jigawa South-West', total_lgas: 0, lgas_reporting: 0, lgas_led: 0, party_votes: 0, total_valid_votes: 0 },
  };

  let totalLgasLed = 0;
  const detailedLgas = activeTally.lga_breakdown.map((l) => {
    const lgaCode = lgaCodeById.get(l.lga_id) || '';
    const zone = zoneForLgaCode(lgaCode);
    const partyVotes = Number(l.parties?.[code] || 0);
    const totalValid = Number(l.valid_votes || 0);
    const topLgaParty = l.leading_party;
    const topLgaVotes = topLgaParty ? Number(l.parties?.[topLgaParty] || 0) : 0;

    let secondHighest = 0;
    for (const c of PARTY_CODES) {
      if (c !== code) {
        secondHighest = Math.max(secondHighest, Number(l.parties?.[c] || 0));
      }
    }
    const isLeading = partyVotes > 0 && partyVotes >= topLgaVotes;
    const margin = isLeading ? partyVotes - secondHighest : partyVotes - topLgaVotes;
    if (isLeading) totalLgasLed += 1;

    const zBucket = zoneBuckets[zone];
    if (zBucket) {
      zBucket.total_lgas += 1;
      if (l.polling_units_reported > 0) zBucket.lgas_reporting += 1;
      if (isLeading) zBucket.lgas_led += 1;
      zBucket.party_votes += partyVotes;
      zBucket.total_valid_votes += totalValid;
    }

    return {
      lga_id: l.lga_id,
      lga_code: lgaCode,
      lga_name: l.lga_name,
      zone,
      total_polling_units: l.total_polling_units,
      polling_units_reported: l.polling_units_reported,
      party_votes: partyVotes,
      total_valid_votes: totalValid,
      share_pct: totalValid > 0 ? Number(((partyVotes / totalValid) * 100).toFixed(1)) : 0,
      is_leading: isLeading,
      margin_vs_top: margin,
      leading_party: topLgaParty,
      all_parties: l.parties,
    };
  });

  const senatorialZones = Object.values(zoneBuckets).map((z) => ({
    ...z,
    share_pct: z.total_valid_votes > 0 ? Number(((z.party_votes / z.total_valid_votes) * 100).toFixed(1)) : 0,
  }));

  const normalizedType = String(electionType || 'all').trim().toLowerCase() || 'all';
  const filterByType = normalizedType !== 'all';
  const recentUnits = db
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
      LIMIT 30
    `)
    .all(filterByType ? 1 : 0, normalizedType)
    .map((r) => {
      const parties = parsePartyTallies(r.party_tallies_json);
      const pv = Number(parties[code] || 0);
      const tv = Number(r.total_valid_votes_observed || 0);
      const acc = Number(r.accredited_voters_observed || 0);
      return {
        id: r.id,
        election_type: r.election_type,
        election_label: RACE_LABEL_MAP[r.election_type] || r.election_type,
        lga_name: r.lga_name,
        ward_name: r.ward_name,
        pu_name: r.pu_name,
        pu_code: r.pu_code,
        party_votes: pv,
        total_valid_votes: tv,
        party_share_pct: tv > 0 ? Number(((pv / tv) * 100).toFixed(1)) : 0,
        accredited_voters: acc,
        turnout_pct: acc > 0 ? Number(((tv / acc) * 100).toFixed(1)) : 0,
        discrepancy_flag: Boolean(r.discrepancy_flag),
        created_at: r.created_at,
        parties,
      };
    });

  return {
    disclaimer: activeTally.disclaimer,
    election_type: activeTally.election_type,
    updated_at: activeTally.updated_at,
    server_time_wat: activeTally.server_time_wat,
    party: {
      code: meta.code,
      name: meta.name,
      color: meta.color,
      bg_soft: meta.bgSoft,
      border: meta.border,
      logo: meta.logo || null,
      votes: partyRow.votes,
      share_pct: partyRow.share_pct,
      rank,
      is_leading: Boolean(partyRow.is_leading),
      margin_vs_top: marginVsTop,
      leader_code: leader?.code || null,
      total_valid_votes: activeTally.totals.valid_votes,
      accredited_voters: activeTally.totals.accredited_voters,
      turnout_pct: activeTally.totals.turnout_pct,
      polling_units_reported: activeTally.totals.polling_units_reported,
      total_polling_units: activeTally.totals.total_polling_units,
      lgas_reporting: activeTally.totals.lgas_reporting,
      lgas_led: totalLgasLed,
      total_lgas: activeTally.totals.total_lgas,
    },
    by_election_type: byElectionType,
    senatorial_zones: senatorialZones,
    lga_breakdown: detailedLgas,
    recent_units: recentUnits,
  };
}

function broadcastTallyUpdate() {
  tallyEvents.emit('updated', { updated_at: new Date().toISOString() });
}

module.exports = {
  ELECTION_RACES,
  PARTY_CODES,
  PARTY_META,
  SENATORIAL_ZONES,
  broadcastTallyUpdate,
  getLiveTally,
  getPartyDetails,
  parsePartyTallies,
  tallyEvents,
};
