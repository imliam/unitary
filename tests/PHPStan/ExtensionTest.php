<?php

declare(strict_types=1);

/**
 * Runs PHPStan with the extension over tests/PHPStan/data and checks every
 * inferred type and reported error, line by line.
 */
function analyse(): array
{
    static $lines = null;

    if ($lines !== null) {
        return $lines;
    }

    $root = dirname(__DIR__, 2);
    $command = sprintf(
        '%s analyse -c %s --no-progress --error-format=json --memory-limit=2G 2>/dev/null',
        escapeshellarg($root.'/vendor/bin/phpstan'),
        escapeshellarg(__DIR__.'/phpstan.neon'),
    );

    $output = json_decode((string) shell_exec($command), true);
    $lines = [];

    foreach ($output['files'] ?? [] as $messages) {
        foreach ($messages['messages'] as $message) {
            $lines[$message['line']][] = $message['message'];
        }
    }

    // Internal errors (an extension crashing) aren't tied to a line.
    foreach ($output['errors'] ?? [] as $error) {
        $lines[0][] = $error;
    }

    return $lines;
}

it('infers precise types from literals and unit maths', function (int $line, string $type) {
    expect(analyse()[$line] ?? [])->toContain("Dumped type: {$type}");
})->with([
    [13, 'Unitary\Quantity<Unitary\Units\Mass::Kilogram>'],
    [14, 'Unitary\Quantity<Unitary\Units\Length::Inch>'],
    [15, 'Unitary\Quantity<Unitary\Currency\Currency::USD>'],
    [16, 'Unitary\Quantity<Unitary\Currency\Currency::GBP>'],
    [17, 'Unitary\Color\Hex'],
    [18, 'Unitary\Time\ZonedTime'],
    [19, 'Unitary\Quantity<Unitary\Units\Length::Foot>'],
    [20, 'Unitary\Quantity<Unitary\Units\Speed::KilometerPerHour>'],
    [21, 'Unitary\Quantity<Unitary\Units\Area::SquareMeter>'],
    [22, 'Unitary\Quantity<Unitary\Units\Volume::CubicMeter>'],
    [23, 'Unitary\Quantity<Unitary\Units\Speed::MeterPerSecond>'],
    [24, 'Unitary\Quantity<Unitary\Units\Mass::Ounce>'],
    [40, 'Unitary\Quantity<Unitary\Units\TemperatureDifference::Celsius>'],
    [41, 'Unitary\Quantity<Unitary\Units\Temperature::Fahrenheit>'],
    [42, 'Unitary\Quantity<Unitary\Units\TemperatureDifference::Fahrenheit>'],
    [43, 'Unitary\Quantity<Unitary\Units\Temperature::Celsius>'],
    // Named arguments, in any order.
    [47, 'Unitary\Quantity<Unitary\Units\Mass::Kilogram>'],
    [48, 'Unitary\Quantity<Unitary\Units\Mass::Kilogram>'],
    [49, 'Unitary\Quantity<Unitary\Units\Length::Meter>'],
    // An explicit null unit is the same as none.
    [51, 'Unitary\Quantity<Unitary\Units\Mass::Kilogram>'],
    // Quantity::parse() reads a literal locale.
    [55, 'Unitary\Quantity<Unitary\Units\Mass::Kilogram>'],
    [56, 'Unitary\Units\Speed::KilometerPerHour'],
    // Roots divide every power in the unit, going through SI units where needed.
    [59, 'Unitary\Quantity<Unitary\Units\Length::Meter>'],
    [60, 'Unitary\Quantity<Unitary\Units\Length::Meter>'],
    [61, 'Unitary\Quantity<Unitary\Units\Length::Kilometer>'],
    [62, 'Unitary\Quantity<Unitary\Units\Speed::MeterPerSecond>'],
    // Rounding keeps the unit.
    [65, 'Unitary\Quantity<Unitary\Units\Length::Kilometer>'],
    [66, 'Unitary\Quantity<Unitary\Units\Length::Kilometer>'],
    [67, 'Unitary\Quantity<Unitary\Units\Length::Kilometer>'],
    // Aggregates keep the first quantity's unit, given directly, as an iterable or spread.
    [68, 'Unitary\Quantity<Unitary\Units\Length::Kilometer>'],
    [69, 'Unitary\Quantity<Unitary\Units\Length::Kilometer>'],
    [70, 'Unitary\Quantity<Unitary\Units\Mass::Kilogram>'],
    [71, 'Unitary\Quantity<Unitary\Units\Mass::Kilogram>'],
    // The quantity() and try_convert() functions.
    [72, 'Unitary\Quantity<Unitary\Units\Mass::Kilogram>'],
    [73, 'Unitary\Quantity<Unitary\Units\Length::Inch>'],
    [75, 'Unitary\Quantity<Unitary\Units\Mass::Kilogram>|null'],
    [76, 'Unitary\Quantity<Unitary\Units\Length::Mile>|null'],
    // Questions are read as conversions.
    [86, 'Unitary\Quantity<Unitary\Units\Length::Centimeter>'],
    [87, 'Unitary\Quantity<Unitary\Units\Mass::Pound>'],
])->group('phpstan');

