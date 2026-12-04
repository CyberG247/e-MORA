<?php

namespace App\Domains\Compliance\Enums;

enum GeoCoordinateTier: string
{
    case EXACT = 'exact';
    case WARD_CENTROID = 'ward_centroid';
    case LGA_AGGREGATE = 'lga_aggregate';
    case NONE = 'none';
}
