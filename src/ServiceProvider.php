<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent;

use Illuminate\Support\Facades\View;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\Device;
use UAMSWeb\Aether\TargetedContent\Conditions\Referrer;
use UAMSWeb\Aether\TargetedContent\Conditions\Region;
use UAMSWeb\Aether\TargetedContent\Conditions\SignedIn;
use UAMSWeb\Aether\TargetedContent\Delivery\MissingConditions;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Statamic serves `resources/fieldsets/` as
 * `aether-targeted-content::<handle>`. `register()` binds the condition registry,
 * and `bootAddon()` registers the add-on's conditions on it and the Targeted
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
     * The Control Panel routes: the preview of a block as a chosen visitor.
     *
     * The path is set in `bootRoutes()`, because a property default cannot start at this file's
     * directory.
     *
     * @var array<string, string>
     */
    protected $routes = [];

    /**
     * Bind the condition registry, one per application, so every caller reads the same conditions,
     * and the log of missing conditions, one per request.
     */
    #[\Override]
    public function register(): void
    {
        $this->app->singleton(ConditionRegistry::class);

        // One log of missing conditions per request, so each handle is logged once in it
        $this->app->scoped(MissingConditions::class);
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Register the add-on's own conditions
        self::registerConditions($this->app->make(ConditionRegistry::class));

        // Offer the block in the page builder
        self::registerWithPageBuilder($this->app->make(BlockRegistry::class));

        // Add the block's view as the last place a view is looked for, so a host copy of it wins
        View::addLocation(__DIR__.'/../resources/views');
    }

    /**
     * Register the Control Panel routes from `routes/cp.php`.
     *
     * @return $this
     */
    #[\Override]
    protected function bootRoutes()
    {
        $this->routes = ['cp' => __DIR__.'/../routes/cp.php'];
        parent::bootRoutes();

        return $this;
    }

    /**
     * Publish the browser script that shows the matching row to
     * `public/vendor/aether-targeted-content/frontend` (`php please install` does).
     *
     * The origin starts at this package's directory, because a relative one resolves against
     * the host's. It is set here rather than in the property's default, so that a test covers it.
     *
     * @return $this
     */
    #[\Override]
    protected function bootPublishables()
    {
        $this->publishables = [__DIR__.'/../resources/frontend' => 'frontend'];

        parent::bootPublishables();

        return $this;
    }

    /**
     * Register the conditions the add-on ships, and the region condition only while a country header is configured.
     *
     * @param  ConditionRegistry  $registry  The registry the provider binds.
     */
    public static function registerConditions(ConditionRegistry $registry): void
    {
        $registry->register(new DateRange);
        $registry->register(new CampaignParameter);
        $registry->register(new Device);
        $registry->register(new Referrer);
        $registry->register(new SignedIn);

        // Without a header to read, a region condition could never match, so it is not offered
        $header = config('aether-targeted-content.region.country_header');
        if (\is_string($header) && trim($header) !== '') {
            $registry->register(new Region);
        }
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
