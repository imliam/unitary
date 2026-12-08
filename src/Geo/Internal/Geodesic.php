<?php

declare(strict_types=1);

namespace Unitary\Geo\Internal;

/**
 * The direct and inverse geodesic problems on the WGS84 ellipsoid, after C. F. F.
 * Karney (2013), "Algorithms for geodesics", J. Geodesy 87, 43–55
 * (doi:10.1007/s00190-012-0578-z).
 *
 * A transcription of Geodesic._GenInverse and GeodesicLine._GenPosition from
 * GeographicLib 2.1 (MIT licence, https://geographiclib.sourceforge.io/), trimmed
 * to the position, distance and azimuth outputs. Unlike Vincenty's iteration, the
 * inverse converges for every pair of points, including antipodal and nearly
 * antipodal ones, and both are accurate to about 15 nm.
 *
 * @internal
 */
final class Geodesic
{
    private const ORDER = 6;

    private const MAXIT1 = 20;

    private const MAXIT2 = self::MAXIT1 + 53 + 10;

    private const TOL0 = PHP_FLOAT_EPSILON;

    private const TOL1 = 200 * self::TOL0;

    private const TOLB = self::TOL0;

    /** sqrt(PHP_FLOAT_MIN) */
    private const TINY = 1.4916681462400413e-154;

    private static ?self $wgs84 = null;

    private readonly float $f;

    private readonly float $f1;

    private readonly float $ep2;

    private readonly float $n;

    private readonly float $b;

    private readonly float $a;

    private readonly float $tol2;

    private readonly float $xthresh;

    private readonly float $etol2;

    /** @var list<float> */
    private array $a3x = [];

    /** @var list<float> */
    private array $c3x = [];

    private function __construct(float $a, float $f)
    {
        $this->a = $a;
        $this->f = $f;
        $this->f1 = 1 - $f;
        $e2 = $f * (2 - $f);
        $this->ep2 = $e2 / ($this->f1 ** 2);
        $this->n = $f / (2 - $f);
        $this->b = $a * $this->f1;
        $this->tol2 = sqrt(self::TOL0);
        $this->xthresh = 1000 * $this->tol2;
        $this->etol2 = 0.1 * $this->tol2 / sqrt(max(0.001, abs($f)) * min(1.0, 1 - $f / 2) / 2);
        $this->a3coeff();
        $this->c3coeff();
    }

    public static function wgs84(): self
    {
        return self::$wgs84 ??= new self(Ellipsoid::A, Ellipsoid::F);
    }

    /**
     * @return array{distance: float, bearing: float, finalBearing: float} meters, and the azimuths at
     *                                                                     each end in degrees clockwise from north [0, 360)
     */
    public static function inverse(float $lat1, float $lng1, float $lat2, float $lng2): array
    {
        [$s12, $salp1, $calp1, $salp2, $calp2] = self::wgs84()->genInverse($lat1, $lng1, $lat2, $lng2);

        return [
            'distance' => $s12,
            'bearing' => self::bearing(self::atan2d($salp1, $calp1)),
            'finalBearing' => self::bearing(self::atan2d($salp2, $calp2)),
        ];
    }

    /**
     * The point $distance meters along the geodesic leaving ($lat1, $lng1) at $azimuth
     * degrees clockwise from north.
     *
     * @return array{latitude: float, longitude: float} degrees, the longitude in [-180, 180]
     */
    public static function direct(float $lat1, float $lng1, float $azimuth, float $distance): array
    {
        return self::wgs84()->genDirect($lat1, $lng1, $azimuth, $distance);
    }

