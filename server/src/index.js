const config = require('./config');
const { createDatabase } = require('./db/database');
const { seedDatabase } = require('./db/seed');
const { createApp } = require('./app');

let cachedApp = null;

function getApp() {
  if (!cachedApp) {
    const db = createDatabase(config.dbPath);
    seedDatabase(db);
    cachedApp = createApp(db);
  }
  return cachedApp;
}

function handler(req, res) {
  return getApp()(req, res);
}

handler.getApp = getApp;

if (require.main === module) {
  getApp().listen(config.port, config.host, () => {
    console.log(`E-Mora Node.js server listening on http://${config.host}:${config.port}`);
  });
}

module.exports = handler;
