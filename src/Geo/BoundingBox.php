<?php

declare(strict_types=1);

namespace Unitary\Geo;

use JsonSerializable;
use Unitary\Exceptions\InvalidArgumentException;

/**
 * A latitude and longitude range, in degrees. When the box crosses the antimeridian,
 * $west is greater than $east, e.g. 170 to -170 for the 20° either side of 180°.
 */
final readonly class BoundingBox implements JsonSerializable
{
    /**
     * @throws InvalidArgumentException for latitudes outside -90 to 90, longitudes outside -180 to 180, or $south above $north
     */
    public function __construct(
        public float $south,
        public float $west,
        public float $north,
        public float $east,
    ) {
        if (! is_finite($south) || ! is_finite($north) || $south < -90 || $north > 90 || $south > $north) {
            throw new InvalidArgumentException("A bounding box needs latitudes from -90 to 90 with south ≤ north, got {$south} to {$north}.");
        }

        if (! is_finite($west) || ! is_finite($east) || abs($west) > 180 || abs($east) > 180) {
            throw new InvalidArgumentException("A bounding box needs longitudes from -180 to 180, got {$west} to {$east}.");
        }
    }

    public function contains(Coordinate $coordinate): bool
    {
        if ($coordinate->latitude < $this->south || $coordinate->latitude > $this->north) {
            return false;
        }

        return $this->crossesAntimeridian()
            ? $coordinate->longitude >= $this->west || $coordinate->longitude <= $this->east
            : $coordinate->longitude >= $this->west && $coordinate->longitude <= $this->east;
    }

    public function crossesAntimeridian(): bool
    {
        return $this->west > $this->east;
    }

    public function southWest(): Coordinate
    {
        return new Coordinate($this->south, $this->west);
    }

    public function northEast(): Coordinate
    {
        return new Coordinate($this->north, $this->east);
    }

    /**
     * @return array{south: float, west: float, north: float, east: float}
     */
    public function jsonSerialize(): array
    {
        return ['south' => $this->south, 'west' => $this->west, 'north' => $this->north, 'east' => $this->east];
    }
}
