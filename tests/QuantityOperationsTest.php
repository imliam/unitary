<?php

declare(strict_types=1);

use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Unitary\Currency\Providers\FixedExchangeRates;
use Unitary\Exceptions\ArithmeticException;
use Unitary\Exceptions\IncompatibleUnitsException;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\UnknownUnitException;
use Unitary\Laravel\Macros;
use Unitary\Quantity;
use Unitary\Unitary;
use Unitary\Units\Length;

use function Unitary\convert;

afterEach(fn () => Unitary::setConverter(null));

describe('rounding', function () {
    it('rounds to decimal places, keeping the unit', function () {
        $q = Quantity::of('1234.5678', 'm');

        expect($q->round()->toString())->toBe('1235 m')
            ->and($q->round(2)->toString())->toBe('1234.57 m')
            ->and($q->round(-2)->toString())->toBe('1200 m')
            ->and($q->floor(1)->toString())->toBe('1234.5 m')
            ->and($q->ceil(1)->toString())->toBe('1234.6 m')
            ->and($q->round(2)->unit())->toBe(Length::Meter);
    });

    it('floors and ceils towards infinity', function () {
        expect(Quantity::of('-1.5', 'm')->floor()->toString())->toBe('-2 m')
            ->and(Quantity::of('-1.5', 'm')->ceil()->toString())->toBe('-1 m')
            ->and(Quantity::of('1250', 'm')->ceil(-2)->toString())->toBe('1300 m');
    });

    it('takes a rounding mode', function () {
        expect(Quantity::of('2.5', 'm')->round(0, RoundingMode::HalfEven)->toString())->toBe('2 m')
            ->and(Quantity::of('2.5', 'm')->round(0, RoundingMode::HalfUp)->toString())->toBe('3 m')
            ->and(fn () => Quantity::of('2.5', 'm')->round(0, RoundingMode::Unnecessary))->toThrow(ArithmeticException::class);
    });

    it('keeps the converter, uncertainty and significant figures', function () {
        $q = convert('2.50 ± 0.12 kg')->round(1);

        expect($q->value()->isEqualTo('2.5'))->toBeTrue()
            ->and((string) $q->uncertainty())->toBe('3/25')
            ->and($q->significantFigures())->toBe(3);
    });

    it('refuses absurd numbers of decimal places', function () {
        expect(fn () => Quantity::of(1, 'm')->round(1_000_000))->toThrow(ArithmeticException::class)
            ->and(fn () => Quantity::of(1, 'm')->round(-1_000_000))->toThrow(ArithmeticException::class);
    });
});

