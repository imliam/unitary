<?php

declare(strict_types=1);

use Unitary\Cli\Suggestions;
use Unitary\Exceptions\ArithmeticException;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\ParseException;
use Unitary\Exceptions\UnitaryException;
use Unitary\Exceptions\UnknownUnitException;
use Unitary\Parsing\NumberParser;
use Unitary\Quantity;
use Unitary\Time\ZonedTime;
use Unitary\Unitary;
use Unitary\UnitRegistry;
use Unitary\Units\Length;
use Unitary\Units\Volume;

use function Unitary\convert;

afterEach(fn () => Unitary::setConverter(null));

it('caps exponents instead of running out of memory', function (string $input) {
    expect(Unitary::tryConvert($input))->toBeNull()
        ->and(Unitary::understands($input))->toBeFalse()
        ->and(fn () => convert($input))->toThrow(ParseException::class, 'exponent is larger than 1000');
})->with(['1e999999999 m', '1e99999999 m in ft', '1e9999999999999999999 m', '1e1001 m', '1e-1001 m']);

it('still reads exponents up to the cap', function () {
    expect(NumberParser::MAX_EXPONENT)->toBe(1000)
        ->and((string) Quantity::parse('1e1000 m')->value())->toBe('1'.str_repeat('0', 1000))
        ->and(NumberParser::tryParse('1e-1000'))->not->toBeNull();
});

it('refuses powers too large to work with', function (string $expression) {
    $started = hrtime(true);

    expect(fn () => Unitary::evaluate($expression))->toThrow(ArithmeticException::class, 'too large')
        ->and(Unitary::tryConvert($expression))->toBeNull()
        ->and(Unitary::understands($expression))->toBeFalse()
        ->and((hrtime(true) - $started) / 1e9)->toBeLessThan(2.0);
})->with(['9^9^9', '2^10000000', '2^99999999999999999999', '2^-10000000', '(5 m)^1001', 'round(1.5, 99999999999999999999)', 'round(1/3, 1001)']);

it('still raises 0, 1 and -1 to any power', function (string $expression, string $expected) {
    expect((string) Unitary::evaluate($expression))->toBe($expected);
})->with([
    ['1^99999999999999999999', '1'],
    ['(-1)^100000000000000000000', '1'],
    ['(-1)^99999999999999999999', '-1'],
    ['0^99999999999999999999', '0'],
    ['2^100', '1267650600228229401496703205376'],
]);

it('takes roots without hanging', function (string $expression, string $expected) {
    expect((string) Unitary::evaluate($expression))->toBe($expected);
})->with([
    ['sqrt(0)', '0'],
    ['sqrt(16)', '4'],
    ['0^0.5', '0'],
    ['(-8)^(1/3)', '-2'],
    ['(-8)^(2/3)', '4'],
]);

it('throws for roots and logarithms with no real answer', function (string $expression) {
    expect(fn () => Unitary::evaluate($expression))->toThrow(ArithmeticException::class)
        ->and(Unitary::tryConvert($expression))->toBeNull()
        ->and(Unitary::understands($expression))->toBeFalse();
})->with(['sqrt(-4)', '(-1)^0.5', '(-4)^(1/2)', '0^-1', '0^-0.5']);

it('turns division by zero into a Unitary exception', function (string $expression) {
    expect(fn () => Unitary::evaluate($expression))->toThrow(ArithmeticException::class, 'Division by zero')
        ->and(Unitary::tryConvert($expression))->toBeNull()
        ->and(Unitary::understands($expression))->toBeFalse()
        ->and(Unitary::understands($expression, allowLabels: true))->toBeFalse();
})->with(['5 m / 0', '1 m / 0 s', '50 is what % of 0', '6 is 0% of what', '100% off what is 6', '0^-1']);

it('never throws anything but Unitary exceptions for hostile input', function (string $input) {
    try {
        Unitary::convert($input);
    } catch (Throwable $e) {
        expect($e)->toBeInstanceOf(UnitaryException::class);
    }

    expect(Unitary::understands($input))->toBeBool();
})->with(['5 m / 0', '1e9999999999999999999 m', 'sqrt(-4)', '2^99999999999999999999', '5 m/', '--5', '1/0 m', '9^9^9', 'ln(0)']);

