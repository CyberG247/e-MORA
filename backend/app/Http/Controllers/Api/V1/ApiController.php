<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Audit\CorrelationContext;
use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

abstract class ApiController extends Controller
{
    use AuthorizesRequests;
    /**
     * @param  array<string, mixed>  $extraMeta
     */
    protected function respond(mixed $data, int $status = 200, array $extraMeta = []): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => array_merge([
                'system' => config('emora.name'),
                'is_internal_non_official' => true,
                'disclaimer' => config('emora.disclaimer'),
                'correlation_id' => app(CorrelationContext::class)->get(),
            ], $extraMeta),
        ], $status);
    }
}
