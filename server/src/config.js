const path = require('node:path');

const SERVER_ROOT = path.resolve(__dirname, '..');
const DATA_ROOT = process.env.VERCEL ? path.join('/tmp', 'emora') : SERVER_ROOT;

module.exports = {
  port: Number(process.env.PORT || 8088),
  host: process.env.HOST || '127.0.0.1',
  dbPath: process.env.EMORA_DB_PATH || path.join(DATA_ROOT, process.env.VERCEL ? 'emora.sqlite' : path.join('data', 'emora.sqlite')),
  geographyJsonPath: path.join(SERVER_ROOT, 'data', 'jigawa_wards_polling_units.json'),
  evidenceDir: process.env.EMORA_EVIDENCE_DIR || path.join(DATA_ROOT, process.env.VERCEL ? 'evidence' : path.join('storage', 'evidence')),
  publicDir: path.join(SERVER_ROOT, 'public'),
  get aiServiceUrl() {
    return process.env.AI_SERVICE_URL || process.env.EMORA_AI_URL || 'http://127.0.0.1:8090';
  },
  get aiServiceToken() {
    return process.env.EMORA_AI_TOKEN || process.env.EMORA_AI_KEY || 'emora-internal-ai-dev-token';
  },
  get aiServiceKey() {
    return this.aiServiceToken;
  },
  demoPassword: process.env.EMORA_DEMO_PASSWORD || 'Emora@2026!Secure',
  googleMapsApiKey: (process.env.GOOGLE_MAPS_API_KEY || '').trim(),
  disclaimer: 'E-Mora — Internal Party Observation System • Non-Official Data (Not Affiliated with INEC)',
  organization: 'SecureNet Infrastructure Consult Limited',
  palette: {
    apcGreen: '#3BA656',
    apcGreenDeep: '#267D3E',
    apcWhite: '#FFFFFF',
    apcBlue: '#5DC4E7',
    apcBlueDeep: '#1E9FD0',
    apcRed: '#E62B34',
    apcRedDeep: '#C51D25',
    apcBroom: '#885623',
    ink: '#111827',
    muted: '#526071',
  },
};
