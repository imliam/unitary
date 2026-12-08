<?php

declare(strict_types=1);

use Unitary\Currency\Cache\RateCache;
use Unitary\Currency\Currency;
use Unitary\Currency\ExchangeRate;
use Unitary\Currency\ExchangeRateProvider;
use Unitary\Currency\Http\HttpClient;
use Unitary\Currency\Providers\BigMacIndex;
use Unitary\Currency\Providers\ChainedExchangeRates;
use Unitary\Currency\Providers\EuropeanCentralBank;
use Unitary\Currency\Providers\ExchangeRateApi;
use Unitary\Currency\Providers\FixedExchangeRates;
use Unitary\Currency\Providers\Frankfurter;
use Unitary\Currency\Providers\OpenExchangeRates;
use Unitary\Currency\Providers\RateTableProvider;
use Unitary\Currency\RateTable;
use Unitary\Exceptions\ExchangeRateUnavailableException;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\UnitaryException;
use Unitary\Tests\Support\FakeHttpClient;

/** A RateCache that records TTLs and lets tests expire entries. */
final class TtlRecordingRateCache implements RateCache
{
    /** @var array<string, array<array-key, mixed>> */
    public array $items = [];

    /** @var array<string, int> */
    public array $ttls = [];

    public function get(string $key): ?array
    {
        return $this->items[$key] ?? null;
    }

    public function set(string $key, array $value, int $ttl): void
    {
        $this->items[$key] = $value;
        $this->ttls[$key] = $ttl;
    }

    public function expire(string $suffix = ''): void
    {
        foreach (array_keys($this->items) as $key) {
            if ($suffix === '' || str_ends_with($key, $suffix)) {
                unset($this->items[$key]);
            }
        }
    }
}

/** An HttpClient whose responses can be swapped between calls. */
final class ScriptedHttpClient implements HttpClient
{
    public int $calls = 0;

    /** @param  Closure(string): string  $respond */
    public function __construct(public Closure $respond)
    {
    }

    public function get(string $url, array $headers = []): string
    {
        $this->calls++;

        return ($this->respond)($url);
    }
}

function frankfurterJson(string $date, string $usd = '1.1'): string
{
    return sprintf('{"base":"EUR","date":"%s","rates":{"USD":%s}}', $date, $usd);
}

it('keeps API keys out of provider errors and reports the provider by name', function () {
    $leaky = new ScriptedHttpClient(fn (string $url) => throw ExchangeRateUnavailableException::fetchFailed(
        $url,
        "file_get_contents({$url}): Failed to open stream: HTTP request failed!",
    ));

    $errors = [];

    foreach ([new OpenExchangeRates('SECRET123', $leaky), new ExchangeRateApi('SECRET456', $leaky)] as $provider) {
        try {
            $provider->rate(Currency::USD, Currency::GBP);
        } catch (ExchangeRateUnavailableException $e) {
            $errors[] = $e;
        }
    }

    expect($errors)->toHaveCount(2)
        ->and($errors[0]->getMessage())->toStartWith('Failed to fetch exchange rates from Open Exchange Rates:')
        ->and($errors[0]->getMessage())->not->toContain('SECRET123')
        ->and($errors[0]->getPrevious())->toBeNull()
        ->and($errors[1]->getMessage())->toStartWith('Failed to fetch exchange rates from ExchangeRate-API:')
        ->and($errors[1]->getMessage())->not->toContain('SECRET456');
});

it('caches a historical table briefly while the day may still be unpublished', function () {
    $today = gmdate('Y-m-d');
    $yesterday = gmdate('Y-m-d', time() - 86400);
    $lastWeek = gmdate('Y-m-d', time() - 5 * 86400);
    $cache = new TtlRecordingRateCache();
    $frankfurter = new Frankfurter(new FakeHttpClient([
        "https://api.frankfurter.dev/v1/{$today}" => frankfurterJson($yesterday),
        "https://api.frankfurter.dev/v1/{$lastWeek}" => frankfurterJson(gmdate('Y-m-d', time() - 6 * 86400)),
        'https://api.frankfurter.dev/v1/2020-03-02' => frankfurterJson('2020-03-02'),
        'https://api.frankfurter.dev/v1/2020-03-01' => frankfurterJson('2020-02-28'),
    ]), $cache, 3600);

    foreach ([$today, $lastWeek, '2020-03-02', '2020-03-01'] as $day) {
        $frankfurter->tableAt(new DateTimeImmutable($day));
    }

    $ttls = [];

    foreach ($cache->ttls as $key => $ttl) {
        $ttls[substr($key, -10)] = $ttl;
    }

    expect($ttls[$today])->toBe(3600)
        ->and($ttls[$lastWeek])->toBe(3600)
        ->and($ttls['2020-03-02'])->toBe(RateTableProvider::HISTORICAL_TTL)
        ->and($ttls['2020-03-01'])->toBe(RateTableProvider::HISTORICAL_TTL);
});

