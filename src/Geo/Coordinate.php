<?php

declare(strict_types=1);

namespace Unitary\Geo;

use JsonSerializable;
use Stringable;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\ParseException;
use Unitary\Geo\Internal\CoordinateParser;
use Unitary\Geo\Internal\Geodesic;
use Unitary\Geo\Internal\Geohash;
use Unitary\Geo\Internal\Mgrs;
use Unitary\Geo\Internal\PlusCode;
use Unitary\Geo\Internal\Sphere;
use Unitary\Geo\Internal\Utm;
use Unitary\Quantity;
use Unitary\Units\Angle;
use Unitary\Units\Length;

/**
 * A WGS84 position. The format only affects how it's displayed: convert with
 * in() to keep a Coordinate, or to() to get the formatted string directly.
 */
final readonly class Coordinate implements JsonSerializable, Stringable
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        public CoordinateFormat $format = CoordinateFormat::Decimal,
    ) {
        if (! is_finite($latitude) || abs($latitude) > 90) {
            throw ParseException::cannotParse("{$latitude}, {$longitude}", 'coordinate', 'latitude must be between -90 and 90');
        }

        if (! is_finite($longitude) || abs($longitude) > 180) {
            throw ParseException::cannotParse("{$latitude}, {$longitude}", 'coordinate', 'longitude must be between -180 and 180');
        }
    }

    public static function of(float $latitude, float $longitude): self
    {
        return new self($latitude, $longitude);
    }

    /**
     * Parses decimal degrees ("51.5072, -0.1276", "51.5072°N 0.1276°W"), DMS
     * ("51°30′26″N 0°7′39″W"), DDM, UTM ("30U 699316 5710164"), MGRS
     * ("30UXC9931610164"), plus codes ("9C3XGV4C+XV") and "geohash:gcpvj0duq".
     *
     * @throws ParseException
     */
    public static function parse(string $input): self
    {
        return self::tryParse($input) ?? throw ParseException::cannotParse($input, 'coordinate');
    }

    public static function tryParse(string $input): ?self
    {
        $position = CoordinateParser::parse($input);

        return $position === null ? null : new self(...$position);
    }

    public static function fromGeohash(string $geohash): self
    {
        if (! Geohash::isValid($geohash)) {
            throw ParseException::cannotParse($geohash, 'geohash');
        }

        [$latitude, $longitude] = Geohash::decode($geohash);

        return new self($latitude, $longitude, CoordinateFormat::Geohash);
    }

    public static function fromPlusCode(string $code): self
    {
        if (! PlusCode::isValidFull($code)) {
            throw ParseException::cannotParse($code, 'plus code', 'only full codes are supported');
        }

        [$latitude, $longitude] = PlusCode::decode($code);

        return new self($latitude, $longitude, CoordinateFormat::PlusCode);
    }

    /**
     * @param  string|bool  $bandOrNorthern  A latitude band letter ("U") or true for the northern hemisphere.
     */
    public static function fromUtm(int $zone, string|bool $bandOrNorthern, float $easting, float $northing): self
    {
        $northern = is_bool($bandOrNorthern) ? $bandOrNorthern : strtoupper($bandOrNorthern) >= 'N';

        try {
            [$latitude, $longitude] = Utm::toLatLng($zone, $northern, $easting, $northing);
        } catch (\InvalidArgumentException $e) {
            throw ParseException::cannotParse("{$zone} {$easting} {$northing}", 'UTM coordinate', $e->getMessage());
        }

        return new self($latitude, $longitude, CoordinateFormat::Utm);
    }

    public function in(CoordinateFormat|string $format): self
    {
        return new self($this->latitude, $this->longitude, self::format($format));
    }

    public function to(CoordinateFormat|string $format): string
    {
        return match (self::format($format)) {
            CoordinateFormat::Decimal => $this->toDecimal(),
            CoordinateFormat::Dms => $this->toDms(),
            CoordinateFormat::Ddm => $this->toDdm(),
            CoordinateFormat::Utm => $this->toUtm(),
            CoordinateFormat::Mgrs => $this->toMgrs(),
            CoordinateFormat::Geohash => $this->toGeohash(),
            CoordinateFormat::PlusCode => $this->toPlusCode(),
        };
    }

    /** "51.5072, -0.1276" */
    public function toDecimal(int $precision = 6): string
    {
        return self::trimmed($this->latitude, $precision).', '.self::trimmed($this->longitude, $precision);
    }

    /** "51°30′26″N 0°07′39″W" */
    public function toDms(int $secondsPrecision = 0): string
    {
        return self::dms($this->latitude, 'N', 'S', $secondsPrecision).' '.self::dms($this->longitude, 'E', 'W', $secondsPrecision);
    }

    /** "51°30.432′N 0°07.656′W" */
    public function toDdm(int $minutesPrecision = 3): string
    {
        return self::ddm($this->latitude, 'N', 'S', $minutesPrecision).' '.self::ddm($this->longitude, 'E', 'W', $minutesPrecision);
    }

    /**
     * "30U 699316 5710164" (zone, latitude band, easting and northing in meters).
     *
     * @throws InvalidArgumentException beyond 84°N or 80°S, where UTM doesn't reach
     */
    public function toUtm(): string
    {
        $utm = $this->utm();

        return sprintf('%d%s %d %d', $utm['zone'], $utm['band'], round($utm['easting']), round($utm['northing']));
    }

    /**
     * "30U XC 99316 10164"; precision is digits per axis, from 0 (100 km) to 5 (1 m).
     *
     * @throws InvalidArgumentException beyond 84°N or 80°S, where MGRS needs UPS (not supported)
     */
    public function toMgrs(int $precision = 5): string
    {
        $precision = max(0, min(5, $precision));
        $mgrs = Mgrs::fromLatLng($this->latitude, $this->longitude, $precision);

        $square = "{$mgrs['zone']}{$mgrs['band']} {$mgrs['column']}{$mgrs['row']}";

        return $precision === 0
            ? $square
            : sprintf("%s %0{$precision}d %0{$precision}d", $square, $mgrs['easting'], $mgrs['northing']);
    }

    public function toGeohash(int $length = 9): string
    {
        return Geohash::encode($this->latitude, $this->longitude, max(1, min(22, $length)));
    }

    public function toPlusCode(int $length = 10): string
    {
        try {
            return PlusCode::encode($this->latitude, $this->longitude, $length);
        } catch (\InvalidArgumentException $e) {
            throw ParseException::cannotParse((string) $length, 'plus code length', $e->getMessage());
        }
    }

    /**
     * The distance in meters along the surface: the WGS84 geodesic by default, or
     * the great-circle distance on a mean-radius sphere.
     *
     * @return \Unitary\Quantity<\Unitary\Unit>
     */
    public function distanceTo(self $other, DistanceMethod $method = DistanceMethod::Vincenty): Quantity
    {
        $meters = $method === DistanceMethod::Vincenty
            ? Geodesic::inverse($this->latitude, $this->longitude, $other->latitude, $other->longitude)['distance']
            : Sphere::haversine($this->latitude, $this->longitude, $other->latitude, $other->longitude);

        return new Quantity(self::floatPrecision($meters), Length::Meter, significantFigures: 15);
    }

    /**
     * The initial bearing of the geodesic towards another coordinate, in degrees
     * clockwise from true north (0 for the same point).
     *
     * @return \Unitary\Quantity<\Unitary\Unit>
     */
    public function bearingTo(self $other): Quantity
    {
        $geodesic = Geodesic::inverse($this->latitude, $this->longitude, $other->latitude, $other->longitude);
        $degrees = $geodesic['distance'] === 0.0 ? 0.0 : $geodesic['bearing'];

        return new Quantity(self::floatPrecision($degrees), Angle::Degree, significantFigures: 15);
    }

    /**
     * The final bearing of the geodesic: the direction you're facing on arrival at the
     * other coordinate, in degrees clockwise from true north (0 for the same point).
     *
     * @return \Unitary\Quantity<\Unitary\Unit>
     */
    public function finalBearingTo(self $other): Quantity
    {
        $geodesic = Geodesic::inverse($this->latitude, $this->longitude, $other->latitude, $other->longitude);
        $degrees = $geodesic['distance'] === 0.0 ? 0.0 : $geodesic['finalBearing'];

        return new Quantity(self::floatPrecision($degrees), Angle::Degree, significantFigures: 15);
    }

    /**
     * The point reached by travelling $distance from here, setting off at $bearing
     * degrees clockwise from true north. A negative distance travels backwards.
     *
     * @param  \Unitary\Quantity<\Unitary\Unit>|string  $distance  a length, e.g. "10 km"
     *
     * @throws ParseException if $distance can't be read
     * @throws \Unitary\Exceptions\IncompatibleUnitsException if $distance isn't a length
     */
    public function destination(float $bearing, Quantity|string $distance, DistanceMethod $method = DistanceMethod::Vincenty): self
    {
        if (! is_finite($bearing)) {
            throw new InvalidArgumentException('The bearing must be a finite number of degrees.');
        }

        return $this->travel($bearing, self::meters($distance), $method);
    }

    /**
     * The point halfway along the geodesic (or great circle) to another coordinate.
     */
    public function midpointTo(self $other, DistanceMethod $method = DistanceMethod::Vincenty): self
    {
        if ($method === DistanceMethod::Vincenty) {
            $geodesic = Geodesic::inverse($this->latitude, $this->longitude, $other->latitude, $other->longitude);

            return $this->travel($geodesic['bearing'], $geodesic['distance'] / 2, $method);
        }

        $bearing = Sphere::bearing($this->latitude, $this->longitude, $other->latitude, $other->longitude);
        $meters = Sphere::haversine($this->latitude, $this->longitude, $other->latitude, $other->longitude);

        return $this->travel($bearing, $meters / 2, $method);
    }

    /**
     * The smallest latitude and longitude box enclosing every point within $radius of
     * here, measured along the WGS84 geodesic. If the circle reaches a pole, the box
     * runs to that pole and spans every longitude.
     *
     * @param  \Unitary\Quantity<\Unitary\Unit>|string  $radius  a length, e.g. "10 km"
     *
     * @throws InvalidArgumentException for a negative radius
     * @throws ParseException if $radius can't be read
     * @throws \Unitary\Exceptions\IncompatibleUnitsException if $radius isn't a length
     */
    public function boundingBox(Quantity|string $radius): BoundingBox
    {
        $meters = self::meters($radius);

        if ($meters < 0) {
            throw new InvalidArgumentException('A bounding box needs a radius of zero or more.');
        }

        $toNorthPole = Geodesic::inverse($this->latitude, $this->longitude, 90, $this->longitude)['distance'];
        $toSouthPole = Geodesic::inverse($this->latitude, $this->longitude, -90, $this->longitude)['distance'];
        $north = $meters >= $toNorthPole ? 90.0 : Geodesic::direct($this->latitude, $this->longitude, 0, $meters)['latitude'];
        $south = $meters >= $toSouthPole ? -90.0 : Geodesic::direct($this->latitude, $this->longitude, 180, $meters)['latitude'];

        if ($north === 90.0 || $south === -90.0) {
            return new BoundingBox(self::floatPrecision($south), -180.0, self::floatPrecision($north), 180.0);
        }

        $spread = $this->longitudeSpread($meters);

        return new BoundingBox(
            self::floatPrecision($south),
            self::floatPrecision(self::wrapLongitude($this->longitude - $spread)),
            self::floatPrecision($north),
            self::floatPrecision(self::wrapLongitude($this->longitude + $spread)),
        );
    }

    public function toString(): string
    {
        return $this->to($this->format);
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * @return array{latitude: float, longitude: float}
     */
    public function jsonSerialize(): array
    {
        return ['latitude' => $this->latitude, 'longitude' => $this->longitude];
    }

    /**
     * @return array{zone: int, band: string, easting: float, northing: float}
     */
    private function utm(): array
    {
        return Utm::fromLatLng($this->latitude, $this->longitude);
    }

    private function travel(float $bearing, float $meters, DistanceMethod $method): self
    {
        $point = $method === DistanceMethod::Vincenty
            ? Geodesic::direct($this->latitude, $this->longitude, $bearing, $meters)
            : Sphere::destination($this->latitude, $this->longitude, $bearing, $meters);

        return new self(self::floatPrecision($point['latitude']), self::floatPrecision($point['longitude']), $this->format);
    }

    /**
     * How far east (and, by symmetry, west) a geodesic circle that doesn't reach a pole
     * extends, in degrees. The easternmost point isn't due east, so search the azimuths
     * for it; longitude rises then falls between due north and due south.
     */
    private function longitudeSpread(float $meters): float
    {
        if ($meters === 0.0) {
            return 0.0;
        }

        $east = fn (float $azimuth): float => fmod(Geodesic::direct($this->latitude, $this->longitude, $azimuth, $meters)['longitude'] - $this->longitude + 540, 360) - 180;
        $ratio = (sqrt(5) - 1) / 2;
        $low = 0.0;
        $high = 180.0;
        $a = $high - $ratio * ($high - $low);
        $b = $low + $ratio * ($high - $low);
        $fa = $east($a);
        $fb = $east($b);

        while ($high - $low > 1e-9) {
            if ($fa < $fb) {
                $low = $a;
                $a = $b;
                $fa = $fb;
                $b = $low + $ratio * ($high - $low);
                $fb = $east($b);
            } else {
                $high = $b;
                $b = $a;
                $fb = $fa;
                $a = $high - $ratio * ($high - $low);
                $fa = $east($a);
            }
        }

        return max($fa, $fb);
    }

    private static function wrapLongitude(float $longitude): float
    {
        return $longitude > 180 ? $longitude - 360 : ($longitude < -180 ? $longitude + 360 : $longitude);
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>|string  $distance
     */
    private static function meters(Quantity|string $distance): float
    {
        $distance = is_string($distance) ? Quantity::parse($distance) : $distance;
        $meters = $distance->to(Length::Meter)->toFloat();

        if (! is_finite($meters)) {
            throw new InvalidArgumentException('The distance must be finite.');
        }

        return $meters;
    }

    /**
     * A float carries about 15 significant digits; rounding to those stops the binary
     * noise beyond them being read back as exact digits once it becomes a rational.
     */
    private static function floatPrecision(float $value): float
    {
        return (float) sprintf('%.15g', $value);
    }

    private static function format(CoordinateFormat|string $format): CoordinateFormat
    {
        return $format instanceof CoordinateFormat ? $format : CoordinateFormat::fromName($format);
    }

    private static function trimmed(float $value, int $precision): string
    {
        $string = rtrim(rtrim(number_format($value, max(0, $precision), '.', ''), '0'), '.');

        return $string === '-0' ? '0' : $string;
    }

    private static function dms(float $value, string $positive, string $negative, int $precision): string
    {
        $precision = max(0, $precision);
        $total = round(abs($value) * 3600, $precision);
        $degrees = (int) floor($total / 3600);
        $minutes = (int) floor(($total - $degrees * 3600) / 60);
        $seconds = $total - $degrees * 3600 - $minutes * 60;
        $width = $precision > 0 ? $precision + 3 : 2;

        return sprintf("%d°%02d′%0{$width}.{$precision}f″%s", $degrees, $minutes, $seconds, $value < 0 ? $negative : $positive);
    }

    private static function ddm(float $value, string $positive, string $negative, int $precision): string
    {
        $precision = max(0, $precision);
        $total = round(abs($value) * 60, $precision);
        $degrees = (int) floor($total / 60);
        $minutes = $total - $degrees * 60;
        $width = $precision > 0 ? $precision + 3 : 2;

        return sprintf("%d°%0{$width}.{$precision}f′%s", $degrees, $minutes, $value < 0 ? $negative : $positive);
    }
}
