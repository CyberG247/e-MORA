const path = require('node:path');
const express = require('express');

function createWebRouter() {
  const router = express.Router();
  const pagesDir = path.join(__dirname, '..', '..', 'public', 'pages');
  const mobileDir = path.join(__dirname, '..', '..', 'public', 'mobile');

  router.get('/', (_req, res) => res.sendFile(path.join(pagesDir, 'landing.html')));
  router.get('/mobile', (_req, res) => res.redirect(302, '/mobile/'));
  router.get('/mobile/', (_req, res) => res.sendFile(path.join(mobileDir, 'index.html')));
  router.get('/admin', (_req, res) => res.sendFile(path.join(pagesDir, 'admin.html')));
  router.get('/admin/login', (_req, res) => res.sendFile(path.join(pagesDir, 'admin.html')));
  router.get('/admin/gis-operational-map', (_req, res) => res.sendFile(path.join(pagesDir, 'admin.html')));
  router.get('/admin/polling-agents-forum', (_req, res) => res.sendFile(path.join(pagesDir, 'admin.html')));
  router.get('/emergency', (_req, res) => res.sendFile(path.join(pagesDir, 'emergency.html')));
  router.get('/emergency/login', (_req, res) => res.sendFile(path.join(pagesDir, 'emergency.html')));
  router.get('/forum', (_req, res) => res.sendFile(path.join(pagesDir, 'forum.html')));

  return router;
}

module.exports = { createWebRouter };
