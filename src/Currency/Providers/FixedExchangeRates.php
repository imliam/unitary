<?php

declare(strict_types=1);

namespace Unitary\Currency\Providers;

use Brick\Math\BigNumber;
use Brick\Math\BigRational;
use DateTimeImmutable;
use DateTimeInterface;
use Unitary\Currency\Currency;
use Unitary\Currency\ExchangeRate;
use Unitary\Currency\HistoricalExchangeRateProvider;
use Unitary\Currency\RateTable;
use Unitary\Exceptions\ExchangeRateUnavailableException;
use Unitary\Exceptions\InvalidArgumentException;

/**
 * Rates you supply yourself: for tests, offline use, or rates from your own database.
 *
 *     new FixedExchangeRates(Currency::USD, ['GBP' => '0.79', 'EUR' => '0.92'])
 *
 *     FixedExchangeRates::dated(Currency::USD, [
 *         '2025-01-01' => ['GBP' => '0.80'],
 *         '2026-01-01' => ['GBP' => '0.75'],
 *     ])
 *
 * Undated rates apply to every date. Dated rates apply from their date until
 * the next one; rate() uses the latest.
 */
final readonly class FixedExchangeRates implements HistoricalExchangeRateProvider
{
    private RateTable $table;

    /** @var list<RateTable> dated tables, newest first */
    private array $history;

    /**
     * @param  array<string, BigNumber|int|float|string>  $rates  ISO code => units per one $base
     * @param  array<string, array<string, BigNumber|int|float|string>>  $history  Y-m-d => rates; prefer dated()
     *
     * @throws InvalidArgumentException for an unknown currency, a rate that isn't a positive finite number, or a bad date
     */
    public function __construct(Currency|string $base, array $rates, ?DateTimeImmutable $date = null, array $history = [])
    {
        $base = self::currency($base);
        $this->table = self::table($base, $rates, $date);

        krsort($history);
        $tables = [];

        foreach ($history as $day => $dayRates) {
            $tables[] = self::table($base, $dayRates, self::date((string) $day));
        }

        $this->history = $tables;
    }

    /**
     * @param  array<string, array<string, BigNumber|int|float|string>>  $history  Y-m-d => (ISO code => units per one $base)
     */
    public static function dated(Currency|string $base, array $history): self
    {
        if ($history === []) {
            throw new ExchangeRateUnavailableException('FixedExchangeRates::dated() needs at least one dated table');
        }

        krsort($history);
        $latest = (string) array_key_first($history);

        return new self($base, $history[$latest], self::date($latest), $history);
    }

    public function rate(Currency $from, Currency $to): ExchangeRate
    {
        return $this->table->rate($from, $to);
    }

    public function rateAt(Currency $from, Currency $to, DateTimeInterface $date): ExchangeRate
    {
        if ($this->history === []) {
            return $this->table->rate($from, $to);
        }

        $day = $date->format('Y-m-d');

        foreach ($this->history as $table) {
            if ($table->date !== null && $table->date->format('Y-m-d') <= $day) {
                return $table->rate($from, $to);
            }
        }

        throw new ExchangeRateUnavailableException(sprintf('No fixed exchange rates are defined on or before %s', $day));
    }

    private static function currency(Currency|string $currency): Currency
    {
        return $currency instanceof Currency
            ? $currency
            : Currency::tryFrom(strtoupper(trim($currency))) ?? throw new InvalidArgumentException(sprintf('Unknown currency "%s"', $currency));
    }

    private static function date(string $day): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        if ($date === false || $date->format('Y-m-d') !== $day) {
            throw new InvalidArgumentException(sprintf('Fixed exchange rate dates must be written Y-m-d, got "%s"', $day));
        }

        return $date;
    }

    /**
     * @param  array<string, BigNumber|int|float|string>  $rates
     */
    private static function table(Currency $base, array $rates, ?DateTimeImmutable $date): RateTable
    {
        $parsed = [$base->value => BigRational::one()];

        foreach ($rates as $code => $rate) {
            $currency = self::currency((string) $code);
            $value = RateTable::positive($rate instanceof BigNumber ? $rate->toBigRational() : $rate);

            $parsed[$currency->value] = $value ?? throw new InvalidArgumentException(sprintf(
                'The fixed rate for %s must be a positive, finite number, got %s',
                $currency->value,
                is_float($rate) ? var_export($rate, true) : (is_string($rate) ? "\"{$rate}\"" : (string) $rate),
            ));
        }

        return new RateTable($base, $parsed, $date, 'fixed rates');
    }
}
