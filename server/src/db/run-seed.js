const config = require('../config');
const { createDatabase } = require('./database');
const { seedDatabase } = require('./seed');

const start = Date.now();
const db = createDatabase(config.dbPath);
seedDatabase(db);

const counts = {
  states: db.prepare('SELECT COUNT(*) as c FROM states').get().c,
  lgas: db.prepare('SELECT COUNT(*) as c FROM local_government_areas').get().c,
  wards: db.prepare('SELECT COUNT(*) as c FROM wards').get().c,
  polling_units: db.prepare('SELECT COUNT(*) as c FROM polling_units').get().c,
  users: db.prepare('SELECT COUNT(*) as c FROM users').get().c,
};

console.log(`Seeded Jigawa E-Mora Node SQLite in ${Date.now() - start} ms:`, counts);
db.close();
