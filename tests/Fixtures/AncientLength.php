<?php

declare(strict_types=1);

namespace Unitary\Tests\Fixtures;

use Unitary\Concerns\IsMeasurementUnit;
use Unitary\Dimension;
use Unitary\MeasurementUnit;
use Unitary\UnitDefinition;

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
            self::Cubit => UnitDefinition::of('cubit', '0.4572'),
            self::Span => UnitDefinition::of('span', '0.2286'),
        };
    }
}
