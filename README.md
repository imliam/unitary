# Unitary

- [Introduction](#introduction)
- [Installation](#installation)
- [Converting Values](#converting-values)
    - [What You Can Type](#what-you-can-type)
    - [Ambiguous Input](#ambiguous-input)
    - [Validating Input](#validating-input)
- [Working With Quantities](#working-with-quantities)
    - [Reading Values](#reading-values)
    - [Arithmetic](#arithmetic)
    - [Rounding](#rounding)
    - [Comparing](#comparing)
    - [Totals and Averages](#totals-and-averages)
    - [Temperatures](#temperatures)
    - [Readable Output](#readable-output)
    - [Unit Names and Languages](#unit-names-and-languages)
    - [Regional Units](#regional-units)
    - [Uncertainty and Significant Figures](#uncertainty-and-significant-figures)
- [Units](#units)
- [Currencies](#currencies)
    - [Historical Rates](#historical-rates)
    - [Inflation](#inflation)
- [The Calculator](#the-calculator)
- [Colors](#colors)
    - [Contrast](#contrast)
    - [Color Difference](#color-difference)
    - [Mixing](#mixing)
- [Time Zones](#time-zones)
- [Coordinates and Distances](#coordinates-and-distances)
- [Sizes and Scales](#sizes-and-scales)
- [Ingredients and Fuels](#ingredients-and-fuels)
- [PHPStan](#phpstan)
- [Laravel](#laravel)
- [The Command Line](#the-command-line)
- [Custom Units](#custom-units)
- [Errors](#errors)
- [Development](#development)

## Introduction

Unitary converts between units in PHP. Give it a value and a unit, or just a sentence, and it gives you back an exact answer:

```php
use function Unitary\convert;

convert('5 ft 11 in to cm');            // 180.34 cm
convert('£23 in USD')->format();        // $30.56
convert('two and a half miles in km');  // 4.02336 km
convert('1 cup of flour in g');         // 120 g
convert('UK 9 shoe in EU');             // EU 43
convert('9am PST in Tokyo');            // 2026-10-02T02:00:00+09:00[Asia/Tokyo]
```

Unitary stores every value as an exact fraction, so conversions never lose precision. Converting 1,000 miles to nanometres gives exactly `1609344000000000 nm`, and converting back gives exactly 1,000 miles.

Out of the box, Unitary knows about:

- 300+ units across 41 dimensions, including every SI prefix, imperial and US units, data sizes and cooking measures
- All 159 ISO 4217 currencies, with live and historical exchange rates
- Inflation, colors, time zones, coordinates, and shoe, ring and paper sizes

It also ships with a calculator, a PHPStan extension, Laravel integration and a command line tool.

## Installation

You may install Unitary using Composer:

```bash
composer require imliam/unitary
```

## Converting Values

The `convert` function is the main way to use Unitary. You may pass it a number and a unit, then call `to` with the unit you want:

```php
use Unitary\Units\{Length, Temperature};
use function Unitary\convert;

convert(5, Length::Kilometer)->to(Length::Mile);

convert(100, Temperature::Celsius)->to('°F');   // 212 °F
```

Units may be given as enum cases or as strings. These all mean the same thing:

```php
use Unitary\Currency\Currency;

convert(23, Currency::GBP);
convert(23, 'gbp');
convert('£23');
convert('23 GBP');
```

You may also write the whole conversion as a single string:

```php
convert('5 ft 11 in to cm');   // 180.34 cm
convert('65% of 30');          // 19.5
convert('50 + 4');             // 54
```

### What You Can Type

Unitary reads input the way a person would write it. The target unit may follow `to`, `in`, `into`, `as`, `->`, `→` or `=`.

Numbers may be written in most common forms:

```php
convert('1,234.5 m');
convert('1.5e-9 s');
convert('2½ cups');
convert('twenty-three quid');
convert('£3.5k');
convert('two and a half miles in km');
```

Amounts may combine several units:

```php
convert("13' 11\" in m");   // 4.2418 m
convert('1h 30m in min');
convert('2 lb, 3 oz in g');
convert('5 ft -3 in');      // 57 in
```

A leading minus applies to every part, so `-5 ft 6 in` is -66 in. A minus or `+` before a later part applies from that part on.

Exponents may go up to `e1000`. Anything larger throws a `ParseException`, since no real measurement needs it.

Units may be spelled however you like. `km`, `KM`, `kilometres` and `kilometers` all work, as do `m²`, `m2` and `sq m`. Any SI unit accepts a prefix, so `Gm`, `MeV`, `TWh` and `kibibytes` are all understood.

Compound units and rates work too:

```php
convert('$20/day + $300/week in /month');   // 1913.175 USD/mo
convert('€30/day in €/month');
convert('80 kmph in m/s');
```

You may also ask a question:

```php
convert('how many cm in 5 ft?');                  // 152.4 cm
convert("what's 5 kg in lb");                     // 11.023113109243879036 lb
convert('5 kg is how many lb');                   // 11.023113109243879036 lb
convert('how many seconds are there in a day');   // 86400 s
convert('convert 5 kg to lb, please');            // 11.023113109243879036 lb
convert('how long to drive 100 km at 50 km/h');   // 2 h
```

Questions are read in English, whatever the locale.

### Other Languages

`Quantity::parse` accepts a locale, so you may read quantities written the way people write them in that language:

```php
Quantity::parse('1,5 kg', 'de');                // 1.5 kg
Quantity::parse('5 Fuß und 10 Zoll', 'de');     // 70 in
Quantity::parse('1 234,5 mètres', 'fr');        // 1234.5 m
Quantity::parse('178 сантиметров', 'ru');       // 178 cm
Quantity::parse('١٢٫٥ كيلوغرام', 'ar');          // 12.5 kg
```

Numbers may also be written as words in the locale's language, along with common idioms for halves, quarters and dozens:

```php
Quantity::parse('zweitausendeins Meter', 'de');   // 2001 m
Quantity::parse('dreieinhalb Kilogramm', 'de');   // 3.5 kg
Quantity::parse('deux heures et demie', 'fr');    // 2.5 h
Quantity::parse('una docena de metros', 'es');    // 12 m
Quantity::parse('五英尺', 'zh');                   // 5 ft
```

Number words are read with ICU's spell-out rules, which cover every language CLDR does. Idioms are covered for German, French, Spanish, Italian, Portuguese and Dutch, and English ones like "a dozen" and "half a" work in any locale.

Numbers may use the locale's separators and digits. A number only counts as the locale's when it fits the locale's pattern, so `1.5` still means one and a half in German, while `1.234,5` means one thousand two hundred and thirty-four and a half. Where the locale groups digits with `’`, as in Swiss German, a plain `'` works too, so `1'234.5 m` is 1234.5 m. Units may be named in the locale's language, in any of the plural forms and grammatical cases CLDR has, and parts may be joined with its word for "and". English input still works.

A locale ICU doesn't know, like `xx`, throws an `InvalidArgumentException`.

> [!NOTE]
> Unit names and number words in other languages need the `intl` extension. Without it, numbers are still read the locale's way for common locales, but units must be written in English.

### Ambiguous Input

Some text could mean more than one thing. Unitary picks the most common meaning and uses the rest of the conversion to break ties:

```php
convert(2, 'h')->to('m');          // 120 min, because "m" means minutes next to hours
convert('23 pounds in kg');        // 10.43262451 kg
convert('23 pounds in dollars');   // GBP to USD, because the target is a currency
convert('5 oz in ml');             // 147.8676478125 mL, because "oz" means fluid ounces next to a volume
convert('12 AWG in mm');           // a wire gauge, not 12 Aruban florins
convert('9 am');                   // a time of day, not 9 attometres
```

### Validating Input

If you're accepting input from users, you may check whether Unitary understands it first using the `understands` method:

```php
Unitary::understands('5 ft 11 in');   // true
Unitary::understands('5 florbs');     // false
Unitary::understands('5 kg to m');    // false
```

The `understands` method never touches the network. It checks currencies against placeholder rates, even when you've configured a live provider.

Alternatively, the `tryConvert` method returns `null` instead of throwing an exception:

```php
Unitary::tryConvert('5 florbs');   // null

use function Unitary\try_convert;

try_convert('5 florbs');           // null
```

Neither method throws, whatever the input. Division by zero, numbers too large to work with and unknown units all count as not understood.

When conversion fails, the exception says why. If the input starts with a number, the message explains what's wrong with it as a quantity. Unknown units suggest a close match when there is one:

```php
convert('5 kilometrs');      // Unable to parse "5 kilometrs" as a quantity: unknown unit "kilometrs" (did you mean "kilometers"?)
convert('5 kg to florbs');   // UnknownUnitException: Unknown unit "florbs"
```

An `UnknownUnitException` also lists its close matches in its `suggestions` method.

## Working With Quantities

Every conversion returns a `Quantity`. You may also create one directly:

```php
use Unitary\Quantity;
use function Unitary\quantity;

Quantity::of(5, 'kg');
Quantity::parse('5 ft 11 in');
quantity(5, 'kg');
```

### Reading Values

A quantity holds its value as an exact fraction. You may read it in whichever form you need:

```php
$q = convert(1, '°F')->to('°C');

$q->value();       // BigRational -155/9
$q->toDecimal();   // -17.222222222222222222
$q->toDecimal(2);  // -17.22
$q->format(1);     // "-17.2 °C"
$q->unitName();    // "celsius"
```

The `format` method adds digit grouping, and you may pass a locale:

```php
convert('1234567.891 m')->format();                // "1,234,567.891 m"
convert('1234567.891 m')->format(locale: 'de');    // "1.234.567,891 m"
```

Quantities may also be converted to JSON, using `toJson` or `json_encode`:

```php
convert('£23')->toJson();
// {"value":"23","unit":"GBP","unitName":"Pound sterling","dimension":"currency"}
```

`toJson` accepts the same flags as `json_encode`, like `JSON_PRETTY_PRINT`.

The `fromJson` method reads it back, from a string or a decoded array:

```php
Quantity::fromJson('{"value":"23","unit":"GBP"}');   // 23 GBP
```

When a value doesn't fit in 20 significant digits, the JSON also includes its exact `fraction`, so `fromJson` gets back exactly what you stored:

```php
$third = Quantity::of(1, 'm')->dividedBy(3);

$third->toJson();                       // {"value":"0.33333333333333333333",…,"fraction":"1\/3"}
Quantity::fromJson($third->toJson());   // exactly 1/3 m
```

### Arithmetic

You may add, subtract, multiply and divide quantities. Unitary converts the units for you:

```php
Quantity::of(1, 'm')->plus(Quantity::of(50, 'cm'));   // 1.5 m
```

Anywhere a method takes another quantity, you may pass it as a string instead. A plain number is read in the quantity's own unit:

```php
Quantity::of(1, 'm')->plus('50 cm');              // 1.5 m
Quantity::of(1, 'm')->plus(2);                    // 3 m
Quantity::of(5, 'm')->isBetween('1 m', '10 m');   // true
```

Multiplying or dividing quantities creates new units, just like on paper:

```php
Quantity::of(90, 'km')->dividedBy(Quantity::of(3, 'h'));     // 30 km/h
Quantity::of(3, 'm')->multipliedBy(Quantity::of(4, 'ft'));   // 3.6576 m²
Quantity::of(100, 'J')->dividedBy(Quantity::of(2, 's'));     // 50 W
Quantity::of(3, 'm')->power(3);                              // 27 m³
```

This means a rate multiplied by a time gives you a total:

```php
convert('$120/hr')->multipliedBy(Quantity::of(30, 'min'));   // 60 USD
```

The `simplify` method converts a quantity to SI base units:

```php
Quantity::of(36, 'km/h')->simplify();   // 10 m/s
```

The `sqrt` and `root` methods divide the unit's powers, too:

```php
Quantity::of(9, 'm²')->sqrt();       // 3 m
Quantity::of(27, 'km³')->root(3);    // 3 km
Quantity::of(4, 'ha')->sqrt();       // 200 m
```

When a root isn't exact, it's given to 20 significant digits, so the square root of 2 m² is 1.4142135623730950488 m. A unit with no root, like `m` or `°C`, throws an `IncompatibleUnitsException`.

### Rounding

The `round`, `floor` and `ceil` methods round to a number of decimal places, and return a quantity in the same unit:

```php
$q = Quantity::of('1234.5678', 'm');

$q->round(2);    // 1234.57 m
$q->round(-2);   // 1200 m
$q->floor();     // 1234 m
$q->ceil(1);     // 1234.6 m
```

You may pass a `RoundingMode` as the second argument to `round`.

### Comparing

You may compare quantities in any units of the same dimension:

```php
$q = Quantity::of(1, 'm');

$q->isGreaterThan(Quantity::of(90, 'cm'));                         // true
$q->isBetween(Quantity::of(3, 'ft'), Quantity::of(4, 'ft'));       // true
$q->isEqualTo(Quantity::of(100.4, 'cm'), Quantity::of(5, 'mm'));   // true, within 5 mm
```

The tolerance may be a quantity, or a number in the first quantity's unit. `isBetween` includes both ends unless you pass `inclusive: false`.

Every comparison has a long name and a short one, like Carbon's:

| Long | Short |
|---|---|
| `isEqualTo` | `eq` |
| `isNotEqualTo` | `ne` |
| `isGreaterThan` | `gt` |
| `isGreaterThanOrEqualTo` | `gte` |
| `isLessThan` | `lt` |
| `isLessThanOrEqualTo` | `lte` |

```php
$q->gte('100 cm');   // true
$q->lt('1 yd');      // false
```

To check whether a conversion will work before you try it, use the `canConvertTo` method. It never throws and never touches the network:

```php
$q->canConvertTo('ft');       // true
$q->canConvertTo('kg');       // false
$q->canConvertTo('florbs');   // false
```

A different currency counts as convertible once you've chosen an exchange rate provider.

### Totals and Averages

You may add up, average, or find the smallest or largest of several quantities. Pass them as arguments, or as an array or collection:

```php
Quantity::sum(Quantity::of(1, 'm'), Quantity::of(50, 'cm'));         // 1.5 m
Quantity::average([Quantity::of(1, 'm'), Quantity::of(50, 'cm')]);   // 0.75 m
Quantity::min(Quantity::of(1, 'm'), Quantity::of(4, 'ft'));          // 1 m
Quantity::max(Quantity::of(1, 'm'), Quantity::of(4, 'ft'));          // 4 ft
```

`sum` and `average` give their answer in the first quantity's unit. `min` and `max` return one of the quantities you passed in, unchanged. With no quantities at all, they throw an `InvalidArgumentException`.

### Temperatures

Subtracting one temperature from another gives you a temperature *difference*. Differences convert without the offset, so a change of 20 °C is a change of 36 °F:

```php
convert('30 °C - 10 °C in °F');   // 36 Δ°F, not 68 °F
```

When you add a temperature to another, Unitary treats the second one as a difference:

```php
convert('20 °C + 5 °F');   // 22.78 °C
```

`Quantity::sum` adds temperatures the same way, so every temperature after the first is a change. `Quantity::average` treats them all as readings, so the average of 20 °C and 50 °F is 15 °C.

### Readable Output

The `humanize` method picks the most readable prefix:

```php
convert('0.00002 m')->humanize();   // 20 µm
convert('12345 W')->humanize();     // 12.345 kW
```

The `toImperial` and `toMetric` methods switch between systems:

```php
convert('1.83 m')->toImperial()->format(2);   // 6.00 ft
convert('70 °F')->toMetric()->format(1);      // 21.1 °C
```

The `breakdown` method splits a value across several units:

```php
convert('100000 s')->breakdown();                        // 1 d 3 h 46 min 40 s
convert('1.80 m')->breakdown('ft', 'in')->toString(0);   // 5 ft 11 in
```

### Unit Names and Languages

By default, `format` writes the unit's symbol. You may ask for the full name instead using the `display` argument:

```php
convert('2 in')->format(display: 'narrow');   // 2″
convert('2 in')->format(display: 'short');    // 2 in
convert('2 in')->format(display: 'long');     // 2 inches
```

Add a locale and Unitary writes the unit in that language, with the right plural form:

```php
convert('2 in')->format(locale: 'fr', display: 'long');      // 2 pouces
convert('1.5 in')->format(locale: 'pl', display: 'long');    // 1,5 cala
convert('80 km/h')->format(locale: 'fr', display: 'long');   // 80 kilomètres par heure
```

> [!NOTE]
> Translated unit names need the `intl` extension. Without it, or for units that don't have a translation (like smoots), Unitary uses English names.

### Regional Units

Different countries measure the same thing in different units. A road in the UK is measured in miles, but a person's height in the US is measured in feet and inches. The `forLocale` method picks the right unit for a region and a kind of value:

```php
convert('80 km')->forLocale('en-GB', 'road')->format(0);              // 50 mi
convert('180 cm')->forLocale('en-US', 'person-height')->toString(0);  // 5 ft 11 in
convert('80 kg')->forLocale('en-GB', 'person')->toString(0);          // 12 st 8 lb
convert('10 L/100km')->forLocale('en-GB', 'vehicle-fuel')->format(1); // 28.2 mpg (imp)
```

You may pass a locale like `en-GB`. A language on its own, like `en`, gets the worldwide default, so pass `en-US` rather than `en`.

To see which kinds of value are available for a dimension, use `UnitPreferences::usages(Dimension::Length)`. This data comes from [CLDR](https://github.com/unicode-org/cldr/blob/main/common/supplemental/units.xml).

### Uncertainty and Significant Figures

You may give a value a margin of error. Unitary carries it through conversions and arithmetic:

```php
convert('5.0 ± 0.1 m in ft');                                   // 16.40 ± 0.33 ft
convert('2.0 ± 0.1 m')->multipliedBy(convert('3.0 ± 0.2 m'));   // 6.00 ± 0.70 m²
```

The margins are worst case. Unitary also remembers how many significant figures you wrote, and the `toPrecision` method rounds to match:

```php
convert('2.50 kg in lb')->toPrecision();   // 5.51 lb
```

## Units

Each dimension is an enum, such as `Length`, `Mass`, `Time`, `Temperature`, `Speed`, `Energy` or `DigitalStorage`. There are 41 in total, all in the `Unitary\Units` namespace.

You may add an SI prefix to any SI unit:

```php
convert(1, Length::Meter->withPrefix(Prefix::Giga))->to('km');   // 1000000 km
```

For fun, there are novelty units like bananas, football pitches, double-decker buses and Olympic pools. Each one cites the source of its value:

```php
convert('1 Burj Khalifa in bananas')->format(0);   // 4,657 banana
```

Some unit names mean different things in different places. Unitary follows these rules:

- `gallon`, `cup` and `fl oz` are US units. Write `imp gal` or `UK pint` for imperial.
- `ton` is the US short ton. `t`, `tonne` and `metric ton` are 1,000 kg.
- `kB` is 1,000 bytes. `KiB` is 1,024 bytes.
- `tbsp` and `tsp` are US spoons. Write `AU tbsp` for the 20 ml Australian tablespoon.
- `carat` is a mass (0.2 g). `karat` is gold purity.
- `mil` is a thousandth of an inch. Write `scand mil` for the 10 km Scandinavian mile.

## Currencies

Unitary won't make network requests until you choose an exchange rate provider:

```php
use Unitary\Currency\Providers\EuropeanCentralBank;

Unitary::useExchangeRates(new EuropeanCentralBank());

convert('£23 in USD')->format();   // $30.56
```

The following providers are available:

| Provider | Currencies | API key |
|---|---|---|
| `EuropeanCentralBank` | ~30, with history back to 1999 | Not needed |
| `Frankfurter` | ~30 (ECB data), self-hostable | Not needed |
| `ExchangeRateApi` | ~160 | Optional |
| `OpenExchangeRates` | ~170 | Required |
| `BigMacIndex` | Purchasing-power parity from The Economist | Not needed |

You may combine providers with `ChainedExchangeRates`. Unitary tries each one in turn:

```php
Unitary::useExchangeRates(new ChainedExchangeRates(
    new EuropeanCentralBank(),
    new ExchangeRateApi(),
));
```

To avoid fetching rates on every request, pass a cache. `Psr16RateCache` wraps any PSR-16 cache:

```php
new EuropeanCentralBank(cache: new Psr16RateCache($cache), ttl: 3600);
```

Each provider also keeps its rates in memory for `ttl` seconds, so long-running processes like queue workers and Octane pick up new rates. If a fetch fails, Unitary uses the last rates it fetched for up to 30 days. Those rates keep their original date, so you can tell how old they are.

Unitary waits 10 seconds for a provider to respond. You may change this by passing your own HTTP client:

```php
new EuropeanCentralBank(http: new NativeHttpClient(timeout: 5));
```

### Historical Rates

You may convert using the rate from a past date. If that date wasn't a business day, Unitary uses the business day before it:

```php
convert('£23')->to('USD', at: new DateTimeImmutable('2020-03-01'));

convert('£23 in USD on 2020-03-01');
```

Rates for past dates are cached for 30 days. Rates for the last few days use the normal `ttl`, since the provider may not have published them yet.

### Inflation

Unitary includes price index data for the US (from 1913) and the UK (from 1800), so you may adjust for inflation without a network connection:

```php
convert('$100 in 1970 in today\'s money');
convert('$100 in 1950 in 2020 dollars');

Inflation::adjust(Quantity::of(100, 'GBP'), from: 1970, to: 2000);
```

A year uses that year's average. If the year isn't over yet, Unitary averages the months published so far. A date uses that month's figure. "Today", or a recent month that hasn't been published yet, uses the latest published month.

## The Calculator

The `evaluate` method works like a notepad calculator. It ignores words it doesn't recognise, so you may write calculations the way you'd say them:

```php
Unitary::evaluate('3 pizzas at $12 each + 20% tip');             // 43.2 USD
Unitary::evaluate('(5 ft + 30 cm) × 2 in m');                    // 3.648 m
Unitary::evaluate('1/2 cup of flour + 2 tbsp of butter in g');   // 88.25 g
Unitary::evaluate('$55 - 10%');                                  // 49.5 USD
Unitary::evaluate('50 is what % of 200');                        // 25%
Unitary::evaluate('60 W for 3 h in kWh');                        // 0.18 kWh
Unitary::evaluate('twice 5 kg');                                 // 10 kg
```

Operators may be written as words: `plus`, `minus`, `times`, `multiplied by`, `divided by` and `per`. `twice`, `double`, `triple` and `quadruple` multiply what follows them. `for` multiplies only by a duration, so `$120/hr for 42 hours` is 5,040 USD, but in `$1200 for rent` it's part of the label.

The calculator supports `+ − × ÷ ^`, parentheses, and the functions `round`, `floor`, `ceil`, `abs`, `min`, `max` and `sqrt`. Functions take quantities as well as numbers, and may be nested:

```php
Unitary::evaluate('sqrt(81)');                 // 9
Unitary::evaluate('sqrt(max(81, 101 - 1))');   // 10
Unitary::evaluate('round(2.567, 2)');          // 2.57
Unitary::evaluate('floor(2.5 m)');             // 2 m
Unitary::evaluate('max(1 ft, 20 cm) in cm');   // 30.48 cm
Unitary::evaluate('sqrt(16 m²)');              // 4 m
```

Maths with no answer throws an `ArithmeticException`. This includes dividing by zero, the square root of a negative number, and a power with more than 10,000 digits, like `9^9^9`. Odd roots of negative numbers work, so `(-8)^(1/3)` is -2.

If you need variables, the `calculator` method returns a sheet that remembers them between lines:

```php
$sheet = Unitary::calculator();

$sheet->evaluate('rate = $120/hr');
$sheet->evaluate('42 hr × rate');   // 5040 USD
```

A sheet also understands `prev` for the last result, and `sum` and `average` for the lines since the last blank line:

```php
$sheet = Unitary::calculator();

$sheet->evaluateSheet("10 m\n20 m\nsum");   // …, 30 m
```

On a sheet that already has `rate` and `5040 USD` in it, start with a blank line, so the money isn't added to the metres: `"\n10 m\n20 m\nsum"`.

## Colors

You may parse a color in any CSS format and convert it to another color space:

```php
use Unitary\Color\{Color, ColorSpace};

$red = Color::parse('#ff0000');

$red->to(ColorSpace::Oklch);   // oklch(62.8% 0.2577 29.23)
$red->toHsl()->lightness;      // 50.0
```

Unitary supports 14 color spaces, including RGB, HSL, Lab, OKLCH, Display P3 and CMYK. The maths follows CSS Color 4.

Colors outside the sRGB gamut keep their values, except when you convert them to hex or call `Rgb::clamp()`. These use the CSS Color 4 gamut-mapping algorithm, which keeps the lightness and hue and reduces the chroma:

```php
Color::parse('oklch(70% 0.4 150)')->toHex();   // #00c248
```

You may check whether a color fits in sRGB or Display P3, and bring it inside with the same algorithm. The result stays in the color's own space:

```php
$green = Color::parse('color(display-p3 0 1 0)');

$green->inGamut();                        // false
$green->inGamut(ColorSpace::DisplayP3);   // true
$green->toGamut();                        // color(display-p3 0.4515 0.9712 0.3319)

Color::parse('oklch(70% 0.4 150)')->toGamut(ColorSpace::DisplayP3);   // oklch(70.77% 0.2878 147.88)
```

Only sRGB (or any space built on it, like HSL and hex) and Display P3 have a gamut. Asking about Lab, OKLCH or XYZ throws an `InvalidArgumentException`.

### Contrast

You may measure the WCAG 2 contrast ratio between two colors, from 1 to 21, and check it against the AA or AAA level:

```php
$text = Color::parse('#777777');
$white = Color::parse('white');

$text->contrastRatio($white);                            // 4.478…
$text->meetsContrast($white);                            // false (AA needs 4.5)
$text->meetsContrast($white, largeText: true);           // true (AA needs 3)
$text->meetsContrast($white, 'AAA', largeText: true);    // false (AAA needs 4.5)
```

The ratio is never rounded, so 4.478 fails AA. Colors outside sRGB are gamut-mapped into it first, as above, and alpha is ignored. `luminance()` gives the WCAG relative luminance on its own.

### Color Difference

You may measure how different two colors look with `deltaE()`. It uses CIEDE2000 by default, where a difference of about 1 is just noticeable. CIE76 and ΔEOK (the distance in Oklab, where about 0.02 is just noticeable) are also available:

```php
use Unitary\Color\DeltaE;

$tomato = Color::parse('tomato');
$orangeRed = Color::parse('orangered');

$tomato->deltaE($orangeRed);                  // 8.0957…
$tomato->deltaE($orangeRed, DeltaE::Cie76);   // 25.4135…
$tomato->deltaE($orangeRed, 'ok');            // 0.0507…
```

### Mixing

You may mix two colors the way CSS `color-mix()` does. The amount is how much of the second color to use, and the mix happens in Oklab unless you pick another space. As in CSS, the result is in the space you mixed in:

```php
$red = Color::parse('red');
$blue = Color::parse('blue');

$red->mix($blue);                                // oklab(54% 0.0962 -0.0928)
$red->mix($blue, 0.25, ColorSpace::Oklch);       // oklch(58.4% 0.2716 357.94)
$red->mix($blue, in: 'srgb');                    // rgb(127.5 0 127.5)
```

In spaces with a hue, like OKLCH and HSL, the hue goes the shorter way round. A hue that means nothing after conversion, like white's, takes the other color's hue. Channels are weighted by alpha, so a nearly transparent color has little pull on the result.

You may get evenly spaced colors for a gradient, including both ends:

```php
$red->steps($blue, 5);   // 5 Oklab colors: #ff0000, #c6496d, #8c53a2, #5147d2, #0000ff as hex
```

## Time Zones

You may convert times between zones using city names, zone names or abbreviations:

```php
convert('10am EST in Tokyo');
convert('2026-10-01 10:00 Europe/London in America/New_York');

Timezone::resolve('new york');   // America/New_York
Timezone::resolve('PT');         // America/Los_Angeles
Timezone::resolve('BST');        // BST (+01:00)
```

An abbreviation for standard or daylight time, such as `EST`, `PDT` or `BST`, always means its own offset. `EST` is -05:00 even in July, when New York is on EDT. A generic abbreviation, such as `ET` or `PT`, follows the zone's daylight saving time.

When the clocks go forward, some wall-clock times never happen. Unitary throws a `ParseException` for them, e.g. `2026-03-08 2:30am New York`. When the clocks go back, some times happen twice. Unitary picks the earlier one, so `2026-11-01 1:30am New York` is 01:30 EDT (-04:00).

You may choose differently with the `skipped` and `repeated` arguments of `ZonedTime::of()`, `parse()` and `tryParse()`. Each takes a `Disambiguation`: `Earlier`, `Later` or `Reject`:

```php
use Unitary\Time\Disambiguation;
use Unitary\Time\ZonedTime;

ZonedTime::parse('2026-03-08 2:30am New York', skipped: Disambiguation::Later);    // 2026-03-08T03:30:00-04:00[America/New_York]
ZonedTime::parse('2026-11-01 1:30am New York', repeated: Disambiguation::Later);   // 2026-11-01T01:30:00-05:00[America/New_York]
ZonedTime::parse('2026-11-01 1:30am New York', repeated: Disambiguation::Reject);  // throws ParseException
```

For a skipped time, `Later` moves it forward by the size of the gap, so 2:30am becomes 3:30am. `Earlier` moves it back, so 2:30am becomes 1:30am.

## Coordinates and Distances

You may convert coordinates between formats, or measure the distance between two points:

```php
convert('51°30′26″N 0°7′39″W to decimal');                  // 51.507222, -0.1275
convert('51.5072, -0.1276 to 48.8566, 2.3522 in miles');    // 213.68762133314567923 mi
```

The `Coordinate` class converts to UTM, MGRS, geohash and plus codes:

```php
use Unitary\Geo\Coordinate;

$london = Coordinate::parse('51.5072, -0.1276');

$london->toUtm();
$london->toGeohash();
$london->distanceTo(Coordinate::parse('48.8566, 2.3522'))->to('km');
```

You may also find the bearing on arrival, the point halfway along, or where you end up after travelling a distance on a bearing:

```php
$paris = Coordinate::parse('48.8566, 2.3522');

$london->bearingTo($paris);          // 148.046085477281°
$london->finalBearingTo($paris);     // 149.951406198097°
$london->midpointTo($paris);         // 50.188664, 1.146617
$london->destination(90, '10 km');   // 51.507112, 0.016431
```

The distance may be a `Quantity` or a string in any length unit. `midpointTo()` and `destination()` take a `DistanceMethod`, like `distanceTo()`.

`boundingBox()` returns the smallest latitude and longitude box around a circle of a given radius, e.g. to search a database for nearby points before measuring the exact distance:

```php
$box = $london->boundingBox('10 km');

$box->south;               // 51.4173181067345
$box->north;               // 51.597080508106
$box->contains($paris);    // false
```

When the box crosses the antimeridian, `west` is greater than `east`, and `crossesAntimeridian()` returns true. When the circle reaches a pole, the box runs to that pole and covers every longitude.

Distances follow the WGS84 ellipsoid, using the same algorithm as GeographicLib, so they work for any two points, including opposite sides of the Earth. They're worked out in floating point, so Unitary keeps 15 significant figures. UTM and MGRS only cover latitudes from 80°S to 84°N, and Unitary doesn't support the polar UPS grid.

## Sizes and Scales

Unitary converts between sizing systems and scales:

```php
convert('UK 9 shoe in EU');      // EU 43
convert('ring size N to US');    // US 6.75
convert('A4 in inches');         // 8.27 × 11.69 in
convert('gas mark 4 in °F');     // 350 °F
convert('20 mph in beaufort');   // Beaufort 5 (Fresh breeze)
```

These follow published standards, such as ISO 216 for paper, rather than any one shop's size chart. Unitary throws an exception for sizes outside a system's range, such as `UK -5`, or when a size has no equivalent, such as US ring size 16 in UK letters.

## Ingredients and Fuels

You may convert between volume and mass for common ingredients, and between fuel and energy:

```php
convert('1 cup of flour in g');          // 120 g
convert('2 cups sugar to grams');        // 396 g
convert('1 gal of petrol in kWh');       // 36.633883771527777778 kWh
convert('1 l of petrol in kg');          // 0.74183976261127596439 kg
convert('10 gal of diesel in lb CO2');   // 225.09196969076000992 lb
```

Cooking densities come from King Arthur Baking and the USGS. Fuel energy and CO₂ figures come from the US EPA's GHG Emission Factors Hub. Energy is the higher heating value for every fuel. Fuel densities come from the UK government's greenhouse gas conversion factors.

## PHPStan

Unitary includes a PHPStan extension that catches unit mistakes before your code runs:

```php
$distance = convert('5 km');

$distance->plus(convert('3 kg'));   // Error: Cannot add mass (kg) to length (km).
$distance->to('kg');                // Error: Cannot convert length (km) to mass (kg).
convert('5 florbs');                // Error: Unable to parse "5 florbs"
```

It also knows the unit of each quantity, so dividing `5 km` by `2 h` gives you a `Quantity<Speed::KilometerPerHour>`.

If you use [phpstan/extension-installer](https://github.com/phpstan/extension-installer), the extension is registered for you. Otherwise, add it to your `phpstan.neon` file:

```neon
includes:
    - vendor/imliam/unitary/extension.neon
```

The extension only knows Unitary's built-in units, so it reports [custom units](#custom-units) as unknown. To fix this, register them in a bootstrap file:

```php
// phpstan-units.php
Unitary\UnitRegistry::default()->register(...App\Units\AncientLength::cases());
```

Then add the file to `bootstrapFiles` in your `phpstan.neon` file:

```neon
parameters:
    bootstrapFiles:
        - phpstan-units.php
```

## Laravel

Unitary's service provider is registered automatically. To choose an exchange rate provider and cache store, publish the config file:

```bash
php artisan vendor:publish --tag=unitary-config
```

Unitary won't make network requests until you choose a provider. Set `UNITARY_EXCHANGE_RATES` in your `.env` file to `ecb`, `frankfurter`, `exchangerate-api`, `openexchangerates`, `bigmac` or `fixed`:

```ini
UNITARY_EXCHANGE_RATES=ecb
UNITARY_EXCHANGE_RATES_TTL=3600
UNITARY_EXCHANGE_RATES_TIMEOUT=10
```

### Casts

You may store quantities on your Eloquent models using the `AsQuantity` cast:

```php
use Unitary\Laravel\Casts\AsQuantity;

protected function casts(): array
{
    return [
        'weight' => AsQuantity::of(Mass::Kilogram),
        'height' => AsQuantity::withUnit(Dimension::Length),
    ];
}
```

`AsQuantity::of` stores the value in a single column in a fixed unit. `AsQuantity::withUnit` uses two columns, `height_value` and `height_unit`, so each row may keep its original unit.

You may then query and sort by those columns:

```php
Parcel::query()
    ->whereQuantity('height', '>', '5 ft')
    ->orderByQuantity('height')
    ->get();
```

You can't query or sort a `withUnit` column that holds currencies, or one without a dimension. Unitary stores money in its own currency, so 100 GBP and 5,000 JPY can't be compared in SQL, and a column without a dimension may mix kilograms and meters. These query methods throw an `InvalidQuantityException` for those columns. To query money, store it in a single currency with `AsQuantity::of(Currency::USD)`.

Unitary stores values with up to 20 decimal places. Most decimal columns have fewer, so the database rounds or truncates the value without warning. The `quantity` migration method creates columns wide enough to store values exactly:

```php
Schema::create('parcels', function (Blueprint $table) {
    $table->quantity('weight');                                    // weight: decimal(38, 20)
    $table->quantity('height', withUnit: true, nullable: true);   // height_value and height_unit
});
```

To remove them again, use `$table->dropQuantity('height', withUnit: true)`. If you'd rather write the columns yourself, use `decimal(38, 20)` or a string column for the value.

### Validation

Unitary adds validation rules for quantities, units and currencies:

```php
$request->validate([
    'weight' => 'quantity:mass,min:1g,max:1,000 kg',
    'unit' => 'unit:length',
    'currency' => 'currency',
]);

$weight = $request->quantity('weight', dimension: Dimension::Mass);
```

A rule's limits must match its dimension, so `QuantityRule::of(Dimension::Mass)->max('30 cm')` throws an `InvalidArgumentException`.

### Input Locale

The `quantity` rule and `$request->quantity()` read input the way your app's locale writes it. In a German app, `1,5 kg` is one and a half kilograms and `5 Fuß 10 Zoll` is 70 inches. To read input in another locale, set `UNITARY_LOCALE` in your `.env` file, or call `locale` on a rule:

```php
QuantityRule::of(Dimension::Mass)->max('30 kg')->locale('en');
```

Anything written in code, like a rule's limits, a default value or a value set on a cast, is read the English way.

### Blade

You may format a quantity in your Blade templates using the `@quantity` directive:

```blade
@quantity($parcel->weight, 2)
```

Pass a `usage` to show the units your user's region uses. For example, this shows miles in the UK and kilometres in Germany:

```blade
@quantity($trip->distance, 0, usage: 'road')
```

The region comes from the app locale. If your locale is a bare language like `en`, set `UNITARY_REGION` in your `.env` file.

### Livewire

Livewire components may hold quantities in public properties. Unitary registers a synthesizer automatically when Livewire is installed:

```php
use Unitary\Quantity;

class EditParcel extends Component
{
    public ?Quantity $weight = null;
}
```

You may bind the property to a text input with `wire:model`. The input shows the quantity as text, like `5 kg`, and reads whatever the user types back, in the app's locale:

```blade
<input wire:model.blur="weight">

@error('weight') <span>{{ $message }}</span> @enderror
```

If the text comes back unchanged, Unitary restores the exact quantity, so values like a third of a metre don't lose precision. A bare number like `7` is read in the unit the property already held.

If the text isn't a quantity, or is a different kind of quantity than the property held, the property keeps its last value and an error is added under its name. Use `wire:model.blur` or `wire:model` rather than `wire:model.live`, so half-typed text like `5 f` isn't read before the user finishes.

### Filament

Unitary includes a form field, a table column and an infolist entry for Filament 4 and 5. `QuantityInput` is a text input that accepts anything `convert` understands, and validates it with the `quantity` rule:

```php
use Unitary\Laravel\Filament\QuantityInput;

QuantityInput::make('weight')
    ->dimension(Dimension::Mass)
    ->min('1 g')
    ->max('30 kg')
    ->unit('kg')          // the unit a bare number is in
    ->convertTo('kg');    // the unit to save in
```

The field saves a `Quantity`, so pair it with an `AsQuantity` cast on the model. It fills itself from the record, including `withUnit` attributes, which a record's `attributesToArray` leaves out. Input is read in the app's locale. To read it in another locale, call `inputLocale('en')`.

`QuantityColumn` and `QuantityEntry` take the same options as the `@quantity` directive:

```php
use Unitary\Laravel\Filament\QuantityColumn;
use Unitary\Laravel\Filament\QuantityEntry;

QuantityColumn::make('weight')->decimals(2)->displayUnit('lb')->sortable();

QuantityEntry::make('distance')->decimals(0)->usage('road')->unitDisplay('long');
```

On a model that uses the `HasQuantities` trait, `sortable` sorts with `orderByQuantity`, so `withUnit` columns sort by their value.

## The Command Line

Unitary includes a command line tool:

```bash
vendor/bin/unitary "5 ft 11 in to cm"                  # 180.34 cm
vendor/bin/unitary "£23 in USD" --rates=frankfurter    # $30.56
vendor/bin/unitary "1 cup of flour in g" --json
vendor/bin/unitary eval budget.txt
```

To get an answer in several units, list them with commas or `and`:

```bash
vendor/bin/unitary "1.8 m in feet and inches"          # 5 ft 10.87 in
vendor/bin/unitary "100000 s in h, min and s"          # 27 h 46 min 40 s
```

To list the units in a dimension, use the `units` command:

```bash
vendor/bin/unitary units length
```

You may check whether input is understood with the `check` command. It exits with `0` if it is and `1` if it isn't:

```bash
vendor/bin/unitary check "5 florbs" || echo "nope"
```

Input is read the way your locale writes it, so with `--locale=de` (or `LANG=de_DE.UTF-8`), `1,5 kg to g` is 1.500 g. Numbers that don't fit the locale's pattern are read the English way, so `1.5 kg` is still one and a half kilograms.

With `--json`, a conversion that fails prints the error as JSON and exits with `1`:

```json
{"input": "5 kilometrs to mi", "error": "Unable to parse \"5 kilometrs to mi\" …", "suggestions": [{"word": "kilometrs", "options": ["kilometers", "picometers", "kilowatts"]}]}
```

You may set the exchange rate provider with the `UNITARY_EXCHANGE_RATES` environment variable, as in Laravel. Exchange rates are cached for an hour in your user's cache directory: `$XDG_CACHE_HOME/unitary` if it's set, otherwise `~/Library/Caches/unitary` on macOS, `%LOCALAPPDATA%\unitary` on Windows and `~/.cache/unitary` elsewhere.

## Custom Units

You may define your own units as an enum that implements `MeasurementUnit` and uses the `IsMeasurementUnit` trait. The enum's value is the unit's symbol, and `define` gives its name and its size in the dimension's base unit:

```php
use Unitary\{Dimension, MeasurementUnit, UnitDefinition};
use Unitary\Concerns\IsMeasurementUnit;

enum AncientLength: string implements MeasurementUnit
{
    use IsMeasurementUnit;

    case Cubit = 'cubit';
    case Span = 'span';

    public function dimension(): Dimension
    {
        return Dimension::Length;
    }

    protected function define(): UnitDefinition
    {
        return match ($this) {
            self::Cubit => UnitDefinition::of('cubit', '0.4572'),   // metres
            self::Span => UnitDefinition::of('span', '0.2286'),
        };
    }
}
```

To use them everywhere, register them with the default converter:

```php
Unitary::register(...AncientLength::cases());

convert('3 cubits to m');   // 1.3716 m
```

The `reset` method forgets registered units and the exchange rate provider, and goes back to the defaults. This is useful between tests, or between jobs in a long-running worker:

```php
Unitary::reset();
```

To keep them separate, create a `Converter` with its own registry instead. Quantities it creates remember it, so `to`, `breakdown` and `humanize` find your units too:

```php
$converter = new Converter((new UnitRegistry())->register(...AncientLength::cases()));

$converter->convert('3 cubits')->breakdown('cubit', 'span');   // 3 cubit
```

## Errors

Every exception Unitary throws implements `Unitary\Exceptions\UnitaryException`, so you may catch them all at once:

```php
use Unitary\Exceptions\UnitaryException;

try {
    convert($input);
} catch (UnitaryException $e) {
    // ...
}
```

The most common exceptions are `ParseException`, `UnknownUnitException` and `IncompatibleUnitsException`. Maths with no answer, like dividing by zero or the square root of a negative number, throws an `ArithmeticException`. An answer with no unit, like the square root of `5 m`, throws an `IncompatibleUnitsException`.

## Development

```bash
composer test      # Run the test suite
composer analyse   # Run PHPStan
```
