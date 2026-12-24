<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Delivery;

use UAMSWeb\Aether\TargetedContent\Conditions\Combinator;
use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;

/**
 * Which path a variant row takes, and what the server needs to decide it.
 *
 * A row needs the server when it carries a condition that is not cache-safe, such as
 * `signed_in` or `region`: the block is then rendered for each visit, in the host's uncached
 * region, and the server picks the row. On that path the server decides every row, so a row
 * is planned when each of its conditions is one the browser could decide
 * (`BrowserPlan::BROWSER_HANDLES`) or one that is not cache-safe. Any other condition, a
 * cache-safe one the browser has no code for such as `referrer`, or one the registry does not
 * hold, refuses the row on this path as on the browser's.
 */
final readonly class ServerPlan
{
    /**
     * Build the plans from the enabled conditions of a registry.
     *
     * @param  ConditionRegistry  $registry  The registry the conditions are looked up in.
     */
    public function __construct(private ConditionRegistry $registry) {}

    /**
     * Whether the row carries an enabled condition only the server can decide.
     *
     * @param  array<array-key, mixed>  $variant  The row as stored: `match` and `conditions`.
     */
    public function needsServer(array $variant): bool
    {
        // Look for an entry left on whose condition is not cache-safe
        foreach ($this->entries($variant) as $entry) {
            $condition = $this->condition($entry);
            if ($condition instanceof Condition && ! $condition->cacheSafe()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The plan for one stored variant row, or `null` when the server path refuses it.
     *
     * @param  array<array-key, mixed>  $variant  The row as stored: `match` and `conditions`.
     * @return array{match: string, conditions: list<array<array-key, mixed>>}|null The combinator and the entries left on, as stored.
     */
    public function row(array $variant): ?array
    {
        // The row must say how its conditions combine, in a list
        $match = $variant['match'] ?? null;
        $combinator = \is_string($match) ? Combinator::tryFrom($match) : null;
        if (! $combinator instanceof Combinator || ! \is_array($variant['conditions'] ?? [])) {
            return null;
        }

        // Refuse the row for a condition neither path decides
        $entries = $this->entries($variant);
        foreach ($entries as $entry) {
            $condition = $this->condition($entry);
            if (! $condition instanceof Condition) {
                return null;
            }

            // The handles are non-numeric strings, which PHP compares the same way strictly or not
            // @pest-mutate-ignore: TrueToFalse
            if ($condition->cacheSafe() && ! \in_array($condition->handle(), BrowserPlan::BROWSER_HANDLES, true)) {
                return null;
            }
        }

        return ['match' => $combinator->value, 'conditions' => $entries];
    }

    /**
     * The row's condition entries the editor left on.
     *
     * @param  array<array-key, mixed>  $variant  The row as stored.
     * @return list<array<array-key, mixed>>
     */
    private function entries(array $variant): array
    {
        $conditions = $variant['conditions'] ?? [];

        return array_values(array_filter(
            \is_array($conditions) ? $conditions : [],
            static fn (mixed $entry): bool => \is_array($entry) && ($entry['enabled'] ?? true) !== false,
        ));
    }

    /**
     * The enabled condition an entry names, or `null` when the registry holds none by that name.
     *
     * @param  array<array-key, mixed>  $entry  The entry as stored.
     */
    private function condition(array $entry): ?Condition
    {
        $type = $entry['type'] ?? null;

        return \is_string($type) ? $this->registry->find($type) : null;
    }
}
