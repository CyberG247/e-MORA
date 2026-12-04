const { isAccountActive, isAccountLocked, resolveToken } = require('../services/security');
const { hasPermission } = require('../services/scope');

function extractToken(req) {
  const authHeader = req.headers.authorization || '';
  if (authHeader.startsWith('Bearer ')) {
    return authHeader.slice(7).trim();
  }
  if (req.cookies && req.cookies.emora_session) {
    return String(req.cookies.emora_session);
  }
  return null;
}

function authenticate(db) {
  return (req, res, next) => {
    const rawToken = extractToken(req);
    const user = resolveToken(db, rawToken);
    if (!user) {
      return res.status(401).json({ message: 'Unauthenticated. Please sign in.' });
    }
    if (!isAccountActive(user) || isAccountLocked(user)) {
      return res.status(403).json({ message: 'Account is inactive, pending approval, expired, or locked.' });
    }
    req.user = user;
    req.rawToken = rawToken;
    return next();
  };
}

function requirePermission(perm) {
  return (req, res, next) => {
    if (!req.user || !hasPermission(req.user, perm)) {
      return res.status(403).json({ message: `Forbidden: missing permission '${perm}'.` });
    }
    return next();
  };
}

module.exports = {
  extractToken,
  authenticate,
  requirePermission,
};
