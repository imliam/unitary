<?php

declare(strict_types=1);

use Livewire\Livewire;
use Unitary\Quantity;
use Unitary\Tests\Laravel\Fixtures\ParcelForm;
use Unitary\Tests\Laravel\Livewire\LivewireTestCase;

uses(LivewireTestCase::class);

it('keeps a quantity in a property across requests', function () {
    Livewire::test(ParcelForm::class, ['initial' => '5 kg'])
        ->call('double')
        ->assertSet('weight', fn (Quantity $weight) => $weight->isEqualTo(Quantity::parse('10 kg')) && $weight->unit()->symbol() === 'kg')
        ->assertSnapshotSet('weight', '10 kg');
});

it('restores a quantity exactly when its text comes back unchanged', function () {
    $component = Livewire::test(ParcelForm::class, ['initial' => '1 m'])
        ->set('weight', Quantity::parse('1 m')->dividedBy(3));

    $text = $component->snapshot['data']['weight'][0];

    $component->set('weight', $text)
        ->assertSet('weight', fn (Quantity $weight) => $weight->value()->isEqualTo(Brick\Math\BigRational::of('1/3')));
});

it('reads text typed into a bound input', function () {
    Livewire::test(ParcelForm::class, ['initial' => '5 kg'])
        ->set('weight', '2 lb 3 oz')
        ->assertHasNoErrors()
        ->assertSet('weight', fn (Quantity $weight) => $weight->to('oz')->isEqualTo(Quantity::parse('35 oz')));
});

it('reads a bare number in the unit the property held', function () {
    Livewire::test(ParcelForm::class, ['initial' => '5 kg'])
        ->set('weight', '7')
        ->assertSet('weight', fn (Quantity $weight) => (string) $weight === '7 kg');
});

it('reads text into a property that was null', function () {
    Livewire::test(ParcelForm::class)
        ->set('weight', '3 ft')
        ->assertSet('weight', fn (Quantity $weight) => (string) $weight === '3 ft');
});

it('reads text in the app locale', function () {
    app()->setLocale('de');

    Livewire::test(ParcelForm::class, ['initial' => '5 kg'])
        ->set('weight', '1,5 kg')
        ->assertSet('weight', fn (Quantity $weight) => (string) $weight === '1.5 kg')
        ->assertSnapshotSet('weight', extension_loaded('intl') ? '1,5 kg' : '1.5 kg');
});

it('clears the property when the input is emptied', function () {
    Livewire::test(ParcelForm::class, ['initial' => '5 kg'])
        ->set('weight', '')
        ->assertSet('weight', null);
});

it('keeps the last value and adds an error for text that is not a quantity', function () {
    Livewire::test(ParcelForm::class, ['initial' => '5 kg'])
        ->set('weight', 'five florbs')
        ->assertHasErrors(['weight'])
        ->assertSee('The weight must be a valid quantity, such as &quot;5 kg&quot;.', false)
        ->assertSet('weight', fn (Quantity $weight) => (string) $weight === '5 kg')
        ->set('weight', '6 kg')
        ->assertHasNoErrors();
});

it('rejects a different kind of quantity than the property held', function () {
    Livewire::test(ParcelForm::class, ['initial' => '5 kg'])
        ->set('weight', '5 m')
        ->assertHasErrors(['weight'])
        ->assertSee('The weight must be a valid mass.')
        ->assertSet('weight', fn (Quantity $weight) => (string) $weight === '5 kg');
});

it('adds an error when text for a null property is not a quantity', function () {
    Livewire::test(ParcelForm::class)
        ->set('weight', 'nonsense')
        ->assertHasErrors(['weight'])
        ->assertSet('weight', null);
});

it('holds quantities in untyped properties', function () {
    Livewire::test(ParcelForm::class)
        ->set('anything', Quantity::parse('£23'))
        ->assertSnapshotSet('anything', '£23.00')
        ->set('anything', '£24.50')
        ->assertSet('anything', fn (Quantity $price) => $price->isEqualTo(Quantity::parse('£24.50')));
});
