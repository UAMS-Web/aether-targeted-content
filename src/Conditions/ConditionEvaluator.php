<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

/**
 * Decides whether a row's conditions match a visit.
 *
 * Each entry in a row's condition list names its condition by `type`, the way a
 * Statamic replicator stores a set, and carries that condition's settings beside
 * it. An entry the editor turned off (`enabled: false`) is left out, as Statamic
 * leaves it out of a replicator's augmented value. An entry whose type is unknown
 * or disabled in the config does not match, so a row that depends on a condition
 * a site turned off fails closed.
 */
final readonly class ConditionEvaluator
{
    /**
     * @param  ConditionRegistry  $registry  The registry the conditions are looked up in.
     */
    public function __construct(private ConditionRegistry $registry) {}

    /**
     * Whether a row's conditions match the visit. A row with no conditions, or with every
     * condition turned off by the editor, always matches.
     *
     * @param  VisitContext  $context  The visit.
     * @param  Combinator  $combinator  Whether every condition must match or any one may.
     * @param  list<array<string, mixed>>  $conditions  The row's condition entries, each with a `type`.
     */
    public function matches(VisitContext $context, Combinator $combinator, array $conditions): bool
    {
        // Leave out the entries the editor turned off; a row with none left always matches
        $conditions = array_filter($conditions, static fn (array $entry): bool => ($entry['enabled'] ?? true) !== false);
        if ($conditions === []) {
            return true;
        }

        // Stop at the first entry that decides the result
        foreach ($conditions as $entry) {
            $matched = $this->entryMatches($context, $entry);
            if ($combinator === Combinator::Any && $matched) {
                return true;
            }

            if ($combinator === Combinator::All && ! $matched) {
                return false;
            }
        }

        // Every entry matched under All; none did under Any
        return $combinator === Combinator::All;
    }

    /**
     * Whether one condition entry matches the visit.
     *
     * @param  VisitContext  $context  The visit.
     * @param  array<string, mixed>  $entry  The entry: its `type`, the replicator's `id` and `enabled`, and the condition's settings.
     */
    private function entryMatches(VisitContext $context, array $entry): bool
    {
        // Look the condition up by the entry's type; an unknown or disabled one does not match
        $type = $entry['type'] ?? null;
        $condition = \is_string($type) ? $this->registry->find($type) : null;
        if (! $condition instanceof Condition) {
            return false;
        }

        // Pass the settings without the replicator's own keys
        unset($entry['type'], $entry['id'], $entry['enabled']);

        return $condition->matches($context, $entry);
    }
}
