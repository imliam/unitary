<?php

declare(strict_types=1);

namespace Unitary\Cli;

use Closure;
use DateTimeInterface;
use Unitary\Currency\Currency;
use Unitary\Currency\ExchangeRate;
use Unitary\Currency\ExchangeRateLookup;
use Unitary\Currency\ExchangeRateProvider;
use Unitary\Currency\HistoricalExchangeRateProvider;

/**
 * Remembers the last rate used, so --json can report where a conversion's rate came from.
 *
 * The provider can be given as a factory, so it's only built (and a bad
 * --rates or UNITARY_EXCHANGE_RATES only reported) when a rate is needed.
 *
 * @internal
 */
final class RecordingExchangeRates implements HistoricalExchangeRateProvider
{
    public ?ExchangeRate $last = null;

    /** @var (Closure(): ExchangeRateProvider)|null */
    private ?Closure $factory;

    private ?ExchangeRateProvider $provider;

    /**
     * @param  ExchangeRateProvider|(Closure(): ExchangeRateProvider)  $provider
     */
    public function __construct(ExchangeRateProvider|Closure $provider)
    {
        $this->provider = $provider instanceof Closure ? null : $provider;
        $this->factory = $provider instanceof Closure ? $provider : null;
    }

    public function provider(): ExchangeRateProvider
    {
        if ($this->provider === null) {
            assert($this->factory !== null);
            $this->provider = ($this->factory)();
        }

        return $this->provider;
    }

    public function rate(Currency $from, Currency $to): ExchangeRate
    {
        return $this->last = $this->provider()->rate($from, $to);
    }

    public function rateAt(Currency $from, Currency $to, DateTimeInterface $date): ExchangeRate
    {
        return $this->last = ExchangeRateLookup::find($this->provider(), $from, $to, $date);
    }
}
