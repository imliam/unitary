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

    /** The initial bearing of the great circle, in degrees clockwise from north [0, 360). */
    public static function bearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $lambda = deg2rad($lng2 - $lng1);
        $degrees = rad2deg(atan2(sin($lambda) * cos($phi2), cos($phi1) * sin($phi2) - sin($phi1) * cos($phi2) * cos($lambda)));

        return $degrees < 0 ? $degrees + 360 : $degrees + 0.0;
    }

    /**
     * The point $distance meters along the great circle leaving at $bearing degrees.
     *
     * @return array{latitude: float, longitude: float} the longitude in [-180, 180]
     */
    public static function destination(float $lat1, float $lng1, float $bearing, float $distance): array
    {
        $phi1 = deg2rad($lat1);
        $theta = deg2rad($bearing);
        $delta = $distance / Ellipsoid::MEAN_RADIUS;
        $sinPhi2 = max(-1.0, min(1.0, sin($phi1) * cos($delta) + cos($phi1) * sin($delta) * cos($theta)));
        $phi2 = asin($sinPhi2);
        $lambda = atan2(sin($theta) * sin($delta) * cos($phi1), cos($delta) - sin($phi1) * $sinPhi2);
        $longitude = fmod($lng1 + rad2deg($lambda) + 540, 360) - 180;

        return ['latitude' => rad2deg($phi2), 'longitude' => $longitude === -180.0 && $lng1 + rad2deg($lambda) > 0 ? 180.0 : $longitude];
    }
}
