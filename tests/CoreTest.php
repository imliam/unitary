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