describe('aggregates', function () {
    it('sums in the first quantity\'s unit', function () {
        expect(Quantity::sum(Quantity::of(1, 'm'), Quantity::of(50, 'cm'))->toString())->toBe('1.5 m')
            ->and(Quantity::sum([Quantity::of(1, 'ft'), Quantity::of(12, 'in')])->toString())->toBe('2 ft')
            ->and(Quantity::sum(new ArrayIterator([Quantity::of(2, 'kg')]))->toString())->toBe('2 kg')
            ->and(Quantity::sum(new Collection([Quantity::of(1, 'km'), Quantity::of(500, 'm')]))->toString())->toBe('1.5 km');
    });

    it('matches the sumQuantities collection macro', function () {
        $items = new Collection([Quantity::of(20, '°C'), Quantity::of(5, '°F'), Quantity::of(1, 'K')]);

        $macro = Macros::sumQuantities($items);

        expect($macro)->not->toBeNull()
            ->and(Quantity::sum($items)->toString())->toBe($macro?->toString());
    });

    it('adds later temperatures as changes, like plus()', function () {
        expect(Quantity::sum(Quantity::of(20, '°C'), Quantity::of(5, '°C'))->toString())->toBe('25 °C')
            ->and(Quantity::sum(Quantity::of(20, '°C'), Quantity::of(9, '°F'))->toString())->toBe('25 °C');
    });

    it('averages, treating temperatures as readings', function () {
        expect(Quantity::average(Quantity::of(1, 'm'), Quantity::of(50, 'cm'))->toString())->toBe('0.75 m')
            ->and(Quantity::average([Quantity::of(20, '°C'), Quantity::of(50, '°F')])->toString())->toBe('15 °C')
            ->and(Quantity::average(Quantity::of(1, 'm'), Quantity::of(1, 'm'), Quantity::of(2, 'm'))->value()->isEqualTo('4/3'))->toBeTrue();
    });

    it('carries uncertainty and significant figures through aggregates', function () {
        $average = Quantity::average(convert('1.0 ± 0.1 m'), convert('2.00 ± 0.30 m'));

        expect($average->toString())->toBe('1.50 ± 0.20 m')
            ->and($average->significantFigures())->toBe(2);
    });

    it('returns the original smallest and largest quantities', function () {
        $metre = Quantity::of(1, 'm');
        $foot = Quantity::of(2, 'ft');
        $inches = Quantity::of(30, 'in');

        expect(Quantity::min($metre, $foot, $inches))->toBe($foot)
            ->and(Quantity::max([$metre, $foot, $inches]))->toBe($metre)
            ->and(Quantity::min(Quantity::of(12, 'in'), $tie = Quantity::of(1, 'ft'))->unit()->symbol())->toBe('in')
            ->and(Quantity::max(Quantity::of(0, '°C'), Quantity::of(40, '°F'))->toString())->toBe('40 °F');
    });

    it('rejects empty input and things that aren\'t quantities', function (Closure $call, string $message) {
        expect($call)->toThrow(InvalidArgumentException::class, $message);
    })->with([
        'no arguments' => [fn () => Quantity::sum(), 'Quantity::sum() needs at least one quantity'],
        'an empty array' => [fn () => Quantity::average([]), 'Quantity::average() needs at least one quantity'],
        'an empty collection' => [fn () => Quantity::max(new Collection()), 'Quantity::max() needs at least one quantity'],
        'numbers' => [fn () => Quantity::min([1, 2]), 'Quantity::min() only takes quantities, not int'],
        'an iterable among quantities' => [fn () => Quantity::sum(Quantity::of(1, 'm'), [Quantity::of(1, 'm')]), 'only takes quantities, not array'],
    ]);

    it('refuses to aggregate different dimensions', function () {
        expect(fn () => Quantity::sum(Quantity::of(1, 'm'), Quantity::of(1, 'kg')))->toThrow(IncompatibleUnitsException::class)
            ->and(fn () => Quantity::max(Quantity::of(1, 'm'), Quantity::of(1, 's')))->toThrow(IncompatibleUnitsException::class);
    });
});

