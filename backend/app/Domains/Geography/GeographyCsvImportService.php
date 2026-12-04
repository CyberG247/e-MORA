<?php

namespace App\Domains\Geography;

use App\Domains\Audit\AuditService;
use App\Models\LocalGovernmentArea;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Support\Facades\DB;

class GeographyCsvImportService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    /**
     * Validate and optionally import State -> LGA -> Ward -> Polling Unit CSV rows.
     * Expected headers: state_code,state_name,lga_code,lga_name,ward_code,ward_name,pu_code,pu_name,latitude,longitude,data_source
     *
     * @return array{dry_run: bool, total_rows: int, valid_rows: int, imported_polling_units: int, errors: list<array{row: int, message: string}>}
     */
    public function import(string $csvContent, User $actor, bool $dryRun = true): array
    {
        $lines = preg_split("/\r\n|\n|\r/", trim($csvContent)) ?: [];
        if (count($lines) < 2) {
            return [
                'dry_run' => $dryRun,
                'total_rows' => 0,
                'valid_rows' => 0,
                'imported_polling_units' => 0,
                'errors' => [['row' => 1, 'message' => 'CSV must contain a header row and at least one data row.']],
            ];
        }

        $header = array_map('trim', str_getcsv(array_shift($lines)));
        $required = ['state_code', 'state_name', 'lga_code', 'lga_name', 'ward_code', 'ward_name', 'pu_code', 'pu_name'];
        $missing = array_diff($required, $header);
        if ($missing !== []) {
            return [
                'dry_run' => $dryRun,
                'total_rows' => count($lines),
                'valid_rows' => 0,
                'imported_polling_units' => 0,
                'errors' => [['row' => 1, 'message' => 'Missing required CSV columns: '.implode(', ', $missing)]],
            ];
        }

        $parsedRows = [];
        $errors = [];

        foreach ($lines as $idx => $line) {
            $rowNumber = $idx + 2;
            if (trim($line) === '') {
                continue;
            }

            $values = str_getcsv($line);
            if (count($values) !== count($header)) {
                $errors[] = ['row' => $rowNumber, 'message' => 'Column count mismatch.'];

                continue;
            }

            $row = array_combine($header, array_map('trim', $values));
            foreach ($required as $col) {
                if (($row[$col] ?? '') === '') {
                    $errors[] = ['row' => $rowNumber, 'message' => "Missing required value for [{$col}]."];

                    continue 2;
                }
            }

            $lat = ($row['latitude'] ?? '') !== '' ? (float) $row['latitude'] : null;
            $lng = ($row['longitude'] ?? '') !== '' ? (float) $row['longitude'] : null;
            if ($lat !== null && ($lat < -90 || $lat > 90)) {
                $errors[] = ['row' => $rowNumber, 'message' => 'Invalid latitude range.'];

                continue;
            }
            if ($lng !== null && ($lng < -180 || $lng > 180)) {
                $errors[] = ['row' => $rowNumber, 'message' => 'Invalid longitude range.'];

                continue;
            }

            $parsedRows[] = [
                'state_code' => strtoupper($row['state_code']),
                'state_name' => $row['state_name'],
                'lga_code' => strtoupper($row['lga_code']),
                'lga_name' => $row['lga_name'],
                'ward_code' => strtoupper($row['ward_code']),
                'ward_name' => $row['ward_name'],
                'pu_code' => strtoupper($row['pu_code']),
                'pu_name' => $row['pu_name'],
                'latitude' => $lat,
                'longitude' => $lng,
                'data_source' => ($row['data_source'] ?? '') !== '' ? $row['data_source'] : 'CSV Import (Unverified)',
            ];
        }

        $imported = 0;
        if (! $dryRun && $parsedRows !== [] && $errors === []) {
            DB::transaction(function () use ($parsedRows, $actor, &$imported): void {
                foreach ($parsedRows as $row) {
                    $state = State::query()->firstOrCreate(
                        ['code' => $row['state_code']],
                        [
                            'name' => $row['state_name'],
                            'is_active' => true,
                            'data_source' => $row['data_source'],
                            'verification_status' => 'unverified',
                        ]
                    );

                    $lga = LocalGovernmentArea::query()->firstOrCreate(
                        ['state_id' => $state->id, 'code' => $row['lga_code']],
                        [
                            'name' => $row['lga_name'],
                            'data_source' => $row['data_source'],
                            'verification_status' => 'unverified',
                        ]
                    );

                    $ward = Ward::query()->firstOrCreate(
                        ['lga_id' => $lga->id, 'code' => $row['ward_code']],
                        [
                            'name' => $row['ward_name'],
                            'data_source' => $row['data_source'],
                            'verification_status' => 'unverified',
                        ]
                    );

                    PollingUnit::query()->updateOrCreate(
                        ['ward_id' => $ward->id, 'code' => $row['pu_code']],
                        [
                            'name' => $row['pu_name'],
                            'latitude' => $row['latitude'],
                            'longitude' => $row['longitude'],
                            'data_source' => $row['data_source'],
                            'verification_status' => 'unverified',
                            'is_active' => true,
                        ]
                    );
                    $imported++;
                }

                $this->audit->record('geography.csv_imported', $actor, null, null, [
                    'imported_polling_units' => $imported,
                ]);
            });
        }

        return [
            'dry_run' => $dryRun,
            'total_rows' => count($parsedRows) + count($errors),
            'valid_rows' => count($parsedRows),
            'imported_polling_units' => $imported,
            'errors' => $errors,
        ];
    }
}