    /**
     * GeodesicLine.__init__ followed by _GenPosition for a distance (not an arc length).
     * WGS84's flattening is below 0.01, so the extra Newton step GeographicLib takes
     * for flatter ellipsoids isn't needed.
     *
     * @return array{latitude: float, longitude: float}
     */
    private function genDirect(float $lat1, float $lon1, float $azi1, float $s12): array
    {
        [$salp1, $calp1] = self::sincosd(self::angRound($azi1));

        [$sbet1, $cbet1] = self::sincosd(self::angRound($lat1));
        [$sbet1, $cbet1] = self::norm($sbet1 * $this->f1, $cbet1);
        $cbet1 = max(self::TINY, $cbet1);

        $salp0 = $salp1 * $cbet1;
        $calp0 = hypot($calp1, $salp1 * $sbet1);

        $somg1 = $salp0 * $sbet1;
        $csig1 = $comg1 = $sbet1 !== 0.0 || $calp1 !== 0.0 ? $cbet1 * $calp1 : 1.0;
        [$ssig1, $csig1] = self::norm($sbet1, $csig1);

        $k2 = $calp0 ** 2 * $this->ep2;
        $eps = $k2 / (2 * (1 + sqrt(1 + $k2)) + $k2);

        $a1m1 = self::a1m1f($eps);
        $c1a = self::c1f($eps);
        $b11 = self::sinCosSeries(true, $ssig1, $csig1, $c1a);
        $stau1 = $ssig1 * cos($b11) + $csig1 * sin($b11);
        $ctau1 = $csig1 * cos($b11) - $ssig1 * sin($b11);

        $c1pa = self::c1pf($eps);
        $c3a = $this->c3f($eps);
        $a3c = -$this->f * $salp0 * $this->a3f($eps);
        $b31 = self::sinCosSeries(true, $ssig1, $csig1, $c3a);

        $tau12 = $s12 / ($this->b * (1 + $a1m1));
        $s = sin($tau12);
        $c = cos($tau12);
        $b12 = -self::sinCosSeries(true, $stau1 * $c + $ctau1 * $s, $ctau1 * $c - $stau1 * $s, $c1pa);
        $sig12 = $tau12 - ($b12 - $b11);
        $ssig12 = sin($sig12);
        $csig12 = cos($sig12);

        $ssig2 = $ssig1 * $csig12 + $csig1 * $ssig12;
        $csig2 = $csig1 * $csig12 - $ssig1 * $ssig12;

        $sbet2 = $calp0 * $ssig2;
        $cbet2 = hypot($salp0, $calp0 * $csig2);

        if ($cbet2 === 0.0) {
            $cbet2 = $csig2 = self::TINY;
        }

        $somg2 = $salp0 * $ssig2;
        $comg2 = $csig2;
        $omg12 = atan2($somg2 * $comg1 - $comg2 * $somg1, $comg2 * $comg1 + $somg2 * $somg1);
        $lam12 = $omg12 + $a3c * ($sig12 + (self::sinCosSeries(true, $ssig2, $csig2, $c3a) - $b31));
        $lon2 = self::angNormalize(self::angNormalize($lon1) + self::angNormalize(rad2deg($lam12)));

        return ['latitude' => self::atan2d($sbet2, $this->f1 * $cbet2), 'longitude' => $lon2];
    }

