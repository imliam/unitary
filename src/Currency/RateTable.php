<?php

declare(strict_types=1);

namespace Unitary\Currency;

use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Unitary\Exceptions\ExchangeRateUnavailableException;

/**
 * A snapshot of rates against a single base currency, from which any
 * cross rate can be derived.
 */
final readonly class RateTable
{
    /**
     * @param  array<string, BigRational>  $rates  ISO code => units per one $base
     */
    public function __construct(
        public Currency $base,
        public array $rates,
        public ?DateTimeImmutable $date = null,
        public string $source = '',
    ) {
    }

    /**
     * Builds a table from raw provider data, skipping codes this library doesn't know.
     *
     * @param  array<array-key, mixed>  $rates
     */
    public static function fromRaw(Currency $base, array $rates, ?DateTimeImmutable $date, string $source): self
    {
        $parsed = [$base->value => BigRational::one()];

        foreach ($rates as $code => $rate) {
            $currency = Currency::tryFrom(strtoupper((string) $code));

            $value = $currency === null ? null : self::positive($rate);

            if ($currency !== null && $value !== null) {
                $parsed[$currency->value] = $value;
            }
        }

        return new self($base, $parsed, $date, $source);
    }

    /**
     * A positive, finite rate (a number, or text like "0.85" or "17/20") as an
     * exact number, or null for anything else (zero, negative, INF, NAN, text
     * that isn't a number).
     */
    public static function positive(mixed $rate): ?BigRational
    {
        if ($rate instanceof BigRational) {
            return $rate->isPositive() ? $rate : null;
        }

        if (is_float($rate)) {
            if (! is_finite($rate) || $rate <= 0) {
                return null;
            }

            $rate = strtolower(var_export($rate, true));
        }

        if (is_int($rate)) {
            $rate = (string) $rate;
        }

        if (! is_string($rate)) {
            return null;
        }

        try {
            $value = BigRational::of(trim($rate));
        } catch (MathException) {
            return null;
        }

        return $value->isPositive() ? $value : null;
    }

    /**
     * Parses a date from provider data or a cache, or null when it isn't one.
     */
    public static function date(mixed $value, ?DateTimeZone $timezone = null): ?DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value, $timezone);
        } catch (Exception) { // DateMalformedStringException on PHP 8.3+
            return null;
        }
    }

    public function has(Currency $currency): bool
    {
        return isset($this->rates[$currency->value]);
    }

    public function rate(Currency $from, Currency $to): ExchangeRate
    {
        $fromRate = $this->rates[$from->value] ?? throw ExchangeRateUnavailableException::for($from, $to, $this->source);
        $toRate = $this->rates[$to->value] ?? throw ExchangeRateUnavailableException::for($from, $to, $this->source);

        return new ExchangeRate($from, $to, $toRate->dividedBy($fromRate), $this->date, $this->source);
    }

    /**
     * @return array{base: string, rates: array<string, string>, date: ?string, source: string}
     */
    public function toArray(): array
    {
        return [
            'base' => $this->base->value,
            'rates' => array_map(fn (BigRational $rate) => (string) $rate, $this->rates),
            'date' => $this->date?->format(DATE_ATOM),
            'source' => $this->source,
        ];
    }

    /**
     * Rebuilds a table from toArray() output, or returns null when the data is
     * malformed (e.g. a corrupt cache entry), so callers fetch a fresh table.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $base = Currency::tryFrom(is_string($data['base'] ?? null) ? $data['base'] : '');
        $rates = $data['rates'] ?? null;

        if ($base === null || ! is_array($rates)) {
            return null;
        }

        $date = self::date($data['date'] ?? null);

        if ($date === null && ($data['date'] ?? null) !== null) {
            return null;
        }

        $parsed = [];

        foreach ($rates as $code => $rate) {
            if (Currency::tryFrom((string) $code) === null) {
                continue;
            }

            $value = is_string($rate) ? self::positive($rate) : null;

            if ($value === null) {
                return null;
            }

            $parsed[(string) $code] = $value;
        }

        if (! isset($parsed[$base->value])) {
            return null;
        }

        return new self($base, $parsed, $date, is_string($data['source'] ?? null) ? $data['source'] : '');
    }
}
