<?php

declare(strict_types=1);

use Unitary\Color\Color;
use Unitary\Color\DeltaE;
use Unitary\Color\Lab;
use Unitary\Exceptions\ParseException;

// The 34 CIEDE2000 test pairs from Sharma, Wu and Dalal (2005), Table 1.
dataset('sharma', [
    [50.0000, 2.6772, -79.7751, 50.0000, 0.0000, -82.7485, 2.0425],
    [50.0000, 3.1571, -77.2803, 50.0000, 0.0000, -82.7485, 2.8615],
    [50.0000, 2.8361, -74.0200, 50.0000, 0.0000, -82.7485, 3.4412],
    [50.0000, -1.3802, -84.2814, 50.0000, 0.0000, -82.7485, 1.0000],
    [50.0000, -1.1848, -84.8006, 50.0000, 0.0000, -82.7485, 1.0000],
    [50.0000, -0.9009, -85.5211, 50.0000, 0.0000, -82.7485, 1.0000],
    [50.0000, 0.0000, 0.0000, 50.0000, -1.0000, 2.0000, 2.3669],
    [50.0000, -1.0000, 2.0000, 50.0000, 0.0000, 0.0000, 2.3669],
    [50.0000, 2.4900, -0.0010, 50.0000, -2.4900, 0.0009, 7.1792],
    [50.0000, 2.4900, -0.0010, 50.0000, -2.4900, 0.0010, 7.1792],
    [50.0000, 2.4900, -0.0010, 50.0000, -2.4900, 0.0011, 7.2195],
    [50.0000, 2.4900, -0.0010, 50.0000, -2.4900, 0.0012, 7.2195],
    [50.0000, -0.0010, 2.4900, 50.0000, 0.0009, -2.4900, 4.8045],
    [50.0000, -0.0010, 2.4900, 50.0000, 0.0010, -2.4900, 4.8045],
    [50.0000, -0.0010, 2.4900, 50.0000, 0.0011, -2.4900, 4.7461],
    [50.0000, 2.5000, 0.0000, 50.0000, 0.0000, -2.5000, 4.3065],
    [50.0000, 2.5000, 0.0000, 73.0000, 25.0000, -18.0000, 27.1492],
    [50.0000, 2.5000, 0.0000, 61.0000, -5.0000, 29.0000, 22.8977],
    [50.0000, 2.5000, 0.0000, 56.0000, -27.0000, -3.0000, 31.9030],
    [50.0000, 2.5000, 0.0000, 58.0000, 24.0000, 15.0000, 19.4535],
    [50.0000, 2.5000, 0.0000, 50.0000, 3.1736, 0.5854, 1.0000],
    [50.0000, 2.5000, 0.0000, 50.0000, 3.2972, 0.0000, 1.0000],
    [50.0000, 2.5000, 0.0000, 50.0000, 1.8634, 0.5757, 1.0000],
    [50.0000, 2.5000, 0.0000, 50.0000, 3.2592, 0.3350, 1.0000],
    [60.2574, -34.0099, 36.2677, 60.4626, -34.1751, 39.4387, 1.2644],
    [63.0109, -31.0961, -5.8663, 62.8187, -29.7946, -4.0864, 1.2630],
    [61.2901, 3.7196, -5.3901, 61.4292, 2.2480, -4.9620, 1.8731],
    [35.0831, -44.1164, 3.7933, 35.0232, -40.0716, 1.5901, 1.8645],
    [22.7233, 20.0904, -46.6940, 23.0331, 14.9730, -42.5619, 2.0373],
    [36.4612, 47.8580, 18.3852, 36.2715, 50.5065, 21.2231, 1.4146],
    [90.8027, -2.0831, 1.4410, 91.1528, -1.6435, 0.0447, 1.4441],
    [90.9257, -0.5406, -0.9208, 88.6381, -0.8985, -0.7239, 1.5381],
    [6.7747, -0.2908, -2.4247, 5.8714, -0.0985, -2.2286, 0.6377],
    [2.0776, 0.0795, -1.1350, 0.9033, -0.0636, -0.5514, 0.9082],
]);

it('matches the Sharma CIEDE2000 test data', function (float $l1, float $a1, float $b1, float $l2, float $a2, float $b2, float $expected) {
    $one = Lab::of($l1, $a1, $b1);
    $two = Lab::of($l2, $a2, $b2);

    expect(round($one->deltaE($two, DeltaE::Ciede2000), 4))->toBe($expected)
        ->and(round($two->deltaE($one, DeltaE::Ciede2000), 4))->toBe($expected);
})->with('sharma');

it('uses CIEDE2000 by default', function () {
    $a = Color::parse('rebeccapurple');
    $b = Color::parse('#ffd700');

    expect($a->deltaE($b))->toBe($a->deltaE($b, DeltaE::Ciede2000));
});

// Expected values from colorjs.io 0.5.2 (deltaE with "76", "2000" and "OK").
it('matches colorjs.io', function (string $a, string $b, float $cie76, float $ciede2000, float $ok) {
    $a = Color::parse($a);
    $b = Color::parse($b);

    expect($a->deltaE($b, DeltaE::Cie76))->toEqualWithDelta($cie76, 1e-5)
        ->and($a->deltaE($b, DeltaE::Ciede2000))->toEqualWithDelta($ciede2000, 1e-5)
        ->and($a->deltaE($b, DeltaE::Ok))->toEqualWithDelta($ok, 1e-5);
})->with([
    ['#ff0000', '#0000ff', 184.01904862099684, 55.79977339019779, 0.5370898164568615],
    ['#777777', 'white', 49.965561207461775, 36.48712838346468, 0.43073759661605004],
    ['rebeccapurple', '#ffd700', 149.38497308361394, 81.59198417318589, 0.5565954199490699],
    ['oklch(70% 0.1 200)', 'lab(40% 20 -30)', 60.12459378473117, 41.348581196328155, 0.25565555002552665],
    ['color(display-p3 0 1 0)', 'white', 148.70161100672112, 35.13967386659635, 0.3983281566286009],
]);

it('gives zero for identical colors', function (DeltaE $method) {
    $color = Color::parse('#336699');

    expect($color->deltaE($color->toOklch(), $method))->toEqualWithDelta(0.0, 1e-5);
})->with(DeltaE::cases());

it('accepts method names', function () {
    $a = Color::parse('red');
    $b = Color::parse('blue');

    expect($a->deltaE($b, 'cie76'))->toBe($a->deltaE($b, DeltaE::Cie76))
        ->and($a->deltaE($b, 'CIEDE2000'))->toBe($a->deltaE($b, DeltaE::Ciede2000))
        ->and($a->deltaE($b, '2000'))->toBe($a->deltaE($b, DeltaE::Ciede2000))
        ->and($a->deltaE($b, 'OK'))->toBe($a->deltaE($b, DeltaE::Ok))
        ->and($a->deltaE($b, 'deltaE OK'))->toBe($a->deltaE($b, DeltaE::Ok));
});

it('rejects unknown method names', function () {
    Color::parse('red')->deltaE(Color::parse('blue'), 'cmc');
})->throws(ParseException::class, 'Unable to parse "cmc" as a color difference method');
