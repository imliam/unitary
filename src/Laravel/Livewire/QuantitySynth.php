<?php

declare(strict_types=1);

namespace Unitary\Laravel\Livewire;

use Livewire\Component;
use Livewire\Mechanisms\HandleComponents\Synthesizers\Synth;
use Unitary\Exceptions\UnitaryException;
use Unitary\Laravel\InputLocale;
use Unitary\Quantity;

/**
 * Lets Livewire components hold quantities in public properties, and bind
 * them to text inputs with wire:model:
 *
 *     public ?Quantity $weight = null;
 *
 *     <input wire:model.blur="weight">
 *
 * The browser sees the quantity as text, like "5 kg". When that text comes back
 * unchanged, the exact quantity is restored from the snapshot. When it changes,
 * it's read in the input locale. Text that isn't a quantity, or is a different
 * kind of quantity than the property held before, leaves the property as it
 * was and adds an error under the property's name.
 */
final class QuantitySynth extends Synth
{
    /** @var string */
    public static $key = 'unitary-qty';

    public static function match(mixed $target): bool
    {
        return $target instanceof Quantity;
    }

    public static function matchByType(mixed $type): bool
    {
        return is_string($type) && is_a($type, Quantity::class, true);
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>  $target
     * @return array{string, array{quantity: array<string, string>, text: string}}
     */
    public function dehydrate(Quantity $target): array
    {
        $text = self::text($target);

        return [$text, ['quantity' => $target->jsonSerialize(), 'text' => $text]];
    }

    /**
     * @param  array<array-key, mixed>  $meta
     * @return ?\Unitary\Quantity<\Unitary\Unit>
     */
    public function hydrate(mixed $value, array $meta): ?Quantity
    {
        $previous = is_array($meta['quantity'] ?? null) ? Quantity::fromJson($meta['quantity']) : null;

        if ($previous !== null && $value === ($meta['text'] ?? null)) {
            return $previous;
        }

        return $this->read($value, $previous);
    }

    /**
     * A property that was null last time has no snapshot meta, so Livewire comes
     * here when it's typed as a Quantity.
     *
     * @return ?\Unitary\Quantity<\Unitary\Unit>
     */
    public function hydrateFromType(string $type, mixed $value): ?Quantity
    {
        return $this->read($value, null);
    }

    /**
     * @param  ?\Unitary\Quantity<\Unitary\Unit>  $previous
     * @return ?\Unitary\Quantity<\Unitary\Unit>
     */
    private function read(mixed $value, ?Quantity $previous): ?Quantity
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            $this->clearError();

            return null;
        }

        if ($value instanceof Quantity) {
            return $value;
        }

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return $this->fail('quantity', [], $previous);
        }

        try {
            $quantity = InputLocale::quantity($value, $previous?->dimension(), $previous?->unit());
        } catch (UnitaryException) {
            $quantity = null;
        }

        if ($quantity === null) {
            return $this->fail('quantity', [], $previous);
        }

        if ($previous !== null && $quantity->dimension() !== $previous->dimension()) {
            return $this->fail('dimension', ['dimension' => $previous->dimension()->label()], $previous);
        }

        $this->clearError();

        return $quantity;
    }

    /**
     * @param  array<string, string>  $replace
     * @param  ?\Unitary\Quantity<\Unitary\Unit>  $previous
     * @return ?\Unitary\Quantity<\Unitary\Unit>
     */
    private function fail(string $reason, array $replace, ?Quantity $previous): ?Quantity
    {
        $component = $this->context->component;

        if ($component instanceof Component && is_string($this->path)) {
            $attribute = str_replace('_', ' ', (string) preg_replace('/^.*\./', '', $this->path));
            $message = trans('unitary::validation.'.$reason, [...$replace, 'attribute' => $attribute]);
            $component->resetErrorBag($this->path);
            $component->addError($this->path, is_string($message) ? $message : $reason);
        }

        return $previous;
    }

    private function clearError(): void
    {
        $component = $this->context->component;

        if ($component instanceof Component && is_string($this->path)) {
            $component->resetErrorBag($this->path);
        }
    }

    /**
     * The quantity as the user would type it, in the input locale.
     *
     * @param  \Unitary\Quantity<\Unitary\Unit>  $quantity
     */
    private static function text(Quantity $quantity): string
    {
        return $quantity->format(locale: InputLocale::current());
    }
}
