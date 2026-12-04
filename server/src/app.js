const express = require('express');
const helmet = require('helmet');
const cookieParser = require('cookie-parser');
const config = require('./config');
const { createApiRouter } = require('./routes/api');
const { createWebRouter } = require('./routes/web');

function createApp(db) {
  const app = express();

  app.use(
    helmet({
      contentSecurityPolicy: false,
    })
  );
  app.use(express.json({ limit: '4mb' }));
  app.use(express.urlencoded({ extended: true }));
  app.use(cookieParser());
  app.use(express.static(config.publicDir));

  app.use('/api/v1', createApiRouter(db));
  app.use('/', createWebRouter());

  app.use((err, _req, res, _next) => {
    const status = err.statusCode || 500;
    return res.status(status).json({
      message: err.message || 'Internal server error',
    });
  });

  return app;
}

module.exports = { createApp };
