const { appendAuditLog } = require('./security');
const { coordinateTierFor, isGlobal, isStateWide } = require('./scope');

function getGeographyMapData(db, user, filters = {}) {
  const tier = coordinateTierFor(user);
  if (tier === 'none') {
    return {
      precision_tier: tier,
      summary: { lgas: 0, wards: 0, polling_units: 0 },
      lgas: [],
      wards: [],
      polling_units: [],
    };
  }

  let lgaSql = 'SELECT id, code, name, center_lat as lat, center_lng as lng FROM local_government_areas WHERE 1 = 1';
  const lgaParams = [];

  if (isGlobal(user)) {
    // all states
  } else if (isStateWide(user)) {
    if (!user.assigned_state_id) return { precision_tier: tier, summary: { lgas: 0, wards: 0, polling_units: 0 }, lgas: [], wards: [], polling_units: [] };
    lgaSql += ' AND state_id = ?';
    lgaParams.push(user.assigned_state_id);
  } else if (user.role === 'lga_coordinator' || user.role === 'ward_coordinator') {
    if (!user.assigned_lga_id) return { precision_tier: tier, summary: { lgas: 0, wards: 0, polling_units: 0 }, lgas: [], wards: [], polling_units: [] };
    lgaSql += ' AND id = ?';
    lgaParams.push(user.assigned_lga_id);
  } else {
    return { precision_tier: tier, summary: { lgas: 0, wards: 0, polling_units: 0 }, lgas: [], wards: [], polling_units: [] };
  }

  if (filters.lga_id) {
    lgaSql += ' AND id = ?';
    lgaParams.push(Number(filters.lga_id));
  }
  lgaSql += ' ORDER BY name ASC';

  const lgas = db.prepare(lgaSql).all(...lgaParams);
  const allowedLgaIds = lgas.map((l) => l.id);
  if (allowedLgaIds.length === 0) {
    return { precision_tier: tier, summary: { lgas: 0, wards: 0, polling_units: 0 }, lgas: [], wards: [], polling_units: [] };
  }

  const lgaPlaceholders = allowedLgaIds.map(() => '?').join(',');
  let wardSql = `
    SELECT w.id, w.lga_id, l.name as lga_name, w.code, w.name, w.center_lat as lat, w.center_lng as lng, w.verification_status as status
    FROM wards w
    JOIN local_government_areas l ON l.id = w.lga_id
    WHERE w.lga_id IN (${lgaPlaceholders})
  `;
  const wardParams = [...allowedLgaIds];

  if (user.role === 'ward_coordinator') {
    wardSql += user.assigned_ward_id ? ' AND w.id = ?' : ' AND 1 = 0';
    if (user.assigned_ward_id) wardParams.push(user.assigned_ward_id);
  }
  if (filters.ward_id) {
    wardSql += ' AND w.id = ?';
    wardParams.push(Number(filters.ward_id));
  }
  wardSql += ' ORDER BY l.name ASC, w.name ASC';

  const wardRows = db.prepare(wardSql).all(...wardParams);
  const allowedWardIds = wardRows.map((w) => w.id);

  let puCount = 0;
  let pollingUnits = [];
  if (allowedWardIds.length > 0) {
    const wardPlaceholders = allowedWardIds.map(() => '?').join(',');
    puCount = db
      .prepare(`SELECT COUNT(*) as c FROM polling_units WHERE is_active = 1 AND ward_id IN (${wardPlaceholders})`)
      .get(...allowedWardIds).c;

    if (tier === 'exact' && puCount > 0) {
      pollingUnits = db
        .prepare(`
          SELECT p.id, p.ward_id, w.lga_id, w.name as ward_name, l.name as lga_name, p.code, p.name, p.latitude as lat, p.longitude as lng, p.verification_status as status
          FROM polling_units p
          JOIN wards w ON w.id = p.ward_id
          JOIN local_government_areas l ON l.id = w.lga_id
          WHERE p.is_active = 1 AND p.ward_id IN (${wardPlaceholders})
          ORDER BY p.id ASC
        `)
        .all(...allowedWardIds);
    }
  }

  const includeWards = tier === 'exact' || tier === 'ward_centroid';

  return {
    precision_tier: tier,
    summary: {
      lgas: lgas.length,
      wards: wardRows.length,
      polling_units: puCount,
    },
    lgas,
    wards: includeWards ? wardRows : [],
    polling_units: pollingUnits,
  };
}

