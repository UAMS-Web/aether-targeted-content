<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Fieldtypes;

use Statamic\Fields\Values;
use Statamic\Fieldtypes\Replicator;
use UAMSWeb\Aether\TargetedContent\Delivery\BrowserPlan;
use UAMSWeb\Aether\TargetedContent\Delivery\MissingConditions;
use UAMSWeb\Aether\TargetedContent\Delivery\ServerPlan;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\Concerns\PreloadsNewSets;

/**
 * The variant rows of a Targeted Content block: a replicator whose sets are in the block's fieldset.
 *
 * It is the stock replicator except for its preload and its augmentation. Each augmented row
 * also carries `browser_plan`: the JSON the browser script decides the row from, or `null` when
 * the row is refused (see `BrowserPlan`); `needs_server`, whether the row puts the block on the
 * uncached path; and `server_plan`, the stored conditions the server decides the row from on
 * that path, or `null` when it is refused there (see `ServerPlan`). The block sits inside the page
 * builder, whose blueprint config holds no `sets`, so the Control Panel's endpoint for
 * a new set cannot reach this field through it on an entry; preloading the new
 * variant's meta keeps the editor from calling that endpoint.
 */
class Variants extends Replicator
{
    use PreloadsNewSets;

    /**
     * The fieldtype handle the block's fieldset references.
     *
     * @var string
     */
    protected static $handle = 'aether_targeted_content_variants';

    /**
     * The name shown in the blueprint builder's fieldtype list.
     *
     * @var string
     */
    protected static $title = 'Targeted Content Variants';

    /**
     * The Control Panel component: the replicator editor.
     *
     * @var string
     */
    protected $component = 'replicator';

    /**
     * Keep the fieldtype out of the blueprint builder: it belongs to the block's own fieldset.
     *
     * @var bool
     */
    // A property default holds no executable line, so coverage reports it uncovered although
    // tests/Integration/BlockFieldsetTest.php pins the value.
    // @pest-mutate-ignore: FalseToTrue
    protected $selectable = false;

    /**
     * Augment the rows as the replicator does, adding each row's `browser_plan`, `needs_server`
     * and `server_plan`.
     *
     * @param  mixed  $values  The stored rows.
     * @param  bool  $shallow  Whether to augment shallowly.
     * @return mixed The augmented rows.
     */
    #[\Override]
    protected function performAugmentation($values, $shallow)
    {
        $rows = parent::performAugmentation($values, $shallow);
        // The replicator always returns a list; this guard only narrows its mixed return type for
        // static analysis, so no test can reach the early return.
        // @pest-mutate-ignore: RemoveEarlyReturn
        if (! \is_array($rows)) {
            return $rows;
        }

        // Line the stored rows up with the augmented ones, which leave out a disabled row
        $stored = [];
        foreach (is_iterable($values) ? $values : [] as $set) {
            if (data_get($set, 'enabled', true) !== false) {
                $stored[] = $set;
            }
        }

        // Add the plan to each augmented row
        $plans = app(BrowserPlan::class);
        $server = app(ServerPlan::class);
        $missing = app(MissingConditions::class);
        foreach ($rows as $index => $row) {
            $set = $stored[$index] ?? null;
            if (! $row instanceof Values || ! \is_array($set)) {
                continue;
            }

            // Copy the row's values, which iterate as raw values, and add the plan
            $augmented = [];
            foreach ($row as $key => $value) {
                if (\is_string($key)) {
                    $augmented[$key] = $value;
                }
            }

            // Log a condition the row names that is not registered or is turned off
            $missing->report($set);

            // Encode the plan; one that cannot be encoded leaves the row out
            $plan = $plans->row($set);
            $encoded = $plan === null ? null : json_encode($plan);
            $augmented['browser_plan'] = \is_string($encoded) ? $encoded : null;

            // Say whether the row needs the server, and what the server decides it from
            $augmented['needs_server'] = $server->needsServer($set);
            $augmented['server_plan'] = $server->row($set);
            $rows[$index] = new Values($augmented);
        }

        return $rows;
    }
}
