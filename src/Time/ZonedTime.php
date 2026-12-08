<?php

declare(strict_types=1);

namespace Unitary\Time;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use JsonSerializable;
use Stringable;
use Unitary\Exceptions\ParseException;

/**
 * An instant in time viewed from a particular timezone.
 */
final readonly class ZonedTime implements JsonSerializable, Stringable
{
    /**
     * Inputs must contain at least one of these to be treated as a time, so things
     * like "23 GBP" or "5 km" are never mistaken for one.
     */
    private const TIME_LIKE = '/
        \d{1,2}:\d{2}
        | \b\d{1,2}\s*(?:am|pm|a\.m\.|p\.m\.)(?![a-z])
        | \d{4}-\d{2}-\d{2}
        | \b\d{1,2}\/\d{1,2}\/\d{2,4}\b
        | ^@\d+$
        | \b(?:now|today|tomorrow|yesterday|noon|midday|midnight)\b
        | \b(?:mon|tue|tues|wed|thu|thur|thurs|fri|sat|sun)(?:day|nesday|sday|rsday|urday)?\b
        | \b(?:jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\s+\d{1,2}\b
        | \b\d{1,2}(?:st|nd|rd|th)?\s+(?:jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)
    /xi';

    private function __construct(private DateTimeImmutable $dateTime)
    {
    }

    /**
     * Strings are read as wall-clock time in $zone (unless they carry their own offset).
     * DateTime objects keep their instant and are moved into $zone.
     *
     * $skipped and $repeated choose the instant for wall-clock times the clocks skip
     * when they go forward, or repeat when they go back.
     *
     * @throws ParseException
     */
    public static function of(
        DateTimeInterface|string $time,
        DateTimeZone|string|null $zone = null,
        Disambiguation $skipped = Disambiguation::Reject,
        Disambiguation $repeated = Disambiguation::Earlier,
    ): self {
        $zone = $zone === null ? null : Timezone::resolve($zone);

        if ($time instanceof DateTimeInterface) {
            $dateTime = DateTimeImmutable::createFromInterface($time);

            return new self($zone === null ? $dateTime : $dateTime->setTimezone($zone));
        }

        if ($zone === null) {
            return self::parse($time, $skipped, $repeated);
        }

        return self::create($time, $zone, $skipped, $repeated) ?? throw ParseException::cannotParse($time, 'time');
    }

    /**
     * Parses freeform input such as "10am EST", "2026-10-01 10:00 Europe/London",
     * "tomorrow 9am New York", "14:00 UTC+2" or just "Tokyo" (now, in Tokyo).
     *
     * $skipped and $repeated choose the instant for wall-clock times the clocks skip
     * when they go forward, or repeat when they go back.
     *
     * @throws ParseException
     */
    public static function parse(
        string $input,
        Disambiguation $skipped = Disambiguation::Reject,
        Disambiguation $repeated = Disambiguation::Earlier,
    ): self {
        return self::read($input, $skipped, $repeated) ?? throw ParseException::cannotParse($input, 'time');
    }

    /**
     * Like parse(), but null instead of an exception, including for wall-clock times
     * that $skipped or $repeated rejects.
     */
    public static function tryParse(
        string $input,
        Disambiguation $skipped = Disambiguation::Reject,
        Disambiguation $repeated = Disambiguation::Earlier,
    ): ?self {
        try {
            return self::read($input, $skipped, $repeated);
        } catch (ParseException) {
            return null;
        }
    }

    /**
     * @throws ParseException for a skipped or repeated wall-clock time the policy rejects
     */
    private static function read(string $input, Disambiguation $skipped, Disambiguation $repeated): ?self
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        $zone = Timezone::tryResolve($input);

        if ($zone !== null) {
            return new self(new DateTimeImmutable('now', $zone));
        }

        $tokens = preg_split('/\s+/', $input) ?: [];
        $count = count($tokens);

        // Longest zone first, so "9am New York" picks "New York" rather than "York".
        for ($length = $count - 1; $length >= 1; $length--) {
            $candidates = [
                [implode(' ', array_slice($tokens, $count - $length)), implode(' ', array_slice($tokens, 0, $count - $length))],
                [implode(' ', array_slice($tokens, 0, $length)), implode(' ', array_slice($tokens, $length))],
            ];

            foreach ($candidates as [$zoneText, $timeText]) {
                $zone = Timezone::tryResolve($zoneText);

                if ($zone === null) {
                    continue;
                }

                $timeText = (string) preg_replace('/^(?:in|at)\s+|\s+(?:in|at)$/i', '', $timeText);
                $time = self::create($timeText, $zone, $skipped, $repeated);

                if ($time !== null) {
                    return $time;
                }
            }
        }

        $time = self::create($input, new DateTimeZone(date_default_timezone_get()), $skipped, $repeated, moveToZone: false);

        // PHP reads abbreviations itself, including words like "cat" that Timezone only
        // accepts in upper case; don't let them in through the back door.
        if ($time !== null && Timezone::isWordlike($time->zone()->getName())) {
            return null;
        }

        return $time;
    }

    /**
     * @throws ParseException
     */
    public function to(DateTimeZone|string $zone): self
    {
        return new self($this->dateTime->setTimezone(Timezone::resolve($zone)));
    }

    public function dateTime(): DateTimeImmutable
    {
        return $this->dateTime;
    }

    public function zone(): DateTimeZone
    {
        return $this->dateTime->getTimezone();
    }

    public function timestamp(): int
    {
        return $this->dateTime->getTimestamp();
    }

    /**
     * The UTC offset in effect at this instant, e.g. "+01:00".
     */
    public function offset(): string
    {
        return $this->dateTime->format('P');
    }

    /**
     * The zone abbreviation in effect at this instant, e.g. "BST". Zones without an
     * abbreviation return their offset.
     */
    public function abbreviation(): string
    {
        return $this->dateTime->format('T');
    }

    public function format(string $format = 'Y-m-d H:i:s T'): string
    {
        return $this->dateTime->format($format);
    }

    /**
     * ISO 8601 with the zone name appended, e.g. "2026-10-01T10:00:00+01:00[Europe/London]".
     */
    public function toString(): string
    {
        $iso = $this->dateTime->format(DateTimeInterface::ATOM);
        $name = $this->zone()->getName();

        return $name === $this->offset() ? $iso : "{$iso}[{$name}]";
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * @return array{datetime: string, timezone: string, offset: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'datetime' => $this->dateTime->format(DateTimeInterface::ATOM),
            'timezone' => $this->zone()->getName(),
            'offset' => $this->offset(),
        ];
    }

    /**
     * Reads $time as wall-clock time in $zone. If $time carries its own offset, the result
     * is moved into $zone when $moveToZone is set, otherwise it keeps that offset.
     *
     * A time skipped by a DST change ("2:30am" when clocks go from 2am to 3am), or
     * repeated by one ("1:30am" when clocks go from 2am back to 1am), is resolved by
     * $skipped or $repeated.
     *
     * @throws ParseException for a skipped or repeated time the policy rejects
     */
    private static function create(
        string $time,
        DateTimeZone $zone,
        Disambiguation $skipped,
        Disambiguation $repeated,
        bool $moveToZone = true,
    ): ?self {
        if (preg_match(self::TIME_LIKE, $time) !== 1) {
            return null;
        }

        try {
            $dateTime = new DateTimeImmutable($time, $zone);
        } catch (Exception) {
            return null;
        }

        $errors = DateTimeImmutable::getLastErrors();

        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            return null;
        }

        $parsed = date_parse($time);
        $hour = $parsed['hour'];
        $minute = $parsed['minute'];

        if (($parsed['zone_type'] ?? null) === null && is_int($hour) && is_int($minute) && self::keepsTimeOfDay($parsed)) {
            $second = is_int($parsed['second']) ? $parsed['second'] : 0;
            // PHP moves a skipped time forward, which can change the date when a whole day is
            // skipped, so prefer the date as written.
            $date = is_int($parsed['year']) && is_int($parsed['month']) && is_int($parsed['day']) && ! is_array($parsed['relative'] ?? null)
                ? sprintf('%04d-%02d-%02d', $parsed['year'], $parsed['month'], $parsed['day'])
                : $dateTime->format('Y-m-d');
            $dateTime = self::disambiguate($dateTime, $date, $hour, $minute, $second, $skipped, $repeated, $time);
        }

        return new self($moveToZone ? $dateTime->setTimezone($zone) : $dateTime);
    }

    /**
     * @param  array<string, mixed>  $parsed  from date_parse()
     */
    private static function keepsTimeOfDay(array $parsed): bool
    {
        $relative = $parsed['relative'] ?? null;

        return ! is_array($relative) || ($relative['hour'] === 0 && $relative['minute'] === 0 && $relative['second'] === 0);
    }

    /**
     * Picks the instant for the wall-clock time $hour:$minute:$second on $date,
     * when a clock change around then skips or repeats it.
     *
     * A change from offset p to n at instant T skips (n > p) or repeats (n < p) the wall
     * clock times from T + min(p, n) up to T + max(p, n). For such a time w, reading it
     * with each offset gives the two candidate instants w - max(p, n) and w - min(p, n).
     *
     * @throws ParseException
     */
    private static function disambiguate(
        DateTimeImmutable $dateTime,
        string $date,
        int $hour,
        int $minute,
        int $second,
        Disambiguation $skipped,
        Disambiguation $repeated,
        string $input,
    ): DateTimeImmutable {
        $zone = $dateTime->getTimezone();
        $wallClock = (new DateTimeImmutable(sprintf('%s %02d:%02d:%02d', $date, $hour, $minute, $second), new DateTimeZone('UTC')))->getTimestamp();
        // Fixed-offset zones have no transitions (PHP returns false, though its stubs say otherwise).
        $transitions = $zone->getTransitions($wallClock - 2 * 86400, $wallClock + 2 * 86400) ?: [];

        for ($i = 1; $i < count($transitions); $i++) {
            $before = (int) $transitions[$i - 1]['offset'];
            $after = (int) $transitions[$i]['offset'];
            $earlier = $wallClock - max($before, $after);
            $later = $wallClock - min($before, $after);
            $at = (int) $transitions[$i]['ts'];

            if ($before === $after || $at <= $earlier || $at > $later) {
                continue;
            }

            $goesForward = $after > $before;

            $instant = match ($goesForward ? $skipped : $repeated) {
                Disambiguation::Earlier => $earlier,
                Disambiguation::Later => $later,
                Disambiguation::Reject => throw ParseException::cannotParse($input, 'time', sprintf(
                    $goesForward
                        ? '%02d:%02d doesn\'t exist in %s on %s, because the clocks go forward then'
                        : '%02d:%02d happens twice in %s on %s, because the clocks go back then',
                    $hour,
                    $minute,
                    $zone->getName(),
                    $date,
                )),
            };

            if ($instant === $dateTime->getTimestamp()) {
                return $dateTime;
            }

            $moved = DateTimeImmutable::createFromFormat('U.u', sprintf('%d.%s', $instant, $dateTime->format('u')));

            return $moved === false ? $dateTime->setTimestamp($instant) : $moved->setTimezone($zone);
        }

        return $dateTime;
    }
}