describe('roots', function () {
    it('halves every power in the unit', function (string $input, string $expected) {
        expect(convert($input)->sqrt()->toString())->toBe($expected);
    })->with([
        ['9 m²', '3 m'],
        ['16 m²/s²', '4 m/s'],
        ['25 km²', '5 km'],
        ['4 cm²', '2 cm'],
        ['4 ha', '200 m'],
        ['1 acre', '63.614907234075253346 m'],
        ['2 m²', '1.4142135623730950488 m'],
        ['4 %', '0.2'],
    ]);

    it('takes other roots', function () {
        expect(Quantity::of(27, 'km³')->root(3)->toString())->toBe('3 km')
            ->and(Quantity::of(8, 'L')->root(3)->toString())->toBe('0.2 m')
            ->and(Quantity::of(-8, 'm³')->root(3)->toString())->toBe('-2 m')
            ->and(Quantity::of(16, 'm⁴')->root(4)->toString())->toBe('2 m')
            ->and(Quantity::of(5, 'm')->root(1)->toString())->toBe('5 m');
    });

    it('roots currencies squared', function () {
        expect(Quantity::of(4, 'USD')->multipliedBy(Quantity::of(9, 'USD'))->sqrt()->toString())->toBe('6 USD');
    });

    it('is exact for perfect powers', function () {
        expect((string) Quantity::of('9/4', 'm²')->sqrt()->value())->toBe('3/2')
            ->and((string) Quantity::of('8/27', 'm³')->root(3)->value())->toBe('2/3')
            ->and((string) Quantity::of('1e-30', 'm²')->sqrt()->value())->toBe('1/1000000000000000');
    });

    it('rounds irrational roots to the default precision', function () {
        expect((string) Quantity::of(2, 'm²')->sqrt()->toDecimal())->toBe('1.4142135623730950488')
            ->and((string) Quantity::of('2e40', 'm²')->sqrt()->toDecimal())->toBe('141421356237309504880')
            ->and((string) Quantity::of('2e-41', 'm²')->sqrt()->toDecimal())->toBe('0.0000000000000000000044721359549995793928')
            ->and((string) Quantity::of(10, 'm³')->root(3)->toDecimal())->toBe('2.1544346900318837218');
    });

    it('propagates uncertainty', function () {
        // δ√a = δa / (2√a): √(4.0 ± 0.4) = 2.0 ± 0.1.
        expect(convert('4.0 ± 0.4 m²')->sqrt()->toString())->toBe('2.00 ± 0.10 m')
            ->and(convert('27 ± 2.7 m³')->root(3)->toString())->toBe('3.00 ± 0.10 m')
            ->and(convert('0 ± 4 m²')->sqrt()->toString())->toBe('0.0 ± 2.0 m');
    });

    it('throws when no unit has the root', function (string $input, int $n, string $message) {
        expect(fn () => convert($input)->root($n))->toThrow(IncompatibleUnitsException::class, $message);
    })->with([
        ['4 m', 2, 'Cannot take the square root of m (length): no unit squared gives m'],
        ['4 °C', 2, 'Cannot take the square root of °C (temperature): no unit squared gives °C'],
        ['4 L', 2, 'Cannot take the square root of L (volume)'],
        ['4 m²', 4, 'Cannot take the 4th root of m² (area): no unit to the power 4 gives m²'],
        ['4 USD', 2, 'Cannot take the square root of USD (currency)'],
        ['4 dB', 2, 'Cannot take the square root of dB'],
    ]);

    it('has no real even root of a negative number', function () {
        expect(fn () => Quantity::of(-4, 'm²')->sqrt())->toThrow(ArithmeticException::class, 'The square root of a negative number has no real answer');
    });

    it('needs a root of at least 1', function () {
        expect(fn () => Quantity::of(4, 'm²')->root(0))->toThrow(InvalidArgumentException::class)
            ->and(fn () => Quantity::of(2, '1')->root(100_000))->toThrow(ArithmeticException::class);
    });
});

describe('comparisons', function () {
    it('compares within a tolerance', function () {
        $metre = Quantity::of(1, 'm');

        expect($metre->isEqualTo(Quantity::of('100.4', 'cm'), Quantity::of(5, 'mm')))->toBeTrue()
            ->and($metre->isEqualTo(Quantity::of('100.6', 'cm'), Quantity::of(5, 'mm')))->toBeFalse()
            ->and($metre->isEqualTo(Quantity::of('100.5', 'cm'), '0.005'))->toBeTrue()
            ->and($metre->isEqualTo('1.01', '0.005'))->toBeFalse()
            ->and($metre->isEqualTo(Quantity::of(1, 'm'), 0))->toBeTrue();
    });

    it('reads a temperature tolerance as a change', function () {
        expect(Quantity::of(20, '°C')->isEqualTo(Quantity::of('68.9', '°F'), Quantity::of(1, '°F')))->toBeTrue()
            ->and(Quantity::of(20, '°C')->isEqualTo(Quantity::of('69.1', '°F'), Quantity::of(1, '°F')))->toBeFalse();
    });

    it('rejects a negative tolerance', function () {
        expect(fn () => Quantity::of(1, 'm')->isEqualTo(Quantity::of(1, 'm'), -1))->toThrow(InvalidArgumentException::class);
    });

    it('checks whether a quantity is between two others', function () {
        $q = Quantity::of(5, 'm');

        expect($q->isBetween(Quantity::of(1, 'm'), Quantity::of(5, 'm')))->toBeTrue()
            ->and($q->isBetween(Quantity::of(1, 'm'), Quantity::of(5, 'm'), inclusive: false))->toBeFalse()
            ->and($q->isBetween(Quantity::of(10, 'ft'), Quantity::of(20, 'ft')))->toBeTrue()
            ->and($q->isBetween(1, 4))->toBeFalse()
            ->and(fn () => $q->isBetween(Quantity::of(1, 's'), Quantity::of(2, 's')))->toThrow(IncompatibleUnitsException::class);
    });
});

