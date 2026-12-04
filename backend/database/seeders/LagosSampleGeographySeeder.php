<?php

namespace Database\Seeders;

use App\Models\LocalGovernmentArea;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\Ward;
use Illuminate\Database\Seeder;

class LagosSampleGeographySeeder extends Seeder
{
    public function run(): void
    {
        $source = 'E-Mora Sample Non-Official Seed Data';
        $reference = 'Internal Configurable Sample Fixture — Verify Against Official Gazette Before Production';

        $lagos = State::query()->updateOrCreate(
            ['code' => 'LA'],
            [
                'name' => 'Lagos State',
                'is_active' => true,
                'center_lat' => 6.5244000,
                'center_lng' => 3.3792000,
                'data_source' => $source,
                'source_reference' => $reference,
                'verification_status' => 'source_verified',
            ]
        );

        $lgas = [
            'IKJ' => ['name' => 'Ikeja', 'lat' => 6.6018, 'lng' => 3.3515, 'wards' => ['Alausa', 'Oregun', 'Anifowoshe']],
            'ETI' => ['name' => 'Eti-Osa', 'lat' => 6.4474, 'lng' => 3.4723, 'wards' => ['Victoria Island', 'Ikoyi I', 'Lekki I']],
            'SUR' => ['name' => 'Surulere', 'lat' => 6.4969, 'lng' => 3.3563, 'wards' => ['Aguda', 'Iponri', 'Shitta']],
            'ALM' => ['name' => 'Alimosho', 'lat' => 6.6169, 'lng' => 3.2572, 'wards' => ['Egbeda', 'Idimu', 'Ikotun']],
            'EPE' => ['name' => 'Epe', 'lat' => 6.5841, 'lng' => 3.9834, 'wards' => ['Etita', 'Lagbade', 'Popo-Oba']],
        ];

        foreach ($lgas as $lgaCode => $lgaData) {
            $lga = LocalGovernmentArea::query()->updateOrCreate(
                ['state_id' => $lagos->id, 'code' => $lgaCode],
                [
                    'name' => $lgaData['name'],
                    'center_lat' => $lgaData['lat'],
                    'center_lng' => $lgaData['lng'],
                    'data_source' => $source,
                    'source_reference' => $reference,
                    'verification_status' => 'source_verified',
                ]
            );

            foreach ($lgaData['wards'] as $wIndex => $wardName) {
                $wardCode = sprintf('%s-W%02d', $lgaCode, $wIndex + 1);
                $wardLat = $lgaData['lat'] + (($wIndex - 1) * 0.008);
                $wardLng = $lgaData['lng'] + (($wIndex - 1) * 0.008);

                $ward = Ward::query()->updateOrCreate(
                    ['lga_id' => $lga->id, 'code' => $wardCode],
                    [
                        'name' => $wardName,
                        'center_lat' => $wardLat,
                        'center_lng' => $wardLng,
                        'data_source' => $source,
                        'source_reference' => $reference,
                        'verification_status' => 'source_verified',
                    ]
                );

                for ($p = 1; $p <= 2; $p++) {
                    $puCode = sprintf('%s-PU%02d', $wardCode, $p);
                    PollingUnit::query()->updateOrCreate(
                        ['ward_id' => $ward->id, 'code' => $puCode],
                        [
                            'name' => "{$wardName} Sample Observation Point {$p}",
                            'latitude' => $wardLat + ($p * 0.0012),
                            'longitude' => $wardLng + ($p * 0.0012),
                            'location_notes' => 'Sample non-official fixture location',
                            'data_source' => $source,
                            'source_reference' => $reference,
                            'verification_status' => 'source_verified',
                            'is_active' => true,
                        ]
                    );
                }
            }
        }
    }
}
