<?php

declare(strict_types=1);

use Unitary\Color\Color;
use Unitary\Exceptions\InvalidArgumentException;

// Expected ratios follow the WCAG 2.2 definitions of relative luminance and contrast ratio
// (https://www.w3.org/TR/WCAG22/#dfn-relative-luminance); grey ones agree with colorjs.io.

it('gives the relative luminance of black, white and the primaries', function () {
    expect(Color::parse('black')->luminance())->toBe(0.0)
        ->and(Color::parse('white')->luminance())->toEqualWithDelta(1.0, 1e-12)
        ->and(Color::parse('red')->luminance())->toEqualWithDelta(0.2126, 1e-12)
        ->and(Color::parse('lime')->luminance())->toEqualWithDelta(0.7152, 1e-12)
        ->and(Color::parse('blue')->luminance())->toEqualWithDelta(0.0722, 1e-12);
});

it('measures the WCAG contrast ratio', function (string $a, string $b, float $expected) {
    expect(Color::parse($a)->contrastRatio(Color::parse($b)))->toEqualWithDelta($expected, 1e-9)
        ->and(Color::parse($b)->contrastRatio(Color::parse($a)))->toEqualWithDelta($expected, 1e-9);
})->with([
    'black on white' => ['black', 'white', 21.0],
    'same color' => ['#336699', '#336699', 1.0],
    'grey #777 on white' => ['#777777', 'white', 4.478089453577214],
    'red on blue' => ['red', 'blue', (0.2126 + 0.05) / (0.0722 + 0.05)],
    'red on white' => ['red', 'white', 1.05 / (0.2126 + 0.05)],
]);

it('gamut-maps colors outside sRGB before measuring', function () {
    $p3 = Color::parse('color(display-p3 0 1 0)');

    expect($p3->luminance())->toEqualWithDelta($p3->toGamut()->luminance(), 1e-12)
        ->and($p3->luminance())->toBeLessThanOrEqual(1.0)
        ->and($p3->contrastRatio(Color::parse('white')))->toEqualWithDelta(1.4116, 0.0001);
});

it('checks WCAG AA and AAA levels', function () {
    $grey = Color::parse('#777777');
    $white = Color::parse('white');

    expect($grey->meetsContrast($white))->toBeFalse()
        ->and($grey->meetsContrast($white, largeText: true))->toBeTrue()
        ->and($grey->meetsContrast($white, 'AAA', largeText: true))->toBeFalse()
        ->and(Color::parse('#767676')->meetsContrast($white))->toBeTrue()
        ->and(Color::parse('#595959')->meetsContrast($white, 'AAA'))->toBeTrue()
        ->and(Color::parse('#5a5a5a')->meetsContrast($white, 'aaa'))->toBeFalse();
});

it('does not round the ratio up', function () {
    // #777777 on white is 4.478:1, which shows as 4.5 when rounded but fails AA.
    expect(Color::parse('#777777')->meetsContrast(Color::parse('white'), 'AA'))->toBeFalse();
});

it('rejects unknown contrast levels', function () {
    Color::parse('black')->meetsContrast(Color::parse('white'), 'A');
})->throws(InvalidArgumentException::class, 'Unknown WCAG contrast level "A"');