it('applies each part its own sign', function (string $input, string $expected) {
    expect((string) Quantity::parse($input))->toBe($expected)
        ->and((string) convert($input))->toBe($expected);
})->with([
    ['5 ft, -3 in', '57 in'],
    ['5 ft + -3 in', '57 in'],
    ['5 ft -3 in', '57 in'],
    ['5 ft - 3 in', '57 in'],
    ['-5 ft 6 in', '-66 in'],
    ['-5 ft + 3 in', '-57 in'],
    ['5 ft - -3 in', '63 in'],
    ['--5 m', '5 m'],
    ['- -5 m', '5 m'],
]);

it('reads a plain apostrophe as the Swiss grouping separator', function () {
    expect((string) Quantity::parse("1'234.5 m", 'de-CH'))->toBe('1234.5 m')
        ->and((string) Quantity::parse('1’234.5 m', 'de-CH'))->toBe('1234.5 m')
        ->and((string) Quantity::parse("5' 10\""))->toBe('70 in');
})->skip(! class_exists(NumberFormatter::class), 'needs ext-intl');

it('throws a Unitary exception for a locale ICU does not know', function () {
    expect(fn () => Quantity::parse('5 m', 'xx'))->toThrow(InvalidArgumentException::class, 'Unknown locale "xx"');
})->skip(! class_exists(NumberFormatter::class), 'needs ext-intl');

it('keeps the real error for sheet keywords', function () {
    $sheet = Unitary::calculator();
    $sheet->evaluate('rate = $120/hr');
    $sheet->evaluate('42 hr × rate');
    $rows = $sheet->evaluateSheet("10 m\n20 m\nsum");

    expect($rows[2]['error'])->toStartWith('Cannot convert')
        ->and(Unitary::calculator()->evaluateSheet('sum')[0]['error'])->toContain('there is nothing to sum');
});

it('runs the README sheet example as written', function () {
    $sheet = Unitary::calculator();

    expect((string) $sheet->evaluateSheet("10 m\n20 m\nsum")[2]['result'])->toBe('30 m');

    $sheet->evaluate('rate = $120/hr');
    $sheet->evaluate('42 hr × rate');

    expect((string) $sheet->evaluateSheet("\n10 m\n20 m\nsum")[3]['result'])->toBe('30 m');
});

it('rejects garbage after a number', function (string $input) {
    expect(Unitary::tryConvert($input))->toBeNull()
        ->and(fn () => Quantity::parse($input))->toThrow(ParseException::class);
})->with(['5 m/', '5 m//s', '5e m', '5E m', '5e+ m', '5 °C °F', '5 dB dB']);

it('still reads units that start with e and per-unit rates', function (string $input, string $expected) {
    expect((string) convert($input))->toBe($expected);
})->with([
    ['5eV', '5 eV'],
    ['5 /week', '5 1/wk'],
    ['5 °C/min', '5 °C/min'],
]);

it('reads am and pm as times of day, not lengths', function (string $input) {
    expect(fn () => Quantity::parse($input))->toThrow(ParseException::class, 'time of day')
        ->and(convert($input))->toBeInstanceOf(ZonedTime::class);
})->with(['9 am', '5pm', '9 AM', '5 p.m.']);

it('creates quantities from NAN and INF without PHP warnings', function (float $value, string $text) {
    set_error_handler(fn (int $level, string $message) => throw new ErrorException($message, 0, $level));

    try {
        expect(fn () => Quantity::of($value, 'm'))->toThrow(ParseException::class, sprintf('"%s"', $text));
    } finally {
        restore_error_handler();
    }
})->with([[NAN, 'NAN'], [INF, 'INF'], [-INF, '-INF']]);

