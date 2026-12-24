<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Fieldtypes;

use UAMSWeb\Aether\PageBuilder\Fieldtypes\PageBuilder;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\Concerns\PreloadsNewSets;
use UAMSWeb\Aether\TargetedContent\Rules\NoNestedTargetedContent;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;

/**
 * The page builder inside a Targeted Content block: the page builder's blocks, without the Targeted Content block.
 *
 * It offers what a page's page builder offers, read from the same block registry,
 * so a block another add-on registers appears here too. The Targeted Content
 * block is left out of the picker, and a value that carries one anyway is
 * refused by {@see NoNestedTargetedContent}.
 */
class TargetedBlocks extends PageBuilder
{
    use PreloadsNewSets;

    /**
     * The fieldtype handle the block's fieldset references.
     *
     * @var string
     */
    protected static $handle = 'aether_targeted_content_blocks';

    /**
     * The name shown in the blueprint builder's fieldtype list.
     *
     * @var string
     */
    protected static $title = 'Targeted Content Blocks';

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
     * The field's config with the page builder's sets, less the Targeted Content block.
     *
     * @param  string|null  $key  One config key, or null for the whole config.
     * @param  mixed  $fallback  The value to return when the key is absent.
     * @return mixed The config value, the whole config, or the fallback.
     */
    #[\Override]
    public function config(?string $key = null, $fallback = null)
    {
        // Leave a fieldtype without a field as the page builder answers it
        if ($this->field === null) {
            return parent::config($key, $fallback);
        }

        // Take the page builder's sets and leave this block out of them
        /** @var array<string, mixed> $config */
        $config = parent::config();
        $config['sets'] = self::withoutTargetedContent($config['sets'] ?? []);

        return $key === null ? $config : ($config[$key] ?? $fallback);
    }

    /**
     * The page builder's rules, and a rule refusing a Targeted Content block at any depth.
     *
     * @return array<int, mixed> Validation rules (Laravel format).
     */
    #[\Override]
    public function rules(): array
    {
        return [...parent::rules(), new NoNestedTargetedContent];
    }

    /**
     * Grouped replicator sets without the Targeted Content block, and without a group it leaves empty.
     *
     * @param  mixed  $groups  The grouped `sets` config the page builder's registry builds.
     * @return array<array-key, mixed> The groups, less the block.
     */
    public static function withoutTargetedContent(mixed $groups): array
    {
        // A config that holds no groups offers nothing
        if (! is_array($groups)) {
            return [];
        }

        $result = [];
        foreach ($groups as $handle => $group) {
            // Keep a group that is not a set group as it is
            if (! is_array($group) || ! is_array($group['sets'] ?? null)) {
                $result[$handle] = $group;

                continue;
            }

            // Drop the block, and the group when nothing is left in it
            unset($group['sets'][ServiceProvider::BLOCK]);
            if ($group['sets'] !== []) {
                $result[$handle] = $group;
            }
        }

        return $result;
    }
}