    /**
     * @return array{float, float, float, float, float} s12, sin(alp1), cos(alp1), sin(alp2), cos(alp2)
     */
    private function genInverse(float $lat1, float $lon1, float $lat2, float $lon2): array
    {
        [$lon12, $lon12s] = self::angDiff($lon1, $lon2);
        $lonsign = self::copysign(1.0, $lon12);
        $lon12 *= $lonsign;
        $lon12s *= $lonsign;
        $lam12 = deg2rad($lon12);
        [$slam12, $clam12] = self::sincosde($lon12, $lon12s);
        $lon12s = (180 - $lon12) - $lon12s;

        $lat1 = self::angRound($lat1);
        $lat2 = self::angRound($lat2);
        $swapp = abs($lat1) < abs($lat2) ? -1 : 1;

        if ($swapp < 0) {
            $lonsign *= -1;
            [$lat1, $lat2] = [$lat2, $lat1];
        }

        $latsign = self::copysign(1.0, -$lat1);
        $lat1 *= $latsign;
        $lat2 *= $latsign;

        [$sbet1, $cbet1] = self::sincosd($lat1);
        [$sbet1, $cbet1] = self::norm($sbet1 * $this->f1, $cbet1);
        $cbet1 = max(self::TINY, $cbet1);

        [$sbet2, $cbet2] = self::sincosd($lat2);
        [$sbet2, $cbet2] = self::norm($sbet2 * $this->f1, $cbet2);
        $cbet2 = max(self::TINY, $cbet2);

        if ($cbet1 < -$sbet1) {
            if ($cbet2 === $cbet1) {
                $sbet2 = self::copysign($sbet1, $sbet2);
            }
        } elseif (abs($sbet2) === -$sbet1) {
            $cbet2 = $cbet1;
        }

        $dn1 = sqrt(1 + $this->ep2 * $sbet1 ** 2);
        $dn2 = sqrt(1 + $this->ep2 * $sbet2 ** 2);

        $s12x = 0.0;
        $salp1 = $calp1 = $salp2 = $calp2 = 0.0;
        $meridian = $lat1 === -90.0 || $slam12 === 0.0;

        if ($meridian) {
            $calp1 = $clam12;
            $salp1 = $slam12;
            $calp2 = 1.0;
            $salp2 = 0.0;

            $ssig1 = $sbet1;
            $csig1 = $calp1 * $cbet1;
            $ssig2 = $sbet2;
            $csig2 = $calp2 * $cbet2;

            $sig12 = atan2(max(0.0, $csig1 * $ssig2 - $ssig1 * $csig2) + 0.0, $csig1 * $csig2 + $ssig1 * $ssig2);
            [$s12x, $m12x] = $this->lengths($this->n, $sig12, $ssig1, $csig1, $dn1, $ssig2, $csig2, $dn2, true);

            if ($sig12 < $this->tol2 || $m12x >= 0) {
                if ($sig12 < 3 * self::TINY || ($sig12 < self::TOL0 && ($s12x < 0 || $m12x < 0))) {
                    $s12x = 0.0;
                }

                $s12x *= $this->b;
            } else {
                $meridian = false;
            }
        }

        if (! $meridian && $sbet1 === 0.0 && ($this->f <= 0 || $lon12s >= $this->f * 180)) {
            // Along the equator.
            $calp1 = $calp2 = 0.0;
            $salp1 = $salp2 = 1.0;
            $s12x = $this->a * $lam12;
        } elseif (! $meridian) {
            [$sig12, $salp1, $calp1, $dnm, $salp2, $calp2] = $this->inverseStart($sbet1, $cbet1, $dn1, $sbet2, $cbet2, $dn2, $lam12, $slam12, $clam12);

            if ($sig12 >= 0) {
                // Short line.
                $s12x = $sig12 * $this->b * $dnm;
            } else {
                $numit = 0;
                $tripn = $tripb = false;
                $salp1a = self::TINY;
                $calp1a = 1.0;
                $salp1b = self::TINY;
                $calp1b = -1.0;

                while (true) {
                    [$v, $sig12, $ssig1, $csig1, $ssig2, $csig2, $eps, $dv, $salp2, $calp2] = $this->lambda12(
                        $sbet1, $cbet1, $dn1, $sbet2, $cbet2, $dn2, $salp1, $calp1, $slam12, $clam12, $numit < self::MAXIT1,
                    );

                    if ($tripb || ! (abs($v) >= ($tripn ? 8 : 1) * self::TOL0) || $numit === self::MAXIT2) {
                        break;
                    }

                    if ($v > 0 && ($numit > self::MAXIT1 || $calp1 / $salp1 > $calp1b / $salp1b)) {
                        $salp1b = $salp1;
                        $calp1b = $calp1;
                    } elseif ($v < 0 && ($numit > self::MAXIT1 || $calp1 / $salp1 < $calp1a / $salp1a)) {
                        $salp1a = $salp1;
                        $calp1a = $calp1;
                    }

                    $numit++;

                    if ($numit < self::MAXIT1 && $dv > 0) {
                        $dalp1 = -$v / $dv;

                        if (abs($dalp1) < M_PI) {
                            $sdalp1 = sin($dalp1);
                            $cdalp1 = cos($dalp1);
                            $nsalp1 = $salp1 * $cdalp1 + $calp1 * $sdalp1;

                            if ($nsalp1 > 0) {
                                $calp1 = $calp1 * $cdalp1 - $salp1 * $sdalp1;
                                [$salp1, $calp1] = self::norm($nsalp1, $calp1);
                                $tripn = abs($v) <= 16 * self::TOL0;

                                continue;
                            }
                        }
                    }

                    // Newton's method failed to make progress: bisect.
                    [$salp1, $calp1] = self::norm(($salp1a + $salp1b) / 2, ($calp1a + $calp1b) / 2);
                    $tripn = false;
                    $tripb = abs($salp1a - $salp1) + ($calp1a - $calp1) < self::TOLB
                        || abs($salp1 - $salp1b) + ($calp1 - $calp1b) < self::TOLB;
                }

                [$s12x] = $this->lengths($eps, $sig12, $ssig1, $csig1, $dn1, $ssig2, $csig2, $dn2, false);
                $s12x *= $this->b;
            }
        }

        if ($swapp < 0) {
            [$salp1, $salp2] = [$salp2, $salp1];
            [$calp1, $calp2] = [$calp2, $calp1];
        }

        return [
            0.0 + $s12x,
            $salp1 * $swapp * $lonsign,
            $calp1 * $swapp * $latsign,
            $salp2 * $swapp * $lonsign,
            $calp2 * $swapp * $latsign,
        ];
    }

