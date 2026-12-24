<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent;

use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Statamic serves `resources/fieldsets/` as
 * `aether-targeted-content::<handle>`, and `bootAddon()` registers the Targeted
 * Content block with the page builder.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The block this add-on adds to the page builder replicator.
     */
    public const string BLOCK = 'uamsweb_block_targeted_content';

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Offer the block in the page builder
        self::registerWithPageBuilder($this->app->make(BlockRegistry::class));
    }

    /**
     * Register the block on the page builder's registry, unless the add-on's
     * `register_block` setting is `false`.
     *
     * The page builder's own `aether-page-builder.blocks.disabled` list still
     * applies to a registered block, so either setting keeps it out of the picker.
     *
     * @param  BlockRegistry  $registry  The registry the page builder binds.
     */
    public static function registerWithPageBuilder(BlockRegistry $registry): void
    {
        // Leave the block unregistered when the add-on's setting turns it off
        if (! config()->boolean('aether-targeted-content.register_block')) {
            return;
        }

        // The Targeted Content block, in the page builder's Interactive group (the registry's default group)
        $registry->registerBlock(self::BLOCK, 'aether-targeted-content::'.self::BLOCK, [
            'display' => 'Targeted Content',
            'instructions' => 'Content that changes depending on display conditions',
            'icon' => 'target-aim',
        ]);
    }
}
