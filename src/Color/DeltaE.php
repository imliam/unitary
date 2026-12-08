<?php

declare(strict_types=1);

namespace Unitary\Color;

use Unitary\Exceptions\ParseException;

/**
 * Ways of measuring how different two colors look. Alpha is ignored.
 *
 * CIE76 and CIEDE2000 work in CIELAB (D50, as CSS lab() does) and give roughly 1 for a
 * just-noticeable difference; OK is the straight-line distance in Oklab, where a
 * just-noticeable difference is about 0.02.
 */
enum DeltaE: string
{
    /** Euclidean distance in CIELAB (CIE 1976). */
    case Cie76 = '76';

    /** CIE 2000, with the parametric factors kL, kC and kH all 1. */
    case Ciede2000 = '2000';

    /** Euclidean distance in Oklab (ΔEOK), as used by CSS gamut mapping. */
    case Ok = 'ok';

    private const ALIASES = [
        '76' => self::Cie76, 'cie76' => self::Cie76, 'de76' => self::Cie76, 'cie1976' => self::Cie76,
        '2000' => self::Ciede2000, 'ciede2000' => self::Ciede2000, 'de2000' => self::Ciede2000, 'cie2000' => self::Ciede2000,
        'ok' => self::Ok, 'deok' => self::Ok, 'deltaeok' => self::Ok, 'oklab' => self::Ok,
    ];

    /**
     * @throws ParseException
     */
    public static function fromName(string $name): self
    {
        $key = (string) preg_replace('/[\s_\-]+/', '', strtolower(trim($name)));

        return self::ALIASES[$key] ?? throw ParseException::cannotParse($name, 'color difference method');
    }

    public function between(Color $a, Color $b): float
    {
        return match ($this) {
            self::Cie76 => self::euclidean($a->toLab()->channels(), $b->toLab()->channels()),
            self::Ciede2000 => self::ciede2000($a->toLab(), $b->toLab()),
            self::Ok => self::euclidean($a->toOklab()->channels(), $b->toOklab()->channels()),
        };
    }

    /**
     * @param  array<string, float>  $a
     * @param  array<string, float>  $b
     */
    private static function euclidean(array $a, array $b): float
    {
        return sqrt(($a['lightness'] - $b['lightness']) ** 2 + ($a['a'] - $b['a']) ** 2 + ($a['b'] - $b['b']) ** 2);
    }

    /**
     * Sharma, Wu and Dalal (2005), "The CIEDE2000 Color-Difference Formula: Implementation
     * Notes, Supplementary Test Data, and Mathematical Observations".
     */
    private static function ciede2000(Lab $one, Lab $two): float
    {
        $pow25To7 = 25 ** 7;

        $chromaMean = (hypot($one->a, $one->b) + hypot($two->a, $two->b)) / 2;
        $g = 0.5 * (1 - sqrt($chromaMean ** 7 / ($chromaMean ** 7 + $pow25To7)));

        $a1 = (1 + $g) * $one->a;
        $a2 = (1 + $g) * $two->a;
        $c1 = hypot($a1, $one->b);
        $c2 = hypot($a2, $two->b);
        $h1 = self::hue($a1, $one->b);
        $h2 = self::hue($a2, $two->b);

        $deltaL = $two->lightness - $one->lightness;
        $deltaC = $c2 - $c1;

        $deltaHue = 0.0;

        if ($c1 * $c2 !== 0.0) {
            $deltaHue = $h2 - $h1;

            if ($deltaHue > 180) {
                $deltaHue -= 360;
            } elseif ($deltaHue < -180) {
                $deltaHue += 360;
            }
        }

        $deltaH = 2 * sqrt($c1 * $c2) * sin(deg2rad($deltaHue / 2));

        $lMean = ($one->lightness + $two->lightness) / 2;
        $cMean = ($c1 + $c2) / 2;

        if ($c1 * $c2 === 0.0) {
            $hMean = $h1 + $h2;
        } elseif (abs($h1 - $h2) <= 180) {
            $hMean = ($h1 + $h2) / 2;
        } elseif ($h1 + $h2 < 360) {
            $hMean = ($h1 + $h2 + 360) / 2;
        } else {
            $hMean = ($h1 + $h2 - 360) / 2;
        }

        $t = 1
            - 0.17 * cos(deg2rad($hMean - 30))
            + 0.24 * cos(deg2rad(2 * $hMean))
            + 0.32 * cos(deg2rad(3 * $hMean + 6))
            - 0.20 * cos(deg2rad(4 * $hMean - 63));

        $deltaTheta = 30 * exp(-((($hMean - 275) / 25) ** 2));
        $rc = 2 * sqrt($cMean ** 7 / ($cMean ** 7 + $pow25To7));
        $sl = 1 + (0.015 * ($lMean - 50) ** 2) / sqrt(20 + ($lMean - 50) ** 2);
        $sc = 1 + 0.045 * $cMean;
        $sh = 1 + 0.015 * $cMean * $t;
        $rt = -sin(deg2rad(2 * $deltaTheta)) * $rc;

        $l = $deltaL / $sl;
        $c = $deltaC / $sc;
        $h = $deltaH / $sh;

        return sqrt(max(0.0, $l ** 2 + $c ** 2 + $h ** 2 + $rt * $c * $h));
    }

    private static function hue(float $a, float $b): float
    {
        if ($a === 0.0 && $b === 0.0) {
            return 0.0;
        }

        $hue = rad2deg(atan2($b, $a));

        return $hue < 0 ? $hue + 360 : $hue;
    }
}
