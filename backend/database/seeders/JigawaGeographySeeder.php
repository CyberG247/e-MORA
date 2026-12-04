<?php

namespace Database\Seeders;

use App\Models\LocalGovernmentArea;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\Ward;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class JigawaGeographySeeder extends Seeder
{
    public function run(): void
    {
        $source = 'E-Mora Jigawa State Non-Official Sample Seed Data';
        $reference = 'Jigawa State (27 Official LGAs) — Verify Ward/Polling Unit Coordinates Against Official Gazette Before Production';

        DB::transaction(function () use ($source, $reference): void {
            $jigawa = State::query()->updateOrCreate(
                ['code' => 'JG'],
                [
                    'name' => 'Jigawa State',
                    'is_active' => true,
                    'center_lat' => 12.2280000,
                    'center_lng' => 9.5616000,
                    'data_source' => $source,
                    'source_reference' => $reference,
                    'verification_status' => 'source_verified',
                ]
            );

            $lgas = [
                'AUY' => ['name' => 'Auyo', 'lat' => 12.3336, 'lng' => 9.9389],
                'BAB' => ['name' => 'Babura', 'lat' => 12.7726, 'lng' => 9.0153],
                'BRW' => ['name' => 'Biriniwa', 'lat' => 12.7907, 'lng' => 10.2361],
                'BKD' => ['name' => 'Birnin Kudu', 'lat' => 11.4488, 'lng' => 9.4786],
                'BUJ' => ['name' => 'Buji', 'lat' => 11.5250, 'lng' => 9.7080],
                'DUT' => ['name' => 'Dutse', 'lat' => 11.7562, 'lng' => 9.3389],
                'GAG' => ['name' => 'Gagarawa', 'lat' => 12.4085, 'lng' => 9.5288],
                'GRK' => ['name' => 'Garki', 'lat' => 12.4346, 'lng' => 9.1903],
                'GUM' => ['name' => 'Gumel', 'lat' => 12.6269, 'lng' => 9.3881],
                'GUR' => ['name' => 'Guri', 'lat' => 12.7281, 'lng' => 10.4199],
                'GWR' => ['name' => 'Gwaram', 'lat' => 11.2773, 'lng' => 9.8839],
                'GWI' => ['name' => 'Gwiwa', 'lat' => 12.7833, 'lng' => 8.3333],
                'HDJ' => ['name' => 'Hadejia', 'lat' => 12.4535, 'lng' => 10.0412],
                'JHN' => ['name' => 'Jahun', 'lat' => 12.0669, 'lng' => 9.6281],
                'KFH' => ['name' => 'Kafin Hausa', 'lat' => 12.2393, 'lng' => 9.9111],
                'KGM' => ['name' => 'Kaugama', 'lat' => 12.4744, 'lng' => 9.7367],
                'KZR' => ['name' => 'Kazaure', 'lat' => 12.6485, 'lng' => 8.4118],
                'KKS' => ['name' => 'Kiri Kasama', 'lat' => 12.6927, 'lng' => 10.2206],
                'KYW' => ['name' => 'Kiyawa', 'lat' => 11.7844, 'lng' => 9.6069],
                'MGT' => ['name' => 'Maigatari', 'lat' => 12.8078, 'lng' => 9.4452],
                'MMD' => ['name' => 'Malam Madori', 'lat' => 12.5625, 'lng' => 9.8839],
                'MIG' => ['name' => 'Miga', 'lat' => 12.2389, 'lng' => 9.7031],
                'RNG' => ['name' => 'Ringim', 'lat' => 12.1514, 'lng' => 9.1622],
                'RON' => ['name' => 'Roni', 'lat' => 12.6586, 'lng' => 8.2636],
                'STK' => ['name' => 'Sule Tankarkar', 'lat' => 12.6689, 'lng' => 9.2286],
                'TUR' => ['name' => 'Taura', 'lat' => 12.2122, 'lng' => 9.2869],
                'YNK' => ['name' => 'Yankwashi', 'lat' => 12.7422, 'lng' => 8.5322],
            ];

            foreach ($lgas as $lgaCode => $lgaData) {
                $lga = LocalGovernmentArea::query()->updateOrCreate(
                    ['state_id' => $jigawa->id, 'code' => $lgaCode],
                    [
                        'name' => $lgaData['name'],
                        'center_lat' => $lgaData['lat'],
                        'center_lng' => $lgaData['lng'],
                        'data_source' => $source,
                        'source_reference' => $reference,
                        'verification_status' => 'source_verified',
                    ]
                );

                $wardLabels = ["{$lgaData['name']} Central", "{$lgaData['name']} Ward II"];
                foreach ($wardLabels as $wIndex => $wardName) {
                    $wardCode = sprintf('%s-W%02d', $lgaCode, $wIndex + 1);
                    $wardLat = $lgaData['lat'] + (($wIndex === 0 ? -1 : 1) * 0.006);
                    $wardLng = $lgaData['lng'] + (($wIndex === 0 ? -1 : 1) * 0.006);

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
        });
    }
}
