<?php

declare(strict_types=1);

use Unitary\Exceptions\IncompatibleUnitsException;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Geo\BoundingBox;
use Unitary\Geo\Coordinate;
use Unitary\Geo\CoordinateFormat;
use Unitary\Geo\DistanceMethod;
use Unitary\Quantity;
use Unitary\Units\Angle;
use Unitary\Units\Length;

// Expected values: GeographicLib 2.1 (Python), Geodesic.WGS84.Direct and Inverse.

it('finds the destination along a geodesic', function (array $from, float $bearing, float $meters, float $latitude, float $longitude) {
    $end = Coordinate::of(...$from)->destination($bearing, Quantity::of($meters, Length::Meter));

    expect($end->latitude)->toEqualWithDelta($latitude, 1e-12)
        ->and($end->longitude)->toEqualWithDelta($longitude, 1e-12);
})->with([
    'Karney\'s example line' => [[40, 0], 30, 10000000, 41.793310205056265, 137.8449000437715],
    'London to Paris' => [[51.5072, -0.1276], 148.0460854772808, 343896.8912667699, 48.8566, 2.3522],
    'Sydney to Los Angeles' => [[-33.9399, 151.1753], 61.16780264706213, 12050430.196368793, 33.9416, -118.4085],
    'from the north pole' => [[90, 0], 180, 1000000, 81.04623281595062, 0.0],
    'across the antimeridian' => [[0, 179.5], 90, 200000, 0.0, -178.70336943176096],
    'backwards' => [[51.5072, -0.1276], 90, -10000, 51.50711157827096, -0.2716306553034087],
]);

it('reads the distance as a quantity or a string in any length unit', function () {
    $london = Coordinate::of(51.5072, -0.1276);

    expect($london->destination(45, '10 km'))->toEqual($london->destination(45, Quantity::of(10000, 'm')))
        ->and($london->destination(45, '10 km')->latitude)->toEqualWithDelta(51.570710975117436, 1e-12)
        ->and($london->destination(45, '10 km')->longitude)->toEqualWithDelta(-0.025612950112234995, 1e-12)
        ->and($london->destination(45, '6.2137119223733 mi')->latitude)->toEqualWithDelta(51.570710975117436, 1e-9);
});

it('keeps the display format and only float precision', function () {
    $end = Coordinate::of(40, 0)->in(CoordinateFormat::Dms)->destination(30, '10000 km');

    expect($end->format)->toBe(CoordinateFormat::Dms)
        ->and($end->latitude)->toBe(41.7933102050563)
        ->and($end->longitude)->toBe(137.844900043772)
        ->and(Coordinate::of(10, 20)->destination(123, '0 m'))->toEqual(Coordinate::of(10, 20));
});

it('round-trips the destination with the distance and bearing', function (array $from, array $to) {
    $start = Coordinate::of(...$from);
    $end = Coordinate::of(...$to);
    $arrived = $start->destination($start->bearingTo($end)->toFloat(), $start->distanceTo($end));

    expect($arrived->distanceTo($end)->toFloat())->toBeLessThan(1e-6);
})->with([
    [[51.5072, -0.1276], [48.8566, 2.3522]],
    [[40.6413, -73.7781], [51.47, -0.4543]],
    [[35.5494, 139.7798], [-23.4356, -46.4731]],
    [[0, 0], [0.5, 179.7]],
    [[-89, 10], [89, -170]],
]);

it('finds the destination on a sphere', function () {
    $quarter = M_PI / 2 * 6371008.8;
    $start = Coordinate::of(51.5072, -0.1276);
    $end = $start->destination(60, '500 km', DistanceMethod::Haversine);

    expect(Coordinate::of(0, 0)->destination(90, Quantity::of($quarter, 'm'), DistanceMethod::Haversine))
        ->toEqualWithDelta(Coordinate::of(0, 90), 1e-12)
        ->and(Coordinate::of(0, 0)->destination(0, Quantity::of($quarter, 'm'), DistanceMethod::Haversine)->latitude)
        ->toEqualWithDelta(90, 1e-12)
        ->and(Coordinate::of(0, 170)->destination(90, Quantity::of($quarter / 4.5, 'm'), DistanceMethod::Haversine)->longitude)
        ->toEqualWithDelta(-170, 1e-12)
        ->and($start->distanceTo($end, DistanceMethod::Haversine)->toFloat())->toEqualWithDelta(500000, 1e-6);
});

