<?php

declare(strict_types=1);

use Unitary\Quantity;
use Unitary\Units\Length;
use Unitary\Units\Mass;
use Unitary\Units\Time;

use function PHPStan\dumpType;
use function Unitary\convert;

dumpType(convert('5 kg'));
dumpType(convert('5 ft 11 in'));
dumpType(convert('£23 in USD'));
dumpType(convert(23, 'gbp'));
dumpType(convert('#ff0000'));
dumpType(convert('10:00', 'Europe/London'));
dumpType(Quantity::of(5, Length::Meter)->to('ft'));
dumpType(Quantity::of(90, 'km')->dividedBy(Quantity::of(3, Time::Hour)));
dumpType(Quantity::of(3, 'm')->multipliedBy(Quantity::of(4, 'ft')));
dumpType(Quantity::of(3, 'm')->power(3));
dumpType(Quantity::of(100, 'km/h')->simplify());
dumpType(Quantity::parse('2 lb 3 oz'));

convert('5 florbs');
Quantity::of(5, 'blorps');
convert('5 kg to m');

$length = Quantity::of(5, Length::Meter);
$mass = Quantity::of(5, Mass::Kilogram);
$length->plus($mass);
$length->to('kg');
$length->to('parsecs');
$length->isGreaterThan(convert('3 s'));
$length->plus(convert('3 ft'));
$length->to(Length::Mile);
$length->to('florbs');

dumpType(Quantity::of(30, 'degC')->minus(Quantity::of(10, 'degC')));
dumpType(Quantity::of(5, 'delta C')->plus(Quantity::of(20, 'degF')));
dumpType(Quantity::of(20, 'delta C')->to('degF'));
dumpType(Quantity::of(20, 'degC')->plus(Quantity::of(5, 'degF')));

Quantity::of(1, 'dB')->power(2);
Quantity::of(1, 'pH')->power(2);
dumpType(Quantity::of(unit: 'kg', value: '5'));
dumpType(convert(unit: 'kg', value: '5'));
dumpType(\Unitary\Unitary::quantity(unit: 'm', value: '3'));
convert(unit: 'florbs', value: 5);
dumpType(convert('5 kg', null));
convert('5 florbs', null);
\Unitary\Unitary::unit('florbs');
convert(1e400, 'kg');
dumpType(Quantity::parse('1,5 kg', 'de'));
dumpType(\Unitary\Unitary::unit('km/h'));
Quantity::of(1, 'dB')->multipliedBy(Quantity::of(2, 'm'));
Quantity::of(1, 'dB')->plus(Quantity::of(2, 'dB'));
dumpType(Quantity::of(9, 'm²')->sqrt());
dumpType(Quantity::of(4, 'ha')->sqrt());
dumpType(Quantity::of(27, 'km³')->root(3));
dumpType(Quantity::of(16, 'm²/s²')->sqrt());
Quantity::of(4, 'm')->sqrt();
Quantity::of(4, 'degC')->root(2);
dumpType(Quantity::of(5, 'km')->round(2));
dumpType(Quantity::of(5, 'km')->floor());
dumpType(Quantity::of(5, 'km')->ceil());
dumpType(Quantity::sum(Quantity::of(5, 'km'), Quantity::of(3, 'mi')));
dumpType(Quantity::average([Quantity::of(5, 'km'), Quantity::of(3, 'km')]));
dumpType(Quantity::min(Quantity::of(5, 'kg'), Quantity::of(3, 'lb')));
dumpType(Quantity::max(...[Quantity::of(5, 'kg'), Quantity::of(3, 'kg')]));
dumpType(\Unitary\quantity(5, 'kg'));
dumpType(\Unitary\quantity('5 ft 11 in'));
\Unitary\quantity('5', 'florbs');
dumpType(\Unitary\try_convert('5 kg'));
dumpType(\Unitary\Unitary::tryConvert('5 km in mi'));
\Unitary\try_convert('5 florbs');
$length->isBetween(Quantity::of(1, 'm'), Quantity::of(3, 's'));
$length->isEqualTo(Quantity::of(1, 'ft'), Quantity::of(1, 'cm'));
$length->canConvertTo('florbs');
$length->plus('50 cm');
$length->plus('5 kg');
$length->isBetween('1 m', '3 s');
$length->plus('5 florbs');
$length->gt('5 kg');
dumpType(convert('how many cm in 5 ft?'));
dumpType(convert('what is 5 kg in lb'));
convert('how many metres are in 5 kg');
