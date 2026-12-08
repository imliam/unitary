<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

uses(Unitary\Tests\Laravel\TestCase::class);

it('creates a wide value column for a fixed-unit quantity', function () {
    Schema::create('crates', function (Blueprint $table) {
        $table->quantity('weight');
        $table->quantity('volume', nullable: true);
    });

    $columns = collect(Schema::getColumns('crates'))->keyBy('name');

    expect($columns->keys()->all())->toBe(['weight', 'volume'])
        ->and($columns['weight']['nullable'])->toBeFalse()
        ->and($columns['volume']['nullable'])->toBeTrue();
});

it('creates value and unit columns for a quantity that keeps its unit', function () {
    Schema::create('crates', function (Blueprint $table) {
        $table->quantity('height', withUnit: true, nullable: true);
    });

    $columns = collect(Schema::getColumns('crates'))->keyBy('name');

    expect($columns->keys()->all())->toBe(['height_value', 'height_unit'])
        ->and($columns['height_unit']['nullable'])->toBeTrue();
});

it('sizes the columns to hold Unitary\'s values exactly', function () {
    $table = new Blueprint(Schema::getConnection(), 'crates');
    $table->quantity('weight');
    $table->quantity('height', withUnit: true);

    $columns = collect($table->getColumns())->keyBy('name');

    expect($columns['weight']->get('type'))->toBe('decimal')
        ->and($columns['weight']->get('total'))->toBe(38)
        ->and($columns['weight']->get('places'))->toBe(20)
        ->and($columns['height_value']->get('places'))->toBe(20)
        ->and($columns['height_unit']->get('type'))->toBe('string')
        ->and($columns['height_unit']->get('length'))->toBe(64);
});

it('drops a quantity\'s columns', function () {
    Schema::create('crates', function (Blueprint $table) {
        $table->id();
        $table->quantity('weight');
        $table->quantity('height', withUnit: true);
    });

    Schema::table('crates', function (Blueprint $table) {
        $table->dropQuantity('weight');
        $table->dropQuantity('height', withUnit: true);
    });

    expect(collect(Schema::getColumns('crates'))->pluck('name')->all())->toBe(['id']);
});
