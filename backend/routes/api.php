<?php

use App\Http\Controllers\Api\V1\AiAdvisoryController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChatForumController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\EmergencyAlertController;
use App\Http\Controllers\Api\V1\EvidenceController;
use App\Http\Controllers\Api\V1\GeographyController;
use App\Http\Controllers\Api\V1\GisController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\IncidentController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ObservationController;
use App\Http\Controllers\Api\V1\ObserverController;
use App\Http\Controllers\Api\V1\ReportExportController;
use App\Http\Controllers\Api\V1\ResultDocumentController;
use App\Http\Controllers\Api\V1\SyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class);

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::post('/auth/mfa/setup', [AuthController::class, 'mfaSetup']);
        Route::post('/auth/mfa/verify', [AuthController::class, 'mfaVerify']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::get('/geography/states', [GeographyController::class, 'states']);
        Route::get('/geography/lgas', [GeographyController::class, 'lgas']);
        Route::get('/geography/wards', [GeographyController::class, 'wards']);
        Route::get('/geography/polling-units', [GeographyController::class, 'pollingUnits']);
        Route::post('/geography/import-csv', [GeographyController::class, 'importCsv']);

        Route::get('/observers/my-assignment', [ObserverController::class, 'myAssignment']);
        Route::get('/observers', [ObserverController::class, 'index']);
        Route::post('/observers', [ObserverController::class, 'store']);
        Route::patch('/observers/{observer}/approve', [ObserverController::class, 'approve']);
        Route::patch('/observers/{observer}/reassign', [ObserverController::class, 'reassign']);

        Route::get('/observations', [ObservationController::class, 'index']);
        Route::post('/observations', [ObservationController::class, 'store']);
        Route::get('/observations/{observation:public_id}', [ObservationController::class, 'show']);
        Route::post('/observations/{observation:public_id}/review', [ObservationController::class, 'review']);

        Route::get('/incidents', [IncidentController::class, 'index']);
        Route::post('/incidents', [IncidentController::class, 'store']);
        Route::get('/incidents/{incident:public_id}', [IncidentController::class, 'show']);
        Route::post('/incidents/{incident:public_id}/assign', [IncidentController::class, 'assign']);
        Route::post('/incidents/{incident:public_id}/transition', [IncidentController::class, 'transition']);
        Route::post('/incidents/{incident:public_id}/comments', [IncidentController::class, 'storeComment']);
        Route::post('/incidents/{incident:public_id}/ai-advisory', [AiAdvisoryController::class, 'analyseIncident']);

        Route::get('/emergency-alerts', [EmergencyAlertController::class, 'index']);
        Route::post('/emergency-alerts', [EmergencyAlertController::class, 'store']);
        Route::post('/emergency-alerts/{alert:public_id}/acknowledge', [EmergencyAlertController::class, 'acknowledge']);

        Route::post('/evidence', [EvidenceController::class, 'store']);
        Route::get('/evidence/{evidence:public_id}', [EvidenceController::class, 'show']);
        Route::get('/evidence/{evidence:public_id}/download', [EvidenceController::class, 'download']);
        Route::get('/evidence/{evidence:public_id}/custody', [EvidenceController::class, 'custody']);

        Route::get('/result-documents', [ResultDocumentController::class, 'index']);
        Route::post('/result-documents', [ResultDocumentController::class, 'store']);
        Route::get('/result-documents/{submission:public_id}', [ResultDocumentController::class, 'show']);
        Route::post('/result-documents/{submission:public_id}/review', [ResultDocumentController::class, 'review']);

        Route::post('/sync/batch', [SyncController::class, 'batch']);
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
        Route::get('/reports/export', [ReportExportController::class, 'export']);
        Route::get('/gis/geojson', [GisController::class, 'geojson']);
        Route::get('/gis/geography', [GisController::class, 'geography']);

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        Route::get('/announcements', [NotificationController::class, 'announcements']);

        Route::get('/forum/messages', [ChatForumController::class, 'index']);
        Route::post('/forum/messages', [ChatForumController::class, 'store']);
        Route::post('/forum/messages/{message:public_id}/pin', [ChatForumController::class, 'togglePin']);
        Route::post('/forum/messages/{message:public_id}/moderate', [ChatForumController::class, 'moderate']);

        Route::get('/audit-logs', [AuditLogController::class, 'index']);
        Route::post('/audit-logs/verify-chain', [AuditLogController::class, 'verifyChain']);
    });
});