    /**
     * @return array{float, float} s12b and m12b (m12b only when $reduced)
     */
    private function lengths(float $eps, float $sig12, float $ssig1, float $csig1, float $dn1, float $ssig2, float $csig2, float $dn2, bool $reduced): array
    {
        $c1a = self::c1f($eps);
        $a1 = self::a1m1f($eps);
        $b1 = self::sinCosSeries(true, $ssig2, $csig2, $c1a) - self::sinCosSeries(true, $ssig1, $csig1, $c1a);

        if (! $reduced) {
            return [(1 + $a1) * ($sig12 + $b1), NAN];
        }

        $c2a = self::c2f($eps);
        $a2 = self::a2m1f($eps);
        $m0x = $a1 - $a2;
        $a2 += 1;
        $a1 += 1;
        $b2 = self::sinCosSeries(true, $ssig2, $csig2, $c2a) - self::sinCosSeries(true, $ssig1, $csig1, $c2a);
        $j12 = $m0x * $sig12 + ($a1 * $b1 - $a2 * $b2);
        $m12b = $dn2 * ($csig1 * $ssig2) - $dn1 * ($ssig1 * $csig2) - $csig1 * $csig2 * $j12;

        return [$a1 * ($sig12 + $b1), $m12b, $m0x];
    }

