<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Fieldtypes;

use Statamic\Fieldtypes\Replicator;
use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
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
        // Describe each enabled condition as a set
        $sets = [];
        foreach ($registry->enabled() as $handle => $condition) {
            $sets[$handle] = [
                'display' => $condition->label(),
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
