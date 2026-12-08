<?php

declare(strict_types=1);

use Unitary\Exceptions\ParseException;
use Unitary\Time\Disambiguation;
use Unitary\Time\ZonedTime;

it('creates from a string and zone', function () {
    $time = ZonedTime::of('2026-10-01 10:00', 'Europe/London');

    expect($time->format('Y-m-d H:i'))->toBe('2026-10-01 10:00')
        ->and($time->zone()->getName())->toBe('Europe/London')
        ->and($time->offset())->toBe('+01:00')
        ->and($time->abbreviation())->toBe('BST');
});

it('keeps the instant of DateTime objects and moves them into the zone', function () {
    $utc = new DateTime('2026-10-01 09:00', new DateTimeZone('UTC'));

    $time = ZonedTime::of($utc, 'Asia/Tokyo');

    expect($time->format('H:i'))->toBe('18:00')
        ->and($time->timestamp())->toBe($utc->getTimestamp())
        ->and(ZonedTime::of($utc)->zone()->getName())->toBe('UTC');
});

it('converts between zones', function () {
    $time = ZonedTime::of('2026-10-01 10:00', 'Europe/London')->to('America/New_York');

    expect($time->format('Y-m-d H:i T'))->toBe('2026-10-01 05:00 EDT');
});

it('converts across the date line', function () {
    expect(ZonedTime::of('2026-10-01 22:00', 'UTC')->to('Pacific/Auckland')->format('Y-m-d H:i'))
        ->toBe('2026-10-02 11:00');
});

it('handles the London DST switch on 2026-03-29', function () {
    $before = ZonedTime::of('2026-03-29 00:30', 'UTC')->to('London');
    $after = ZonedTime::of('2026-03-29 01:30', 'UTC')->to('London');

    expect($before->format('H:i T'))->toBe('00:30 GMT')
        ->and($after->format('H:i T'))->toBe('02:30 BST');
});

it('handles the US DST switch on 2026-03-08', function () {
    $before = ZonedTime::of('2026-03-08 01:30', 'America/New_York')->to('UTC');
    $after = ZonedTime::of('2026-03-08 03:30', 'America/New_York')->to('UTC');

    expect($before->format('H:i'))->toBe('06:30')
        ->and($after->format('H:i'))->toBe('07:30');
});

it('reads standard and daylight abbreviations as fixed offsets', function (string $input, string $offset) {
    expect(ZonedTime::parse($input)->offset())->toBe($offset)
        ->and(ZonedTime::parse($input)->format('H:i'))->toBe('10:00');
})->with([
    // Each abbreviation names one offset, whatever DST is doing on that date.
    ['2026-07-01 10:00 EST', '-05:00'],
    ['2026-01-15 10:00 EDT', '-04:00'],
    ['2026-01-15 10:00 BST', '+01:00'],
    ['2026-07-01 10:00 MST', '-07:00'],
    ['2026-07-01 10:00 PST', '-08:00'],
    ['2026-01-15 10:00 CEST', '+02:00'],
]);

it('follows DST for generic abbreviations', function () {
    expect(ZonedTime::parse('2026-07-01 10:00 ET')->offset())->toBe('-04:00')
        ->and(ZonedTime::parse('2026-01-15 10:00 ET')->offset())->toBe('-05:00')
        ->and(ZonedTime::of('2026-07-01 10:00', 'EST')->offset())->toBe('-05:00');
});

it('rejects wall-clock times skipped when the clocks go forward', function (string $input) {
    expect(ZonedTime::tryParse($input))->toBeNull()
        ->and(fn () => ZonedTime::parse($input))->toThrow(ParseException::class, "doesn't exist");
})->with([
    // America/New_York: 02:00 EST jumps to 03:00 EDT on 2026-03-08.
    '2026-03-08 2:30am New York',
    // Europe/London: 01:00 GMT jumps to 02:00 BST on 2026-03-29.
    '2026-03-29 1:30am London',
]);

it('rejects skipped times given with a zone argument too', function () {
    ZonedTime::of('2026-03-08 02:30', 'America/New_York');
})->throws(ParseException::class, "02:30 doesn't exist in America/New_York on 2026-03-08");

it('picks the earlier of two repeated wall-clock times', function (string $input, string $expected) {
    expect(ZonedTime::parse($input)->toString())->toBe($expected);
})->with([
    // When the clocks go back, 01:30 (or 02:30 in Sydney) happens twice; the first is still on summer time.
    ['2026-11-01 1:30am New York', '2026-11-01T01:30:00-04:00[America/New_York]'],
    ['2026-10-25 1:30am London', '2026-10-25T01:30:00+01:00[Europe/London]'],
    ['2026-04-05 2:30am Sydney', '2026-04-05T02:30:00+11:00[Australia/Sydney]'],
]);