    /**
     * @return array{float, float, float, float, float, float} sig12, salp1, calp1, dnm, salp2, calp2
     */
    private function inverseStart(float $sbet1, float $cbet1, float $dn1, float $sbet2, float $cbet2, float $dn2, float $lam12, float $slam12, float $clam12): array
    {
        $sig12 = -1.0;
        $salp2 = $calp2 = $dnm = NAN;
        $sbet12 = $sbet2 * $cbet1 - $cbet2 * $sbet1;
        $cbet12 = $cbet2 * $cbet1 + $sbet2 * $sbet1;
        $sbet12a = $sbet2 * $cbet1 + $cbet2 * $sbet1;

        $shortline = $cbet12 >= 0 && $sbet12 < 0.5 && $cbet2 * $lam12 < 0.5;

        if ($shortline) {
            $sbetm2 = ($sbet1 + $sbet2) ** 2;
            $sbetm2 /= $sbetm2 + ($cbet1 + $cbet2) ** 2;
            $dnm = sqrt(1 + $this->ep2 * $sbetm2);
            $omg12 = $lam12 / ($this->f1 * $dnm);
            $somg12 = sin($omg12);
            $comg12 = cos($omg12);
        } else {
            $somg12 = $slam12;
            $comg12 = $clam12;
        }

        $salp1 = $cbet2 * $somg12;
        $calp1 = $comg12 >= 0
            ? $sbet12 + $cbet2 * $sbet1 * $somg12 ** 2 / (1 + $comg12)
            : $sbet12a - $cbet2 * $sbet1 * $somg12 ** 2 / (1 - $comg12);

        $ssig12 = hypot($salp1, $calp1);
        $csig12 = $sbet1 * $sbet2 + $cbet1 * $cbet2 * $comg12;

        if ($shortline && $ssig12 < $this->etol2) {
            $salp2 = $cbet1 * $somg12;
            $calp2 = $sbet12 - $cbet1 * $sbet2 * ($comg12 >= 0 ? $somg12 ** 2 / (1 + $comg12) : 1 - $comg12);
            [$salp2, $calp2] = self::norm($salp2, $calp2);
            $sig12 = atan2($ssig12, $csig12);
        } elseif (abs($this->n) >= 0.1 || $csig12 >= 0 || $ssig12 >= 6 * abs($this->n) * M_PI * $cbet1 ** 2) {
            // Nothing to do: the zeroth-order spherical approximation is good enough.
        } else {
            // Nearly antipodal: solve the astroid problem (WGS84 has f > 0).
            $lam12x = atan2(-$slam12, -$clam12);
            $k2 = $sbet1 ** 2 * $this->ep2;
            $eps = $k2 / (2 * (1 + sqrt(1 + $k2)) + $k2);
            $lamscale = $this->f * $cbet1 * $this->a3f($eps) * M_PI;
            $betscale = $lamscale * $cbet1;
            $x = $lam12x / $lamscale;
            $y = $sbet12a / $betscale;

            if ($y > -self::TOL1 && $x > -1 - $this->xthresh) {
                $salp1 = min(1.0, -$x);
                $calp1 = -sqrt(1 - $salp1 ** 2);
            } else {
                $k = self::astroid($x, $y);
                $omg12a = $lamscale * (-$x * $k / (1 + $k));
                $somg12 = sin($omg12a);
                $comg12 = -cos($omg12a);
                $salp1 = $cbet2 * $somg12;
                $calp1 = $sbet12a - $cbet2 * $sbet1 * $somg12 ** 2 / (1 - $comg12);
            }
        }

        if (! ($salp1 <= 0)) {
            [$salp1, $calp1] = self::norm($salp1, $calp1);
        } else {
            $salp1 = 1.0;
            $calp1 = 0.0;
        }

        return [$sig12, $salp1, $calp1, $dnm, $salp2, $calp2];
    }

