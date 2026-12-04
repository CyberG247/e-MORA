const config = require('../config');
const { createDatabase } = require('./database');
const { verifyAuditChain } = require('../services/security');

const db = createDatabase(config.dbPath);
const res = verifyAuditChain(db);
db.close();

if (!res.valid) {
  console.error(`Audit chain verification FAILED at entry #${res.broken_id} (${res.reason}).`);
  process.exit(1);
}

console.log(`Audit hash chain verified cleanly (${res.checked} entries checked).`);