function getIncidentsGeoJson(db, user, filters = {}) {
  const tier = coordinateTierFor(user);
  if (tier === 'none') {
    const err = new Error('Your role is not authorised to access GIS feeds.');
    err.statusCode = 403;
    throw err;
  }

  const { geoWhereClause } = require('./scope');
  const scope = geoWhereClause(user, 'i', 'reporter_user_id');
  let sql = `
    SELECT i.*, c.name as category_name, l.name as lga_name, l.center_lat as lga_lat, l.center_lng as lga_lng,
           w.name as ward_name, w.center_lat as ward_lat, w.center_lng as ward_lng,
           p.name as pu_name, p.latitude as pu_lat, p.longitude as pu_lng,
           ea.emergency_type, ea.status as emergency_status
    FROM incidents i
    JOIN incident_categories c ON c.id = i.incident_category_id
    JOIN local_government_areas l ON l.id = i.lga_id
    LEFT JOIN wards w ON w.id = i.ward_id
    LEFT JOIN polling_units p ON p.id = i.polling_unit_id
    LEFT JOIN emergency_alerts ea ON ea.incident_id = i.id
    WHERE ${scope.sql}
  `;
  const params = [...scope.params];

  if (filters.lga_id) {
    sql += ' AND i.lga_id = ?';
    params.push(Number(filters.lga_id));
  }
  if (filters.ward_id) {
    sql += ' AND i.ward_id = ?';
    params.push(Number(filters.ward_id));
  }
  if (filters.severity) {
    sql += ' AND i.severity = ?';
    params.push(String(filters.severity));
  }

  sql += ' ORDER BY i.id DESC LIMIT 500';
  const rows = db.prepare(sql).all(...params);

  if (tier === 'lga_aggregate') {
    const grouped = new Map();
    for (const row of rows) {
      if (!grouped.has(row.lga_id)) {
        grouped.set(row.lga_id, {
          lga_id: row.lga_id,
          lga_name: row.lga_name,
          lat: row.lga_lat,
          lng: row.lga_lng,
          incident_count: 0,
        });
      }
      grouped.get(row.lga_id).incident_count += 1;
    }

    return {
      type: 'FeatureCollection',
      precision_tier: tier,
      features: Array.from(grouped.values()).map((g) => ({
        type: 'Feature',
        geometry: { type: 'Point', coordinates: [Number(g.lng || 0), Number(g.lat || 0)] },
        properties: {
          lga_id: g.lga_id,
          lga_name: g.lga_name,
          incident_count: g.incident_count,
          coordinate_precision: tier,
        },
      })),
    };
  }

  const features = rows.map((row) => {
    const lat = tier === 'exact'
      ? (row.latitude ?? row.pu_lat ?? row.ward_lat ?? row.lga_lat)
      : (row.ward_lat ?? row.lga_lat);
    const lng = tier === 'exact'
      ? (row.longitude ?? row.pu_lng ?? row.ward_lng ?? row.lga_lng)
      : (row.ward_lng ?? row.lga_lng);

    return {
      type: 'Feature',
      geometry: { type: 'Point', coordinates: [Number(lng || 0), Number(lat || 0)] },
      properties: {
        public_id: row.public_id,
        reference_code: row.reference_code,
        category: row.category_name,
        severity: row.severity,
        lifecycle_status: row.lifecycle_status,
        verification_status: row.verification_status,
        lga_name: row.lga_name,
        ward_name: row.ward_name,
        polling_unit_name: row.pu_name,
        is_emergency_sos: Boolean(row.emergency_type),
        emergency_type: row.emergency_type || null,
        emergency_status: row.emergency_status || null,
        coordinate_precision: tier,
      },
    };
  });

  return {
    type: 'FeatureCollection',
    precision_tier: tier,
    features,
  };
}

