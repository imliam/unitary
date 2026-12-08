<?php

declare(strict_types=1);

namespace Unitary\Currency\Providers;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonException;
use Unitary\Currency\Cache\RateCache;
use Unitary\Currency\Currency;
use Unitary\Currency\ExchangeRate;
use Unitary\Currency\ExchangeRateProvider;
use Unitary\Currency\Http\HttpClient;
use Unitary\Currency\Http\NativeHttpClient;
use Unitary\Currency\Http\Redactor;
use Unitary\Currency\RateTable;
use Unitary\Exceptions\ExchangeRateUnavailableException;
use Unitary\Exceptions\UnitaryException;

/**
 * Base for providers that publish a table of rates against one base currency.
 *
 * Tables are kept in memory for $ttl seconds (so long-running workers pick up
 * new rates), and optionally shared via a RateCache. The last good table is
 * also kept for STALE_TTL seconds, and used when a later fetch fails.
 */
abstract class RateTableProvider implements ExchangeRateProvider
{
    /** Past rates never change, so settled historical tables are cached for 30 days. */
    public const HISTORICAL_TTL = 2592000;

    /** How long the last good table is kept as a fallback for failed fetches. */
    public const STALE_TTL = 2592000;

    /** After a failed fetch falls back to a stale table, how long to wait before trying again. */
    public const RETRY_AFTER = 300;

    /** How many historical tables each instance keeps in memory. */
    private const HISTORICAL_MEMORY = 64;

    private ?RateTable $table = null;

    private int $tableExpires = 0;

    /** @var array<string, array{table: RateTable, expires: int}> historical tables keyed by requested date */
    private array $historical = [];

    protected readonly HttpClient $http;

    public function __construct(
        ?HttpClient $http = null,
        protected readonly ?RateCache $cache = null,
        protected readonly int $ttl = 3600,
    ) {
        $this->http = $http ?? new NativeHttpClient();
    }

    /** A human-readable name used in error messages and ExchangeRate::$source. */
    abstract public function name(): string;

    /**
     * @throws ExchangeRateUnavailableException
     */
    abstract protected function fetch(): RateTable;

    /**
     * Distinguishes cache entries for differently configured instances: the
     * provider's name plus a hash of cacheIdentity().
     */
    protected function cacheKey(): string
    {
        $key = strtolower((string) preg_replace('/\W+/', '_', $this->name()));
        $identity = $this->cacheIdentity();

        return $identity === [] ? $key : $key.'_'.substr(hash('sha256', serialize($identity)), 0, 16);
    }

    /**
     * Whatever changes the rates an instance returns: base URL, API key (it
     * decides the plan), survey date... Only ever stored hashed.
     *
     * @return array<string, scalar|null>
     */
    protected function cacheIdentity(): array
    {
        return [];
    }

    public function table(): RateTable
    {
        $now = time();

        if ($this->table !== null && $now < $this->tableExpires) {
            return $this->table;
        }

        $key = $this->cacheKey();
        $cached = $this->cached($key);

        if ($cached !== null) {
            return $this->remember($cached['table'], $cached['expires'] ?? $now + $this->ttl);
        }

        try {
            $table = $this->fetch();
        } catch (UnitaryException $e) {
            $stale = $this->cached($key.'.stale')['table'] ?? $this->table;

            if ($stale === null) {
                throw $e;
            }

            // Serve the last good table (with its real date) and try again shortly.
            $retry = min($this->ttl, self::RETRY_AFTER);
            $this->store($key, $stale, $retry);

            return $this->remember($stale, $now + $retry);
        }

        $this->store($key, $table, $this->ttl);
        $this->store($key.'.stale', $table, self::STALE_TTL);

        return $this->remember($table, $now + $this->ttl);
    }

    /** Discards the in-memory tables so the next lookup re-reads the cache or source. */
    public function refresh(): void
    {
        $this->table = null;
        $this->tableExpires = 0;
        $this->historical = [];
    }

    /**
     * The table in effect on a date (providers that support history override fetchAt()).
     *
     * @throws ExchangeRateUnavailableException
     */
    public function tableAt(DateTimeInterface $date): RateTable
    {
        $day = DateTimeImmutable::createFromInterface($date)->format('Y-m-d');
        $now = time();

        // Allow "tomorrow" so callers ahead of UTC can still ask for their today.
        if ($day > gmdate('Y-m-d', $now + 86400)) {
            throw new ExchangeRateUnavailableException(sprintf('%s has no exchange rates for the future date %s', $this->name(), $day));
        }

        if (isset($this->historical[$day]) && $now < $this->historical[$day]['expires']) {
            return $this->historical[$day]['table'];
        }

        $key = $this->cacheKey().'.'.$day;
        $cached = $this->cached($key);

        if ($cached !== null) {
            return $this->rememberAt($day, $cached['table'], $cached['expires'] ?? $now + $this->ttl);
        }

        $table = $this->fetchAt(new DateTimeImmutable($day, new DateTimeZone('UTC')));
        $ttl = $this->historicalTtl($day, $table, $now);
        $this->store($key, $table, $ttl);

        return $this->rememberAt($day, $table, $now + $ttl);
    }