it('expires in-memory tables after the TTL', function () {
    $http = new FakeHttpClient(['https://api.frankfurter.dev/v1/latest' => frankfurterJson('2026-09-30')]);
    $provider = new Frankfurter($http, ttl: 0);

    $provider->rate(Currency::EUR, Currency::USD);
    $provider->rate(Currency::EUR, Currency::USD);

    expect($http->requests)->toHaveCount(2);
});

it('bounds the historical tables kept in memory', function () {
    $http = new ScriptedHttpClient(fn (string $url) => frankfurterJson(substr($url, 31, 10)));
    $provider = new Frankfurter($http);
    $first = new DateTimeImmutable('2020-01-01');

    for ($day = 0; $day < 100; $day++) {
        $provider->tableAt($first->modify("+{$day} days"));
    }

    $provider->tableAt($first);

    expect($http->calls)->toBe(101);
});

it('treats a cached table with a malformed date as a cache miss', function () {
    $cache = new TtlRecordingRateCache();
    $http = new FakeHttpClient(['https://api.frankfurter.dev/v1/latest' => frankfurterJson('2026-09-30')]);
    $provider = new Frankfurter($http, $cache);

    $provider->rate(Currency::EUR, Currency::USD);

    foreach ($cache->items as $key => $item) {
        $cache->items[$key] = [...$item, 'date' => '2026-13-45T99:00:00+00:00'];
    }

    expect(RateTable::fromArray(['base' => 'EUR', 'rates' => ['EUR' => '1'], 'date' => 'not a date']))->toBeNull()
        ->and(RateTable::fromArray(['base' => 'EUR', 'rates' => ['EUR' => '1', 'USD' => 'abc']]))->toBeNull()
        ->and((string) (new Frankfurter($http, $cache))->rate(Currency::EUR, Currency::USD)->rate)->toBe('11/10')
        ->and($http->requests)->toHaveCount(2);
});

it('keeps differently configured instances apart in the cache', function () {
    $cache = new TtlRecordingRateCache();
    $http = new FakeHttpClient([
        'https://one.example/latest' => frankfurterJson('2026-09-30', '1.1'),
        'https://two.example/latest' => frankfurterJson('2026-09-30', '1.2'),
    ]);

    $one = (new Frankfurter($http, $cache, baseUrl: 'https://one.example'))->rate(Currency::EUR, Currency::USD);
    $two = (new Frankfurter($http, $cache, baseUrl: 'https://two.example'))->rate(Currency::EUR, Currency::USD);

    expect((string) $one->rate)->toBe('11/10')
        ->and((string) $two->rate)->toBe('6/5')
        ->and(implode(' ', array_keys($cache->items)))->not->toContain('example');
});

it('falls back to the last good table when a fetch fails', function () {
    $cache = new TtlRecordingRateCache();
    $up = new ScriptedHttpClient(fn () => frankfurterJson('2026-09-30'));
    $down = new ScriptedHttpClient(fn (string $url) => throw ExchangeRateUnavailableException::fetchFailed($url, 'HTTP 503'));

    (new Frankfurter($up, $cache))->rate(Currency::EUR, Currency::USD);
    $cache->expire('frankfurter_'.substr(array_key_first($cache->items) ?? '', -16));

    $stale = (new Frankfurter($down, $cache))->rate(Currency::EUR, Currency::USD);

    expect((string) $stale->rate)->toBe('11/10')
        ->and($stale->date?->format('Y-m-d'))->toBe('2026-09-30')
        ->and($down->calls)->toBe(1);

    // Without any cache, an instance falls back to the table it already has.
    $flaky = new ScriptedHttpClient(fn () => frankfurterJson('2026-09-30'));
    $provider = new Frankfurter($flaky, ttl: 0);
    $provider->rate(Currency::EUR, Currency::USD);
    $flaky->respond = fn (string $url) => throw ExchangeRateUnavailableException::fetchFailed($url, 'HTTP 503');

    expect((string) $provider->rate(Currency::EUR, Currency::USD)->rate)->toBe('11/10')
        ->and(fn () => (new Frankfurter($down))->rate(Currency::EUR, Currency::USD))->toThrow(ExchangeRateUnavailableException::class, 'HTTP 503');
});

