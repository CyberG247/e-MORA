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
  app.use((req, res, next) => {
    const origin = req.headers.origin;
    if (origin && /^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/i.test(origin)) {
      res.setHeader('Access-Control-Allow-Origin', origin);
      res.setHeader('Vary', 'Origin');
      res.setHeader('Access-Control-Allow-Credentials', 'true');
      res.setHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, Accept');
      res.setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
      if (req.method === 'OPTIONS') return res.status(204).end();
    }
    return next();
  });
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
