<?php

declare(strict_types=1);

use Unitary\Converter;
use Unitary\Exceptions\ArithmeticException;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Quantity;
use Unitary\Tests\Fixtures\AncientLength;
use Unitary\Unitary;
use Unitary\UnitRegistry;

use function Unitary\convert;

it('throws a Unitary exception when dividing by zero', function (Closure $calculation) {
    expect($calculation)->toThrow(ArithmeticException::class, 'Division by zero');
})->with([
    'by a number' => [fn () => convert('10 m')->dividedBy(0)],
    'by a quantity' => [fn () => convert('10 m')->dividedBy(convert('0 s'))],
    'a negative power of zero' => [fn () => convert('0 m')->power(-1)],
    'a reciprocal unit of zero' => [fn () => convert('0 L/100km')->to('mpg')],
]);

it('throws Unitary exceptions for bad arguments', function () {
    expect(fn () => convert('1 m')->withSignificantFigures(0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => convert('1 m')->breakdown('°C'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => convert('20 °C')->breakdown())->toThrow(InvalidArgumentException::class);
});

it('takes the wider side of the uncertainty through a non-linear conversion', function () {
    // 9 to 11 L/100km is 26.13 to 21.38 mpg around 23.52: the upper side is wider.
    expect(convert('10 ± 1 L/100km')->to('mpg')->toString())->toBe('23.5 ± 2.6 mpg');
});

it('leaves zero in its own unit when humanizing', function () {
    expect(convert('0 m')->humanize()->toString())->toBe('0 m')
        ->and(convert('0 W')->humanize()->toString())->toBe('0 W');
});

it('humanizes within a prefixed unit family', function (string $input, string $expected) {
    expect(convert($input)->humanize()->toString())->toBe($expected);
})->with([
    ['1 kWh', '1 kWh'],
    ['12345 Wh', '12.345 kWh'],
    ['0.5 kWh', '500 Wh'],
    ['1500 kW', '1.5 MW'],
    ['12345 W', '12.345 kW'],
]);

it('places the currency symbol where the locale does', function () {
    expect(Quantity::of(-1234.5, 'GBP')->format(locale: 'de'))->toBe("-1.234,50\u{00A0}£")
        ->and(Quantity::of(-1234.5, 'GBP')->format(locale: 'en'))->toBe('-£1,234.50')
        ->and(Quantity::of(1234, 'JPY')->format(locale: 'de'))->toBe("1.234\u{00A0}¥")
        ->and(Quantity::of(-5, 'GBP')->format())->toBe('-£5.00');
})->skip(! class_exists(NumberFormatter::class), 'needs ext-intl');

it('throws a Unitary exception for an invalid formatting locale', function () {
    expect(fn () => Quantity::of(5, 'm')->format(locale: 'not a locale at all'))->toThrow(InvalidArgumentException::class);
})->skip(! class_exists(NumberFormatter::class), 'needs ext-intl');

it('finds custom units from the quantity\'s own converter', function () {
    $converter = new Converter((new UnitRegistry())->register(...AncientLength::cases()));
    $quantity = $converter->convert('2 m');

    expect($quantity->breakdown('cubit', 'span')->toString(2))->toBe('4 cubit 0.75 span')
        ->and($quantity->breakdown('cubit', 'span')->parts()[0]->converter())->toBe($converter)
        ->and($converter->convert('3 cubits')->breakdown('cubit', 'span')->toString())->toBe('3 cubit');
});

it('registers custom units on the default converter', function () {
    // A fresh registry stands in for the default one, so other tests don't see cubits.
    Unitary::setConverter(new Converter(new UnitRegistry()));

    try {
        Unitary::converter()->units()->register(...AncientLength::cases());

        expect(convert('3 cubits to m')->toString())->toBe('1.3716 m');
    } finally {
        Unitary::setConverter(null);
    }
});

it('registers units through Unitary::register and forgets them on reset', function () {
    Unitary::reset();

    try {
        Unitary::register(...AncientLength::cases());

        expect(convert('3 cubits to m')->toString())->toBe('1.3716 m')
            ->and(UnitRegistry::default()->tryResolve('cubit'))->toBe(AncientLength::Cubit);
    } finally {
        Unitary::reset();
    }

    expect(Unitary::understands('3 cubits'))->toBeFalse()
        ->and(UnitRegistry::default()->tryResolve('cubit'))->toBeNull()
        ->and(Unitary::converter()->units())->toBe(UnitRegistry::default());
});

it('forgets the exchange rate provider on reset', function () {
    Unitary::useExchangeRates(new \Unitary\Currency\Providers\FixedExchangeRates('USD', ['GBP' => '0.8']));
    Unitary::reset();

    expect(Unitary::converter()->exchangeRates())->toBeNull();
});

it('has quantity and try_convert functions', function () {
    expect(\Unitary\quantity(5, 'kg')->toString())->toBe('5 kg')
        ->and(\Unitary\quantity('5 ft 11 in')->toString())->toBe('71 in')
        ->and(\Unitary\try_convert('5 km in m')?->toString())->toBe('5000 m')
        ->and(\Unitary\try_convert('5 florbs'))->toBeNull()
        ->and(\Unitary\try_convert(5, 'florbs'))->toBeNull();
});

it('reads quantity strings in arithmetic and comparisons', function () {
    expect(convert('1 m')->plus('50 cm')->toString())->toBe('1.5 m')
        ->and(convert('2 h')->plus('30 m')->toString())->toBe('2.5 h')
        ->and(convert('30 °C')->minus('10 °C')->toString())->toBe('20 Δ°C')
        ->and(convert('3 m')->multipliedBy('2 m')->toString())->toBe('6 m²')
        ->and(convert('5 m')->isBetween('1 m', '10 m'))->toBeTrue()
        ->and(convert('1 mi')->isGreaterThan('1 km'))->toBeTrue()
        ->and(convert('10 m')->isEqualTo('1000.4 cm', tolerance: '1 cm'))->toBeTrue()
        ->and(convert('1 m')->plus('2')->toString())->toBe('3 m');
});

it('refuses a quantity string of another dimension', function () {
    convert('1 m')->plus('5 kg');
})->throws(\Unitary\Exceptions\IncompatibleUnitsException::class);

it('has Carbon-style short names for comparisons', function () {
    $q = convert('1 m');

    expect($q->eq('100 cm'))->toBeTrue()
        ->and($q->eq('100.4 cm', tolerance: '5 mm'))->toBeTrue()
        ->and($q->ne('1 ft'))->toBeTrue()
        ->and($q->isNotEqualTo('100 cm'))->toBeFalse()
        ->and($q->gt('90 cm'))->toBeTrue()
        ->and($q->gte('100 cm'))->toBeTrue()
        ->and($q->lt('1 yd'))->toBeFalse()
        ->and($q->lte('1 m'))->toBeTrue();
});

it('writes JSON that fromJson reads back exactly', function () {
    $q = Quantity::of('1/3', 'km/h');

    expect($q->toJson())->toBe(json_encode($q))
        ->and(Quantity::fromJson($q->toJson())->eq($q))->toBeTrue()
        ->and($q->toJson(JSON_PRETTY_PRINT))->toContain("\n    \"unit\"");
});

it('takes quantities and nested calls in calculator functions', function (string $expression, string $expected) {
    expect((string) Unitary::evaluate($expression))->toBe($expected);
})->with([
    ['sqrt(81)', '9'],
    ['sqrt(max(81, 101 - 1))', '10'],
    ['round(2.567, 2)', '2.57'],
    ['floor(2.5 m)', '2 m'],
    ['max(1 ft, 20 cm) in cm', '30.48 cm'],
    ['sqrt(16 m²)', '4 m'],
    ['sqrt(1 ha) in m', '100 m'],
]);

it('refuses the square root of a unit with no root in the calculator', function () {
    expect(Unitary::tryConvert('sqrt(4 m)'))->toBeNull();
});