it('finds the final bearing', function (array $from, array $to, float $bearing) {
    $finalBearing = Coordinate::of(...$from)->finalBearingTo(Coordinate::of(...$to));

    expect($finalBearing->unit())->toBe(Angle::Degree)
        ->and($finalBearing->toFloat())->toEqualWithDelta($bearing, 1e-9);
})->with([
    'London to Paris' => [[51.5072, -0.1276], [48.8566, 2.3522], 149.95140619809732],
    'JFK to Heathrow' => [[40.6413, -73.7781], [51.47, -0.4543], 107.98282905557902],
    'Sydney to Los Angeles' => [[-33.9399, 151.1753], [33.9416, -118.4085], 61.16987149761698],
    'nearly antipodal' => [[0, 0], [0.5, 179.7], 164.44251389085494],
    'due east on the equator' => [[0, 0], [0, 90], 90.0],
    'south to the pole' => [[45, 0], [-90, 0], 180.0],
]);

it('gives a final bearing of zero for the same point', function () {
    expect(Coordinate::of(10, 10)->finalBearingTo(Coordinate::of(10, 10))->isZero())->toBeTrue();
});

it('finds the midpoint along the geodesic', function (array $from, array $to, float $latitude, float $longitude) {
    $start = Coordinate::of(...$from);
    $end = Coordinate::of(...$to);
    $midpoint = $start->midpointTo($end);

    expect($midpoint->latitude)->toEqualWithDelta($latitude, 1e-12)
        ->and($midpoint->longitude)->toEqualWithDelta($longitude, 1e-12)
        ->and($midpoint->distanceTo($start)->toFloat())->toEqualWithDelta($midpoint->distanceTo($end)->toFloat(), 1e-6);
})->with([
    'London to Paris' => [[51.5072, -0.1276], [48.8566, 2.3522], 50.188664032819005, 1.146617442293064],
    'JFK to Heathrow' => [[40.6413, -73.7781], [51.47, -0.4543], 52.23752180221283, -41.290338700014985],
    'Sydney to Los Angeles' => [[-33.9399, 151.1753], [33.9416, -118.4085], 0.0012130847167934114, -163.6171748894915],
    'nearly antipodal' => [[0, 0], [0.5, 179.7], 74.49068473802086, 88.95808803929349],
]);

it('finds the midpoint on a sphere', function () {
    $midpoint = Coordinate::of(0, 0)->midpointTo(Coordinate::of(0, 90), DistanceMethod::Haversine);
    $london = Coordinate::of(51.5072, -0.1276);
    $paris = Coordinate::of(48.8566, 2.3522);
    $between = $london->midpointTo($paris, DistanceMethod::Haversine);

    expect($midpoint)->toEqualWithDelta(Coordinate::of(0, 45), 1e-12)
        ->and(Coordinate::of(10, 179)->midpointTo(Coordinate::of(10, -179), DistanceMethod::Haversine)->longitude)->toEqualWithDelta(180, 1e-9)
        ->and($between->distanceTo($london, DistanceMethod::Haversine)->toFloat())
        ->toEqualWithDelta($between->distanceTo($paris, DistanceMethod::Haversine)->toFloat(), 1e-6);
});

it('encloses a circle in a bounding box', function (array $center, string $radius, array $box) {
    expect(Coordinate::of(...$center)->boundingBox($radius))->toEqualWithDelta(new BoundingBox(...$box), 1e-11);
})->with([
    // The edges are where geodesics of that length reach furthest; GeographicLib's
    // Direct, maximising the longitude over every azimuth.
    'London, 10 km' => [[51.5072, -0.1276], '10 km', [51.41731810673454, -0.2716309340864468, 51.59708050810601, 0.01643093408644683]],
    'Scandinavia, 1000 km' => [[60, 10], '1000 km', [51.01786179477863, -8.150230139028206, 68.96994779574752, 28.150230139028206]],
    'on the antimeridian' => [[0, 179.95], '10 km', [-0.09043694695086246, 179.86016847158808, 0.09043694695086246, 180.0398315284119 - 360]],
    'over the antimeridian' => [[-45, -179], '500 km', [-49.49738765709444, -185.34791596258583 + 360, -40.49906007432017, -172.65208403741417]],
]);