    /**
     * @return array{float, float, float, float, float, float, float, float, float, float} lam12 - lam12_target, sig12, ssig1, csig1, ssig2, csig2, eps, dlam12, salp2, calp2
     */
    private function lambda12(float $sbet1, float $cbet1, float $dn1, float $sbet2, float $cbet2, float $dn2, float $salp1, float $calp1, float $slam120, float $clam120, bool $diffp): array
    {
        if ($sbet1 === 0.0 && $calp1 === 0.0) {
            $calp1 = -self::TINY;
        }

        $salp0 = $salp1 * $cbet1;
        $calp0 = hypot($calp1, $salp1 * $sbet1);

        $ssig1 = $sbet1;
        $somg1 = $salp0 * $sbet1;
        $csig1 = $comg1 = $calp1 * $cbet1;
        [$ssig1, $csig1] = self::norm($ssig1, $csig1);

        $salp2 = $cbet2 !== $cbet1 ? $salp0 / $cbet2 : $salp1;
        $calp2 = $cbet2 !== $cbet1 || abs($sbet2) !== -$sbet1
            ? sqrt(($calp1 * $cbet1) ** 2 + ($cbet1 < -$sbet1 ? ($cbet2 - $cbet1) * ($cbet1 + $cbet2) : ($sbet1 - $sbet2) * ($sbet1 + $sbet2))) / $cbet2
            : abs($calp1);
        $ssig2 = $sbet2;
        $somg2 = $salp0 * $sbet2;
        $csig2 = $comg2 = $calp2 * $cbet2;
        [$ssig2, $csig2] = self::norm($ssig2, $csig2);

        $sig12 = atan2(max(0.0, $csig1 * $ssig2 - $ssig1 * $csig2) + 0.0, $csig1 * $csig2 + $ssig1 * $ssig2);

        $somg12 = max(0.0, $comg1 * $somg2 - $somg1 * $comg2) + 0.0;
        $comg12 = $comg1 * $comg2 + $somg1 * $somg2;
        $eta = atan2($somg12 * $clam120 - $comg12 * $slam120, $comg12 * $clam120 + $somg12 * $slam120);

        $k2 = $calp0 ** 2 * $this->ep2;
        $eps = $k2 / (2 * (1 + sqrt(1 + $k2)) + $k2);
        $c3a = $this->c3f($eps);
        $b312 = self::sinCosSeries(true, $ssig2, $csig2, $c3a) - self::sinCosSeries(true, $ssig1, $csig1, $c3a);
        $domg12 = -$this->f * $this->a3f($eps) * $salp0 * ($sig12 + $b312);
        $lam12 = $eta + $domg12;

        if ($diffp) {
            if ($calp2 === 0.0) {
                $dlam12 = -2 * $this->f1 * $dn1 / $sbet1;
            } else {
                [, $dlam12] = $this->lengths($eps, $sig12, $ssig1, $csig1, $dn1, $ssig2, $csig2, $dn2, true);
                $dlam12 *= $this->f1 / ($calp2 * $cbet2);
            }
        } else {
            $dlam12 = NAN;
        }

        return [$lam12, $sig12, $ssig1, $csig1, $ssig2, $csig2, $eps, $dlam12, $salp2, $calp2];
    }

    private function a3coeff(): void
    {
        $coeff = [-3, 128, -2, -3, 64, -1, -3, -1, 16, 3, -1, -2, 8, 1, -1, 2, 1, 1];
        $o = 0;

        for ($j = self::ORDER - 1; $j >= 0; $j--) {
            $m = min(self::ORDER - $j - 1, $j);
            $this->a3x[] = self::coefficient($coeff, $o, $m, $this->n);
            $o += $m + 2;
        }
    }

    private function c3coeff(): void
    {
        $coeff = [
            3, 128, 2, 5, 128, -1, 3, 3, 64, -1, 0, 1, 8, -1, 1, 4, 5, 256, 1, 3, 128, -3, -2, 3, 64,
            1, -3, 2, 32, 7, 512, -10, 9, 384, 5, -9, 5, 192, 7, 512, -14, 7, 512, 21, 2560,
        ];
        $o = 0;

        for ($l = 1; $l < self::ORDER; $l++) {
            for ($j = self::ORDER - 1; $j >= $l; $j--) {
                $m = min(self::ORDER - $j - 1, $j);
                $this->c3x[] = self::coefficient($coeff, $o, $m, $this->n);
                $o += $m + 2;
            }
        }
    }

    private function a3f(float $eps): float
    {
        return self::polyval(self::ORDER - 1, $this->a3x, 0, $eps);
    }

    /**
     * @return array<int, float> indexed 1..ORDER-1
     */
    private function c3f(float $eps): array
    {
        $c = [0.0];
        $mult = 1.0;
        $o = 0;

        for ($l = 1; $l < self::ORDER; $l++) {
            $m = self::ORDER - $l - 1;
            $mult *= $eps;
            $c[$l] = $mult * self::polyval($m, $this->c3x, $o, $eps);
            $o += $m + 1;
        }

        return $c;
    }

    private static function a1m1f(float $eps): float
    {
        $coeff = [1, 4, 64, 0, 256];
        $t = self::coefficient($coeff, 0, intdiv(self::ORDER, 2), $eps ** 2);

        return ($t + $eps) / (1 - $eps);
    }

    private static function a2m1f(float $eps): float
    {
        $coeff = [-11, -28, -192, 0, 256];
        $t = self::coefficient($coeff, 0, intdiv(self::ORDER, 2), $eps ** 2);

        return ($t - $eps) / (1 + $eps);
    }

