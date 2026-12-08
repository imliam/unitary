<?php

declare(strict_types=1);

namespace Unitary\Scales;

use Brick\Math\BigRational;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\ParseException;
use Unitary\Parsing\NumberParser;
use Unitary\Quantity;
use Unitary\Units\Length;

/**
 * A shoe size in one of the common systems, converted via the shoe last length
 * (UK/US/EU) or the foot length (Mondopoint/JP).
 *
 * The last is taken to be two barleycorns (⅔ in) longer than the foot, the
 * allowance conventionally used to relate the barleycorn and Paris point
 * scales to foot length. Real shoes vary by manufacturer; treat conversions as
 * the nominal values the formulas give.
 *
 * Sizes are limited to lasts from 3 in to 16 in long, roughly a newborn's
 * shoe to well past the largest adult sizes sold, and UK and US sizes
 * can't be negative (both scales start at 0).
 */
final readonly class ShoeSize implements Scale
{
    /** Two barleycorns, in inches. */
    private const ALLOWANCE_INCHES = '2/3';

    private const SHORTEST_LAST_INCHES = 3;

    private const LONGEST_LAST_INCHES = 16;

    private BigRational $size;

    private function __construct(
        BigRational $size,
        public ShoeSizeSystem $system,
        public ShoeFit $fit,
    ) {
        $this->size = $size;
    }

    public static function of(float|int|string $size, ShoeSizeSystem|string $system, ShoeFit $fit = ShoeFit::Men): self
    {
        $value = NumberParser::tryParse($size)
            ?? throw ParseException::cannotParse((string) $size, 'shoe size');
        $system = $system instanceof ShoeSizeSystem ? $system : ShoeSizeSystem::fromName($system);
        [$min, $max] = self::range($system, $fit);

        if ($value->isLessThan($min) || $value->isGreaterThan($max)) {
            throw ParseException::cannotParse(
                $system->value.' '.Steps::format($value),
                'shoe size',
                sprintf('%s run from %s to %s', self::describe($system, $fit), Steps::format($min), Steps::format($max)),
            );
        }

        return new self($value, $system, $fit);
    }

    /** Builds the nearest size in a system from a last length. */
    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>  $lastLength
     */
    public static function fromLastLength(Quantity $lastLength, ShoeSizeSystem $system, ShoeFit $fit = ShoeFit::Men): self
    {
        $size = Steps::round(self::sizeFromLast($lastLength, $system, $fit), self::step($system));
        [$min, $max] = self::range($system, $fit);

        if ($size->isLessThan($min) || $size->isGreaterThan($max)) {
            throw new InvalidArgumentException(sprintf(
                'A %s mm shoe last has no %s equivalent: %s run from %s to %s',
                $lastLength->to(Length::Millimeter)->toDecimal(1),
                self::describe($system, $fit, plural: false),
                self::describe($system, $fit),
                Steps::format($min),
                Steps::format($max),
            ));
        }

        return new self($size, $system, $fit);
    }

    /**
     * The exact (unrounded) size for a last length.
     *
     * @param  \Unitary\Quantity<\Unitary\Unit>  $lastLength
     */
    private static function sizeFromLast(Quantity $lastLength, ShoeSizeSystem $system, ShoeFit $fit): BigRational
    {
        $inches = $lastLength->to(Length::Inch)->value();
        $cm = $lastLength->to(Length::Centimeter)->value();

        $size = match ($system) {
            ShoeSizeSystem::UK => $fit === ShoeFit::Children ? $inches->multipliedBy(3)->minus(12) : $inches->multipliedBy(3)->minus(25),
            ShoeSizeSystem::US => $inches->multipliedBy(3)->minus(match ($fit) {
                ShoeFit::Men => '24',
                ShoeFit::Women => '22.5',
                ShoeFit::Children => '35/3',
            }),
            ShoeSizeSystem::EU => $cm->multipliedBy('3/2'),
            ShoeSizeSystem::Mondopoint, ShoeSizeSystem::JP => self::footFromLast($lastLength)
                ->to(Length::Millimeter)->value()->dividedBy($system === ShoeSizeSystem::JP ? 10 : 1),
        };

        return $size;
    }

    /**
     * The smallest and largest sizes in a system, from the shortest and longest lasts.
     *
     * @return array{BigRational, BigRational}
     */
    private static function range(ShoeSizeSystem $system, ShoeFit $fit): array
    {
        $min = Steps::round(self::sizeFromLast(new Quantity(self::SHORTEST_LAST_INCHES, Length::Inch), $system, $fit), self::step($system));
        $max = Steps::round(self::sizeFromLast(new Quantity(self::LONGEST_LAST_INCHES, Length::Inch), $system, $fit), self::step($system));

        if (in_array($system, [ShoeSizeSystem::UK, ShoeSizeSystem::US], true) && $min->isNegative()) {
            $min = BigRational::zero();
        }

        return [$min, $max];
    }

    /** "UK shoe sizes", "US women's shoe sizes", or just "UK children's" in the singular. */
    private static function describe(ShoeSizeSystem $system, ShoeFit $fit, bool $plural = true): string
    {
        $fitName = match (true) {
            $fit === ShoeFit::Children => " children's",
            $fit === ShoeFit::Women && $system === ShoeSizeSystem::US => " women's",
            default => '',
        };

        return $system->value.$fitName.($plural ? ' shoe sizes' : '');
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>  $footLength
     */
    public static function fromFootLength(Quantity $footLength, ShoeSizeSystem $system, ShoeFit $fit = ShoeFit::Men): self
    {
        return self::fromLastLength(self::lastFromFoot($footLength), $system, $fit);
    }

    /**
     * @throws InvalidArgumentException when the size has no equivalent in the other system
     */
    public function to(ShoeSizeSystem|string $system, ?ShoeFit $fit = null): self
    {
        $system = $system instanceof ShoeSizeSystem ? $system : ShoeSizeSystem::fromName($system);
        $fit ??= $this->fit;

        try {
            return self::fromLastLength($this->lastLength(), $system, $fit);
        } catch (InvalidArgumentException) {
            [$min, $max] = self::range($system, $fit);

            throw new InvalidArgumentException(sprintf(
                '%s has no %s equivalent: %s run from %s to %s',
                $this->toString(),
                self::describe($system, $fit, plural: false),
                self::describe($system, $fit),
                Steps::format($min),
                Steps::format($max),
            ));
        }
    }

    public function size(): BigRational
    {
        return $this->size;
    }

    /**
     * @return \Unitary\Quantity<\Unitary\Unit>
     */
    public function lastLength(): Quantity
    {
        $size = $this->size;

        return match ($this->system) {
            ShoeSizeSystem::UK => self::inches($size->plus($this->fit === ShoeFit::Children ? 12 : 25)->dividedBy(3)),
            ShoeSizeSystem::US => self::inches($size->plus(match ($this->fit) {
                ShoeFit::Men => '24',
                ShoeFit::Women => '22.5',
                ShoeFit::Children => '35/3',
            })->dividedBy(3)),
            ShoeSizeSystem::EU => (new Quantity($size->multipliedBy('2/3'), Length::Centimeter))->to(Length::Millimeter),
            ShoeSizeSystem::Mondopoint => self::lastFromFoot(new Quantity($size, Length::Millimeter)),
            ShoeSizeSystem::JP => self::lastFromFoot(new Quantity($size->multipliedBy(10), Length::Millimeter)),
        };
    }

    /**
     * @return \Unitary\Quantity<\Unitary\Unit>
     */
    public function footLength(): Quantity
    {
        return self::footFromLast($this->lastLength());
    }

    public function toString(): string
    {
        $fit = match (true) {
            $this->fit === ShoeFit::Children => ' (children)',
            $this->fit === ShoeFit::Women && $this->system === ShoeSizeSystem::US => ' (women)',
            default => '',
        };

        return $this->system->value.' '.Steps::format($this->size).$fit;
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * @return array{system: string, size: string, fit: string, foot_length_mm: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'system' => $this->system->value,
            'size' => Steps::format($this->size),
            'fit' => $this->fit->value,
            'foot_length_mm' => (string) $this->footLength()->to(Length::Millimeter)->toDecimal(1),
        ];
    }

    private static function step(ShoeSizeSystem $system): string
    {
        return match ($system) {
            ShoeSizeSystem::Mondopoint => '5',
            ShoeSizeSystem::JP => '1/2',
            default => '1/2',
        };
    }

    /**
     * @return \Unitary\Quantity<\Unitary\Unit>
     */
    private static function inches(BigRational $inches): Quantity
    {
        return (new Quantity($inches, Length::Inch))->to(Length::Millimeter);
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>  $foot
     * @return \Unitary\Quantity<\Unitary\Unit>
     */
    private static function lastFromFoot(Quantity $foot): Quantity
    {
        return $foot->to(Length::Millimeter)->plus(new Quantity(self::ALLOWANCE_INCHES, Length::Inch));
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>  $last
     * @return \Unitary\Quantity<\Unitary\Unit>
     */
    private static function footFromLast(Quantity $last): Quantity
    {
        return $last->to(Length::Millimeter)->minus(new Quantity(self::ALLOWANCE_INCHES, Length::Inch));
    }
}
