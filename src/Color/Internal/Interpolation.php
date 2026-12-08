<?php

declare(strict_types=1);

namespace Unitary\Color\Internal;

use Unitary\Color\Cmyk;
use Unitary\Color\Color;
use Unitary\Color\ColorSpace;
use Unitary\Color\DisplayP3;
use Unitary\Color\Hsl;
use Unitary\Color\Hsv;
use Unitary\Color\Hwb;
use Unitary\Color\Lab;
use Unitary\Color\Lch;
use Unitary\Color\LinearRgb;
use Unitary\Color\Oklab;
use Unitary\Color\Oklch;
use Unitary\Color\Rgb;
use Unitary\Color\Xyz;
use Unitary\Color\XyzD50;

/**
 * Interpolates between two colors as CSS Color 4 §12 and CSS Color 5 color-mix() do:
 * both colors are converted to the interpolation space, hues made powerless by that
 * conversion are treated as missing (and take the other color's hue), hues take the shorter arc, and every
 * other channel is interpolated premultiplied by alpha.
 *
 * @internal
 */
final class Interpolation
{
    /** OKLCH and LCH hues are powerless below these a/b magnitudes (the thresholds colorjs uses). */
    private const OKLCH_ACHROMATIC = 0.0002;

    private const LCH_ACHROMATIC = 0.02;

    /** Saturation (in percent) treated as zero for HSL and HSV. */
    private const SATURATION_ACHROMATIC = 0.000001;

    /**
     * @param  float  $progress  0 gives the first color, 1 the second
     */
    public static function mix(Color $from, Color $to, float $progress, ColorSpace $space): Color
    {
        // Hex isn't a CSS interpolation space: mix in sRGB and round at the end.
        if ($space === ColorSpace::Hex) {
            return self::mix($from, $to, $progress, ColorSpace::Rgb)->toHex();
        }

        $a = $from->to($space);
        $b = $to->to($space);

        $channelsA = $a->channels();
        $channelsB = $b->channels();
        $alphaA = $a->alpha();
        $alphaB = $b->alpha();

        $hueA = self::hasHue($space) ? self::hueOrMissing($from, $a) : null;
        $hueB = self::hasHue($space) ? self::hueOrMissing($to, $b) : null;

        $alpha = $alphaA + ($alphaB - $alphaA) * $progress;
        $mixed = [];

        foreach ($channelsA as $name => $valueA) {
            $valueB = $channelsB[$name];

            if ($name === 'hue') {
                $mixed[$name] = self::hue($hueA, $hueB, $progress);

                continue;
            }

            $premultiplied = $valueA * $alphaA + ($valueB * $alphaB - $valueA * $alphaA) * $progress;
            $mixed[$name] = $alpha === 0.0 ? $premultiplied : $premultiplied / $alpha;
        }

        return self::build($space, array_values($mixed), $alpha);
    }

    private static function hasHue(ColorSpace $space): bool
    {
        return in_array($space, [ColorSpace::Hsl, ColorSpace::Hsv, ColorSpace::Hwb, ColorSpace::Lch, ColorSpace::Oklch], true);
    }

    /**
     * CSS Color 4 §4.4: a powerless hue becomes missing when a color is converted, so
     * a hue the color was given in this space is kept even when its chroma is zero.
     */
    private static function hueOrMissing(Color $original, Color $converted): ?float
    {
        if ($original->space() !== $converted->space() && self::isPowerless($converted)) {
            return null;
        }

        return (float) $converted->channels()['hue'];
    }

    /**
     * A hue is powerless when the color has no chroma.
     */
    private static function isPowerless(Color $color): bool
    {
        return match (true) {
            $color instanceof Oklch => self::isAchromatic($color->chroma, $color->hue, self::OKLCH_ACHROMATIC),
            $color instanceof Lch => self::isAchromatic($color->chroma, $color->hue, self::LCH_ACHROMATIC),
            $color instanceof Hsl => abs($color->saturation) < self::SATURATION_ACHROMATIC,
            $color instanceof Hsv => abs($color->saturation) < self::SATURATION_ACHROMATIC,
            $color instanceof Hwb => $color->whiteness + $color->blackness >= 100 - self::SATURATION_ACHROMATIC,
            default => false,
        };
    }

    private static function isAchromatic(float $chroma, float $hue, float $threshold): bool
    {
        [$a, $b] = ColorMath::fromPolar($chroma, $hue);

        return abs($a) < $threshold && abs($b) < $threshold;
    }

    /**
     * Shorter-arc hue interpolation; a missing hue takes the other color's, and two missing hues give 0.
     */
    private static function hue(?float $a, ?float $b, float $progress): float
    {
        if ($a === null && $b === null) {
            return 0.0;
        }

        $a = ColorMath::normalizeHue($a ?? (float) $b);
        $b = ColorMath::normalizeHue($b ?? $a);

        if ($b - $a > 180) {
            $a += 360;
        } elseif ($b - $a < -180) {
            $b += 360;
        }

        return ColorMath::normalizeHue($a + ($b - $a) * $progress);
    }

    /**
     * @param  list<float|int>  $c
     */
    private static function build(ColorSpace $space, array $c, float $alpha): Color
    {
        $c = array_map(static fn (float|int $value): float => (float) $value, $c);

        return match ($space) {
            ColorSpace::Hex, ColorSpace::Rgb => new Rgb($c[0], $c[1], $c[2], $alpha),
            ColorSpace::LinearRgb => new LinearRgb($c[0], $c[1], $c[2], $alpha),
            ColorSpace::Hsl => new Hsl($c[0], $c[1], $c[2], $alpha),
            ColorSpace::Hsv => new Hsv($c[0], $c[1], $c[2], $alpha),
            ColorSpace::Hwb => new Hwb($c[0], $c[1], $c[2], $alpha),
            ColorSpace::Cmyk => new Cmyk($c[0], $c[1], $c[2], $c[3] ?? 0.0, $alpha),
            ColorSpace::Xyz => new Xyz($c[0], $c[1], $c[2], $alpha),
            ColorSpace::XyzD50 => new XyzD50($c[0], $c[1], $c[2], $alpha),
            ColorSpace::Lab => new Lab($c[0], $c[1], $c[2], $alpha),
            ColorSpace::Lch => new Lch($c[0], $c[1], $c[2], $alpha),
            ColorSpace::Oklab => new Oklab($c[0], $c[1], $c[2], $alpha),
            ColorSpace::Oklch => new Oklch($c[0], $c[1], $c[2], $alpha),
            ColorSpace::DisplayP3 => new DisplayP3($c[0], $c[1], $c[2], $alpha),
        };
    }
}
