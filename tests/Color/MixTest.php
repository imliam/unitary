<?php

declare(strict_types=1);

use Unitary\Color\Color;
use Unitary\Color\ColorSpace;
use Unitary\Color\Hex;
use Unitary\Color\Hsl;
use Unitary\Color\Lch;
use Unitary\Color\Oklab;
use Unitary\Color\Oklch;
use Unitary\Color\Rgb;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\ParseException;

/**
 * @param  array<int, float>  $expected
 */
function expectChannels(Color $color, array $expected, float $delta): void
{
    foreach (array_values($color->channels()) as $i => $value) {
        expect($value)->toEqualWithDelta($expected[$i], $delta);
    }
}

// Examples from CSS Color 5 §3 (https://www.w3.org/TR/css-color-5/#color-mix). The spec rounds
// its results and used slightly different conversion maths, hence the tolerances.

it('mixes peru and palegoldenrod in lch', function () {
    // color-mix(in lch, peru 40%, palegoldenrod) = lch(79.7256% 40.448 84.771)
    $mix = Color::parse('peru')->mix(Color::parse('palegoldenrod'), 0.6, ColorSpace::Lch);

    expect($mix)->toBeInstanceOf(Lch::class);
    expectChannels($mix, [79.7256, 40.448, 84.771], 0.01);
});

it('mixes purple and plum in lch', function () {
    // color-mix(in lch, purple, plum) = lch(51.51% 52.21 325.8), rgb(68.51% 36.01% 68.29%)
    $mix = Color::parse('purple')->mix(Color::parse('plum'), in: ColorSpace::Lch);

    expectChannels($mix, [51.51, 52.21, 325.8], 0.05);
    expectChannels($mix->toRgb(), [0.6851 * 255, 0.3601 * 255, 0.6829 * 255], 0.05);
});

it('mixes teal and olive in lch', function () {
    // color-mix(in lch, teal 65%, olive) = lch(49.4429% 40.4830 162.5452)
    expectChannels(Color::parse('teal')->mix(Color::parse('olive'), 0.35, 'lch'), [49.4429, 40.4830, 162.5452], 0.005);
});

it('mixes white and black in different spaces', function () {
    $white = Color::parse('white');
    $black = Color::parse('black');

    expect($white->mix($black, in: ColorSpace::Lch)->toLch()->lightness)->toEqualWithDelta(50, 0.01)
        ->and($white->mix($black, in: ColorSpace::Xyz)->toLch()->lightness)->toEqualWithDelta(76, 0.1)
        ->and($white->mix($black, in: ColorSpace::Rgb)->toLch()->lightness)->toEqualWithDelta(53.4, 0.02);
});

it('treats a hue made powerless by conversion as missing', function () {
    // color-mix(in lch, white, blue) = lch(64.7841% 65.6008 301.364)
    // color-mix(in oklch, white, blue) = oklch(72.601% 0.15661 264.052)
    // color-mix(in srgb, white, blue) = rgb(50% 50% 100%)
    $white = Color::parse('white');
    $blue = Color::parse('blue');

    expectChannels($white->mix($blue, in: ColorSpace::Lch), [64.7841, 65.6008, 301.364], 0.001);
    expectChannels($white->mix($blue, in: ColorSpace::Oklch), [0.72601, 0.15661, 264.052], 0.0001);
    expectChannels($white->mix($blue, in: ColorSpace::Rgb), [127.5, 127.5, 255], 1e-9);
});

it('keeps a hue given in the interpolation space even with no saturation', function () {
    // Matches colorjs.io: the grey's own hue of 120 is used, giving 180.
    expectChannels(Hsl::of(120, 0, 50)->mix(Hsl::of(240, 100, 50), in: ColorSpace::Hsl), [180, 50, 50], 1e-9);
});

it('mixes out of gamut colors in hsl without clipping', function () {
    // color-mix(in hsl, color(display-p3 0 1 0) 80%, yellow) = hsl(114.3032 261.5568 30.2672),
    // which is color(srgb -0.3387 1.0943 -0.48899)
    $mix = Color::parse('color(display-p3 0 1 0)')->mix(Color::parse('yellow'), 0.2, ColorSpace::Hsl);

    expectChannels($mix, [114.3032, 261.5568, 30.2672], 0.01);
    expectChannels($mix->toRgb(), [-0.3387 * 255, 1.0943 * 255, -0.48899 * 255], 0.01);
});

it('mixes in xyz-d50', function () {
    // color-mix(in xyz-d50, rgb(82.02% 30.21% 35.02%) 75.23%, rgb(5.64% 55.94% 85.31%))
    // = lch(53.0304% 38.9346 352.8138), rgb(72.300% 38.639% 53.557%)
    $mix = Color::parse('rgb(82.02% 30.21% 35.02%)')->mix(Color::parse('rgb(5.64% 55.94% 85.31%)'), 1 - 0.7523, ColorSpace::XyzD50);

    expectChannels($mix->toLch(), [53.0304, 38.9346, 352.8138], 0.01);
    expectChannels($mix->toRgb(), [0.72300 * 255, 0.38639 * 255, 0.53557 * 255], 0.05);
});

