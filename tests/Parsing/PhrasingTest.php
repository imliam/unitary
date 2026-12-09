<?php

declare(strict_types=1);

use Unitary\Currency\Providers\FixedExchangeRates;
use Unitary\Exceptions\ParseException;
use Unitary\Exceptions\IncompatibleUnitsException;
use Unitary\Parsing\Phrasing;
use Unitary\Unitary;

use function Unitary\convert;

beforeEach(fn () => Unitary::useExchangeRates(new FixedExchangeRates('USD', ['GBP' => '0.8'])));
afterEach(fn () => Unitary::setConverter(null));

it('reads conversions asked as questions', function (string $input, string $expected) {
    expect(convert($input)->toString())->toBe($expected);
})->with([
    ['how many cm in 5 ft', '152.4 cm'],
    ['How many cm in 5 ft?', '152.4 cm'],
    ['how many feet is 2 m', '6.5616797900262467192 ft'],
    ['how many feet are in a mile', '5280 ft'],
    ['how many seconds are there in a day?', '86400 s'],
    ['how many cups make a gallon', '16 cup'],
    ['how many in in a foot', '12 in'],
    ['how many m in 2 h', '120 min'],
    ['what is 5 kg in lb', '11.023113109243879036 lb'],
    ["what's 5 kg in lb?", '11.023113109243879036 lb'],
    ['What’s 5 kg in lb?', '11.023113109243879036 lb'],
    ['how much is £20 in dollars', '25 USD'],
    ['how far is 10 km in miles', '6.2137119223733396962 mi'],
    ['how long is 90 min in hours', '1.5 h'],
    ['convert 5 kg to lb', '11.023113109243879036 lb'],
    ['please convert 5 kg to lb', '11.023113109243879036 lb'],
    ['5 kg in lb please', '11.023113109243879036 lb'],
    ['5 kg in lb, thanks', '11.023113109243879036 lb'],
    ['5 kg is how many lb', '11.023113109243879036 lb'],
    ['2 m equals how many feet', '6.5616797900262467192 ft'],
    ['1 mile = how many km', '1.609344 km'],
    ['5 kg in lb = ?', '11.023113109243879036 lb'],
    ['5 kg in lb?', '11.023113109243879036 lb'],
    ['what is 20% of 50', '10'],
]);

it('reads other kinds of value asked as questions', function () {
    expect((string) convert('what is #ff0000 in hsl'))->toBe('hsl(0 100% 50%)')
        ->and((string) convert('what is £100 in 1970 in today\'s money?'))->toBe((string) convert('£100 in 1970 in today\'s money'));
});

it('reads multiplication written in words', function (string $input, string $expected) {
    expect(convert($input)->toString())->toBe($expected);
})->with([
    ['60 W for 3 h in kWh', '0.18 kWh'],
    ['$120/hr for 42 hours', '5040 USD'],
    ['10 kg multiplied by 2', '20 kg'],
    ['10 kg divided by 2', '5 kg'],
    ['twice 5 kg', '10 kg'],
    ['double $40', '80 USD'],
    ['triple (2 m + 1 m)', '9 m'],
    ['quadruple 3 m', '12 m'],
]);

it('works out travel times', function (string $input, string $expected) {
    expect(convert($input)->toString())->toBe($expected);
})->with([
    ['how long to drive 100 km at 50 km/h', '2 h'],
    ['how long does it take to walk 5 km at 4 km/h in minutes', '75 min'],
    ['How long will it take me to cycle 30 km at 20 km/h?', '1.5 h'],
]);

it('only treats "for" as multiplication over a duration', function () {
    expect(fn () => convert('3 coffees for $12'))->toThrow(ParseException::class)
        ->and(fn () => convert('5 kg for 3 m'))->toThrow(ParseException::class)
        ->and((string) Unitary::evaluate('$1200 for rent'))->toBe('1200 USD')
        ->and((string) Unitary::evaluate('rent for march $1200'))->toBe('1200 USD');
});

it('reads questions on calculator sheets, including variables', function () {
    $calculator = Unitary::calculator();
    $calculator->evaluate('load = 5 kg');
    $calculator->evaluate('shift = 3 h');

    expect((string) $calculator->evaluate('load is how many lb'))->toBe('11.023113109243879036 lb')
        ->and((string) $calculator->evaluate('how many lb is load?'))->toBe('11.023113109243879036 lb')
        ->and((string) $calculator->evaluate('60 W for shift'))->toBe('180 Wh');
});

it('understands questions', function () {
    expect(Unitary::understands('how many cm in 5 ft?'))->toBeTrue()
        ->and(Unitary::understands('what is 5 kg in lb'))->toBeTrue()
        ->and(Unitary::understands('how many metres are in 5 kg'))->toBeFalse()
        ->and(Unitary::understands('what is love'))->toBeFalse()
        ->and(Unitary::understands('how many florbs in 5 ft'))->toBeFalse();
});

it('leaves text that is not a question alone', function (string $input) {
    expect(Phrasing::normalize($input))->toBe($input);
})->with([
    '5 ft 11 in to cm',
    '50 is what % of 200',
    '6 is 5% of what',
    'double room',
    'twice a day',
    'what',
    'how many',
    '?',
]);

it('still rejects questions it cannot answer', function () {
    expect(fn () => convert('how many kg in 5 m'))->toThrow(IncompatibleUnitsException::class)
        ->and(fn () => convert('what is a florb'))->toThrow(ParseException::class);
});
