<?php

declare(strict_types=1);

namespace Unitary\Color;

use JsonSerializable;
use Stringable;
use Unitary\Color\Internal\ColorMath;
use Unitary\Color\Internal\ColorParser;
use Unitary\Color\Internal\GamutMap;
use Unitary\Color\Internal\Interpolation;
use Unitary\Color\Internal\NamedColors;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\ParseException;

/**
 * A color in a specific color space. Instances are immutable; converting returns a new instance.
 *
 * Conversions between sRGB-based spaces (hex, rgb, hsl, hsv, hwb, cmyk) are direct; everything else
 * goes through CIE XYZ (D65) using the CSS Color Level 4 maths. Values are never gamut-mapped,
 * except by {@see Hex}, {@see Rgb::clamp()}, {@see toGamut()} and the WCAG contrast methods, which
 * use the CSS Color 4 gamut-mapping algorithm.
 */
abstract readonly class Color implements JsonSerializable, Stringable
{
    /**
     * @throws ParseException
     */
    public static function parse(string $input): Color
    {
        return ColorParser::parse($input);
    }

    public static function tryParse(string $input): ?Color
    {
        try {
            return ColorParser::parse($input);
        } catch (ParseException) {
            return null;
        }
    }

    abstract public function space(): ColorSpace;

    abstract public function alpha(): float;

    /**
     * The color's channels (excluding alpha), keyed by name.
     *
     * @return array<string, float|int>
     */
    abstract public function channels(): array;

    /**
     * CSS representation of the color.
     */
    abstract public function toString(): string;

    /**
     * @return array{float, float, float}
     */
    abstract protected function toXyzD65(): array;

    /**
     * @param  array{float, float, float}  $xyz
     */
    abstract protected static function fromXyzD65(array $xyz, float $alpha): static;

    /**
     * @throws ParseException when given an unknown color space name
     */
    public function to(ColorSpace|string $space): Color
    {
        $space = is_string($space) ? ColorSpace::fromName($space) : $space;

        return $this->convertTo($space->colorClass());
    }

    public function toHex(): Hex
    {
        return $this->convertTo(Hex::class);
    }

    public function toRgb(): Rgb
    {
        return $this->convertTo(Rgb::class);
    }

    public function toLinearRgb(): LinearRgb
    {
        return $this->convertTo(LinearRgb::class);
    }

    public function toHsl(): Hsl
    {
        return $this->convertTo(Hsl::class);
    }

    public function toHsv(): Hsv
    {
        return $this->convertTo(Hsv::class);
    }

    public function toHwb(): Hwb
    {
        return $this->convertTo(Hwb::class);
    }

    public function toCmyk(): Cmyk
    {
        return $this->convertTo(Cmyk::class);
    }

    public function toXyz(): Xyz
    {
        return $this->convertTo(Xyz::class);
    }

    public function toXyzD50(): XyzD50
    {
        return $this->convertTo(XyzD50::class);
    }

    public function toLab(): Lab
    {
        return $this->convertTo(Lab::class);
    }

    public function toLch(): Lch
    {
        return $this->convertTo(Lch::class);
    }

    public function toOklab(): Oklab
    {
        return $this->convertTo(Oklab::class);
    }

    public function toOklch(): Oklch
    {
        return $this->convertTo(Oklch::class);
    }

    public function toDisplayP3(): DisplayP3
    {
        return $this->convertTo(DisplayP3::class);
    }

    /**
     * The CSS color name matching this color exactly (after rounding to 8-bit hex), if any.
     */
    public function toName(): ?string
    {
        $hex = $this->toHex();

        if ($hex->alpha === 0.0) {
            return 'transparent';
        }

        if ($hex->alpha < 1.0) {
            return null;
        }

        $name = array_search(substr($hex->toString(), 1), NamedColors::COLORS, true);

        return $name === false ? null : $name;
    }

    /**
     * Compares two colors in unclamped sRGB, where the tolerance is measured in 0-255 channel units.
     */
    public function equals(Color $other, float $tolerance = 0.5): bool
    {
        $a = $this->toRgb();
        $b = $other->toRgb();

        return abs($a->red - $b->red) <= $tolerance
            && abs($a->green - $b->green) <= $tolerance
            && abs($a->blue - $b->blue) <= $tolerance
            && abs($a->alpha - $b->alpha) <= $tolerance / 255;
    }

    /**
     * WCAG 2.x relative luminance (0 for black, 1 for white). Colors outside sRGB are
     * gamut-mapped into it first with the CSS Color 4 algorithm; alpha is ignored.
     */
    public function luminance(): float
    {
        [$red, $green, $blue] = ColorMath::linearise(GamutMap::toSrgb($this->srgb()));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /**
     * WCAG 2.x contrast ratio between this color and another, from 1 (none) to 21 (black on white).
     * The order of the colors doesn't matter.
     */
    public function contrastRatio(Color $other): float
    {
        $a = $this->luminance();
        $b = $other->luminance();

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * Whether the two colors meet a WCAG 2.x contrast level: AA needs 4.5:1 (3:1 for large
     * text), AAA needs 7:1 (4.5:1 for large text). The ratio is never rounded up.
     *
     * @param  'AA'|'AAA'|string  $level
     *
     * @throws InvalidArgumentException when the level isn't AA or AAA
     */
    public function meetsContrast(Color $other, string $level = 'AA', bool $largeText = false): bool
    {
        $minimum = match (strtoupper(trim($level))) {
            'AA' => $largeText ? 3.0 : 4.5,
            'AAA' => $largeText ? 4.5 : 7.0,
            default => throw new InvalidArgumentException(sprintf('Unknown WCAG contrast level "%s"; use "AA" or "AAA"', $level)),
        };

        return $this->contrastRatio($other) >= $minimum;
    }

    /**
     * How different two colors look. CIEDE2000 (the default) and CIE76 give about 1 for a
     * just-noticeable difference; OK (ΔEOK) gives about 0.02. Alpha is ignored.
     *
     * @throws ParseException when given an unknown method name
     */
    public function deltaE(Color $other, DeltaE|string $method = DeltaE::Ciede2000): float
    {
        $method = is_string($method) ? DeltaE::fromName($method) : $method;

        return $method->between($this, $other);
    }

    /**
     * Mixes in another color the way CSS color-mix() does. The amount is the share of the
     * other color (0 gives this color, 1 the other). Hues take the shorter arc, and channels
     * are premultiplied by alpha. The result is in the interpolation space, as in CSS.
     *
     * @throws InvalidArgumentException when the amount is outside 0–1
     * @throws ParseException when given an unknown color space name
     */
    public function mix(Color $other, float $amount = 0.5, ColorSpace|string $in = ColorSpace::Oklab): Color
    {
        if (! is_finite($amount) || $amount < 0 || $amount > 1) {
            throw new InvalidArgumentException(sprintf('The mix amount must be between 0 and 1, %s given', is_nan($amount) ? 'NAN' : $amount));
        }

        $in = is_string($in) ? ColorSpace::fromName($in) : $in;

        return Interpolation::mix($this, $other, $amount, $in);
    }

    /**
     * Evenly spaced colors from this color to another, both included, interpolated as {@see mix()} does.
     *
     * @return list<Color>
     *
     * @throws InvalidArgumentException when asked for fewer than 2 steps
     * @throws ParseException when given an unknown color space name
     */
    public function steps(Color $other, int $count, ColorSpace|string $in = ColorSpace::Oklab): array
    {
        if ($count < 2) {
            throw new InvalidArgumentException(sprintf('A gradient needs at least 2 steps, %d given', $count));
        }

        $in = is_string($in) ? ColorSpace::fromName($in) : $in;
        $steps = [];

        for ($i = 0; $i < $count; $i++) {
            $steps[] = Interpolation::mix($this, $other, $i / ($count - 1), $in);
        }

        return $steps;
    }

    /**
     * Whether the color can be shown in a gamut: sRGB (any of the sRGB-based spaces, the
     * default) or Display P3. Channels within 0.000001 of the edge count as inside.
     *
     * @throws InvalidArgumentException when the space has no gamut, e.g. Lab or Oklch
     * @throws ParseException when given an unknown color space name
     */
    public function inGamut(ColorSpace|string $space = ColorSpace::Rgb): bool
    {
        return GamutMap::inGamut($this->gamutChannels(self::gamut($space)));
    }

    /**
     * Brings the color into a gamut with the CSS Color 4 gamut-mapping algorithm, which
     * keeps the OKLCH lightness and hue and reduces the chroma. The result stays in this
     * color's space; colors already inside are returned unchanged.
     *
     * @throws InvalidArgumentException when the space has no gamut, e.g. Lab or Oklch
     * @throws ParseException when given an unknown color space name
     */
    public function toGamut(ColorSpace|string $space = ColorSpace::Rgb): static
    {
        $gamut = self::gamut($space);
        $channels = $this->gamutChannels($gamut);

        if (GamutMap::inGamut($channels)) {
            return $this;
        }

        if ($gamut === ColorSpace::DisplayP3) {
            [$red, $green, $blue] = GamutMap::toDisplayP3($channels);
            $mapped = new DisplayP3($red, $green, $blue, $this->alpha());
        } else {
            [$red, $green, $blue] = GamutMap::toSrgb($channels);
            $mapped = new Rgb($red * 255, $green * 255, $blue * 255, $this->alpha());
        }

        return $mapped->convertTo(static::class);
    }

    /**
     * @return array<string, string|float|int>
     */
    public function jsonSerialize(): array
    {
        return ['space' => $this->space()->value, ...$this->channels(), 'alpha' => $this->alpha()];
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * @return ColorSpace::Rgb|ColorSpace::DisplayP3
     *
     * @throws InvalidArgumentException
     * @throws ParseException
     */
    private static function gamut(ColorSpace|string $space): ColorSpace
    {
        $space = is_string($space) ? ColorSpace::fromName($space) : $space;

        return match ($space) {
            ColorSpace::Hex, ColorSpace::Rgb, ColorSpace::LinearRgb, ColorSpace::Hsl, ColorSpace::Hsv,
            ColorSpace::Hwb, ColorSpace::Cmyk => ColorSpace::Rgb,
            ColorSpace::DisplayP3 => ColorSpace::DisplayP3,
            default => throw new InvalidArgumentException(sprintf('%s has no gamut to check against; use sRGB or Display P3', $space->label())),
        };
    }

    /**
     * Gamma-encoded channels (nominally 0–1) in sRGB or Display P3.
     *
     * @param  ColorSpace::Rgb|ColorSpace::DisplayP3  $gamut
     * @return array{float, float, float}
     */
    private function gamutChannels(ColorSpace $gamut): array
    {
        if ($gamut === ColorSpace::Rgb) {
            return $this->srgb();
        }

        $p3 = $this->toDisplayP3();

        return [$p3->red, $p3->green, $p3->blue];
    }

    /**
     * Gamma-encoded sRGB channels, nominally 0–1, without a round trip through XYZ when possible.
     *
     * @return array{float, float, float}
     */
    private function srgb(): array
    {
        if ($this instanceof SrgbColor) {
            return $this->toSrgb();
        }

        return ColorMath::gammaEncode(ColorMath::multiply(ColorMath::xyzToSrgb(), $this->toXyzD65()));
    }

    /**
     * @template T of Color
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function convertTo(string $class): Color
    {
        if ($this instanceof $class) {
            return $this;
        }

        if ($this instanceof SrgbColor && is_a($class, SrgbColor::class, true)) {
            return $class::fromSrgb($this->toSrgb(), $this->alpha());
        }

        return $class::fromXyzD65($this->toXyzD65(), $this->alpha());
    }
}
