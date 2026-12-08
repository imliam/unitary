<?php

declare(strict_types=1);

namespace Unitary\Currency\Providers;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Unitary\Currency\Currency;
use Unitary\Currency\ExchangeRate;
use Unitary\Currency\HistoricalExchangeRateProvider;
use Unitary\Currency\RateTable;
use Unitary\Exceptions\ExchangeRateUnavailableException;

/**
 * Daily euro reference rates from the European Central Bank: free, no API key,
 * ~30 major currencies, updated around 16:00 CET on working days. History
 * goes back to 4 January 1999.
 *
 * Historical files are parsed once into per-day rates, which are cached (one
 * entry per year, plus one for the last 90 days) so other processes don't
 * download the multi-megabyte full history again.
 *
 * @see https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html
 */
final class EuropeanCentralBank extends RateTableProvider implements HistoricalExchangeRateProvider
{
    public const URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

    public const HISTORY_90_DAYS_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml';

    public const HISTORY_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist.xml';

    private const FIRST_YEAR = 1999;

    /**
     * Parsed history in memory: "90d" or a year => (Y-m-d => "USD=1.1 GBP=0.8 ...").
     *
     * @var array<string, array{days: array<string, string>, expires: int}>
     */
    private array $history = [];

    public function name(): string
    {
        return 'European Central Bank';
    }

    public function rateAt(Currency $from, Currency $to, DateTimeInterface $date): ExchangeRate
    {
        return $this->tableAt($date)->rate($from, $to);
    }

    protected function fetch(): RateTable
    {
        $xml = $this->request(self::URL);

        $date = preg_match("/time=['\"](\\d{4}-\\d{2}-\\d{2})['\"]/", $xml, $time) ? $time[1] : null;

        return $this->makeTable(self::rates($xml), $date);
    }

    /** Picks the latest working day on or before $date. */
    protected function fetchAt(DateTimeImmutable $date): RateTable
    {
        $day = $date->format('Y-m-d');

        // The 90-day file is ~50 KB; the full history is several MB.
        if ($day >= gmdate('Y-m-d', time() - 85 * 86400)) {
            $found = self::latestOnOrBefore($this->recentDays(), $day);
        } else {
            $found = null;

            for ($year = (int) substr($day, 0, 4); $found === null && $year >= self::FIRST_YEAR; $year--) {
                $found = self::latestOnOrBefore($this->yearDays($year), $day);
            }
        }

        if ($found === null) {
            throw new ExchangeRateUnavailableException(sprintf('%s has no reference rates on or before %s (they start on 1999-01-04)', $this->name(), $day));
        }

        return $this->makeTable(self::unpack($found[1]), $found[0]);
    }

    /**
     * @return array<string, string>
     */
    private function recentDays(): array
    {
        return $this->history('90d', $this->ttl, function (): array {
            return ['90d' => self::days($this->request(self::HISTORY_90_DAYS_URL))];
        });
    }

    /**
     * @return array<string, string>
     */
    private function yearDays(int $year): array
    {
        // Past years are final; the current one still grows.
        $ttl = $year < (int) gmdate('Y') ? self::HISTORICAL_TTL : $this->ttl;

        return $this->history((string) $year, $ttl, function (): array {
            $byYear = [];

            for ($year = self::FIRST_YEAR; $year <= (int) gmdate('Y'); $year++) {
                $byYear[(string) $year] = [];
            }

            foreach (self::days($this->request(self::HISTORY_URL)) as $date => $rates) {
                $byYear[substr($date, 0, 4)][$date] = $rates;
            }

            return $byYear;
        });
    }

    /**
     * One part of the parsed history, from memory, the cache, or $download
     * (whose other parts are cached too, so one download serves every year).
     *
     * @param  callable(): array<array-key, array<string, string>>  $download  part => days
     * @return array<string, string>
     */
    private function history(string $part, int $ttl, callable $download): array
    {
        $now = time();

        if (isset($this->history[$part]) && $now < $this->history[$part]['expires']) {
            return $this->history[$part]['days'];
        }

        $key = $this->cacheKey().'.history.'.$part;
        $cached = $this->cache?->get($key);

        if ($cached !== null && ($days = self::validDays($cached)) !== null) {
            $this->history[$part] = ['days' => $days, 'expires' => $now + $ttl];

            return $days;
        }

        foreach ($download() as $name => $days) {
            $name = (string) $name;
            $partTtl = $name === $part ? $ttl : ((int) $name < (int) gmdate('Y') ? self::HISTORICAL_TTL : $this->ttl);
            $this->cache?->set($this->cacheKey().'.history.'.$name, $days, $partTtl);
            $this->history[$name] = ['days' => $days, 'expires' => $now + $partTtl];
        }

        return $this->history[$part]['days'] ?? [];
    }

    /**
     * Every day in a history file, newest first, as Y-m-d => packed rates.
     *
     * @return array<string, string>
     */
    private static function days(string $xml): array
    {
        preg_match_all("/<Cube\\s+time=['\"](\\d{4}-\\d{2}-\\d{2})['\"]\\s*>(.*?)<\\/Cube>/s", $xml, $matches, PREG_SET_ORDER);

        $days = [];

        foreach ($matches as [, $date, $cubes]) {
            $rates = [];

            foreach (self::rates($cubes, false) as $code => $rate) {
                $rates[] = "{$code}={$rate}";
            }

            if ($rates !== []) {
                $days[$date] = implode(' ', $rates);
            }
        }

        krsort($days);

        return $days;
    }

    /**
     * @return array<string, string>
     */
    private static function unpack(string $packed): array
    {
        $rates = [];

        foreach (explode(' ', $packed) as $pair) {
            [$code, $rate] = array_pad(explode('=', $pair, 2), 2, '');
            $rates[$code] = $rate;
        }

        return $rates;
    }

    /**
     * @param  array<array-key, mixed>  $cached
     * @return array<string, string>|null
     */
    private static function validDays(array $cached): ?array
    {
        foreach ($cached as $date => $rates) {
            if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! is_string($rates)) {
                return null;
            }
        }

        /** @var array<string, string> $cached */
        return $cached;
    }

    /**
     * @param  array<string, string>  $days  newest first
     * @return array{string, string}|null
     */
    private static function latestOnOrBefore(array $days, string $day): ?array
    {
        foreach ($days as $date => $rates) {
            if ($date <= $day) {
                return [$date, $rates];
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private static function rates(string $xml, bool $required = true): array
    {
        if (! preg_match_all("/currency=['\"]([A-Z]{3})['\"]\\s+rate=['\"]([\\d.]+)['\"]/", $xml, $matches, PREG_SET_ORDER) && $required) {
            throw ExchangeRateUnavailableException::fetchFailed('European Central Bank', 'no rates found in response');
        }

        return array_column($matches, 2, 1);
    }

    /**
     * @param  array<string, string>  $rates
     */
    private function makeTable(array $rates, ?string $date): RateTable
    {
        return RateTable::fromRaw(Currency::EUR, $rates, RateTable::date($date, new DateTimeZone('Europe/Berlin')), $this->name());
    }
}
