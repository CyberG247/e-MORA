<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Reporting\DashboardMetricsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    public function summary(Request $request, DashboardMetricsService $metrics): JsonResponse
    {
        abort_unless($request->user()->can('dashboard.view') || $request->user()->hasRole('field_observer'), 403);

        $data = $metrics->summary($request->user(), $request->only(['state_id', 'lga_id', 'ward_id']));

        return $this->respond($data);
    }
}