it('says why input that starts with a number is not a quantity', function () {
    expect(fn () => convert('5 kilometrs'))
        ->toThrow(ParseException::class, 'Unable to parse "5 kilometrs" as a quantity: unknown unit "kilometrs" (did you mean "kilometers"?)')
        ->and(fn () => convert('5 kilometrs to mi'))
        ->toThrow(ParseException::class, 'unknown unit "kilometrs"')
        ->and(fn () => convert('asdf'))
        ->toThrow(ParseException::class, 'as a quantity, color, time, coordinate or scale');
});

it('throws an unknown unit exception for an unknown target', function () {
    expect(fn () => convert('5 kg to florbs'))->toThrow(UnknownUnitException::class, 'Unknown unit "florbs"')
        ->and(fn () => convert('5 km to kilometrs'))->toThrow(UnknownUnitException::class);

    try {
        convert('5 km to kilometrs');
    } catch (UnknownUnitException $e) {
        expect($e->getMessage())->toStartWith('Unknown unit "kilometrs". Did you mean "kilometers"');
    }
});

it('suggests close matches for unknown units', function () {
    $registry = new UnitRegistry();

    expect($registry->suggestions('kilometrs'))->toContain('kilometers')
        ->and($registry->suggestions('florbsxyzzy'))->toBe([]);

    try {
        $registry->resolve('kilometrs');
    } catch (UnknownUnitException $e) {
        expect($e->getMessage())->toStartWith('Unknown unit "kilometrs". Did you mean "kilometers"')
            ->and($e->suggestions()[0])->toBe('kilometers');
    }

    expect((new Suggestions($registry))->for('5 kilometrs'))->toBe(['kilometrs' => $registry->suggestions('kilometrs')]);
});

it('reads ounces as fluid ounces next to a volume', function () {
    expect(convert('5 oz in ml')->unit())->toBe(Volume::Milliliter)
        ->and((string) convert('5 oz in ml'))->toBe('147.8676478125 mL')
        ->and((string) convert('5 oz in g'))->toBe('141.747615625 g')
        ->and(Quantity::of(250, 'ml')->to('oz')->unit())->toBe(Volume::UsFluidOunce)
        ->and(Unitary::unit('oz')->symbol())->toBe('oz');
});

it('forgets remembered lookups when units are registered', function () {
    $registry = new UnitRegistry([]);

    expect($registry->tryResolve('m'))->toBeNull()
        ->and($registry->candidates('m'))->toBe([]);

    $registry->register(Length::Meter);

    expect($registry->tryResolve('m'))->toBe(Length::Meter)
        ->and($registry->candidates('m'))->toBe([Length::Meter])
        ->and($registry->suggestions('metrs'))->toContain('meters');
});

it('reuses the offline converter', function () {
    $converter = Unitary::converter();

    expect($converter->offline())->toBe($converter->offline())
        ->and($converter->offline()->offline())->toBe($converter->offline());
});

it('reads number words in long junk quickly', function () {
    $started = hrtime(true);

    expect(fn () => Quantity::parse(str_repeat('blah ', 3200).'5 m', 'de'))->toThrow(ParseException::class)
        ->and((hrtime(true) - $started) / 1e9)->toBeLessThan(1.0)
        ->and((string) Quantity::parse('5 Fuß und 10 Zoll', 'de'))->toBe('70 in')
        ->and((string) Quantity::parse('deux mille mètres', 'fr'))->toBe('2000 m')
        ->and((string) Quantity::parse('vingt-deux mètres', 'fr'))->toBe('22 m')
        ->and((string) Quantity::parse('五英尺', 'zh'))->toBe('5 ft');
})->skip(! class_exists(NumberFormatter::class), 'needs ext-intl');

it('evaluates a long expression', function () {
    $time = function (int $terms): float {
        $expression = implode(' + ', array_fill(0, $terms, '1'));
        $started = hrtime(true);
        expect((string) Unitary::evaluate($expression))->toBe((string) $terms);

        return (hrtime(true) - $started) / 1e9;
    };

    expect($time(200))->toBeLessThan(1.0);
});

it('reads a leading plus sign', function () {
    expect(Quantity::parse('+5 m')->toString())->toBe('5 m')
        ->and(Quantity::parse('+5 ft 6 in')->toString())->toBe('66 in');
});
