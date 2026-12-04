<?php

namespace Database\Seeders;

use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class JigawaGeographySeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/jigawa_wards_polling_units.json');
        if (! is_file($path)) {
            throw new RuntimeException("Jigawa geography dataset not found at: {$path}");
        }

        $dataset = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $source = $dataset['source'] ?? 'INEC Polling Units Open Dataset';
        $now = now()->toDateTimeString();

        DB::transaction(function () use ($dataset, $source, $now): void {
            $state = State::query()->updateOrCreate(
                ['code' => 'JG'],
                [
                    'name' => 'Jigawa',
                    'is_active' => true,
                    'center_lat' => 12.2280,
                    'center_lng' => 9.5616,
                    'data_source' => $source,
                    'source_reference' => 'Jigawa State Operational Registry (27 LGAs)',
                    'verification_status' => 'source_verified',
                ]
            );

            $lgaRows = [];
            foreach ($dataset['lgas'] as $lga) {
                $lgaRows[] = [
                    'state_id' => $state->id,
                    'code' => $lga['code'],
                    'name' => mb_substr($lga['name'], 0, 120),
                    'center_lat' => $lga['lat'],
                    'center_lng' => $lga['lng'],
                    'data_source' => $source,
                    'source_reference' => "Jigawa LGA ({$lga['code']})",
                    'verification_status' => 'source_verified',
                    'deleted_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($lgaRows, 50) as $chunk) {
                DB::table('local_government_areas')->upsert(
                    $chunk,
                    ['state_id', 'code'],
                    ['name', 'center_lat', 'center_lng', 'data_source', 'source_reference', 'verification_status', 'deleted_at', 'updated_at']
                );
            }

            $lgaIdByCode = DB::table('local_government_areas')
                ->where('state_id', $state->id)
                ->pluck('id', 'code');

            $wardRows = [];
            foreach ($dataset['lgas'] as $lga) {
                $lgaId = $lgaIdByCode[$lga['code']] ?? null;
                if (! $lgaId) {
                    continue;
                }

                foreach ($lga['wards'] as $ward) {
                    $wardRows[] = [
                        'lga_id' => $lgaId,
                        'code' => $ward['code'],
                        'name' => mb_substr($ward['name'], 0, 150),
                        'center_lat' => $ward['lat'],
                        'center_lng' => $ward['lng'],
                        'data_source' => $source,
                        'source_reference' => "Jigawa Ward ({$ward['code']})",
                        'verification_status' => $ward['verification_status'] ?? 'unverified',
                        'deleted_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($wardRows, 75) as $chunk) {
                DB::table('wards')->upsert(
                    $chunk,
                    ['lga_id', 'code'],
                    ['name', 'center_lat', 'center_lng', 'data_source', 'source_reference', 'verification_status', 'deleted_at', 'updated_at']
                );
            }

            $wardIdByCode = DB::table('wards')
                ->whereIn('lga_id', $lgaIdByCode->values()->all())
                ->pluck('id', 'code');

            $puRows = [];
            foreach ($dataset['lgas'] as $lga) {
                foreach ($lga['wards'] as $ward) {
                    $wardId = $wardIdByCode[$ward['code']] ?? null;
                    if (! $wardId) {
                        continue;
                    }

                    foreach ($ward['polling_units'] as $pu) {
                        $status = $pu['verification_status'] ?? 'unverified';
                        $puRows[] = [
                            'ward_id' => $wardId,
                            'code' => $pu['code'],
                            'name' => mb_substr($pu['name'], 0, 200),
                            'latitude' => $pu['lat'],
                            'longitude' => $pu['lng'],
                            'location_notes' => $status === 'source_verified'
                                ? 'Internal geocoded INEC open-dataset reference'
                                : 'Ward-centroid estimated coordinate pending field verification',
                            'data_source' => $source,
                            'source_reference' => "Jigawa PU ({$pu['code']})",
                            'verification_status' => $status,
                            'is_active' => true,
                            'deleted_at' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
            }

            foreach (array_chunk($puRows, 75) as $chunk) {
                DB::table('polling_units')->upsert(
                    $chunk,
                    ['ward_id', 'code'],
                    ['name', 'latitude', 'longitude', 'location_notes', 'data_source', 'source_reference', 'verification_status', 'is_active', 'deleted_at', 'updated_at']
                );
            }
        });
    }
}
