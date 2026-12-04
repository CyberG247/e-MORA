<?php

return [
    'name' => 'E-Mora',
    'full_name' => 'E-Mora (Election Monitoring, Observation, Reporting & Analysis)',
    'organisation' => 'SecureNet Infrastructure Consult Limited',
    'tagline' => 'Situational Awareness. Responsible Reporting. Secure Operations.',
    'disclaimer' => 'INTERNAL PARTY OBSERVATION — NON-OFFICIAL DATA (NOT AFFILIATED WITH INEC)',

    'palette' => [
        'primary_green' => '#008751',
        'deep_forest' => '#005A36',
        'crisp_white' => '#FFFFFF',
        'warm_neutral' => '#F6F9F7',
        'dark_command' => '#0B1510',
        'advisory_gold' => '#B4821E',
        'critical_crimson' => '#DC2626',
    ],

    'security' => [
        'max_failed_login_attempts' => (int) env('EMORA_MAX_FAILED_LOGINS', 5),
        'lockout_minutes' => (int) env('EMORA_LOCKOUT_MINUTES', 15),
        'sanctum_token_ttl_minutes' => (int) env('EMORA_TOKEN_TTL_MINUTES', 720),
        'require_mfa_for_web_roles' => (bool) env('EMORA_REQUIRE_MFA_WEB', true),
    ],

    'evidence' => [
        'quarantine_disk' => env('EMORA_EVIDENCE_QUARANTINE_DISK', 'evidence_quarantine'),
        'originals_disk' => env('EMORA_EVIDENCE_ORIGINALS_DISK', 'evidence_originals'),
        'previews_disk' => env('EMORA_EVIDENCE_PREVIEWS_DISK', 'evidence_previews'),
        'malware_scanner' => env('EMORA_MALWARE_SCANNER', 'signature'),
        'clamav_host' => env('EMORA_CLAMAV_HOST', '127.0.0.1'),
        'clamav_port' => (int) env('EMORA_CLAMAV_PORT', 3310),
        'max_file_bytes' => [
            'image/jpeg' => 25 * 1024 * 1024,
            'image/png' => 25 * 1024 * 1024,
            'application/pdf' => 25 * 1024 * 1024,
            'video/mp4' => 100 * 1024 * 1024,
        ],
        'allowed_mime_extensions' => [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'application/pdf' => ['pdf'],
            'video/mp4' => ['mp4'],
        ],
    ],

    'ai_service' => [
        'enabled' => (bool) env('EMORA_AI_ENABLED', true),
        'base_url' => env('EMORA_AI_BASE_URL', 'http://127.0.0.1:8090'),
        'token' => env('EMORA_AI_TOKEN', 'emora-internal-ai-dev-token'),
        'timeout_seconds' => (int) env('EMORA_AI_TIMEOUT_SECONDS', 5),
    ],

    'demo_user_password' => env('EMORA_DEMO_PASSWORD', 'Emora@2026!Secure'),
];
