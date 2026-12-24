<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

use InvalidArgumentException;

/**
 * The conditions a targeted content row can carry, registered by handle at boot.
 *
 * The add-on registers its own conditions from its provider, and a site or
 * another add-on registers more the same way. The
 * `aether-targeted-content.conditions.disabled` config list turns a condition off
 * by handle, and the config wins over registration: a disabled condition is left
 * out of `enabled()` and does not match.
 */
final class ConditionRegistry
{
    /**
     * The registered conditions, by handle, in registration order.
     *
     * @var array<string, Condition>
     */
    private array $conditions = [];

    /**
     * Register a condition under its handle.
     *
     * Registering the same class again under its handle replaces it, so a
     * provider that boots twice does no harm.
     *
     * @param  Condition  $condition  The condition to register.
     *
     * @throws InvalidArgumentException When the handle is not snake case, or another class already holds it.
     */
    public function register(Condition $condition): void
    {
        // Refuse a handle that is not snake case
        $handle = $condition->handle();
        if (preg_match('/^[a-z][a-z0-9_]*\z/', $handle) !== 1) {
            throw new InvalidArgumentException("Condition handle [{$handle}] must be snake case, starting with a letter.");
        }

        // Refuse a handle another class already holds
        $existing = $this->conditions[$handle] ?? null;
        if ($existing !== null && $existing::class !== $condition::class) {
            throw new InvalidArgumentException("Condition handle [{$handle}] is already registered by [".$existing::class.'].');
        }

        $this->conditions[$handle] = $condition;
    }

    /**
     * The registered handles, before the config's disabled list is applied.
     *
     * @return list<string>
     */
    public function handles(): array
    {
        return array_keys($this->conditions);
    }

    /**
     * The enabled conditions, by handle, in registration order.
     *
     * @return array<string, Condition>
     */
    public function enabled(): array
    {
        return array_diff_key($this->conditions, array_flip($this->disabled()));
    }

    /**
     * The enabled condition registered under a handle, or null when it is absent or disabled.
     *
     * @param  string  $handle  The condition's handle.
     */
    public function find(string $handle): ?Condition
    {
        return $this->enabled()[$handle] ?? null;
    }

    /**
     * The handles the config turns off.
     *
     * A single handle given as a string counts as a list of one, and a value that
     * is neither a string nor a list (`null` from an unset environment variable,
     * for example) turns nothing off, so a mistyped setting cannot stop a page
     * from rendering.
     *
     * @return list<string>
     */
    private function disabled(): array
    {
        // Read the list, or a single handle as a list of one
        $disabled = config('aether-targeted-content.conditions.disabled');
        if (\is_string($disabled)) {
            return [$disabled];
        }

        return \is_array($disabled) ? array_values(array_filter($disabled, is_string(...))) : [];
    }
}