describe('canConvertTo', function () {
    it('says whether a conversion would work', function (string $from, string $to, bool $expected) {
        expect(convert($from)->canConvertTo($to))->toBe($expected);
    })->with([
        ['5 m', 'ft', true],
        ['5 m', 'kg', false],
        ['5 m', 'florbs', false],
        ['5 h', 'm', true],
        ['5 km/h', 'm/s', true],
        ['5 Δ°C', '°F', true],
        ['5 GBP', 'GBP', true],
        ['5 GBP', 'USD', false],
        ['5 USD/h', 'USD/min', true],
        ['5 USD/h', 'EUR/min', false],
    ]);

    it('allows other currencies once exchange rates are set up, without fetching them', function () {
        Unitary::useExchangeRates(new FixedExchangeRates('USD', ['GBP' => '0.8']));

        expect(convert('5 GBP')->canConvertTo('USD'))->toBeTrue()
            ->and(convert('5 GBP')->canConvertTo(Length::Meter))->toBeFalse();
    });
});

describe('JSON', function () {
    it('round-trips through JSON', function (string $input) {
        $quantity = convert($input);
        $restored = Quantity::fromJson(json_encode($quantity, JSON_THROW_ON_ERROR));

        expect($restored->value()->isEqualTo($quantity->value()))->toBeTrue()
            ->and($restored->unit()->symbol())->toBe($quantity->unit()->symbol())
            ->and($restored->dimension())->toBe($quantity->dimension())
            ->and($restored->uncertainty()?->isEqualTo($quantity->uncertainty() ?? 0) ?? $quantity->uncertainty() === null)->toBeTrue();
    })->with([
        '5 kg',
        '80 km/h',
        '20 USD/h',
        '£23',
        '3 EUR/kWh',
        '5 Δ°C',
        '-40 °C',
        '50%',
        '12 GiB',
        '1.5 ± 0.1 m in ft',
        '1 mi in nm',
        '1e-25 m',
    ]);

    it('round-trips compound and dimensionless units', function () {
        $product = Quantity::of(3, 'm')->multipliedBy(Quantity::of(2, 'kg'));
        $ratio = Quantity::of(2, 'm')->dividedBy(Quantity::of(1, 'm'));

        expect(Quantity::fromJson(json_encode($product, JSON_THROW_ON_ERROR))->toString())->toBe('6 m⋅kg')
            ->and(Quantity::fromJson(json_encode($ratio, JSON_THROW_ON_ERROR))->toString())->toBe('2');
    });

    it('adds the exact fraction only when the value does not terminate', function () {
        $third = Quantity::of(1, 'm')->dividedBy(3);

        expect($third->jsonSerialize())->toBe([
            'value' => '0.33333333333333333333',
            'unit' => 'm',
            'unitName' => 'meter',
            'dimension' => 'length',
            'fraction' => '1/3',
        ])
            ->and(Quantity::of('0.5', 'm')->jsonSerialize())->not->toHaveKey('fraction')
            ->and((string) Quantity::fromJson($third->jsonSerialize())->value())->toBe('1/3');
    });

    it('reads hand-written JSON', function () {
        expect(Quantity::fromJson('{"value": 5, "unit": "km"}')->toString())->toBe('5 km')
            ->and(Quantity::fromJson(['value' => '1.5', 'unit' => 'm', 'uncertainty' => '0.1'])->toString())->toBe('1.50 ± 0.10 m')
            ->and(Quantity::fromJson(['value' => '2', 'unit' => 'm', 'dimension' => 'time'])->unit()->symbol())->toBe('min');
    });

    it('rejects JSON that is not a quantity', function (string|array $json) {
        expect(fn () => Quantity::fromJson($json))->toThrow(InvalidArgumentException::class);
    })->with([
        'invalid JSON' => ['{'],
        'a scalar' => ['5'],
        'no value' => [['unit' => 'm']],
        'no unit' => [['value' => '5']],
        'a non-numeric value' => [['value' => [], 'unit' => 'm']],
    ]);

    it('rejects unknown units', function () {
        expect(fn () => Quantity::fromJson(['value' => '5', 'unit' => 'florbs']))->toThrow(UnknownUnitException::class);
    });
});
