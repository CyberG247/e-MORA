<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Audit\AuditService;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AuditLog::class);

        $logs = AuditLog::query()
            ->with('user:id,public_id,name,email')
            ->latest('id')
            ->paginate(50);

        return $this->respond($logs);
    }

    public function verifyChain(Request $request, AuditService $audit): JsonResponse
    {
        $this->authorize('verify', AuditLog::class);

        return $this->respond($audit->verifyChain());
    }
}