it('downloads the full ECB history once for any number of old dates', function () {
    $xml = <<<'XML'
    <Cube>
      <Cube time="2020-03-02"><Cube currency="USD" rate="1.1104"/></Cube>
      <Cube time="2020-02-28"><Cube currency="USD" rate="1.0977"/></Cube>
      <Cube time="2019-12-31"><Cube currency="USD" rate="1.1234"/></Cube>
    </Cube>
    XML;
    $http = new FakeHttpClient([EuropeanCentralBank::HISTORY_URL => $xml]);
    $cache = new TtlRecordingRateCache();

    $newYear = (new EuropeanCentralBank($http, $cache))->rateAt(Currency::EUR, Currency::USD, new DateTimeImmutable('2020-01-01'));
    $leap = (new EuropeanCentralBank($http, $cache))->rateAt(Currency::EUR, Currency::USD, new DateTimeImmutable('2020-02-29'));

    expect($newYear->date?->format('Y-m-d'))->toBe('2019-12-31')
        ->and((string) $newYear->rate->toBigDecimal())->toBe('1.1234')
        ->and($leap->date?->format('Y-m-d'))->toBe('2020-02-28')
        ->and($http->requests)->toBe([EuropeanCentralBank::HISTORY_URL])
        ->and(fn () => (new EuropeanCentralBank($http, $cache))->rateAt(Currency::EUR, Currency::USD, new DateTimeImmutable('2005-06-01')))
        ->toThrow(ExchangeRateUnavailableException::class, 'no reference rates on or before 2005-06-01')
        ->and($http->requests)->toHaveCount(1);
});

it('prices the euro from the euro area row, wherever it appears in the Big Mac data', function () {
    $csv = <<<'CSV'
    date,iso_a3,currency_code,name,local_price
    2026-07-01,HRV,EUR,Croatia,4.00
    2026-07-01,EUZ,EUR,Euro area,6.19
    2026-07-01,FIN,EUR,Finland,7.00
    2026-07-01,USA,USD,United States,6.22
    CSV;

    $index = new BigMacIndex(new FakeHttpClient([BigMacIndex::URL => $csv]));

    expect((string) $index->rate(Currency::USD, Currency::EUR)->rate)->toBe('619/622');
});

it('rejects fixed rates that are not positive finite numbers, and unknown currencies', function (Closure $make, string $message) {
    expect($make)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'infinite' => [fn () => new FixedExchangeRates('USD', ['GBP' => INF]), 'positive, finite'],
    'not a number' => [fn () => new FixedExchangeRates('USD', ['GBP' => 'abc']), 'positive, finite'],
    'zero' => [fn () => new FixedExchangeRates('USD', ['GBP' => 0]), 'positive, finite'],
    'bad base' => [fn () => new FixedExchangeRates('XYZ', ['GBP' => '0.8']), 'Unknown currency "XYZ"'],
    'bad code' => [fn () => new FixedExchangeRates('USD', ['GPB' => '0.8']), 'Unknown currency "GPB"'],
    'bad date' => [fn () => FixedExchangeRates::dated('USD', ['2020-13-01' => ['GBP' => '0.8']]), 'Y-m-d'],
]);

it('falls back through a chain on any Unitary exception', function () {
    $broken = new class implements ExchangeRateProvider {
        public function rate(Currency $from, Currency $to): ExchangeRate
        {
            throw new InvalidArgumentException('misconfigured');
        }
    };

    $chain = new ChainedExchangeRates($broken, new FixedExchangeRates('USD', ['GBP' => '0.8']));

    expect((string) $chain->rate(Currency::USD, Currency::GBP)->rate)->toBe('4/5')
        ->and(new InvalidArgumentException())->toBeInstanceOf(UnitaryException::class);
});
