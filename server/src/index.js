const config = require('./config');
const { createDatabase } = require('./db/database');
const { seedDatabase } = require('./db/seed');
const { createApp } = require('./app');

const db = createDatabase(config.dbPath);
seedDatabase(db);

const app = createApp(db);

app.listen(config.port, config.host, () => {
  console.log(`E-Mora Node.js server listening on http://${config.host}:${config.port}`);
});
