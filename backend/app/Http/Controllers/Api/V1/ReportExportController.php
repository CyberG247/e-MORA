<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Reporting\ReportExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportExportController extends ApiController
{
    public function export(Request $request, ReportExportService $exporter): Response
    {
        $validated = $request->validate([
            'type' => ['required', 'in:observer_deployment,geographic_coverage,incident_distribution,verification_evidence,audit_activity'],
            'format' => ['required', 'in:pdf,xlsx,csv'],
            'lga_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return $exporter->export($request->user(), $validated['type'], $validated['format'], $validated);
    }
}
