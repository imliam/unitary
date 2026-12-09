<?php

declare(strict_types=1);

namespace Unitary\Tests\Laravel\Filament;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Livewire\LivewireServiceProvider;
use Unitary\Laravel\UnitaryServiceProvider;
use Unitary\Tests\Laravel\Livewire\LivewireTestCase;

abstract class FilamentTestCase extends LivewireTestCase
{
    protected function setUp(): void
    {
        if (! class_exists(SupportServiceProvider::class)) {
            $this->markTestSkipped('Filament is not installed.');
        }

        parent::setUp();
    }

    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            SchemasServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            TablesServiceProvider::class,
            UnitaryServiceProvider::class,
        ];
    }
}
