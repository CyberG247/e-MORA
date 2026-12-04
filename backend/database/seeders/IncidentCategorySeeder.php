<?php

namespace Database\Seeders;

use App\Domains\Compliance\Enums\SeverityLevel;
use App\Models\IncidentCategory;
use Illuminate\Database\Seeder;

class IncidentCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'slug' => 'public-safety-concern',
                'name' => 'Public Safety Concern',
                'description' => 'Safety hazards, crowd disturbance, or immediate threats requiring protective coordination.',
                'default_severity' => SeverityLevel::CRITICAL->value,
                'default_sla_minutes' => 15,
                'requires_legal_review' => true,
            ],
            [
                'slug' => 'infrastructure-problem',
                'name' => 'Infrastructure Problem',
                'description' => 'Access road disruption, shelter/lighting issues, or polling location structural constraints.',
                'default_severity' => SeverityLevel::MEDIUM->value,
                'default_sla_minutes' => 90,
                'requires_legal_review' => false,
            ],
            [
                'slug' => 'accessibility-concern',
                'name' => 'Accessibility Concern',
                'description' => 'Barriers affecting elderly, pregnant, or persons with disabilities accessing voting areas.',
                'default_severity' => SeverityLevel::MEDIUM->value,
                'default_sla_minutes' => 60,
                'requires_legal_review' => false,
            ],
            [
                'slug' => 'administrative-observation',
                'name' => 'Administrative Observation',
                'description' => 'Late opening, materials arrival timing, queue management, or procedural administration notes.',
                'default_severity' => SeverityLevel::LOW->value,
                'default_sla_minutes' => 120,
                'requires_legal_review' => false,
            ],
            [
                'slug' => 'communications-outage',
                'name' => 'Communications Outage',
                'description' => 'Mobile network degradation, power failure, or observer connectivity disruption.',
                'default_severity' => SeverityLevel::HIGH->value,
                'default_sla_minutes' => 45,
                'requires_legal_review' => false,
            ],
            [
                'slug' => 'equipment-failure',
                'name' => 'Equipment Failure',
                'description' => 'Observed technical or accreditation/verification device malfunction reported at station.',
                'default_severity' => SeverityLevel::HIGH->value,
                'default_sla_minutes' => 45,
                'requires_legal_review' => false,
            ],
            [
                'slug' => 'suspected-procedural-irregularity',
                'name' => 'Suspected Procedural Irregularity',
                'description' => 'Unverified allegation of procedural deviation requiring documented human review and corroboration.',
                'default_severity' => SeverityLevel::HIGH->value,
                'default_sla_minutes' => 30,
                'requires_legal_review' => true,
            ],
            [
                'slug' => 'other-authorised-observation',
                'name' => 'Other Authorised Observation',
                'description' => 'General authorised situational report not covered by primary categories.',
                'default_severity' => SeverityLevel::LOW->value,
                'default_sla_minutes' => 180,
                'requires_legal_review' => false,
            ],
            [
                'slug' => 'emergency-violence-disruption',
                'name' => 'Emergency SOS — Violence / Thugs / Ballot Theft',
                'description' => 'Priority emergency alert from polling agent regarding thugs, ballot box stealing, violence, or immediate safety threat.',
                'default_severity' => SeverityLevel::CRITICAL->value,
                'default_sla_minutes' => 5,
                'requires_legal_review' => true,
            ],
        ];

        foreach ($categories as $category) {
            IncidentCategory::query()->updateOrCreate(
                ['slug' => $category['slug']],
                array_merge($category, ['is_active' => true])
            );
        }
    }
}