function importGeographyCsv(db, actor, csvText, dryRun = true) {
  const lines = String(csvText || '')
    .split(/\r?\n/)
    .map((l) => l.trim())
    .filter(Boolean);

  if (lines.length < 2) {
    return { dry_run: dryRun, valid_rows: 0, imported_polling_units: 0, errors: ['CSV requires a header row and at least one data row.'] };
  }

  const headers = lines[0].split(',').map((h) => h.trim());
  const required = ['state_code', 'state_name', 'lga_code', 'lga_name', 'ward_code', 'ward_name', 'pu_code', 'pu_name'];
  for (const col of required) {
    if (!headers.includes(col)) {
      return { dry_run: dryRun, valid_rows: 0, imported_polling_units: 0, errors: [`Missing required CSV column: ${col}`] };
    }
  }

  const parsed = [];
  const errors = [];
  for (let i = 1; i < lines.length; i += 1) {
    const vals = lines[i].split(',').map((v) => v.trim());
    const row = {};
    headers.forEach((h, idx) => {
      row[h] = vals[idx] ?? '';
    });
    if (!row.lga_code || !row.ward_code || !row.pu_code || !row.pu_name) {
      errors.push(`Line ${i + 1}: missing required codes/names`);
      continue;
    }
    parsed.push(row);
  }

  if (dryRun || errors.length > 0) {
    return { dry_run: dryRun, valid_rows: parsed.length, imported_polling_units: 0, errors };
  }

  let imported = 0;
  const now = new Date().toISOString();
  db.exec('BEGIN IMMEDIATE;');
  try {
    for (const r of parsed) {
      db.prepare(`
        INSERT INTO states (code, name, is_active, data_source, verification_status, created_at)
        VALUES (?, ?, 1, ?, 'unverified', ?)
        ON CONFLICT(code) DO NOTHING
      `).run(r.state_code, r.state_name, r.data_source || 'CSV Import', now);
      const st = db.prepare('SELECT id FROM states WHERE code = ?').get(r.state_code);

      db.prepare(`
        INSERT INTO local_government_areas (state_id, code, name, data_source, verification_status, created_at)
        VALUES (?, ?, ?, ?, 'unverified', ?)
        ON CONFLICT(state_id, code) DO NOTHING
      `).run(st.id, r.lga_code, r.lga_name, r.data_source || 'CSV Import', now);
      const lga = db.prepare('SELECT id FROM local_government_areas WHERE state_id = ? AND code = ?').get(st.id, r.lga_code);

      db.prepare(`
        INSERT INTO wards (lga_id, code, name, data_source, verification_status, created_at)
        VALUES (?, ?, ?, ?, 'unverified', ?)
        ON CONFLICT(lga_id, code) DO NOTHING
      `).run(lga.id, r.ward_code, r.ward_name, r.data_source || 'CSV Import', now);
      const ward = db.prepare('SELECT id FROM wards WHERE lga_id = ? AND code = ?').get(lga.id, r.ward_code);

      const lat = r.latitude ? Number(r.latitude) : null;
      const lng = r.longitude ? Number(r.longitude) : null;
      db.prepare(`
        INSERT INTO polling_units (ward_id, code, name, latitude, longitude, data_source, verification_status, is_active, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 'unverified', 1, ?)
        ON CONFLICT(ward_id, code) DO UPDATE SET name = excluded.name, latitude = excluded.latitude, longitude = excluded.longitude
      `).run(ward.id, r.pu_code, r.pu_name, Number.isFinite(lat) ? lat : null, Number.isFinite(lng) ? lng : null, r.data_source || 'CSV Import', now);
      imported += 1;
    }

    appendAuditLog(db, {
      userId: actor.id,
      action: 'geography.csv_imported',
      auditableType: 'PollingUnit',
      after: { imported_polling_units: imported },
    });
    db.exec('COMMIT;');
  } catch (e) {
    db.exec('ROLLBACK;');
    throw e;
  }

  return { dry_run: false, valid_rows: parsed.length, imported_polling_units: imported, errors: [] };
}

module.exports = {
  getGeographyMapData,
  getIncidentsGeoJson,
  importGeographyCsv,
};
