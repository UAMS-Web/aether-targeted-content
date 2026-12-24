<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Delivery;

use UAMSWeb\Aether\TargetedContent\Conditions\BrowserCondition;
use UAMSWeb\Aether\TargetedContent\Conditions\Combinator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;

/**
 * What the browser script needs to decide one variant row.
 *
 * Every row the browser can decide is rendered into the page, for every visitor, and the
 * script shows the first that matches. A row is refused, and so left out of the page with its
 * content, when it carries any condition that is not a cache-safe `BrowserCondition` the
 * registry has enabled, or when its `match` setting is unreadable.
 */
final readonly class BrowserPlan
{
    /**
     * Build the plans from the enabled conditions of a registry.
     *
     * @param  ConditionRegistry  $registry  The registry the conditions are looked up in.
     */
    public function __construct(private ConditionRegistry $registry) {}

    /**
     * The plan for one stored variant row, or `null` when the browser cannot decide it.
     *
     * @param  array<array-key, mixed>  $variant  The row as stored: `match` and `conditions`.
     * @return array{match: string, conditions: list<array<string, mixed>>}|null
     */
    public function row(array $variant): ?array
    {
        // The row must say how its conditions combine
        $match = $variant['match'] ?? null;
        $combinator = \is_string($match) ? Combinator::tryFrom($match) : null;
        if (! $combinator instanceof Combinator) {
            return null;
        }

        // Read each condition the editor left on; a row with none always matches
        $conditions = $variant['conditions'] ?? [];
        if (! \is_array($conditions)) {
            return null;
        }

        $entries = [];
        foreach ($conditions as $entry) {
            if (! \is_array($entry) || ($entry['enabled'] ?? true) === false) {
                continue;
            }

            // Refuse the row for a condition the browser cannot decide
            $plan = $this->entry($entry);
            if ($plan === null) {
                return null;
            }

            $entries[] = $plan;
        }

        return ['match' => $combinator->value, 'conditions' => $entries];
    }

    /**
     * The plan for one condition entry, or `null` when the browser cannot decide it.
     *
     * @param  array<array-key, mixed>  $entry  The entry as stored: its `type` and its settings.
     * @return array<string, mixed>|null The entry's `type` and its browser settings; unreadable settings become the `never` type.
     */
    private function entry(array $entry): ?array
    {
        // Only an enabled, cache-safe browser condition goes to the browser
        $type = $entry['type'] ?? null;
        $condition = \is_string($type) ? $this->registry->find($type) : null;
        if (! $condition instanceof BrowserCondition || ! $condition->cacheSafe()) {
            return null;
        }

        // Pass the settings without the replicator's own keys
        unset($entry['type'], $entry['id'], $entry['enabled']);
        $settings = $condition->browserSettings(array_filter($entry, \is_string(...), ARRAY_FILTER_USE_KEY));

        return $settings === null ? ['type' => 'never'] : ['type' => $condition->handle(), ...$settings];
    }
}
