<?php

declare(strict_types=1);

namespace Unitary\Geo\Internal;

/**
 * Great-circle calculations on a sphere of the IUGG mean Earth radius.
 *
 * @internal
 */
final class Sphere
{
    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $h = sin(($phi2 - $phi1) / 2) ** 2 + cos($phi1) * cos($phi2) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 2 * Ellipsoid::MEAN_RADIUS * atan2(sqrt($h), sqrt(1 - $h));
    }
}
