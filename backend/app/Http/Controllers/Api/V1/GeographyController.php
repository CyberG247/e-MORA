<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Geography\GeographyCsvImportService;
use App\Models\LocalGovernmentArea;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\Ward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeographyController extends ApiController
{
    public function states(Request $request): JsonResponse
    {
        $this->authorize('viewAny', State::class);

        return $this->respond(State::query()->orderBy('name')->get());
    }

    public function lgas(Request $request): JsonResponse
    {
        $this->authorize('viewAny', LocalGovernmentArea::class);

        $query = LocalGovernmentArea::query()->orderBy('name');
        if ($request->filled('state_id')) {
            $query->where('state_id', (int) $request->input('state_id'));
        }

        return $this->respond($query->get());
    }

    public function wards(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Ward::class);

        $query = Ward::query()->orderBy('name');
        if ($request->filled('lga_id')) {
            $query->where('lga_id', (int) $request->input('lga_id'));
        }

        return $this->respond($query->get());
    }

    public function pollingUnits(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PollingUnit::class);

        $query = PollingUnit::query()->orderBy('code');
        if ($request->filled('ward_id')) {
            $query->where('ward_id', (int) $request->input('ward_id'));
        }

        return $this->respond($query->get());
    }

    public function importCsv(Request $request, GeographyCsvImportService $importer): JsonResponse
    {
        $this->authorize('import', State::class);

        $validated = $request->validate([
            'csv' => ['required', 'string'],
            'dry_run' => ['boolean'],
        ]);

        $report = $importer->import(
            $validated['csv'],
            $request->user(),
            (bool) ($validated['dry_run'] ?? true)
        );

        return $this->respond($report, $report['errors'] !== [] ? 422 : 200);
    }
}
