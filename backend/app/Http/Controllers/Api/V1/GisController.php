<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Geography\GisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GisController extends ApiController
{
    public function geojson(Request $request, GisService $gis): JsonResponse
    {
        abort_unless($request->user()->can('gis.view'), 403);

        $collection = $gis->incidentsGeoJson($request->user(), $request->only(['lga_id', 'ward_id', 'severity']));

        return $this->respond($collection);
    }

    public function geography(Request $request, GisService $gis): JsonResponse
    {
        abort_unless($request->user()->can('gis.view'), 403);

        $data = $gis->geographyMapData($request->user(), $request->only(['lga_id', 'ward_id']));

        return $this->respond($data);
    }
}
