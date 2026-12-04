<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'group' => 'branding',
                'key' => 'system.name',
                'value' => ['text' => 'E-Mora (Election Monitoring, Observation, Reporting & Analysis)'],
                'description' => 'Official platform display name',
            ],
            [
                'group' => 'compliance',
                'key' => 'compliance.non_official_disclaimer',
                'value' => ['text' => 'INTERNAL PARTY OBSERVATION — NON-OFFICIAL DATA (NOT AFFILIATED WITH INEC)'],
                'description' => 'Mandatory non-official disclaimer rendered across dashboards, API responses, and exports',
            ],
            [
                'group' => 'retention',
                'key' => 'retention.sync_logs_days',
                'value' => ['days' => 90],
                'description' => 'Retention period in days for mobile synchronisation telemetry logs',
            ],
            [
                'group' => 'retention',
                'key' => 'retention.operational_records_days',
                'value' => ['days' => 1825],
                'description' => 'Baseline 5-year retention schedule for election observation and audit records subject to legal review',
            ],
            [
                'group' => 'security',
                'key' => 'security.max_failed_login_attempts',
                'value' => ['count' => 5, 'lockout_minutes' => 15],
                'description' => 'Failed login threshold before temporary account lockout',
            ],
        ];

        foreach ($settings as $item) {
            SystemSetting::query()->updateOrCreate(
                ['key' => $item['key']],
                $item
            );
        }
    }
}
