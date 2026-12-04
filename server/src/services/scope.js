const GLOBAL_ROLES = new Set(['super_admin', 'cybersecurity_admin', 'auditor']);
const STATE_ROLES = new Set([
  'state_director',
  'control_room_manager',
  'incident_response_officer',
  'evidence_officer',
  'legal_compliance_officer',
  'management_viewer',
]);

const ROLE_PERMISSIONS = {
  super_admin: ['*'],
  state_director: [
    'admin.panel', 'dashboard.view', 'geography.view', 'geography.import',
    'observers.view', 'observers.create', 'observations.view', 'observations.review',
    'incidents.view', 'incidents.create', 'incidents.update', 'incidents.assign', 'incidents.escalate', 'incidents.review', 'incidents.close.approve',
    'evidence.view', 'evidence.upload', 'evidence.download_original',
    'results.view', 'results.review', 'gis.view', 'gis.exact_coordinates',
    'reports.view', 'reports.export', 'ai.advisory.trigger', 'audit.view', 'notifications.view',
  ],
  control_room_manager: [
    'admin.panel', 'dashboard.view', 'geography.view', 'observers.view', 'observers.create',
    'observations.view', 'observations.review',
    'incidents.view', 'incidents.create', 'incidents.update', 'incidents.assign', 'incidents.escalate', 'incidents.review', 'incidents.close.approve',
    'evidence.view', 'evidence.upload', 'evidence.download_original',
    'results.view', 'results.submit', 'results.review', 'gis.view', 'gis.exact_coordinates',
    'reports.view', 'reports.export', 'ai.advisory.trigger', 'notifications.view',
  ],
  lga_coordinator: [
    'admin.panel', 'dashboard.view', 'geography.view', 'observers.view',
    'observations.view', 'observations.create',
    'incidents.view', 'incidents.create', 'incidents.update',
    'evidence.view', 'evidence.upload', 'results.view', 'results.submit',
    'gis.view', 'reports.view', 'reports.export', 'notifications.view',
  ],
  ward_coordinator: [
    'admin.panel', 'dashboard.view', 'geography.view', 'observers.view',
    'observations.view', 'observations.create',
    'incidents.view', 'incidents.create', 'incidents.update',
    'evidence.view', 'evidence.upload', 'gis.view', 'notifications.view',
  ],
  field_observer: [
    'geography.view', 'observers.view',
    'observations.view', 'observations.create',
    'incidents.view', 'incidents.create',
    'evidence.upload', 'results.submit', 'notifications.view',
  ],
  incident_response_officer: [
    'admin.panel', 'dashboard.view', 'geography.view', 'observers.view',
    'observations.view', 'observations.review',
    'incidents.view', 'incidents.update', 'incidents.assign', 'incidents.review',
    'evidence.view', 'evidence.upload', 'evidence.download_original',
    'gis.view', 'gis.exact_coordinates', 'reports.view', 'reports.export', 'ai.advisory.trigger', 'notifications.view',
  ],
  evidence_officer: [
    'admin.panel', 'dashboard.view', 'geography.view',
    'evidence.view', 'evidence.upload', 'evidence.download_original',
    'results.view', 'gis.view', 'reports.view', 'notifications.view',
  ],
  legal_compliance_officer: [
    'admin.panel', 'dashboard.view', 'geography.view', 'observations.view', 'observations.review',
    'incidents.view', 'incidents.escalate', 'incidents.review', 'incidents.close.approve',
    'evidence.view', 'evidence.download_original', 'results.view', 'results.review',
    'gis.view', 'gis.exact_coordinates', 'reports.view', 'reports.export', 'audit.view', 'notifications.view',
  ],
  cybersecurity_admin: [
    'admin.panel', 'dashboard.view', 'audit.view', 'audit.verify', 'notifications.view',
  ],
  management_viewer: [
    'admin.panel', 'dashboard.view', 'geography.view', 'observers.view',
    'observations.view', 'incidents.view', 'results.view', 'gis.view', 'reports.view', 'notifications.view',
  ],
  auditor: [
    'admin.panel', 'dashboard.view', 'geography.view', 'observers.view',
    'observations.view', 'incidents.view', 'evidence.view', 'results.view',
    'gis.view', 'reports.view', 'audit.view', 'audit.verify', 'notifications.view',
  ],
};

function hasPermission(user, perm) {
  if (!user) return false;
  const perms = ROLE_PERMISSIONS[user.role] || [];
  return perms.includes('*') || perms.includes(perm);
}

function isGlobal(user) {
  return Boolean(user && GLOBAL_ROLES.has(user.role));
}

function isStateWide(user) {
  return Boolean(user && STATE_ROLES.has(user.role));
}

function coordinateTierFor(user) {
  if (!user) return 'none';
  if (['super_admin', 'state_director', 'control_room_manager', 'incident_response_officer', 'legal_compliance_officer'].includes(user.role)) {
    return 'exact';
  }
  if (['lga_coordinator', 'ward_coordinator', 'evidence_officer'].includes(user.role)) {
    return 'ward_centroid';
  }
  if (['management_viewer', 'auditor'].includes(user.role)) {
    return 'lga_aggregate';
  }
  return 'none';
}

function geoWhereClause(user, alias, ownerColumn = 'user_id') {
  const prefix = alias ? `${alias}.` : '';
  if (isGlobal(user)) {
    return { sql: '1 = 1', params: [] };
  }
  if (isStateWide(user)) {
    return user.assigned_state_id
      ? { sql: `${prefix}state_id = ?`, params: [user.assigned_state_id] }
      : { sql: '1 = 0', params: [] };
  }
  if (user.role === 'lga_coordinator') {
    return user.assigned_lga_id
      ? { sql: `${prefix}lga_id = ?`, params: [user.assigned_lga_id] }
      : { sql: '1 = 0', params: [] };
  }
  if (user.role === 'ward_coordinator') {
    return user.assigned_ward_id
      ? { sql: `${prefix}ward_id = ?`, params: [user.assigned_ward_id] }
      : { sql: '1 = 0', params: [] };
  }
  return { sql: `${prefix}${ownerColumn} = ?`, params: [user.id] };
}

function canAccessRecord(user, record, ownerColumn = 'user_id') {
  if (!user || !record) return false;
  if (isGlobal(user)) return true;
  if (isStateWide(user)) {
    return user.assigned_state_id !== null && Number(record.state_id) === Number(user.assigned_state_id);
  }
  if (user.role === 'lga_coordinator') {
    return user.assigned_lga_id !== null && Number(record.lga_id) === Number(user.assigned_lga_id);
  }
  if (user.role === 'ward_coordinator') {
    return user.assigned_ward_id !== null && Number(record.ward_id) === Number(user.assigned_ward_id);
  }
  return Number(record[ownerColumn]) === Number(user.id);
}

module.exports = {
  hasPermission,
  isGlobal,
  isStateWide,
  coordinateTierFor,
  geoWhereClause,
  canAccessRecord,
};
