<?php

declare(strict_types=1);

namespace Unitary\Tests\Laravel\Livewire;

use Livewire\LivewireServiceProvider;
use Unitary\Laravel\UnitaryServiceProvider;
use Unitary\Tests\Laravel\TestCase;

abstract class LivewireTestCase extends TestCase
{
    protected function setUp(): void
    {
        if (! class_exists(LivewireServiceProvider::class)) {
            $this->markTestSkipped('Livewire is not installed.');
        }

        parent::setUp();
    }

    protected function getPackageProviders($app): array
    {
        return [LivewireServiceProvider::class, UnitaryServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
    }
}
