<?php

declare(strict_types=1);

use Unitary\Color\Color;
use Unitary\Color\ColorSpace;
use Unitary\Color\DisplayP3;
use Unitary\Color\Lab;
use Unitary\Color\Oklch;
use Unitary\Color\Rgb;
use Unitary\Exceptions\InvalidArgumentException;

it('checks whether a color is in the sRGB gamut', function () {
    expect(Color::parse('#336699')->inGamut())->toBeTrue()
        ->and(Color::parse('white')->toOklch()->inGamut())->toBeTrue()
        ->and(Color::parse('black')->toLab()->inGamut(ColorSpace::Rgb))->toBeTrue()
        ->and(Color::parse('color(display-p3 0 1 0)')->inGamut())->toBeFalse()
        ->and(Color::parse('oklch(70% 0.4 150)')->inGamut('srgb'))->toBeFalse()
        ->and(Rgb::of(256, 0, 0)->inGamut())->toBeFalse();
});

it('treats every sRGB-based space as the sRGB gamut', function (ColorSpace $space) {
    $p3Green = Color::parse('color(display-p3 0 1 0)');

    expect($p3Green->inGamut($space))->toBeFalse()
        ->and(Color::parse('#336699')->inGamut($space))->toBeTrue();
})->with([ColorSpace::Hex, ColorSpace::Rgb, ColorSpace::LinearRgb, ColorSpace::Hsl, ColorSpace::Hsv, ColorSpace::Hwb, ColorSpace::Cmyk]);

it('checks whether a color is in the Display P3 gamut', function () {
    expect(Color::parse('color(display-p3 0 1 0)')->inGamut(ColorSpace::DisplayP3))->toBeTrue()
        ->and(Color::parse('lime')->inGamut('p3'))->toBeTrue()
        ->and(Color::parse('oklch(70% 0.4 150)')->inGamut(ColorSpace::DisplayP3))->toBeFalse();
});

it('rejects spaces without a gamut', function (ColorSpace $space) {
    Color::parse('red')->inGamut($space);
})->with([ColorSpace::Lab, ColorSpace::Lch, ColorSpace::Oklab, ColorSpace::Oklch, ColorSpace::Xyz, ColorSpace::XyzD50])
    ->throws(InvalidArgumentException::class, 'has no gamut');

// Expected values from colorjs.io 0.5.2: toGamut({space, method: "css"}).
it('maps colors into sRGB like colorjs.io', function (string $css, array $srgb) {
    $mapped = Color::parse($css)->toGamut()->toRgb();

    expect($mapped->red / 255)->toEqualWithDelta($srgb[0], 0.0001)
        ->and($mapped->green / 255)->toEqualWithDelta($srgb[1], 0.0001)
        ->and($mapped->blue / 255)->toEqualWithDelta($srgb[2], 0.0001);
})->with([
    ['oklch(70% 0.4 150)', [0.0, 0.7606784824185383, 0.28081848684807603]],
    ['color(display-p3 0 1 0)', [0.0, 0.9857637107710325, 0.1597424439734371]],
    ['lab(50% 120 -40)', [0.9272029874744974, 0.0, 0.6895790894758881]],
    ['oklch(90% 0.3 140)', [0.3853421314285263, 1.0, 0.18991325148335272]],
]);

it('maps colors into Display P3 like colorjs.io', function (string $css, array $p3) {
    $mapped = Color::parse($css)->toGamut(ColorSpace::DisplayP3)->toDisplayP3();

    expect($mapped->red)->toEqualWithDelta($p3[0], 0.0001)
        ->and($mapped->green)->toEqualWithDelta($p3[1], 0.0001)
        ->and($mapped->blue)->toEqualWithDelta($p3[2], 0.0001);
})->with([
    ['oklch(70% 0.4 150)', [0.0, 0.7824840346452296, 0.19444582089187323]],
    ['lab(50% 120 -40)', [0.8782441620402108, 0.0, 0.6860114312023632]],
    ['oklch(90% 0.3 140)', [0.5388422941972597, 1.0, 0.27889772984978867]],
]);

it('keeps the color in its own space', function () {
    $oklch = Oklch::of(0.7, 0.4, 150);
    $mapped = $oklch->toGamut();

    expect($mapped)->toBeInstanceOf(Oklch::class)
        ->and($mapped->inGamut())->toBeTrue()
        ->and($mapped->lightness)->toEqualWithDelta(0.7, 0.01)
        ->and(Lab::of(50, 120, -40)->toGamut())->toBeInstanceOf(Lab::class)
        ->and(DisplayP3::of(0, 1, 0)->toGamut())->toBeInstanceOf(DisplayP3::class)
        ->and(DisplayP3::of(0, 1, 0)->toGamut()->inGamut())->toBeTrue();
});

it('returns colors already in the gamut unchanged', function () {
    $color = Color::parse('oklch(60% 0.1 200)');

    expect($color->toGamut())->toBe($color)
        ->and(Color::parse('color(display-p3 0 1 0)')->toGamut('p3')->toString())->toBe('color(display-p3 0 1 0)');
});

it('agrees with hex and Rgb::clamp()', function () {
    $color = Color::parse('oklch(70% 0.4 150)');

    expect($color->toGamut()->toHex()->toString())->toBe($color->toHex()->toString())
        ->and($color->toRgb()->toGamut()->toString())->toBe($color->toRgb()->clamp()->toString());
});

it('keeps alpha', function () {
    expect(Color::parse('oklch(70% 0.4 150 / 0.5)')->toGamut()->alpha())->toBe(0.5);
});