it('premultiplies alpha', function () {
    // color-mix(in srgb, rgb(100% 0% 0% / 0.7) 25%, rgb(0% 100% 0% / 0.2))
    // = color(srgb 0.53846 0.46154 0 / 0.325)
    $mix = Color::parse('rgb(100% 0% 0% / 0.7)')->mix(Color::parse('rgb(0% 100% 0% / 0.2)'), 0.75, ColorSpace::Rgb);

    expectChannels($mix, [0.53846 * 255, 0.46154 * 255, 0], 0.001);
    expect($mix->alpha())->toEqualWithDelta(0.325, 1e-12);
});

it('does not premultiply the hue', function () {
    // Hue takes the shorter arc from 30 to 300 (through 0): 30 + 360 + (300 - 390) × 0.25 = 367.5.
    $mix = Oklch::of(0.6, 0.2, 30, 0.5)->mix(Oklch::of(0.8, 0.1, 300), 0.25, ColorSpace::Oklch);

    expect($mix->alpha())->toEqualWithDelta(0.625, 1e-12);
    expectChannels($mix, [0.68, 0.16, 7.5], 1e-9);
});

it('takes the shorter hue arc', function () {
    expectChannels(Hsl::of(350, 100, 50)->mix(Hsl::of(30, 100, 50), in: ColorSpace::Hsl), [10, 100, 50], 1e-9);
    expectChannels(Color::parse('teal')->mix(Color::parse('olive'), 0.35, ColorSpace::Hwb), [138, 0, 49.80392156862745], 1e-9);
});

// Expected values from colorjs.io 0.5.2 (mix with premultiplied: true).
it('matches colorjs.io', function () {
    $red = Color::parse('red');
    $blue = Color::parse('blue');

    expectChannels($red->mix($blue), [0.5399845410479274, 0.09620304662773835, -0.09284094417349639], 1e-7);
    expectChannels($red->mix($blue, in: ColorSpace::Oklch), [0.5399845410479274, 0.28544884621992284, 326.6429514479988], 1e-5);
    expectChannels(Color::parse('#ff000080')->mix($blue, 0.3), [0.5469226372528817, 0.10635022474670779, -0.07559348720959834], 1e-7);
    expectChannels(Color::parse('black')->mix(Color::parse('white'), in: ColorSpace::LinearRgb), [0.5, 0.5, 0.5], 1e-12);
});

it('returns the result in the interpolation space', function () {
    $red = Color::parse('red');
    $blue = Color::parse('blue');

    expect($red->mix($blue))->toBeInstanceOf(Oklab::class)
        ->and($red->mix($blue, in: 'srgb'))->toBeInstanceOf(Rgb::class)
        ->and($red->mix($blue, in: ColorSpace::Hex))->toBeInstanceOf(Hex::class)
        ->and($red->mix($blue, in: ColorSpace::Hex)->toString())->toBe('#800080');

    foreach (ColorSpace::cases() as $space) {
        expect($red->mix($blue, 0.5, $space)->space())->toBe($space);
    }
});

it('gives either color at the ends', function () {
    $a = Color::parse('#336699');
    $b = Color::parse('#ffcc00');

    expect($a->mix($b, 0)->equals($a, 0.000001))->toBeTrue()
        ->and($a->mix($b, 1)->equals($b, 0.000001))->toBeTrue();
});

it('rejects amounts outside 0 to 1', function (float $amount) {
    Color::parse('red')->mix(Color::parse('blue'), $amount);
})->with([-0.1, 1.5, NAN])->throws(InvalidArgumentException::class, 'The mix amount must be between 0 and 1');

it('rejects unknown interpolation spaces', function () {
    Color::parse('red')->mix(Color::parse('blue'), in: 'rec2020');
})->throws(ParseException::class);

it('makes evenly spaced steps', function () {
    $steps = Color::parse('red')->steps(Color::parse('blue'), 5);

    expect($steps)->toHaveCount(5)
        ->and(array_map(fn (Color $color): string => $color->toHex()->toString(), $steps))
        ->toBe(['#ff0000', '#c6496d', '#8c53a2', '#5147d2', '#0000ff']);
});

it('makes steps in a polar space', function () {
    // colorjs.io 0.5.2: steps(red, blue, {space: "oklch", steps: 5}), hues normalised to 0–360.
    $expected = [
        [0.6279553639214311, 0.2576833038053608, 29.23388027962784],
        [0.5839699524846793, 0.27156607501264185, 357.93841586381336],
        [0.5399845410479274, 0.28544884621992284, 326.6429514479988],
        [0.49599912961117554, 0.2993316174272039, 295.34748703218435],
        [0.45201371817442365, 0.3132143886344849, 264.05202261636987],
    ];

    foreach (Color::parse('red')->steps(Color::parse('blue'), 5, ColorSpace::Oklch) as $i => $step) {
        expect($step)->toBeInstanceOf(Oklch::class);
        expectChannels($step, $expected[$i], 1e-5);
    }
});

it('needs at least two steps', function () {
    Color::parse('red')->steps(Color::parse('blue'), 1);
})->throws(InvalidArgumentException::class, 'A gradient needs at least 2 steps, 1 given');
