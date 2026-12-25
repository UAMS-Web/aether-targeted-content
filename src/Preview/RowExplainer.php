<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Preview;

use UAMSWeb\Aether\TargetedContent\Conditions\Combinator;
use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionEvaluator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;
use UAMSWeb\Aether\TargetedContent\Delivery\BrowserPlan;
use UAMSWeb\Aether\TargetedContent\Delivery\ServerPlan;

/**
 * Says which of a block's rows a visit would get, and why, for the Control Panel preview.
 *
 * It decides the rows as delivery does: rows the editor turned off are skipped, a block with
 * a row that needs the server is decided on the server path and any other on the browser
 * path, a row that path refuses is left out of the page, and the first row whose conditions
 * match is shown, decided by the same `ConditionEvaluator` the server path uses. A visit no row
 * matches gets the default content. Every condition of every row is also checked on its own, so
 * the explanation can say which condition failed first in a row that does not match. The browser
 * path is decided here with the server's conditions, which the browser script mirrors.
 */
final readonly class RowExplainer
{
    /**
     * @param  ConditionRegistry  $registry  The registry the conditions are looked up in.
     * @param  BrowserPlan  $browser  The browser path's plans.
     * @param  ServerPlan  $server  The server path's plans.
     * @param  ConditionEvaluator  $evaluator  Decides a row as delivery does.
     */
    public function __construct(
        private ConditionRegistry $registry,
        private BrowserPlan $browser,
        private ServerPlan $server,
        private ConditionEvaluator $evaluator,
    ) {}

    /**
     * Explain how a visit is served by a block's rows.
     *
     * @param  list<array<array-key, mixed>>  $variants  The block's rows as stored, in the form's order. A row's `index`, and `shown`, are its position here, turned-off rows counted.
     * @param  VisitContext  $context  The simulated visit.
     * @return array{path: string, shown: ?int, rows: list<array{index: int, label: string, status: string, match: string, conditions: list<array{label: string, matched: bool, note: ?string}>, first_failing: ?string}>}
     */
    public function explain(array $variants, VisitContext $context): array
    {
        // The rows the editor left on, each keyed by its position in the form
        $rows = array_filter($variants, static fn (array $row): bool => ($row['enabled'] ?? true) !== false);

        // The block takes the server path when any row needs the server
        $serverPath = array_any($rows, $this->server->needsServer(...));

        $shown = null;
        $explained = [];
        foreach ($rows as $index => $row) {
            // A row the path refuses is left out of the page
            $planned = $serverPath ? $this->server->row($row) !== null : $this->browser->row($row) !== null;
            // No combinator is an empty string, so any string standing in for a missing one reads as `all`
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            $match = Combinator::tryFrom(\is_string($row['match'] ?? null) ? $row['match'] : '') ?? Combinator::All;
            $conditions = $this->conditions($row, $context);
            $matched = $planned && $this->evaluator->matches($context, $match, self::entries($row));

            // The first row that matches is shown, and a later one that matches is never reached
            $status = match (true) {
                ! $planned => 'left_out',
                ! $matched => 'no_match',
                $shown === null => 'shown',
                default => 'not_reached',
            };
            if ($status === 'shown') {
                $shown = $index;
            }

            $explained[] = [
                'index' => $index,
                'label' => \is_string($row['label'] ?? null) && $row['label'] !== '' ? $row['label'] : 'Variant '.($index + 1),
                'status' => $status,
                'match' => $match->value,
                'conditions' => $conditions,
                'first_failing' => $status === 'no_match' ? $this->firstFailing($conditions) : null,
            ];
        }

        return ['path' => $serverPath ? 'server' : 'browser', 'shown' => $shown, 'rows' => $explained];
    }

    /**
     * Each condition the editor left on in a row, whether the visit meets it, and a note when
     * the condition cannot be checked.
     *
     * @param  array<array-key, mixed>  $row  The row as stored.
     * @param  VisitContext  $context  The simulated visit.
     * @return list<array{label: string, matched: bool, note: ?string}>
     */
    private function conditions(array $row, VisitContext $context): array
    {
        $entries = \is_array($row['conditions'] ?? null) ? $row['conditions'] : [];
        $checked = [];
        foreach ($entries as $entry) {
            if (! \is_array($entry) || ($entry['enabled'] ?? true) === false) {
                continue;
            }

            // A condition that is not registered, or is turned off, does not match
            $type = \is_string($entry['type'] ?? null) ? $entry['type'] : '';
            $condition = $this->registry->find($type);
            if (! $condition instanceof Condition) {
                $checked[] = ['label' => $type === '' ? 'Unknown condition' : $type, 'matched' => false, 'note' => 'This condition is not registered or is turned off, so it never matches.'];

                continue;
            }

            // Check the condition against its settings, without the replicator's own keys
            unset($entry['type'], $entry['id'], $entry['enabled']);
            // No condition reads a numbered key, so the filter only states that the settings are named
            // @pest-mutate-ignore: UnwrapArrayFilter
            $settings = array_filter($entry, \is_string(...), ARRAY_FILTER_USE_KEY);
            $checked[] = ['label' => $condition->label(), 'matched' => $condition->matches($context, $settings), 'note' => null];
        }

        return $checked;
    }

    /**
     * A row's condition entries, each with only its named settings, as the evaluator reads them.
     *
     * @param  array<array-key, mixed>  $row  The row as stored.
     * @return list<array<string, mixed>>
     */
    private static function entries(array $row): array
    {
        $entries = [];
        foreach (\is_array($row['conditions'] ?? null) ? $row['conditions'] : [] as $entry) {
            if (\is_array($entry)) {
                // No condition reads a numbered key, so the filter only states that the settings are named
                // @pest-mutate-ignore: UnwrapArrayFilter
                $entries[] = array_filter($entry, \is_string(...), ARRAY_FILTER_USE_KEY);
            }
        }

        return $entries;
    }

    /**
     * The label of the first condition the visit does not meet, or null when it meets them all.
     *
     * @param  list<array{label: string, matched: bool, note: ?string}>  $conditions  The checked conditions.
     */
    private function firstFailing(array $conditions): ?string
    {
        foreach ($conditions as $condition) {
            if (! $condition['matched']) {
                return $condition['label'];
            }
        }

        return null;
    }
}
