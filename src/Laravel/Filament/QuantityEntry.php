<?php

declare(strict_types=1);

namespace Unitary\Laravel\Filament;

use Filament\Infolists\Components\TextEntry;

/**
 * An infolist entry for quantities:
 *
 *     QuantityEntry::make('distance')->decimals(0)->usage('road')
 */
class QuantityEntry extends TextEntry
{
    use FormatsQuantities;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpQuantityFormatting();
    }
}