    /**
     * Fetches the most recent table on or before $date.
     *
     * @throws ExchangeRateUnavailableException
     */
    protected function fetchAt(DateTimeImmutable $date): RateTable
    {
        throw new ExchangeRateUnavailableException(sprintf('%s does not provide historical exchange rates', $this->name()));
    }

    public function rate(Currency $from, Currency $to): ExchangeRate
    {
        return $this->table()->rate($from, $to);
    }

    /**
     * GETs a URL, reporting failures under this provider's name with any
     * credentials masked.
     *
     * @param  array<string, string>  $headers
     * @param  list<string|null>  $secrets  values to mask in error messages, e.g. an API key in the path
     *
     * @throws ExchangeRateUnavailableException
     */
    protected function request(string $url, array $headers = [], array $secrets = []): string
    {
        try {
            return $this->http->get($url, $headers);
        } catch (ExchangeRateUnavailableException $e) {
            // HTTP clients report "Failed to fetch exchange rates from <url>: <reason>".
            $reason = (string) preg_replace('/^Failed to fetch exchange rates from \S+: /', '', $e->getMessage());

            // The original exception is not chained, as it may hold the unmasked URL.
            throw ExchangeRateUnavailableException::fetchFailed(
                $this->name(),
                sprintf('%s (%s)', Redactor::redact($reason, $secrets), Redactor::redact($url, $secrets)),
            );
        }
    }

    /**
     * @param  array<string, string>  $headers
     * @param  list<string|null>  $secrets
     * @return array<array-key, mixed>
     */
    protected function getJson(string $url, array $headers = [], array $secrets = []): array
    {
        try {
            $data = json_decode($this->request($url, $headers, $secrets), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw ExchangeRateUnavailableException::fetchFailed($this->name(), 'invalid JSON response', $e);
        }

        return is_array($data) ? $data : throw ExchangeRateUnavailableException::fetchFailed($this->name(), 'unexpected response');
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    protected static function arrayAt(array $data, string $key, string $source): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? $value : throw ExchangeRateUnavailableException::fetchFailed($source, "response has no \"{$key}\"");
    }

    protected static function dateFromTimestamp(mixed $timestamp): ?DateTimeImmutable
    {
        return is_int($timestamp) ? (new DateTimeImmutable())->setTimestamp($timestamp) : null;
    }

    /**
     * A table for a past day is only final once it has been published: today's
     * (or yesterday's, across time zones) may not exist yet, and a recent day
     * that resolved to an earlier table may just be late. Those get the normal
     * TTL; settled days get HISTORICAL_TTL.
     */
    private function historicalTtl(string $day, RateTable $table, int $now): int
    {
        if ($day >= gmdate('Y-m-d', $now - 2 * 86400)) {
            return $this->ttl;
        }

        $resolved = $table->date?->format('Y-m-d');

        // Older than a week, an earlier table means a weekend or holiday, not a late one.
        if ($resolved !== null && $resolved < $day && $day >= gmdate('Y-m-d', $now - 7 * 86400)) {
            return $this->ttl;
        }

        return self::HISTORICAL_TTL;
    }

    /**
     * @return array{table: RateTable, expires: ?int}|null
     */
    private function cached(string $key): ?array
    {
        $data = $this->cache?->get($key);
        $table = $data === null ? null : RateTable::fromArray($data);

        if ($table === null) {
            return null;
        }

        $expires = $data['expires_at'] ?? null;

        return ['table' => $table, 'expires' => is_int($expires) && $expires > time() ? $expires : null];
    }

    private function store(string $key, RateTable $table, int $ttl): void
    {
        $this->cache?->set($key, [...$table->toArray(), 'expires_at' => time() + $ttl], $ttl);
    }

    private function remember(RateTable $table, int $expires): RateTable
    {
        $this->tableExpires = $expires;

        return $this->table = $table;
    }

    private function rememberAt(string $day, RateTable $table, int $expires): RateTable
    {
        unset($this->historical[$day]);

        if (count($this->historical) >= self::HISTORICAL_MEMORY) {
            unset($this->historical[array_key_first($this->historical)]);
        }

        $this->historical[$day] = ['table' => $table, 'expires' => $expires];

        return $table;
    }
}
