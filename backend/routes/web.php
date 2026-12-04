<?php

use App\Domains\Geography\GisService;
use App\Domains\Reporting\ReportExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/admin/gis/data', function (Request $request, GisService $gis) {
        abort_unless($request->user()?->can('gis.view'), 403);

        return response()->json([
            'data' => $gis->incidentsGeoJson($request->user(), $request->only(['lga_id', 'ward_id', 'severity'])),
            'meta' => [
                'is_internal_non_official' => true,
                'disclaimer' => config('emora.disclaimer'),
            ],
        ]);
    })->name('admin.gis.data');

    Route::get('/admin/gis/geography', function (Request $request, GisService $gis) {
        abort_unless($request->user()?->can('gis.view'), 403);

        return response()->json([
            'data' => $gis->geographyMapData($request->user(), $request->only(['lga_id', 'ward_id'])),
            'meta' => [
                'is_internal_non_official' => true,
                'disclaimer' => config('emora.disclaimer'),
            ],
        ]);
    })->name('admin.gis.geography');

    Route::get('/admin/reports/export', function (Request $request, ReportExportService $exporter) {
        abort_unless($request->user()?->can('reports.export'), 403);

        $validated = $request->validate([
            'type' => ['required', 'in:observer_deployment,geographic_coverage,incident_distribution,verification_evidence,audit_activity'],
            'format' => ['required', 'in:pdf,xlsx,csv'],
            'lga_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return $exporter->export($request->user(), $validated['type'], $validated['format'], $validated);
    })->name('admin.reports.export');
});