    /**
     * @return array<int, float>
     */
    private static function c1f(float $eps): array
    {
        return self::series($eps, [-1, 6, -16, 32, -9, 64, -128, 2048, 9, -16, 768, 3, -5, 512, -7, 1280, -7, 2048]);
    }

    /**
     * @return array<int, float>
     */
    private static function c1pf(float $eps): array
    {
        return self::series($eps, [205, -432, 768, 1536, 4005, -4736, 3840, 12288, -225, 116, 384, -7173, 2695, 7680, 3467, 7680, 38081, 61440]);
    }

    /**
     * @return array<int, float>
     */
    private static function c2f(float $eps): array
    {
        return self::series($eps, [1, 2, 16, 32, 35, 64, 384, 2048, 15, 80, 768, 7, 35, 512, 63, 1280, 77, 2048]);
    }

    /**
     * @param  list<int>  $coeff
     * @return array<int, float> indexed 1..ORDER
     */
    private static function series(float $eps, array $coeff): array
    {
        $c = [0.0];
        $eps2 = $eps ** 2;
        $d = $eps;
        $o = 0;

        for ($l = 1; $l <= self::ORDER; $l++) {
            $m = intdiv(self::ORDER - $l, 2);
            $c[$l] = $d * self::coefficient($coeff, $o, $m, $eps2);
            $o += $m + 2;
            $d *= $eps;
        }

        return $c;
    }

    /**
     * Clenshaw summation of a sine series (the only kind the direct and inverse need).
     *
     * @param  array<int, float>  $c
     */
    private static function sinCosSeries(bool $sinp, float $sinx, float $cosx, array $c): float
    {
        $k = count($c);
        $n = $k - ($sinp ? 1 : 0);
        $ar = 2 * ($cosx - $sinx) * ($cosx + $sinx);
        $y1 = 0.0;

        if ($n & 1) {
            $k--;
            $y0 = $c[$k];
        } else {
            $y0 = 0.0;
        }

        $n = intdiv($n, 2);

        while ($n > 0) {
            $n--;
            $k--;
            $y1 = $ar * $y0 - $y1 + $c[$k];
            $k--;
            $y0 = $ar * $y1 - $y0 + $c[$k];
        }

        return $sinp ? 2 * $sinx * $cosx * $y0 : $cosx * ($y0 - $y1);
    }

    private static function astroid(float $x, float $y): float
    {
        $p = $x ** 2;
        $q = $y ** 2;
        $r = ($p + $q - 1) / 6;

        if ($q === 0.0 && $r <= 0) {
            return 0.0;
        }

        $s = $p * $q / 4;
        $r2 = $r ** 2;
        $r3 = $r * $r2;
        $disc = $s * ($s + 2 * $r3);
        $u = $r;

        if ($disc >= 0) {
            $t3 = $s + $r3;
            $t3 += $t3 < 0 ? -sqrt($disc) : sqrt($disc);
            $t = self::cbrt($t3);
            $u += $t + ($t !== 0.0 ? $r2 / $t : 0.0);
        } else {
            $ang = atan2(sqrt(-$disc), -($s + $r3));
            $u += 2 * $r * cos($ang / 3);
        }

        $v = sqrt($u ** 2 + $q);
        $uv = $u < 0 ? $q / ($v - $u) : $u + $v;
        $w = ($uv - $q) / (2 * $v);

        return $uv / (sqrt($uv + $w ** 2) + $w);
    }

    /**
     * GeographicLib stores each coefficient as the m + 1 integer coefficients of a
     * polynomial followed by its denominator, starting at offset $o.
     *
     * @param  list<int>  $coeff
     */
    private static function coefficient(array $coeff, int $o, int $m, float $x): float
    {
        return self::polyval($m, $coeff, $o, $x) / $coeff[$o + $m + 1];
    }

    /**
     * @param  array<int, int|float>  $p
     */
    private static function polyval(int $n, array $p, int $s, float $x): float
    {
        $y = $n < 0 ? 0.0 : (float) $p[$s];

        while ($n > 0) {
            $n--;
            $s++;
            $y = $y * $x + $p[$s];
        }

        return $y;
    }

