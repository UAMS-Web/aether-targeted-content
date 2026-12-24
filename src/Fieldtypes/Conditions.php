<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Fieldtypes;

use Statamic\Fieldtypes\Replicator;
use UAMSWeb\Aether\TargetedContent\Conditions\BrowserCondition;
use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Delivery\BrowserPlan;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\Concerns\PreloadsNewSets;

/**
 * The conditions of a Targeted Content row: a replicator with one set per enabled condition.
 *
 * The sets are built from the {@see ConditionRegistry} each time the config is
 * read, so a condition another add-on registers is offered without a fieldset
 * change, and one turned off in `aether-targeted-content.conditions.disabled` is
 * not offered. Each set is stored under the condition's handle, with the
 * condition's fields as its settings, which is the shape the condition
 * evaluator reads.
 */
class Conditions extends Replicator
{
    use PreloadsNewSets;

    /**
     * The fieldtype handle the block's fieldset references.
     *
     * @var string
     */
    protected static $handle = 'aether_targeted_content_conditions';

    /**
     * The name shown in the blueprint builder's fieldtype list.
     *
     * @var string
     */
    protected static $title = 'Targeted Content Conditions';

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
     * The field's config with `sets` built from the enabled conditions.
     *
     * @param  string|null  $key  One config key, or null for the whole config.
     * @param  mixed  $fallback  The value to return when the key is absent.
     * @return mixed The config value, the whole config, or the fallback.
     */
    #[\Override]
    public function config(?string $key = null, $fallback = null)
    {
        // Leave a fieldtype without a field as the replicator answers it
        if ($this->field === null) {
            return parent::config($key, $fallback);
        }

        // Replace any sets stored in the fieldset with the enabled conditions
        /** @var array<string, mixed> $config */
        $config = parent::config();
        $config['sets'] = self::sets(app(ConditionRegistry::class));

        return $key === null ? $config : ($config[$key] ?? $fallback);
    }

    /**
     * The grouped replicator sets for the enabled conditions, one set per condition.
     *
     * @param  ConditionRegistry  $registry  The registry to read.
     * @return array<string, array<string, mixed>> One group holding a set per enabled condition, or no group when none is enabled.
     */
    public static function sets(ConditionRegistry $registry): array
    {
        // Describe each enabled condition as a set, saying which path it puts the block on
        $sets = [];
        foreach ($registry->enabled() as $handle => $condition) {
            [$suffix, $instructions] = self::path($condition);
            $sets[$handle] = [
                'display' => $condition->label().$suffix,
                'instructions' => $instructions,
                'fields' => self::setFields($condition),
            ];
        }

        // Offer no group when no condition is enabled
        if ($sets === []) {
            return [];
        }

        return ['conditions' => ['display' => 'Conditions', 'sets' => $sets]];
    }

    /**
     * What a condition's set tells the editor about the path it puts the block on: a suffix for
     * its name, which each row's conditions show, and its instructions.
     *
     * @param  Condition  $condition  The condition.
     * @return array{0: string, 1: string}
     */
    private static function path(Condition $condition): array
    {
        if (! $condition->cacheSafe()) {
            return [' (uncached)', 'Needs the server: the whole block is rendered for each visit, outside the page cache, and only the matching row is sent.'];
        }

        // The handles are non-numeric strings, which PHP compares the same way strictly or not
        // @pest-mutate-ignore: TrueToFalse
        if ($condition instanceof BrowserCondition && \in_array($condition->handle(), BrowserPlan::BROWSER_HANDLES, true)) {
            return ['', "Decided in the visitor's browser, where the page stays cached and every row the browser can decide is in its source, unless another condition in the block is marked (uncached)."];
        }

        return [' (not shown yet)', 'Not delivered yet: a row with this condition is left out of the page, content and all.'];
    }

    /**
     * A condition's fields as replicator set fields, each carrying the condition's rules for it.
     *
     * @param  Condition  $condition  The condition.
     * @return list<array{handle: string, field: array<string, mixed>}> The set's fields.
     */
    private static function setFields(Condition $condition): array
    {
        $rules = $condition->rules();

        // Add each field's rules to its own validate list
        $fields = [];
        foreach ($condition->fields() as $handle => $config) {
            $validate = $config['validate'] ?? [];
            $config['validate'] = [...(is_array($validate) ? $validate : [$validate]), ...($rules[$handle] ?? [])];
            $fields[] = ['handle' => $handle, 'field' => $config];
        }

        return $fields;
    }
}
