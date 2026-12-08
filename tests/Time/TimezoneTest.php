<?php

declare(strict_types=1);

use Unitary\Exceptions\ParseException;
use Unitary\Time\Timezone;

it('resolves IANA identifiers case-insensitively', function (string $input, string $expected) {
    expect(Timezone::resolve($input)->getName())->toBe($expected);
})->with([
    ['Europe/London', 'Europe/London'],
    ['europe/london', 'Europe/London'],
    ['AMERICA/NEW_YORK', 'America/New_York'],
    ['America/Argentina/Buenos_Aires', 'America/Argentina/Buenos_Aires'],
    ['US/Eastern', 'US/Eastern'],
]);

it('resolves UTC aliases', function (string $input) {
    expect(Timezone::resolve($input)->getName())->toBe('UTC');
})->with(['UTC', 'utc', 'GMT', 'Z', 'UT']);

it('resolves offsets', function (string $input, string $expected) {
    expect(Timezone::resolve($input)->getName())->toBe($expected);
})->with([
    ['+05:30', '+05:30'],
    ['-0800', '-08:00'],
    ['+01', '+01:00'],
    ['UTC+1', '+01:00'],
    ['GMT-5', '-05:00'],
    ['UTC+05:30', '+05:30'],
    ['utc + 9', '+09:00'],
    ['UTC-3:30', '-03:30'],
]);

it('rejects out-of-range or ambiguous offsets', function (string $input) {
    expect(Timezone::tryResolve($input))->toBeNull();
})->with(['+15:00', 'UTC+3:75', '-5', '+1', '23']);

it('resolves standard and daylight abbreviations to their fixed offsets', function (string $input, string $offset) {
    $zone = Timezone::resolve($input);
    $summer = new DateTimeImmutable('2026-07-01 12:00', new DateTimeZone('UTC'));
    $winter = new DateTimeImmutable('2026-01-15 12:00', new DateTimeZone('UTC'));

    // The same offset whatever the date: EST is -05:00 even when New York is on EDT.
    expect((new DateTimeImmutable('@'.$summer->getTimestamp()))->setTimezone($zone)->format('P'))->toBe($offset)
        ->and((new DateTimeImmutable('@'.$winter->getTimestamp()))->setTimezone($zone)->format('P'))->toBe($offset);
})->with([
    ['EST', '-05:00'],
    ['est', '-05:00'],
    ['EDT', '-04:00'],
    ['CST', '-06:00'],
    ['CDT', '-05:00'],
    ['MST', '-07:00'],
    ['MDT', '-06:00'],
    ['PST', '-08:00'],
    ['PDT', '-07:00'],
    ['AKST', '-09:00'],
    ['HDT', '-09:00'],
    ['NST', '-03:30'],
    ['CLT', '-04:00'],
    ['BST', '+01:00'],
    ['WET', '+00:00'],
    ['CET', '+01:00'],
    ['CEST', '+02:00'],
    ['EET', '+02:00'],
    ['EEST', '+03:00'],
    ['ACDT', '+10:30'],
    ['AEST', '+10:00'],
    ['AEDT', '+11:00'],
    ['NZST', '+12:00'],
    ['NZDT', '+13:00'],
]);

it('keeps the zone name for fixed-offset abbreviations PHP knows', function () {
    expect(Timezone::resolve('EST')->getName())->toBe('EST')
        ->and(Timezone::resolve('BST')->getName())->toBe('BST')
        // PHP's own HDT is the historical -09:30, so a plain offset is used instead.
        ->and(Timezone::resolve('HDT')->getName())->toBe('-09:00');
});

it('resolves generic and DST-free abbreviations to zones', function (string $input, string $expected) {
    expect(Timezone::resolve($input)->getName())->toBe($expected);
})->with([
    ['ET', 'America/New_York'],
    ['CT', 'America/Chicago'],
    ['MT', 'America/Denver'],
    ['PT', 'America/Los_Angeles'],
    ['HST', 'Pacific/Honolulu'],
    ['IST', 'Asia/Kolkata'],
    ['JST', 'Asia/Tokyo'],
    ['KST', 'Asia/Seoul'],
    ['SGT', 'Asia/Singapore'],
    ['HKT', 'Asia/Hong_Kong'],
]);

