<?php

declare(strict_types=1);

namespace Unitary\Geo;

enum DistanceMethod: string
{
    /**
     * The geodesic on the WGS84 ellipsoid, accurate to about 15 nanometers. It's
     * solved with Karney's algorithm (as in GeographicLib) rather than Vincenty's,
     * which fails for antipodal and nearly antipodal points; the case keeps its
     * original name.
     */
    case Vincenty = 'vincenty';

    /** Great-circle distance on a sphere of the IUGG mean Earth radius (~0.5% error). */
    case Haversine = 'haversine';
}