it('wraps the bounding box across the antimeridian', function () {
    $box = Coordinate::of(0, 179.95)->boundingBox('10 km');

    expect($box->crossesAntimeridian())->toBeTrue()
        ->and($box->west)->toBeGreaterThan($box->east)
        ->and($box->contains(Coordinate::of(0, 180)))->toBeTrue()
        ->and($box->contains(Coordinate::of(0, -180)))->toBeTrue()
        ->and($box->contains(Coordinate::of(0, -179.97)))->toBeTrue()
        ->and($box->contains(Coordinate::of(0, 179.9)))->toBeTrue()
        ->and($box->contains(Coordinate::of(0, -179.9)))->toBeFalse()
        ->and($box->contains(Coordinate::of(0, 179.8)))->toBeFalse()
        ->and($box->contains(Coordinate::of(0, 0)))->toBeFalse()
        ->and($box->contains(Coordinate::of(0.1, 179.95)))->toBeFalse();
});

it('runs the bounding box to the pole and around the world when the circle reaches it', function () {
    // GeographicLib: 89.95°N is 5584.70 m from the pole, 80°N is 1116825.86 m.
    $box = Coordinate::of(89.95, 0)->boundingBox('10 km');

    expect($box->north)->toBe(90.0)
        ->and($box->west)->toBe(-180.0)
        ->and($box->east)->toBe(180.0)
        ->and($box->crossesAntimeridian())->toBeFalse()
        ->and($box->contains(Coordinate::of(89.99, 135)))->toBeTrue()
        ->and($box->contains(Coordinate::of(89.8, 0)))->toBeFalse()
        ->and(Coordinate::of(80, 0)->boundingBox('1116 km')->north)->toBeLessThan(90.0)
        ->and(Coordinate::of(80, 0)->boundingBox('1117 km')->north)->toBe(90.0)
        ->and(Coordinate::of(-90, 0)->boundingBox('1 m')->south)->toBe(-90.0)
        ->and(Coordinate::of(0, 0)->boundingBox('30000 km'))->toEqual(new BoundingBox(-90, -180, 90, 180));
});

it('contains every point on the circle', function (array $center, string $radius) {
    $coordinate = Coordinate::of(...$center);
    $box = $coordinate->boundingBox($radius);
    // Shrink the circle by a micrometre, as the box edges are rounded to float precision.
    $inside = Quantity::parse($radius)->to('m')->toFloat() - 1e-6;

    for ($azimuth = 0; $azimuth < 360; $azimuth += 7.5) {
        expect($box->contains($coordinate->destination($azimuth, Quantity::of($inside, 'm'))))->toBeTrue();
    }
})->with([
    [[51.5072, -0.1276], '10 km'],
    [[60, 10], '1000 km'],
    [[-45, -179], '500 km'],
    [[0, 179.95], '10 km'],
    [[-70, 100], '2000 km'],
]);

it('collapses a zero radius bounding box to the point', function () {
    expect(Coordinate::of(10, 20)->boundingBox('0 km'))->toEqual(new BoundingBox(10, 20, 10, 20))
        ->and(Coordinate::of(10, 20)->boundingBox('0 km')->contains(Coordinate::of(10, 20)))->toBeTrue();
});

it('exposes the bounding box corners and JSON', function () {
    $box = new BoundingBox(-10, 170, 10, -170);

    expect($box->southWest())->toEqual(Coordinate::of(-10, 170))
        ->and($box->northEast())->toEqual(Coordinate::of(10, -170))
        ->and(json_encode($box))->toBe('{"south":-10,"west":170,"north":10,"east":-170}');
});

it('rejects bad distances and boxes', function (Closure $call, string $exception) {
    expect($call)->toThrow($exception);
})->with([
    'negative radius' => [fn () => Coordinate::of(0, 0)->boundingBox('-1 km'), InvalidArgumentException::class],
    'radius not a length' => [fn () => Coordinate::of(0, 0)->boundingBox('5 kg'), IncompatibleUnitsException::class],
    'distance not a length' => [fn () => Coordinate::of(0, 0)->destination(0, '5 s'), IncompatibleUnitsException::class],
    'bearing not finite' => [fn () => Coordinate::of(0, 0)->destination(NAN, '5 km'), InvalidArgumentException::class],
    'south above north' => [fn () => new BoundingBox(10, 0, -10, 0), InvalidArgumentException::class],
    'longitude out of range' => [fn () => new BoundingBox(0, 0, 10, 190), InvalidArgumentException::class],
]);