    private static function cbrt(float $x): float
    {
        return self::copysign(abs($x) ** (1 / 3), $x);
    }

    private static function copysign(float $magnitude, float $sign): float
    {
        return $sign < 0 || ($sign === 0.0 && fdiv(1, $sign) < 0) ? -abs($magnitude) : abs($magnitude);
    }

    /**
     * @return array{float, float}
     */
    private static function norm(float $x, float $y): array
    {
        $r = hypot($x, $y);

        return [$x / $r, $y / $r];
    }

    /**
     * Error-free transformation of a sum.
     *
     * @return array{float, float}
     */
    private static function sum(float $u, float $v): array
    {
        $s = $u + $v;
        $up = $s - $v;
        $vpp = $s - $up;
        $up -= $u;
        $vpp -= $v;

        return [$s, $s === 0.0 ? $s : 0.0 - ($up + $vpp)];
    }

    /** IEEE remainder of x / y, in [-y/2, y/2]. */
    private static function remainder(float $x, float $y): float
    {
        $r = fmod($x, $y);

        if (abs($r) > $y / 2) {
            $r -= self::copysign($y, $r);
        }

        return $r;
    }

    private static function bearing(float $degrees): float
    {
        return $degrees < 0 ? $degrees + 360 : $degrees + 0.0;
    }

    /** x reduced to [-180, 180]. */
    private static function angNormalize(float $x): float
    {
        $y = self::remainder($x, 360);

        return abs($y) === 180.0 ? self::copysign(180.0, $x) : $y;
    }

    private static function angRound(float $x): float
    {
        $z = 1 / 16;
        $y = abs($x);

        if ($y < $z) {
            $y = $z - ($z - $y);
        }

        return self::copysign($y, $x);
    }

    /**
     * y − x reduced to [-180, 180], with the rounding error.
     *
     * @return array{float, float}
     */
    private static function angDiff(float $x, float $y): array
    {
        [$d, $t] = self::sum(self::remainder(-$x, 360), self::remainder($y, 360));
        [$d, $t] = self::sum(self::remainder($d, 360), $t);

        if ($d === 0.0 || abs($d) === 180.0) {
            $d = self::copysign($d, $t === 0.0 ? $y - $x : -$t);
        }

        return [$d, $t];
    }

    /**
     * @return array{float, float}
     */
    private static function sincosd(float $x): array
    {
        $r = fmod($x, 360);
        $q = (int) round($r / 90);
        $r = deg2rad($r - 90 * $q);

        return self::quadrant(sin($r), cos($r), $q, $x);
    }

    /**
     * Sine and cosine of (x + t) degrees, for x in [-180, 180].
     *
     * @return array{float, float}
     */
    private static function sincosde(float $x, float $t): array
    {
        $q = (int) round($x / 90);
        $r = deg2rad(self::angRound($x - 90 * $q + $t));

        return self::quadrant(sin($r), cos($r), $q, $x);
    }

    /**
     * @return array{float, float}
     */
    private static function quadrant(float $s, float $c, int $q, float $x): array
    {
        [$s, $c] = match ((($q % 4) + 4) % 4) {
            1 => [$c, -$s],
            2 => [-$s, -$c],
            3 => [-$c, $s],
            default => [$s, $c],
        };

        $c += 0.0;

        if ($s === 0.0) {
            $s = self::copysign($s, $x);
        }

        return [$s, $c];
    }

    private static function atan2d(float $y, float $x): float
    {
        if (abs($y) > abs($x)) {
            $q = 2;
            [$x, $y] = [$y, $x];
        } else {
            $q = 0;
        }

        if ($x < 0) {
            $q++;
            $x = -$x;
        }

        $angle = rad2deg(atan2($y, $x));

        return match ($q) {
            1 => self::copysign(180.0, $y) - $angle,
            2 => 90 - $angle,
            3 => -90 + $angle,
            default => $angle,
        };
    }
}