it('reports unit mistakes at analysis time', function (int $line, string $message) {
    expect(analyse()[$line] ?? [])->toContain($message);
})->with([
    [26, 'Unitary: Unable to parse "5 florbs" as a quantity: unknown unit "florbs".'],
    [27, 'Unitary: Unknown unit "blorps".'],
    [28, 'Unitary: Cannot convert kg (mass) to m (length).'],
    [32, 'Unitary: Cannot add mass (kg) to length (m).'],
    [33, 'Unitary: Cannot convert length (m) to mass (kg).'],
    [35, 'Unitary: Cannot compare length (m) with time (s).'],
    [38, 'Unitary: Unknown unit "florbs".'],
    // Logarithmic units can't be raised to a power or combined (and must not crash the analysis).
    [45, 'Unitary: Reciprocal and logarithmic units such as dB cannot be combined with other units.'],
    [46, 'Unitary: Reciprocal and logarithmic units such as pH cannot be combined with other units.'],
    [57, 'Unitary: Reciprocal and logarithmic units such as dB cannot be combined with other units.'],
    [50, 'Unitary: Unknown unit "florbs".'],
    [52, 'Unitary: Unable to parse "5 florbs" as a quantity: unknown unit "florbs".'],
    [53, 'Unitary: Unknown unit "florbs".'],
    [63, 'Unitary: Cannot take the square root of m (length): no unit squared gives m.'],
    [64, 'Unitary: Cannot take the square root of °C (temperature): no unit squared gives °C.'],
    [74, 'Unitary: Unknown unit "florbs".'],
    [78, 'Unitary: Cannot compare length (m) with time (s).'],
    // Quantity strings are read as quantities.
    [82, 'Unitary: Cannot add mass (kg) to length (m).'],
    [83, 'Unitary: Cannot compare length (m) with time (s).'],
    [84, 'Unitary: Unable to parse "5 florbs" as a quantity: unknown unit "florbs".'],
    [85, 'Unitary: Cannot compare length (m) with mass (kg).'],
    [88, 'Unitary: Cannot convert kg (mass) to m (length).'],
])->group('phpstan');

it('reports a non-finite number with a unit', function () {
    expect(analyse()[54] ?? [])->toHaveCount(1)
        ->and(analyse()[54][0])->toStartWith('Unitary: ')->toContain('INF');
})->group('phpstan');

it('completes the analysis without internal errors', function () {
    foreach (analyse() as $messages) {
        foreach ($messages as $message) {
            expect($message)->not->toContain('Internal error');
        }
    }
})->group('phpstan');

it('stays quiet about valid code', function () {
    $lines = analyse();

    foreach ([34, 36, 37, 40, 41, 42, 43, 47, 48, 49, 51, 55, 56, 58, 59, 60, 61, 62, 65, 68, 69, 72, 75, 77, 79, 80, 81] as $line) {
        if ($line >= 40) {
            expect(array_filter($lines[$line] ?? [], fn (string $m) => ! str_starts_with($m, 'Dumped type:')))->toBe([]);

            continue;
        }

        expect($lines[$line] ?? [])->toBe([]);
    }
})->group('phpstan');
