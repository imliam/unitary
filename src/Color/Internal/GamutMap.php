<?php

declare(strict_types=1);

namespace Unitary\Color\Internal;

/**
 * Maps colors into the sRGB or Display P3 gamut with the CSS Color Level 4 algorithm
 * (https://www.w3.org/TR/css-color-4/#binsearch): reduce OKLCH chroma by binary
 * search, keeping lightness and hue, until clipping the result moves it less than
 * one just-noticeable difference (ΔEOK 0.02), then clip.
 *
 * @internal
 *
 * @phpstan-import-type Vector3 from ColorMath
 * @phpstan-import-type Matrix3 from ColorMath
 */
final class GamutMap
{
    private const JND = 0.02;

    private const EPSILON = 0.0001;

    private const LIGHTNESS_NOISE = 1e-12;

    /** Channels this close outside 0–1 count as in gamut (floating-point noise from conversions). */
    private const TOLERANCE = 0.000001;

    /**
     * @param  Vector3  $rgb  gamma-encoded sRGB, possibly outside 0–1
     * @return Vector3 gamma-encoded sRGB within 0–1
     */
    public static function toSrgb(array $rgb): array
    {
        return self::map($rgb, ColorMath::SRGB_TO_XYZ, ColorMath::xyzToSrgb());
    }

    /**
     * @param  Vector3  $rgb  gamma-encoded Display P3, possibly outside 0–1
     * @return Vector3 gamma-encoded Display P3 within 0–1
     */
    public static function toDisplayP3(array $rgb): array
    {
        return self::map($rgb, ColorMath::P3_TO_XYZ, ColorMath::xyzToP3());
    }

    /**
     * Both gamuts share the sRGB transfer curve, so only the matrices to and from XYZ differ.
     *
     * @param  Vector3  $rgb
     * @param  Matrix3  $toXyz  linear RGB to XYZ (D65)
     * @param  Matrix3  $fromXyz  XYZ (D65) to linear RGB
     * @return Vector3
     */
    private static function map(array $rgb, array $toXyz, array $fromXyz): array
    {
        if (self::inGamut($rgb)) {
            return self::clip($rgb);
        }

        [$lightness, $chroma, $hue] = self::rgbToOklch($rgb, $toXyz);

        // The conversion into sRGB and back leaves noise in the last bits, so
        // oklch(100% …) comes back as 0.9999999999999998.
        if ($lightness >= 1 - self::LIGHTNESS_NOISE) {
            return [1.0, 1.0, 1.0];
        }

        if ($lightness <= self::LIGHTNESS_NOISE) {
            return [0.0, 0.0, 0.0];
        }

        $current = $rgb;
        $clipped = self::clip($current);

        if (self::deltaEOK($clipped, $current, $toXyz) < self::JND) {
            return $clipped;
        }

        $min = 0.0;
        $max = $chroma;
        $minInGamut = true;

        while ($max - $min > self::EPSILON) {
            $chroma = ($min + $max) / 2;
            $current = self::oklchToRgb($lightness, $chroma, $hue, $fromXyz);

            if ($minInGamut && self::inGamut($current)) {
                $min = $chroma;

                continue;
            }

            $clipped = self::clip($current);
            $error = self::deltaEOK($clipped, $current, $toXyz);

            if ($error < self::JND) {
                if (self::JND - $error < self::EPSILON) {
                    return $clipped;
                }

                $minInGamut = false;
                $min = $chroma;
            } else {
                $max = $chroma;
            }
        }

        return $clipped;
    }

    /**
     * @param  Vector3  $rgb
     */
    public static function inGamut(array $rgb): bool
    {
        foreach ($rgb as $channel) {
            if ($channel < -self::TOLERANCE || $channel > 1 + self::TOLERANCE) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  Vector3  $rgb
     * @return Vector3
     */
    private static function clip(array $rgb): array
    {
        return [max(0.0, min(1.0, $rgb[0])), max(0.0, min(1.0, $rgb[1])), max(0.0, min(1.0, $rgb[2]))];
    }

    /**
     * Euclidean distance in Oklab.
     *
     * @param  Vector3  $a
     * @param  Vector3  $b
     * @param  Matrix3  $toXyz
     */
    private static function deltaEOK(array $a, array $b, array $toXyz): float
    {
        $labA = self::rgbToOklab($a, $toXyz);
        $labB = self::rgbToOklab($b, $toXyz);

        return sqrt(($labA[0] - $labB[0]) ** 2 + ($labA[1] - $labB[1]) ** 2 + ($labA[2] - $labB[2]) ** 2);
    }

    /**
     * @param  Vector3  $rgb
     * @param  Matrix3  $toXyz
     * @return Vector3
     */
    private static function rgbToOklab(array $rgb, array $toXyz): array
    {
        $xyz = ColorMath::multiply($toXyz, ColorMath::linearise($rgb));
        $lms = ColorMath::multiply(ColorMath::xyzToLms(), $xyz);
        $cbrt = static fn (float $value): float => $value < 0 ? -((-$value) ** (1 / 3)) : $value ** (1 / 3);

        return ColorMath::multiply(ColorMath::LMS_TO_OKLAB, [$cbrt($lms[0]), $cbrt($lms[1]), $cbrt($lms[2])]);
    }

    /**
     * @param  Vector3  $rgb
     * @param  Matrix3  $toXyz
     * @return Vector3 lightness, chroma, hue
     */
    private static function rgbToOklch(array $rgb, array $toXyz): array
    {
        [$lightness, $a, $b] = self::rgbToOklab($rgb, $toXyz);
        [$chroma, $hue] = ColorMath::toPolar($a, $b, 0.0);

        return [$lightness, $chroma, $hue];
    }

    /**
     * @param  Matrix3  $fromXyz
     * @return Vector3
     */
    private static function oklchToRgb(float $lightness, float $chroma, float $hue, array $fromXyz): array
    {
        [$a, $b] = ColorMath::fromPolar($chroma, $hue);
        [$l, $m, $s] = ColorMath::multiply(ColorMath::oklabToLms(), [$lightness, $a, $b]);
        $xyz = ColorMath::multiply(ColorMath::lmsToXyz(), [$l ** 3, $m ** 3, $s ** 3]);

        return ColorMath::gammaEncode(ColorMath::multiply($fromXyz, $xyz));
    }
}
