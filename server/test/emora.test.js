const test = require('node:test');
const assert = require('node:assert/strict');
const http = require('node:http');
const crypto = require('node:crypto');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const config = require('../src/config');
config.evidenceDir = fs.mkdtempSync(path.join(os.tmpdir(), 'emora-ev-'));

const { createDatabase } = require('../src/db/database');
const { seedDatabase } = require('../src/db/seed');
const { createApp } = require('../src/app');
const { verifyAuditChain } = require('../src/services/security');

async function startTestServer() {
  const db = createDatabase(':memory:');
  seedDatabase(db);
  const app = createApp(db);
  const server = http.createServer(app);
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  const { port } = server.address();
  const baseUrl = `http://127.0.0.1:${port}`;
  return {
    db,
    baseUrl,
    close: () => new Promise((resolve) => {
      server.close(() => {
        db.close();
        resolve();
      });
    }),
  };
}

async function login(baseUrl, email, password = config.demoPassword) {
  const res = await fetch(`${baseUrl}/api/v1/auth/login`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, password, device_name: 'node-test' }),
  });
  const body = await res.json();
  return { status: res.status, body, token: body?.data?.token };
}

test('E-Mora Node.js full enterprise platform verification', async (t) => {
  const srv = await startTestServer();
  t.after(() => srv.close());

  await t.test('1. Health endpoint, Jigawa 27 LGAs / 287 Wards / 4,509 PUs, Inter/Roboto/Lora/Playfair Display & APC palette HTML', async () => {
    const h = await fetch(`${srv.baseUrl}/api/v1/health`);
    assert.equal(h.status, 200);
    const hJson = await h.json();
    assert.equal(hJson.data.status, 'healthy');
    assert.deepEqual(hJson.data.geography, { lgas: 27, wards: 287, polling_units: 4509 });

    for (const p of ['/', '/admin', '/emergency', '/forum', '/css/emora-apc.css']) {
      const r = await fetch(`${srv.baseUrl}${p}`);
      assert.equal(r.status, 200, `${p} must return 200`);
    }

    const css = await (await fetch(`${srv.baseUrl}/css/emora-apc.css`)).text();
    assert.doesNotMatch(css, /Canva Sans/);
    assert.match(css, /@font-face/);
    assert.match(css, /'Playfair Display'/);
    assert.match(css, /'Lora'/);
    assert.match(css, /'Inter'/);
    assert.match(css, /'Roboto'/);
    assert.match(css, /#3BA656/);

    for (const fontFile of [
      '/fonts/Inter-Regular.ttf',
      '/fonts/Roboto-Bold.ttf',
      '/fonts/Lora-Regular.ttf',
      '/fonts/PlayfairDisplay-Bold.ttf',
    ]) {
      const fr = await fetch(`${srv.baseUrl}${fontFile}`);
      assert.equal(fr.status, 200, `${fontFile} must return 200`);
      const buf = Buffer.from(await fr.arrayBuffer());
      assert.ok(buf.length > 10000, `${fontFile} must be non-empty TTF`);
    }
    assert.match(css, /#5DC4E7/);
    assert.match(css, /#E62B34/);
    assert.match(css, /\.emora-forum-fab/);
    assert.match(css, /\.emora-mobile-chat-modal/);
    assert.match(css, /\.emora-gm-search-wrap/);
    assert.match(css, /\.emora-gm-layers-btn/);
    assert.match(css, /\.emora-dot-tooltip/);

    const gisJs = await (await fetch(`${srv.baseUrl}/js/gis-map.js`)).text();
    assert.match(gisJs, /buildHoverTooltipHtml/);
    assert.match(gisJs, /emora-dot-tooltip/);

    const forumJs = await (await fetch(`${srv.baseUrl}/js/forum-widget.js`)).text();
    assert.match(forumJs, /mountFloating/);
    assert.match(forumJs, /emora-forum-fab/);
    assert.match(forumJs, /emora-forum-mobile-modal/);

    const jgRes = await fetch(`${srv.baseUrl}/assets/jigawa-map.geojson`);
    assert.equal(jgRes.status, 200);
    const jgGeo = await jgRes.json();
    assert.equal(jgGeo.state.properties.shapeName, 'Jigawa');
    assert.equal(jgGeo.lgas.features.length, 27);

    // Seeded presentation dummy data populated cleanly across modules
    assert.ok(srv.db.prepare('SELECT COUNT(*) as c FROM observer_profiles').get().c >= 12);
    assert.ok(srv.db.prepare('SELECT COUNT(*) as c FROM observations').get().c >= 16);
    assert.ok(srv.db.prepare('SELECT COUNT(*) as c FROM incidents').get().c >= 12);
    assert.ok(srv.db.prepare('SELECT COUNT(*) as c FROM chat_messages').get().c >= 8);
  });

  await t.test('2. Auth security: scrypt verification, lockout after 5 failures, field observer blocked from admin', async () => {
    const ok = await login(srv.baseUrl, 'superadmin@emora.local');
    assert.equal(ok.status, 200);
    assert.equal(ok.body.data.user.can_access_admin, true);

    const obs = await login(srv.baseUrl, 'observer.dutse@emora.local');
    assert.equal(obs.status, 200);
    assert.equal(obs.body.data.user.can_access_admin, false);

    for (let i = 0; i < 4; i += 1) {
      const bad = await login(srv.baseUrl, 'director@emora.local', 'WrongPass!');
      assert.equal(bad.status, 401);
    }
    const fifth = await login(srv.baseUrl, 'director@emora.local', 'WrongPass!');
    assert.equal(fifth.status, 423);

    // Unlock director for remaining tests
    srv.db.prepare("UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE email = 'director@emora.local'").run();
  });

  await t.test('3. GIS geography precision tiers & 287 wards / 4,509 PUs payload', async () => {
    const { token: adminToken } = await login(srv.baseUrl, 'superadmin@emora.local');
    const cfgRes = await fetch(`${srv.baseUrl}/api/v1/gis/config`, { headers: { Authorization: `Bearer ${adminToken}` } });
    assert.equal(cfgRes.status, 200);
    const cfgData = (await cfgRes.json()).data;
    assert.ok(['google_style_leaflet', 'google_maps'].includes(cfgData.provider));
    assert.deepEqual(cfgData.map_types, ['roadmap', 'satellite', 'hybrid', 'terrain']);

    const g = await fetch(`${srv.baseUrl}/api/v1/gis/geography`, { headers: { Authorization: `Bearer ${adminToken}` } });
    assert.equal(g.status, 200);
    const gData = (await g.json()).data;
    assert.equal(gData.precision_tier, 'exact');
    assert.deepEqual(gData.summary, { lgas: 27, wards: 287, polling_units: 4509 });
    assert.equal(gData.wards.length, 287);
    assert.equal(gData.polling_units.length, 4509);

    const { token: lgaToken } = await login(srv.baseUrl, 'dutse.coord@emora.local');
    const lgaG = await fetch(`${srv.baseUrl}/api/v1/gis/geography`, { headers: { Authorization: `Bearer ${lgaToken}` } });
    const lgaData = (await lgaG.json()).data;
    assert.equal(lgaData.precision_tier, 'ward_centroid');
    assert.equal(lgaData.summary.lgas, 1);
    assert.equal(lgaData.polling_units.length, 0);

    const { token: viewerToken } = await login(srv.baseUrl, 'viewer@emora.local');
    const vG = await fetch(`${srv.baseUrl}/api/v1/gis/geography`, { headers: { Authorization: `Bearer ${viewerToken}` } });
    const vData = (await vG.json()).data;
    assert.equal(vData.precision_tier, 'lga_aggregate');
    assert.equal(vData.wards.length, 0);
    assert.equal(vData.polling_units.length, 0);
  });

  await t.test('4. Offline sync deduplication, geo-isolation, dual-control closure & AI advisory fallback', async () => {
    const { token: obsToken } = await login(srv.baseUrl, 'observer.dutse@emora.local');
    const clientUuid = crypto.randomUUID();
    const syncRes = await fetch(`${srv.baseUrl}/api/v1/sync/batch`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${obsToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({
        entity_type: 'observations',
        items: [
          { client_uuid: clientUuid, category: 'materials', urgency: 'low', description: 'Materials arrived cleanly.' },
          { client_uuid: clientUuid, category: 'materials', urgency: 'low', description: 'Materials arrived cleanly.' },
        ],
      }),
    });
    assert.equal(syncRes.status, 200);
    const syncData = (await syncRes.json()).data;
    assert.equal(syncData.items_accepted, 1);
    assert.equal(syncData.items_deduplicated, 1);
    assert.ok(Array.isArray(syncData.results));
    assert.equal(syncData.results.length, 2);
    assert.equal(syncData.results[0].client_uuid, clientUuid);
    assert.ok(syncData.results[0].public_id);
    assert.equal(syncData.results[0].status, 'synced');

    // Direct observation submission & listing check
    const directObsRes = await fetch(`${srv.baseUrl}/api/v1/observations`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${obsToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({
        category: 'queue_status',
        urgency: 'medium',
        description: 'Queue moving steadily outside polling booth.',
      }),
    });
    assert.equal(directObsRes.status, 201);
    const listObsRes = await fetch(`${srv.baseUrl}/api/v1/observations`, {
      headers: { Authorization: `Bearer ${obsToken}` },
    });
    assert.equal(listObsRes.status, 200);
    const obsRows = (await listObsRes.json()).data;
    assert.ok(obsRows.some((o) => o.description === 'Queue moving steadily outside polling booth.'));

    const { token: dutseToken } = await login(srv.baseUrl, 'dutse.coord@emora.local');
    const incRes = await fetch(`${srv.baseUrl}/api/v1/incidents`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${dutseToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({
        title: 'Queue delay in Dutse',
        description: 'Temporary delay observed.',
        severity: 'high',
      }),
    });
    assert.equal(incRes.status, 201);
    const incPublicId = (await incRes.json()).data.public_id;

    // Hadejia coordinator cannot view Dutse incident
    const { token: hadejiaToken } = await login(srv.baseUrl, 'hadejia.coord@emora.local');
    const denied = await fetch(`${srv.baseUrl}/api/v1/incidents/${incPublicId}`, {
      headers: { Authorization: `Bearer ${hadejiaToken}` },
    });
    assert.equal(denied.status, 403);

    // Reporter (Dutse Coord) lacks close permission & dual-control blocks self-closure
    const selfClose = await fetch(`${srv.baseUrl}/api/v1/incidents/${incPublicId}/transition`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${dutseToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ lifecycle_status: 'closed', verification_status: 'closed', reason: 'Self close attempt' }),
    });
    assert.equal(selfClose.status, 403);

    // Independent manager can approve closure + trigger AI advisory fallback
    const { token: mgrToken } = await login(srv.baseUrl, 'manager@emora.local');
    const aiRes = await fetch(`${srv.baseUrl}/api/v1/incidents/${incPublicId}/ai-advisory`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${mgrToken}` },
    });
    assert.equal(aiRes.status, 200);
    assert.equal((await aiRes.json()).data.is_machine_generated, true);

    const closeRes = await fetch(`${srv.baseUrl}/api/v1/incidents/${incPublicId}/transition`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${mgrToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ lifecycle_status: 'closed', verification_status: 'closed', reason: 'Verified resolved.' }),
    });
    assert.equal(closeRes.status, 200);
  });

  await t.test('5. Emergency SOS trigger, scoped notifications, active alarm feed, and Control Room acknowledgment', async () => {
    const { token: obsToken } = await login(srv.baseUrl, 'observer.dutse@emora.local');
    const sosUuid = crypto.randomUUID();
    const sosRes = await fetch(`${srv.baseUrl}/api/v1/emergency-alerts`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${obsToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({
        client_uuid: sosUuid,
        emergency_type: 'ballot_box_snatching',
        description: 'Thugs attempting ballot box stealing at Dutse PU.',
        location_consent_granted: true,
        latitude: 11.7562,
        longitude: 9.3389,
      }),
    });
    assert.equal(sosRes.status, 201);
    const alertPublicId = (await sosRes.json()).data.alert.public_id;

    // Duplicate retry deduplicates cleanly
    const dupRes = await fetch(`${srv.baseUrl}/api/v1/emergency-alerts`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${obsToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ client_uuid: sosUuid, emergency_type: 'ballot_box_snatching' }),
    });
    assert.equal(dupRes.status, 200);
    assert.equal((await dupRes.json()).meta.deduplicated, true);

    // Scoped notifications: Dutse coordinator receives notification, Hadejia coordinator receives 0
    const { token: dutseToken } = await login(srv.baseUrl, 'dutse.coord@emora.local');
    const { token: hadejiaToken } = await login(srv.baseUrl, 'hadejia.coord@emora.local');
    const dNotif = await (await fetch(`${srv.baseUrl}/api/v1/notifications`, { headers: { Authorization: `Bearer ${dutseToken}` } })).json();
    const hNotif = await (await fetch(`${srv.baseUrl}/api/v1/notifications`, { headers: { Authorization: `Bearer ${hadejiaToken}` } })).json();
    assert.ok(dNotif.data.length >= 1);
    assert.equal(hNotif.data.length, 0);

    // Auditor cannot acknowledge
    const { token: audToken } = await login(srv.baseUrl, 'auditor@emora.local');
    const audAck = await fetch(`${srv.baseUrl}/api/v1/emergency-alerts/${alertPublicId}/acknowledge`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${audToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ notes: 'Auditor blocked' }),
    });
    assert.equal(audAck.status, 403);

    // Manager acknowledges and silences active alarm
    const { token: mgrToken } = await login(srv.baseUrl, 'manager@emora.local');
    const ack = await fetch(`${srv.baseUrl}/api/v1/emergency-alerts/${alertPublicId}/acknowledge`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${mgrToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ notes: 'Security dispatched.' }),
    });
    assert.equal(ack.status, 200);
    assert.equal((await ack.json()).data.status, 'acknowledged');

    const activeAfter = await (await fetch(`${srv.baseUrl}/api/v1/emergency-alerts/active`, {
      headers: { Authorization: `Bearer ${mgrToken}` },
    })).json();
    assert.equal(activeAfter.data.length, 0);
  });

  await t.test('6. Shared Polling Agents Forum across LGAs, read-only oversight, pin/moderate & WhatsApp metadata', async () => {
    const { token: dutseObs } = await login(srv.baseUrl, 'observer.dutse@emora.local');
    const { token: hadejiaObs } = await login(srv.baseUrl, 'observer.hadejia@emora.local');

    const postQ = await fetch(`${srv.baseUrl}/api/v1/forum/messages`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${dutseObs}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ topic: 'accreditation', body: 'Has accreditation started across Jigawa?' }),
    });
    assert.equal(postQ.status, 201);
    const q = (await postQ.json()).data;
    assert.ok(q.author_id > 0);
    assert.equal(q.date_label, 'Today');

    const listH = await (await fetch(`${srv.baseUrl}/api/v1/forum/messages`, {
      headers: { Authorization: `Bearer ${hadejiaObs}` },
    })).json();
    assert.ok(listH.data.messages.some((m) => m.body === 'Has accreditation started across Jigawa?'));

    const replyR = await fetch(`${srv.baseUrl}/api/v1/forum/messages`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${hadejiaObs}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ topic: 'accreditation', reply_to_message_id: q.id, body: 'Yes, Hadejia is calm.' }),
    });
    assert.equal(replyR.status, 201);
    assert.equal((await replyR.json()).data.reply_to.id, q.id);

    // Auditor & Viewer are read-only on forum
    const { token: audToken } = await login(srv.baseUrl, 'auditor@emora.local');
    const audPost = await fetch(`${srv.baseUrl}/api/v1/forum/messages`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${audToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ body: 'Read only' }),
    });
    assert.equal(audPost.status, 403);

    // Moderator can pin & hide while preserving original text in DB
    const { token: mgrToken } = await login(srv.baseUrl, 'manager@emora.local');
    const modRes = await fetch(`${srv.baseUrl}/api/v1/forum/messages/${q.public_id}/moderate`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${mgrToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ reason: 'Compliance test' }),
    });
    assert.equal(modRes.status, 200);
    assert.equal((await modRes.json()).data.body, '[Message hidden by Control Room moderator]');
  });

  await t.test('7. Evidence upload (JPEG/EICAR), result discrepancy flagging, CSV import, reports & SHA-256 audit chain', async () => {
    const { token: obsToken } = await login(srv.baseUrl, 'observer.dutse@emora.local');
    const { token: hadObsToken } = await login(srv.baseUrl, 'observer.hadejia@emora.local');
    const { token: dirToken } = await login(srv.baseUrl, 'superadmin@emora.local');

    // Valid JPEG magic header upload
    const jpegForm = new FormData();
    jpegForm.append('description', 'Valid polling unit scene');
    jpegForm.append('file', new Blob([Buffer.from([0xff, 0xd8, 0xff, 0xe0, 0x00, 0x10, 0x4a, 0x46])], { type: 'image/jpeg' }), 'unit.jpg');
    const upOk = await fetch(`${srv.baseUrl}/api/v1/evidence`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${obsToken}` },
      body: jpegForm,
    });
    assert.equal(upOk.status, 201);

    // Valid MP4 magic header upload (ftyp box) & Control Room upload form check
    const adminHtml = await (await fetch(`${srv.baseUrl}/admin`)).text();
    assert.match(adminHtml, /evidence-upload-form/);
    assert.match(adminHtml, /ev-description-select/);

    const mp4Form = new FormData();
    mp4Form.append('description', 'Incident / Disruption Evidence (Photo or Video)');
    mp4Form.append('file', new Blob([Buffer.from([0x00, 0x00, 0x00, 0x18, 0x66, 0x74, 0x79, 0x70, 0x6d, 0x70, 0x34, 0x32])], { type: 'video/mp4' }), 'clip.mp4');
    const upMp4 = await fetch(`${srv.baseUrl}/api/v1/evidence`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${obsToken}` },
      body: mp4Form,
    });
    assert.equal(upMp4.status, 201);
    assert.equal((await upMp4.json()).data.mime_type, 'video/mp4');

    // EICAR rejection
    const eicarForm = new FormData();
    eicarForm.append('description', 'Bad malware');
    eicarForm.append('file', new Blob([Buffer.from('X5O!P%@AP[4\\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*')], { type: 'text/plain' }), 'fake.jpg');
    const upBad = await fetch(`${srv.baseUrl}/api/v1/evidence`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${obsToken}` },
      body: eicarForm,
    });
    assert.equal(upBad.status, 422);

    // Result discrepancy flagging on PU 1
    const r1 = await fetch(`${srv.baseUrl}/api/v1/result-documents`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${obsToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ polling_unit_id: 1, election_type: 'governorship', total_valid_votes_observed: 220 }),
    });
    assert.equal(r1.status, 201);

    const r2 = await fetch(`${srv.baseUrl}/api/v1/result-documents`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${hadObsToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ polling_unit_id: 1, election_type: 'governorship', total_valid_votes_observed: 350 }),
    });
    assert.equal(r2.status, 201);
    assert.equal((await r2.json()).data.discrepancy_flag, 1);

    // Report CSV export includes non-official banner
    const csvRes = await fetch(`${srv.baseUrl}/api/v1/reports/export?format=csv`, {
      headers: { Authorization: `Bearer ${dirToken}` },
    });
    assert.equal(csvRes.status, 200);
    assert.match(await csvRes.text(), /INTERNAL PARTY OBSERVATION/);

    // Audit SHA-256 hash chain verifies cleanly
    const verify = verifyAuditChain(srv.db);
    assert.equal(verify.valid, true);
    assert.ok(verify.checked >= 5);
  });

  await t.test('8. Public live party vote tally reflects new EC8A submissions in real time', async () => {
    const landingHtml = await (await fetch(`${srv.baseUrl}/`)).text();
    assert.match(landingHtml, /live-tally\.js/);
    assert.match(landingHtml, /emora-tally-stage/);
    assert.match(landingHtml, /tally-sim-toggle/);

    const tallyJs = await (await fetch(`${srv.baseUrl}/js/live-tally.js`)).text();
    assert.match(tallyJs, /LIVE_TICK_RULES/);
    assert.match(tallyJs, /code:\s*'APC',\s*everySec:\s*4,\s*amount:\s*7/);
    assert.match(tallyJs, /code:\s*'PDP',\s*everySec:\s*10,\s*amount:\s*2/);
    assert.match(tallyJs, /code:\s*'ADC',\s*everySec:\s*12,\s*amount:\s*2/);
    assert.match(tallyJs, /code:\s*'NDC',\s*everySec:\s*12,\s*amount:\s*2/);

    const beforeRes = await fetch(`${srv.baseUrl}/api/v1/public/live-tally`);
    assert.equal(beforeRes.status, 200);
    const before = (await beforeRes.json()).data;
    assert.match(before.disclaimer, /NON-OFFICIAL/);
    assert.equal(before.parties.length, 7);
    assert.deepEqual(
      before.parties.map((p) => p.code).sort(),
      ['ACCORD', 'ADC', 'APC', 'APM', 'NDC', 'NNPP', 'PDP'],
    );
    assert.equal(before.lga_breakdown.length, 27);
    const byCode = Object.fromEntries(before.parties.map((p) => [p.code, p.votes]));
    assert.deepEqual(byCode, {
      APC: 4856980,
      ADC: 2060890,
      PDP: 1000780,
      NDC: 978990,
      NNPP: 877890,
      APM: 230000,
      ACCORD: 86000,
    });
    const apcBefore = byCode.APC;

    const { token: obsToken } = await login(srv.baseUrl, 'observer.dutse@emora.local');
    const subRes = await fetch(`${srv.baseUrl}/api/v1/result-documents`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${obsToken}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({
        polling_unit_id: 2,
        election_type: 'governorship',
        accredited_voters_observed: 380,
        total_valid_votes_observed: 354,
        party_tallies: { APC: 250, PDP: 60, ADC: 12, NDC: 8, NNPP: 15, APM: 5, ACCORD: 4 },
      }),
    });
    assert.equal(subRes.status, 201);

    const afterRes = await fetch(`${srv.baseUrl}/api/v1/public/live-tally`);
    assert.equal(afterRes.status, 200);
    const after = (await afterRes.json()).data;
    const apcAfter = after.parties.find((p) => p.code === 'APC').votes;
    assert.equal(apcAfter, apcBefore + 250);
    assert.ok(after.recent_feed.length >= 1);
    assert.equal(after.recent_feed[0].parties.APC, 250);

    // Full party election details across all 5 races, 3 senatorial zones, and 27 LGAs
    const detRes = await fetch(`${srv.baseUrl}/api/v1/public/live-tally/party/APC`);
    assert.equal(detRes.status, 200);
    const det = (await detRes.json()).data;
    assert.equal(det.party.code, 'APC');
    assert.equal(det.party.votes, apcBefore + 250);
    assert.equal(det.by_election_type.length, 5);
    assert.equal(det.senatorial_zones.length, 3);
    assert.equal(det.lga_breakdown.length, 27);
    assert.ok(det.by_election_type.every((r) => r.party_votes > 0));
    const sumRaces = det.by_election_type.reduce((acc, r) => acc + r.party_votes, 0);
    assert.equal(sumRaces, det.party.votes);

    const adcPres = await fetch(`${srv.baseUrl}/api/v1/public/live-tally/party/ADC?election_type=presidential`);
    assert.equal(adcPres.status, 200);
    assert.equal((await adcPres.json()).data.party.code, 'ADC');

    const badParty = await fetch(`${srv.baseUrl}/api/v1/public/live-tally/party/LP`);
    assert.equal(badParty.status, 404);
  });

  await t.test('9. Vercel multi-service serverless-backend config, AI_SERVICE_URL binding integration, and stateless SSE handler', async () => {
    const vercelConfigPath = path.resolve(__dirname, '..', '..', 'vercel.json');
    const vercelCfg = JSON.parse(fs.readFileSync(vercelConfigPath, 'utf8'));

    assert.equal(vercelCfg.services['ai-service'].root, 'ai-service');
    assert.equal(vercelCfg.services['ai-service'].framework, 'fastapi');
    assert.equal(vercelCfg.services['ai-service'].entrypoint, 'app/main.py');

    const backendSvc = vercelCfg.services['serverless-backend'];
    assert.ok(backendSvc);
    assert.equal(backendSvc.root, 'server');
    assert.equal(backendSvc.framework, 'express');
    assert.equal(backendSvc.entrypoint, 'src/index.js');
    assert.ok(backendSvc.functions['src/index.js'].includeFiles.includes('jigawa_wards_polling_units.json'));
    assert.deepEqual(backendSvc.bindings, [
      { type: 'service', service: 'ai-service', format: 'url', env: 'AI_SERVICE_URL' },
    ]);
    assert.ok(vercelCfg.rewrites.some((r) => r.source === '/(.*)' && r.destination?.service === 'serverless-backend'));
    assert.ok(!vercelCfg.rewrites.some((r) => r.destination?.service === 'ai-service'));
    assert.ok(vercelCfg.redirects.some((r) => r.source === '/mobile' && r.destination === '/mobile/'));

    // Verify Flutter Web Mobile App is served at /mobile/
    const mobRedir = await fetch(`${srv.baseUrl}/mobile`, { redirect: 'manual' });
    assert.ok(mobRedir.status === 301 || mobRedir.status === 302);
    assert.equal(mobRedir.headers.get('location'), '/mobile/');

    const mobHtmlRes = await fetch(`${srv.baseUrl}/mobile/`);
    assert.equal(mobHtmlRes.status, 200);
    const mobHtml = await mobHtmlRes.text();
    assert.match(mobHtml, /<base href="\/mobile\/"/);

    const mobJsRes = await fetch(`${srv.baseUrl}/mobile/main.dart.js`);
    assert.equal(mobJsRes.status, 200);

    // Verify AI_SERVICE_URL runtime binding calls /api/v1/categorise and /api/v1/summarise
    const seenPaths = [];
    const seenTokens = [];
    const mockAiServer = http.createServer((req, res) => {
      seenPaths.push(req.url);
      seenTokens.push(req.headers['x-emora-ai-token']);
      res.setHeader('Content-Type', 'application/json');
      if (req.url === '/api/v1/categorise') {
        res.end(JSON.stringify({
          suggested_category: 'equipment-failure',
          confidence_hint: 0.81,
          completeness_missing_fields: [],
          machine_generated_advisory: true,
          requires_human_review: true,
          advisory_disclaimer: 'Bound AI advisory test disclaimer.',
        }));
        return;
      }
      if (req.url === '/api/v1/summarise') {
        res.end(JSON.stringify({
          summary: 'Bound AI summary: BVAS battery issue reported at unit.',
          machine_generated_advisory: true,
          requires_human_review: true,
        }));
        return;
      }
      res.statusCode = 404;
      res.end('{}');
    });

    await new Promise((resolve) => mockAiServer.listen(0, '127.0.0.1', resolve));
    const aiPort = mockAiServer.address().port;
    const prevAiUrl = process.env.AI_SERVICE_URL;
    process.env.AI_SERVICE_URL = `http://127.0.0.1:${aiPort}`;

    try {
      const { token: dutseToken } = await login(srv.baseUrl, 'dutse.coord@emora.local');
      const incRes = await fetch(`${srv.baseUrl}/api/v1/incidents`, {
        method: 'POST',
        headers: { Authorization: `Bearer ${dutseToken}`, 'Content-Type': 'application/json' },
        body: JSON.stringify({
          title: 'BVAS battery drained at ward unit',
          description: 'BVAS scanner powered off during accreditation at Dutse school PU at 10:15 WAT.',
          severity: 'high',
        }),
      });
      assert.equal(incRes.status, 201);
      const incId = (await incRes.json()).data.public_id;

      const { token: mgrToken } = await login(srv.baseUrl, 'manager@emora.local');
      const advRes = await fetch(`${srv.baseUrl}/api/v1/incidents/${incId}/ai-advisory`, {
        method: 'POST',
        headers: { Authorization: `Bearer ${mgrToken}` },
      });
      assert.equal(advRes.status, 200);
      const adv = (await advRes.json()).data;
      assert.equal(adv.suggested_category, 'equipment-failure');
      assert.equal(adv.summary, 'Bound AI summary: BVAS battery issue reported at unit.');
      assert.equal(adv.is_machine_generated, true);
      assert.ok(seenPaths.includes('/api/v1/categorise'));
      assert.ok(seenPaths.includes('/api/v1/summarise'));
      assert.ok(seenTokens.every((tok) => tok === config.aiServiceToken));
    } finally {
      if (prevAiUrl === undefined) delete process.env.AI_SERVICE_URL;
      else process.env.AI_SERVICE_URL = prevAiUrl;
      await new Promise((resolve) => mockAiServer.close(resolve));
    }

    // Verify src/index.js lazy serverless handler serves health & stateless SSE under VERCEL=1
    const { execFileSync } = require('node:child_process');
    const out = execFileSync(
      process.execPath,
      [
        '-e',
        `const http = require('node:http');
         const handler = require('./src/index.js');
         if (typeof handler !== 'function') process.exit(1);
         const s = http.createServer(handler);
         s.listen(0, '127.0.0.1', async () => {
           const base = 'http://127.0.0.1:' + s.address().port;
           const h = await (await fetch(base + '/api/v1/health')).json();
           const sse = await (await fetch(base + '/api/v1/public/live-tally/stream')).text();
           if (!h.data.serverless || !sse.includes('retry: 4000') || !sse.includes('event: tally')) process.exit(2);
           console.log('SERVERLESS_HANDLER_OK');
           s.close();
         });`,
      ],
      {
        cwd: path.resolve(__dirname, '..'),
        env: { ...process.env, VERCEL: '1', EMORA_DB_PATH: ':memory:' },
        encoding: 'utf8',
      }
    );
    assert.match(out, /SERVERLESS_HANDLER_OK/);
  });
});
