<?php

declare(strict_types=1);

namespace Unitary\Time;

/**
 * Which instant a wall-clock time means when the clocks change.
 *
 * When the clocks go back, a repeated time happens twice: Earlier picks the first
 * (still on summer time) and Later the second. When the clocks go forward, a skipped
 * time never happens: Earlier reads it with the offset from after the change and Later
 * with the one from before, so with a one-hour change, 02:30 becomes 01:30 or 03:30.
 * Later is the usual "shift forward". Reject throws a ParseException instead.
 */
enum Disambiguation: string
{
    case Earlier = 'earlier';
    case Later = 'later';
    case Reject = 'reject';
}