it('resolves skipped wall-clock times when asked to', function (string $input, Disambiguation $skipped, string $expected) {
    expect(ZonedTime::parse($input, skipped: $skipped)->toString())->toBe($expected)
        ->and(ZonedTime::tryParse($input, skipped: $skipped)?->toString())->toBe($expected);
})->with([
    // Earlier reads the time with the offset from after the change, Later with the one from before.
    ['2026-03-08 2:30am New York', Disambiguation::Earlier, '2026-03-08T01:30:00-05:00[America/New_York]'],
    ['2026-03-08 2:30am New York', Disambiguation::Later, '2026-03-08T03:30:00-04:00[America/New_York]'],
    ['2026-03-08 2:00am New York', Disambiguation::Later, '2026-03-08T03:00:00-04:00[America/New_York]'],
    ['2026-03-29 1:30am London', Disambiguation::Earlier, '2026-03-29T00:30:00+00:00[Europe/London]'],
    // Lord Howe Island moves its clocks by half an hour, from 02:00 to 02:30.
    ['2026-10-04 2:15am Australia/Lord_Howe', Disambiguation::Earlier, '2026-10-04T01:45:00+10:30[Australia/Lord_Howe]'],
    ['2026-10-04 2:15am Australia/Lord_Howe', Disambiguation::Later, '2026-10-04T02:45:00+11:00[Australia/Lord_Howe]'],
    // Samoa skipped 30 December 2011 entirely, moving from -10:00 to +14:00.
    ['2011-12-30 10:00 Pacific/Apia', Disambiguation::Earlier, '2011-12-29T10:00:00-10:00[Pacific/Apia]'],
    ['2011-12-30 10:00 Pacific/Apia', Disambiguation::Later, '2011-12-31T10:00:00+14:00[Pacific/Apia]'],
]);

it('still rejects a skipped day by default', function () {
    ZonedTime::parse('2011-12-30 10:00 Pacific/Apia');
})->throws(ParseException::class, "10:00 doesn't exist in Pacific/Apia on 2011-12-30");

it('resolves repeated wall-clock times when asked to', function (string $input, Disambiguation $repeated, string $expected) {
    expect(ZonedTime::parse($input, repeated: $repeated)->toString())->toBe($expected);
})->with([
    ['2026-11-01 1:30am New York', Disambiguation::Earlier, '2026-11-01T01:30:00-04:00[America/New_York]'],
    ['2026-11-01 1:30am New York', Disambiguation::Later, '2026-11-01T01:30:00-05:00[America/New_York]'],
    ['2026-11-01 1:00am New York', Disambiguation::Later, '2026-11-01T01:00:00-05:00[America/New_York]'],
    ['2026-10-25 1:30am London', Disambiguation::Later, '2026-10-25T01:30:00+00:00[Europe/London]'],
    ['2026-04-05 2:30am Sydney', Disambiguation::Later, '2026-04-05T02:30:00+10:00[Australia/Sydney]'],
    ['2026-04-05 1:45am Australia/Lord_Howe', Disambiguation::Later, '2026-04-05T01:45:00+10:30[Australia/Lord_Howe]'],
]);

it('keeps the fraction of a second when moving a repeated time', function () {
    expect(ZonedTime::parse('2026-11-01 01:30:15.25 New York', repeated: Disambiguation::Later)->format('H:i:s.u P'))
        ->toBe('01:30:15.250000 -05:00');
});

it('rejects repeated wall-clock times when asked to', function () {
    expect(ZonedTime::tryParse('2026-11-01 1:30am New York', repeated: Disambiguation::Reject))->toBeNull()
        ->and(fn () => ZonedTime::of('2026-11-01 01:30', 'America/New_York', repeated: Disambiguation::Reject))
        ->toThrow(ParseException::class, '01:30 happens twice in America/New_York on 2026-11-01, because the clocks go back then')
        ->and(ZonedTime::parse('2026-11-01 2:00am New York', repeated: Disambiguation::Reject)->toString())
        ->toBe('2026-11-01T02:00:00-05:00[America/New_York]')
        ->and(ZonedTime::parse('2026-11-01 00:59 New York', repeated: Disambiguation::Reject)->toString())
        ->toBe('2026-11-01T00:59:00-04:00[America/New_York]');
});

it('passes the policy through of() with a zone', function () {
    expect(ZonedTime::of('2026-03-08 02:30', 'America/New_York', skipped: Disambiguation::Later)->format('H:i T'))->toBe('03:30 EDT')
        ->and(ZonedTime::of('2026-11-01 01:30', 'America/New_York', repeated: Disambiguation::Later)->format('H:i T'))->toBe('01:30 EST')
        ->and(ZonedTime::of('2026-11-01 01:30 New York', repeated: Disambiguation::Later)->format('H:i T'))->toBe('01:30 EST');
});

