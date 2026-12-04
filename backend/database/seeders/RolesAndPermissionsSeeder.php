<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissionsByModule = [
            'users' => ['users.view', 'users.create', 'users.update', 'users.approve', 'users.suspend', 'users.mfa.manage'],
            'geography' => ['geography.view', 'geography.manage', 'geography.import'],
            'observers' => ['observers.view', 'observers.create', 'observers.update', 'observers.approve', 'observers.export'],
            'observations' => ['observations.view', 'observations.create', 'observations.review'],
            'incidents' => ['incidents.view', 'incidents.create', 'incidents.update', 'incidents.assign', 'incidents.escalate', 'incidents.review', 'incidents.close.approve'],
            'evidence' => ['evidence.view', 'evidence.upload', 'evidence.download_original', 'evidence.custody.manage', 'evidence.export'],
            'results_review' => ['results.view', 'results.submit', 'results.transcribe', 'results.review'],
            'gis' => ['gis.view', 'gis.exact_coordinates'],
            'reporting' => ['reports.view', 'reports.export', 'dashboard.view'],
            'ai' => ['ai.advisory.trigger', 'ai.advisory.view'],
            'audit' => ['audit.view', 'audit.verify', 'audit.export'],
            'system' => ['system.settings.manage', 'announcements.manage', 'notifications.view'],
        ];

        $allPermissionNames = [];
        foreach ($permissionsByModule as $module => $names) {
            foreach ($names as $name) {
                Permission::query()->updateOrCreate(
                    ['name' => $name, 'guard_name' => 'web'],
                    ['module' => $module]
                );
                $allPermissionNames[] = $name;
            }
        }

        $roles = [
            'super_admin' => [
                'description' => 'Super Administrator — full system configuration and oversight',
                'geo_scope_level' => 'national',
                'permissions' => $allPermissionNames,
            ],
            'state_director' => [
                'description' => 'State Election Operations Director — state-wide command & approvals',
                'geo_scope_level' => 'state',
                'permissions' => [
                    'users.view', 'users.approve',
                    'geography.view', 'geography.manage', 'geography.import',
                    'observers.view', 'observers.create', 'observers.update', 'observers.approve', 'observers.export',
                    'observations.view', 'observations.review',
                    'incidents.view', 'incidents.create', 'incidents.update', 'incidents.assign', 'incidents.escalate', 'incidents.review', 'incidents.close.approve',
                    'evidence.view', 'evidence.upload', 'evidence.download_original', 'evidence.export',
                    'results.view', 'results.review',
                    'gis.view', 'gis.exact_coordinates',
                    'reports.view', 'reports.export', 'dashboard.view',
                    'ai.advisory.trigger', 'ai.advisory.view',
                    'audit.view', 'announcements.manage', 'notifications.view',
                ],
            ],
            'control_room_manager' => [
                'description' => 'Control Room Manager — live triage, assignment, and monitoring',
                'geo_scope_level' => 'state',
                'permissions' => [
                    'users.view',
                    'geography.view',
                    'observers.view', 'observers.update',
                    'observations.view', 'observations.review',
                    'incidents.view', 'incidents.create', 'incidents.update', 'incidents.assign', 'incidents.escalate', 'incidents.review', 'incidents.close.approve',
                    'evidence.view', 'evidence.upload', 'evidence.download_original',
                    'results.view', 'results.submit', 'results.transcribe', 'results.review',
                    'gis.view', 'gis.exact_coordinates',
                    'reports.view', 'reports.export', 'dashboard.view',
                    'ai.advisory.trigger', 'ai.advisory.view',
                    'announcements.manage', 'notifications.view',
                ],
            ],
            'lga_coordinator' => [
                'description' => 'LGA Coordinator — restricted strictly to assigned Local Government Area',
                'geo_scope_level' => 'lga',
                'permissions' => [
                    'geography.view',
                    'observers.view',
                    'observations.view', 'observations.create',
                    'incidents.view', 'incidents.create', 'incidents.update',
                    'evidence.view', 'evidence.upload',
                    'results.view', 'results.submit', 'results.transcribe',
                    'gis.view',
                    'reports.view', 'reports.export', 'dashboard.view',
                    'notifications.view',
                ],
            ],
            'ward_coordinator' => [
                'description' => 'Ward Coordinator — restricted strictly to assigned Ward',
                'geo_scope_level' => 'ward',
                'permissions' => [
                    'geography.view',
                    'observers.view',
                    'observations.view', 'observations.create',
                    'incidents.view', 'incidents.create', 'incidents.update',
                    'evidence.view', 'evidence.upload',
                    'gis.view',
                    'notifications.view',
                ],
            ],
            'field_observer' => [
                'description' => 'Field Observer — mobile field reporting for own assigned location only',
                'geo_scope_level' => 'self',
                'permissions' => [
                    'geography.view',
                    'observers.view',
                    'observations.view', 'observations.create',
                    'incidents.view', 'incidents.create',
                    'evidence.upload',
                    'results.submit',
                    'notifications.view',
                ],
            ],
            'incident_response_officer' => [
                'description' => 'Incident Response Officer — handles assigned incidents and field triage',
                'geo_scope_level' => 'state',
                'permissions' => [
                    'geography.view',
                    'observers.view',
                    'observations.view', 'observations.review',
                    'incidents.view', 'incidents.update', 'incidents.assign', 'incidents.review',
                    'evidence.view', 'evidence.upload', 'evidence.download_original',
                    'gis.view', 'gis.exact_coordinates',
                    'reports.view', 'reports.export', 'dashboard.view',
                    'ai.advisory.trigger', 'ai.advisory.view',
                    'notifications.view',
                ],
            ],
            'evidence_officer' => [
                'description' => 'Evidence and Documentation Officer — custody verification & result transcription',
                'geo_scope_level' => 'state',
                'permissions' => [
                    'geography.view',
                    'observations.view',
                    'incidents.view',
                    'evidence.view', 'evidence.upload', 'evidence.download_original', 'evidence.custody.manage', 'evidence.export',
                    'results.view', 'results.submit', 'results.transcribe', 'results.review',
                    'gis.view',
                    'reports.view', 'reports.export', 'dashboard.view',
                    'ai.advisory.view',
                    'notifications.view',
                ],
            ],
            'legal_compliance_officer' => [
                'description' => 'Legal and Compliance Officer — verification sign-off, referrals & closure approval',
                'geo_scope_level' => 'state',
                'permissions' => [
                    'geography.view',
                    'observers.view',
                    'observations.view', 'observations.review',
                    'incidents.view', 'incidents.update', 'incidents.escalate', 'incidents.review', 'incidents.close.approve',
                    'evidence.view', 'evidence.download_original', 'evidence.export',
                    'results.view', 'results.review',
                    'gis.view', 'gis.exact_coordinates',
                    'reports.view', 'reports.export', 'dashboard.view',
                    'ai.advisory.view',
                    'audit.view', 'notifications.view',
                ],
            ],
            'cybersecurity_admin' => [
                'description' => 'Cybersecurity Administrator — MFA, lockouts, device revocation & audit verification',
                'geo_scope_level' => 'national',
                'permissions' => [
                    'users.view', 'users.update', 'users.suspend', 'users.mfa.manage',
                    'geography.view',
                    'observers.view',
                    'reports.view', 'reports.export', 'dashboard.view',
                    'audit.view', 'audit.verify', 'audit.export',
                    'system.settings.manage', 'notifications.view',
                ],
            ],
            'management_viewer' => [
                'description' => 'Read-Only Management Viewer — aggregate executive situational awareness',
                'geo_scope_level' => 'state',
                'permissions' => [
                    'geography.view',
                    'observers.view',
                    'observations.view',
                    'incidents.view',
                    'gis.view',
                    'reports.view', 'reports.export', 'dashboard.view',
                    'notifications.view',
                ],
            ],
            'auditor' => [
                'description' => 'Auditor — strictly read-only audit, chain verification, and compliance inspection',
                'geo_scope_level' => 'national',
                'permissions' => [
                    'users.view',
                    'geography.view',
                    'observers.view',
                    'observations.view',
                    'incidents.view',
                    'evidence.view',
                    'results.view',
                    'gis.view',
                    'reports.view', 'reports.export', 'dashboard.view',
                    'ai.advisory.view',
                    'audit.view', 'audit.verify', 'audit.export',
                    'notifications.view',
                ],
            ],
        ];

        foreach ($roles as $roleName => $config) {
            /** @var Role $role */
            $role = Role::query()->updateOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
                [
                    'description' => $config['description'],
                    'geo_scope_level' => $config['geo_scope_level'],
                ]
            );
            $role->syncPermissions($config['permissions']);
        }
    }
}
