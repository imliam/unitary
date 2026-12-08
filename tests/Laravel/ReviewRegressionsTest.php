<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Unitary\Currency\Providers\BigMacIndex;
use Unitary\Dimension;
use Unitary\Exceptions\ExchangeRateUnavailableException;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\UnitaryException;
use Unitary\Laravel\Casts\Units;
use Unitary\Laravel\ExchangeRatesFactory;
use Unitary\Laravel\InvalidQuantityException;
use Unitary\Laravel\Rules\QuantityRule;
use Unitary\Tests\Laravel\Fixtures\Parcel;
use Unitary\Tests\Laravel\TestCase;

uses(TestCase::class);

it('refuses to sort or filter two-column currency casts and casts without a dimension', function (Closure $query, string $message) {
    Parcel::create(['price' => '£100']);
    Parcel::create(['price' => '¥5000']);

    expect($query)->toThrow(InvalidQuantityException::class, $message);
})->with([
    'order by currency' => [fn () => Parcel::query()->orderByQuantity('price')->get(), 'currencies are stored as raw amounts'],
    'filter by currency' => [fn () => Parcel::query()->whereQuantity('price', '>', '$105')->get(), 'The price attribute'],
    'between currencies' => [fn () => Parcel::query()->whereQuantityBetween('price', '$1', '$2')->get(), 'compared or sorted'],
    'no dimension' => [fn () => Parcel::query()->whereQuantity('charge', '>', '1 kg')->get(), 'has no dimension'],
]);

it('accepts limits with thousands separators in string rules', function () {
    expect(Validator::make(['w' => '999 kg'], ['w' => 'quantity:mass,max:1,000 kg'])->errors()->first())->toBe('')
        ->and(Validator::make(['w' => '1001 kg'], ['w' => 'quantity:mass,max:1,000 kg'])->errors()->first())->toBe('The w must not be greater than 1000 kg.')
        ->and(Validator::make(['w' => '999 g'], ['w' => 'quantity:mass,min:1,000 g,max:1,000,000 kg'])->errors()->first())->toBe('The w must be at least 1000 g.');
});

it('refuses limits of another dimension when the rule is built', function () {
    expect(fn () => QuantityRule::of(Dimension::Mass)->max('30 cm'))->toThrow(InvalidArgumentException::class, 'expects a mass')
        ->and(fn () => QuantityRule::of()->min('1 kg')->max('30 cm'))->toThrow(InvalidArgumentException::class, 'expects a mass')
        ->and(fn () => QuantityRule::fromParameters(['mass', 'max:30 cm']))->toThrow(InvalidArgumentException::class);
});

it('reports input of another dimension than the limits of a rule without one', function () {
    expect(Validator::make(['w' => '5 m'], ['w' => QuantityRule::of()->max('30 kg')])->errors()->first())->toBe('The w must be a valid mass.');
});

it('does not disguise exchange rate failures as dimension errors', function () {
    // The test app's fixed rates cover USD, GBP and EUR, not JPY.
    Validator::make(['price' => '¥500'], ['price' => QuantityRule::of(Dimension::Currency)->max('$100')])->errors();
})->throws(ExchangeRateUnavailableException::class);

it('throws Unitary exceptions for bad configuration', function (Closure $call) {
    try {
        $call();
        $this->fail('Expected an exception');
    } catch (Throwable $e) {
        expect($e)->toBeInstanceOf(UnitaryException::class);
    }
})->with([
    'unknown dimension' => [fn () => Units::dimension('florbs')],
    'unknown provider' => [fn () => app(ExchangeRatesFactory::class)->make(['provider' => 'florbs'])],
    'bad timeout' => [fn () => app(ExchangeRatesFactory::class)->make(['provider' => 'ecb', 'timeout' => 'soon'])],
    'not an operator' => [fn () => Parcel::query()->whereQuantity('weight', 5, '1 kg')],
    'not a quantity cast' => [fn () => Parcel::query()->orderByQuantity('id')],
]);

it('builds the Big Mac index from config', function () {
    expect(app(ExchangeRatesFactory::class)->make(['provider' => 'bigmac', 'timeout' => 5]))->toBeInstanceOf(BigMacIndex::class);
});

it('makes no network requests by default', function () {
    $config = require dirname(__DIR__, 2).'/config/unitary.php';

    expect($config['exchange_rates']['provider'])->toBeNull()
        ->and(app(ExchangeRatesFactory::class)->make($config['exchange_rates']))->toBeNull()
        ->and(app(ExchangeRatesFactory::class)->make(['provider' => 'none']))->toBeNull();
});
