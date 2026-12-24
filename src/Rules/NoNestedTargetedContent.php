<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;

/**
 * Refuses a Targeted Content block anywhere inside a value, at any depth.
 *
 * The nested page builders of a Targeted Content block do not offer the block,
 * but a value can still carry one (pasted, imported or posted by hand). Statamic
 * validates a set whose type its field does not offer against no fields, so it
 * would be saved without this rule. The value is searched at every depth, so a
 * block inside another block's own replicator is refused too.
 */
final class NoNestedTargetedContent implements ValidationRule
{
    /**
     * Fail when the value holds a set whose type is the Targeted Content block.
     *
     * @param  string  $attribute  The attribute under validation.
     * @param  mixed  $value  The field's value.
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail  Records the failure.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Pass a value that holds no Targeted Content block
        if (! self::contains($value)) {
            return;
        }

        $fail('A Targeted Content block cannot be placed inside another Targeted Content block. Remove it from this content.');
    }

    /**
     * Whether a value holds a set whose type is the Targeted Content block, at any depth.
     *
     * @param  mixed  $value  The value to search.
     * @return bool True when a Targeted Content set is found.
     */
    public static function contains(mixed $value): bool
    {
        // A value that is not an array holds no set
        if (! is_array($value)) {
            return false;
        }

        // A set whose type is the block is a nested block
        if (($value['type'] ?? null) === ServiceProvider::BLOCK) {
            return true;
        }

        return array_any($value, fn ($child): bool => self::contains($child));
    }
}
