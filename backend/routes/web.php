<?php

use App\Domains\Geography\GisService;
use App\Domains\Incidents\EmergencyAlertService;
use App\Domains\Reporting\ReportExportService;
use App\Http\Controllers\Web\PollingAgentEmergencyController;
use App\Http\Controllers\Web\PollingAgentForumController;
use App\Models\ChatMessage;
use App\Models\EmergencyAlert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/emergency/login', [PollingAgentEmergencyController::class, 'showLogin'])->name('emergency.login');
Route::post('/emergency/login', [PollingAgentEmergencyController::class, 'login'])->middleware('throttle:auth')->name('emergency.login.submit');
Route::post('/emergency/logout', [PollingAgentEmergencyController::class, 'logout'])->middleware('auth')->name('emergency.logout');
Route::get('/emergency', [PollingAgentEmergencyController::class, 'index'])->name('emergency.portal');
Route::post('/emergency/report', [PollingAgentEmergencyController::class, 'store'])->name('emergency.report');
Route::get('/forum', [PollingAgentForumController::class, 'index'])->name('forum.index');

Route::middleware('auth')->group(function (): void {
    Route::get('/forum/messages', [PollingAgentForumController::class, 'messages'])->name('forum.messages');
    Route::post('/forum/messages', [PollingAgentForumController::class, 'store'])->name('forum.messages.store');
    Route::post('/forum/messages/{message:public_id}/pin', [PollingAgentForumController::class, 'togglePin'])->name('forum.messages.pin');
    Route::post('/forum/messages/{message:public_id}/moderate', [PollingAgentForumController::class, 'moderate'])->name('forum.messages.moderate');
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

    Route::get('/admin/emergency-alerts/active', function (Request $request, EmergencyAlertService $alerts) {
        abort_unless($request->user()?->can('incidents.view'), 403);

        $active = $alerts->activeAlertsFor($request->user());

        return response()->json([
            'data' => $active,
            'count' => $active->count(),
            'meta' => [
                'is_internal_non_official' => true,
                'disclaimer' => config('emora.disclaimer'),
            ],
        ]);
    })->name('admin.emergency.active');

    Route::post('/admin/emergency-alerts/{alert:public_id}/acknowledge', function (Request $request, EmergencyAlert $alert, EmergencyAlertService $alerts) {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $alerts->acknowledge($alert, $request->user(), $validated['notes'] ?? null);

        return response()->json([
            'data' => [
                'public_id' => $updated->public_id,
                'status' => $updated->status,
                'acknowledged_at' => $updated->acknowledged_at?->toIso8601String(),
            ],
            'meta' => [
                'is_internal_non_official' => true,
                'disclaimer' => config('emora.disclaimer'),
            ],
        ]);
    })->name('admin.emergency.acknowledge');
});