it('resolves the last segment of backward-compatible links', function (string $input, string $expected) {
    expect(Timezone::resolve($input)->getName())->toBe($expected);
})->with([
    ['Calcutta', 'Asia/Calcutta'],
    ['Arizona', 'US/Arizona'],
    ['Katmandu', 'Asia/Katmandu'],
    ['Rangoon', 'Asia/Rangoon'],
]);

it('does not index vague region names from backward-compatible links', function (string $input) {
    expect(Timezone::tryResolve($input))->toBeNull();
})->with(['north', 'East', 'general', 'Central', 'pacific']);

it('only matches word-like abbreviations in upper case', function () {
    expect(Timezone::resolve('CAT')->getName())->toBe('Africa/Maputo')
        ->and(Timezone::tryResolve('cat'))->toBeNull()
        ->and(Timezone::tryResolve('art'))->toBeNull()
        ->and(Timezone::tryResolve('eat'))->toBeNull();
});

it('resolves city names from identifier segments', function (string $input, string $expected) {
    expect(Timezone::resolve($input)->getName())->toBe($expected);
})->with([
    ['Tokyo', 'Asia/Tokyo'],
    ['tokyo', 'Asia/Tokyo'],
    ['new york', 'America/New_York'],
    ['New_York', 'America/New_York'],
    ['Los Angeles', 'America/Los_Angeles'],
    ['Sao Paulo', 'America/Sao_Paulo'],
    ['São Paulo', 'America/Sao_Paulo'],
    ['London', 'Europe/London'],
    ['Paris', 'Europe/Paris'],
    ['Sydney', 'Australia/Sydney'],
    ['Buenos Aires', 'America/Argentina/Buenos_Aires'],
    ['port-au-prince', 'America/Port-au-Prince'],
    ['Hong Kong', 'Asia/Hong_Kong'],
]);

it('resolves curated cities and countries', function (string $input, string $expected) {
    expect(Timezone::resolve($input)->getName())->toBe($expected);
})->with([
    ['San Francisco', 'America/Los_Angeles'],
    ['Seattle', 'America/Los_Angeles'],
    ['Boston', 'America/New_York'],
    ['Washington DC', 'America/New_York'],
    ['Miami', 'America/New_York'],
    ['Dallas', 'America/Chicago'],
    ['Houston', 'America/Chicago'],
    ['Beijing', 'Asia/Shanghai'],
    ['Mumbai', 'Asia/Kolkata'],
    ['Delhi', 'Asia/Kolkata'],
    ['Japan', 'Asia/Tokyo'],
    ['India', 'Asia/Kolkata'],
    ['UK', 'Europe/London'],
    ['Germany', 'Europe/Berlin'],
]);

it('passes DateTimeZone instances through', function () {
    $zone = new DateTimeZone('Asia/Tokyo');

    expect(Timezone::resolve($zone))->toBe($zone);
});

it('throws for unknown zones', function (string $input) {
    expect(fn () => Timezone::resolve($input))->toThrow(ParseException::class);
})->with(['Narnia', '', 'GBP', 'km', '#fff', 'red']);

it('calculates the offset between zones at a given instant', function () {
    $summer = new DateTimeImmutable('2026-07-01 12:00', new DateTimeZone('UTC'));
    $winter = new DateTimeImmutable('2026-01-15 12:00', new DateTimeZone('UTC'));
    // 2026-03-15: US is on DST (from 8 March), UK is not (until 29 March).
    $gap = new DateTimeImmutable('2026-03-15 12:00', new DateTimeZone('UTC'));

    expect(Timezone::offsetBetween('Europe/London', 'America/New_York', $summer))->toBe(-5 * 3600)
        ->and(Timezone::offsetBetween('Europe/London', 'America/New_York', $winter))->toBe(-5 * 3600)
        ->and(Timezone::offsetBetween('Europe/London', 'America/New_York', $gap))->toBe(-4 * 3600)
        ->and(Timezone::offsetBetween('UTC', 'IST', $summer))->toBe(19800)
        ->and(Timezone::offsetBetween('EST', 'UTC', $summer))->toBe(5 * 3600)
        ->and(Timezone::offsetBetween('Tokyo', 'UTC', $summer))->toBe(-9 * 3600);
});