it('ignores the policy for times with their own offset and for ordinary times', function () {
    expect(ZonedTime::parse('2026-11-01 01:30 EDT', repeated: Disambiguation::Reject)->offset())->toBe('-04:00')
        ->and(ZonedTime::parse('2026-07-01 10:00 New York', skipped: Disambiguation::Earlier, repeated: Disambiguation::Later)->offset())->toBe('-04:00')
        ->and(ZonedTime::parse('2026-03-08 10:00 UTC+2', repeated: Disambiguation::Reject)->offset())->toBe('+02:00');
});

it('does not let PHP read word-like abbreviations in lower case', function () {
    expect(ZonedTime::tryParse('2026-10-01 10:00 cat'))->toBeNull()
        ->and(ZonedTime::tryParse('2026-10-01 10:00 eat'))->toBeNull()
        ->and(ZonedTime::parse('2026-10-01 10:00 CAT')->zone()->getName())->toBe('Africa/Maputo');
});

it('parses freeform input', function (string $input, string $expected) {
    expect(ZonedTime::parse($input)->format('Y-m-d H:i e'))->toBe($expected);
})->with([
    ['2026-10-01 10:00 Europe/London', '2026-10-01 10:00 Europe/London'],
    ['Europe/London 2026-10-01 10:00', '2026-10-01 10:00 Europe/London'],
    ['2026-10-01 14:00 UTC+2', '2026-10-01 14:00 +02:00'],
    ['2026-10-01 9:30 pm BST', '2026-10-01 21:30 BST'],
    ['2026-10-01 10am PST', '2026-10-01 10:00 PST'],
    ['2026-10-01 10am PT', '2026-10-01 10:00 America/Los_Angeles'],
    ['2026-10-01 10:00 Calcutta', '2026-10-01 10:00 Asia/Calcutta'],
    ['2026-10-01 10:00 New York', '2026-10-01 10:00 America/New_York'],
    ['2026-10-01 10:00 in Tokyo', '2026-10-01 10:00 Asia/Tokyo'],
    ['1 Oct 2026 10:00 Sao Paulo', '2026-10-01 10:00 America/Sao_Paulo'],
    ['2026-10-01T10:00:00+01:00', '2026-10-01 10:00 +01:00'],
    ['2026-10-01T10:00:00+01:00 Tokyo', '2026-10-01 18:00 Asia/Tokyo'],
]);

it('parses relative times in a zone', function () {
    $tokyo = new DateTimeZone('Asia/Tokyo');
    $tomorrow = (new DateTimeImmutable('tomorrow 9am', $tokyo))->format('Y-m-d H:i');

    expect(ZonedTime::parse('tomorrow 9am Tokyo')->format('Y-m-d H:i'))->toBe($tomorrow)
        ->and(ZonedTime::parse('tomorrow 9am New York')->zone()->getName())->toBe('America/New_York')
        ->and(ZonedTime::parse('10am EST')->format('H:i P'))->toBe('10:00 -05:00');
});

it('treats a bare zone as now in that zone', function () {
    $time = ZonedTime::parse('Tokyo');

    expect($time->zone()->getName())->toBe('Asia/Tokyo')
        ->and(abs($time->timestamp() - time()))->toBeLessThan(5)
        ->and(ZonedTime::parse('now Tokyo')->zone()->getName())->toBe('Asia/Tokyo');
});

it('refuses inputs that are not times', function (string $input) {
    expect(ZonedTime::tryParse($input))->toBeNull()
        ->and(fn () => ZonedTime::parse($input))->toThrow(ParseException::class);
})->with(['23', '23 GBP', '5 km', '#fff', 'red', '10 EST', '13\' 11"', '£23 in USD', '2026-02-30 10:00 UTC', '']);

it('throws for unknown target zones', function () {
    expect(fn () => ZonedTime::of('2026-10-01 10:00', 'UTC')->to('Narnia'))->toThrow(ParseException::class)
        ->and(fn () => ZonedTime::of('2026-10-01 10:00', 'Narnia'))->toThrow(ParseException::class);
});

it('formats as ISO 8601 with the zone name', function () {
    expect(ZonedTime::of('2026-10-01 10:00', 'Europe/London')->toString())
        ->toBe('2026-10-01T10:00:00+01:00[Europe/London]')
        ->and((string) ZonedTime::of('2026-10-01 10:00', 'UTC'))->toBe('2026-10-01T10:00:00+00:00[UTC]')
        ->and((string) ZonedTime::of('2026-10-01 10:00', '+05:30'))->toBe('2026-10-01T10:00:00+05:30');
});

it('serialises to JSON', function () {
    expect(json_encode(ZonedTime::of('2026-10-01 10:00', 'Europe/London')))
        ->toBe('{"datetime":"2026-10-01T10:00:00+01:00","timezone":"Europe\/London","offset":"+01:00"}');
});

it('accepts a custom format', function () {
    expect(ZonedTime::of('2026-10-01 10:00', 'JST')->format('D H:i T'))->toBe('Thu 10:00 JST')
        ->and(ZonedTime::of('2026-10-01 10:00', 'JST')->format())->toBe('2026-10-01 10:00:00 JST');
});
