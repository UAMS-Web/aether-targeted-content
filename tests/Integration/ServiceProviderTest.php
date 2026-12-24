<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Addon;
use Statamic\Facades\Fieldset;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\Device;
use UAMSWeb\Aether\TargetedContent\Conditions\Referrer;
use UAMSWeb\Aether\TargetedContent\Conditions\SignedIn;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-targeted-content');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-targeted-content-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-targeted-content.php')])
        ->and(array_values($paths))->toBe([config_path('aether-targeted-content.php')]);
});

it('publishes the browser script to the public vendor directory the view loads it from', function (): void {
    // Read the paths published under the add-on's tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-targeted-content');

    // Find where the front-end folder publishes, beside the Control Panel build
    $destinations = [];
    foreach ($paths as $source => $destination) {
        $destinations[(string) realpath($source)] = $destination;
    }

    // Expect it to publish where the script tag points
    expect($destinations[realpath(__DIR__.'/../../resources/frontend')] ?? null)->toBe(public_path('vendor/aether-targeted-content/frontend'))
        ->and(file_exists(__DIR__.'/../../resources/frontend/targeted-content.js'))->toBeTrue();
});

it("serves the block's view as the page builder looks it up, after the host's own views", function (): void {
    // Expect the add-on's copy of the block's view, at the end of the finder's paths
    $finder = View::getFinder();
    $paths = $finder instanceof FileViewFinder ? $finder->getPaths() : [];
    expect(realpath($finder->find('page_builder/_uamsweb_block_targeted_content')))
        ->toBe(realpath(__DIR__.'/../../resources/views/page_builder/_uamsweb_block_targeted_content.antlers.html'))
        ->and(realpath((string) end($paths)))->toBe(realpath(__DIR__.'/../../resources/views'));
});

it('registers the block on the page builder registry when the application boots', function (): void {
    // Expect the booted add-on to have registered the block on the registry the page builder binds
    expect(app(BlockRegistry::class)->handles(BlockRegistry::BLOCK))->toContain('uamsweb_block_targeted_content');
});

it('registers the block in the Interactive group with its picker options and fieldset', function (): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    ServiceProvider::registerWithPageBuilder($registry);

    /** @var array<string, array{sets: array<string, array<string, mixed>>}> $groups */
    $groups = $registry->grouped(BlockRegistry::BLOCK);

    // Expect the one block, listed under the options the picker shows, importing this add-on's fieldset
    expect($registry->handles(BlockRegistry::BLOCK))->toBe(['uamsweb_block_targeted_content'])
        ->and($groups['interactive']['sets']['uamsweb_block_targeted_content'])
        ->toMatchArray(['display' => 'Targeted Content', 'instructions' => 'Content that changes depending on display conditions', 'icon' => 'target-aim'])
        ->and($groups['interactive']['sets']['uamsweb_block_targeted_content']['fields'])->toBe([['import' => 'aether-targeted-content::uamsweb_block_targeted_content']]);
});

it('serves the block fieldset under the handle the registration imports', function (): void {
    // Expect the fieldset to resolve from this add-on's namespace
    expect(Fieldset::find('aether-targeted-content::uamsweb_block_targeted_content'))->not->toBeNull();
});

it('offers the block until the page builder blocks.disabled list names it', function (): void {
    // Read the blocks the picker offers, before and after the page builder's list names the handle
    $offered = static function (): array {
        /** @var array<string, array{sets: array<string, mixed>}> $groups */
        $groups = app(BlockRegistry::class)->grouped(BlockRegistry::BLOCK);

        return array_merge(...array_values(array_map(static fn (array $group): array => array_keys($group['sets']), $groups)));
    };
    $before = $offered();
    config()->set('aether-page-builder.blocks.disabled', ['uamsweb_block_targeted_content']);

    // Expect the block offered without the entry and absent with it
    expect($before)->toContain('uamsweb_block_targeted_content')
        ->and($offered())->not->toContain('uamsweb_block_targeted_content');
});

it('registers the block by default and leaves it unregistered when register_block is false', function (): void {
    // Register on fresh registries with the setting at its default, then turned off
    $default = new BlockRegistry;
    ServiceProvider::registerWithPageBuilder($default);
    config()->set('aether-targeted-content.register_block', false);
    $off = new BlockRegistry;
    ServiceProvider::registerWithPageBuilder($off);

    // Expect the shipped default on, the block registered under it, and nothing registered once it is off
    expect(require __DIR__.'/../../config/aether-targeted-content.php')->toBe(['register_block' => true, 'conditions' => ['disabled' => []], 'region' => ['country_header' => null, 'subdivision_header' => null]])
        ->and($default->handles(BlockRegistry::BLOCK))->toBe(['uamsweb_block_targeted_content'])
        ->and($off->handles(BlockRegistry::BLOCK))->toBe([]);
});

it('binds one condition registry and registers the shipped conditions on it at boot', function (): void {
    // Resolve the registry twice
    $registry = app(ConditionRegistry::class);

    // Expect the same instance, holding the five shipped conditions in order
    expect(app(ConditionRegistry::class))->toBe($registry)
        ->and($registry->handles())->toBe(['date_range', 'campaign_parameter', 'device', 'referrer', 'signed_in'])
        ->and($registry->find('date_range'))->toBeInstanceOf(DateRange::class)
        ->and($registry->find('campaign_parameter'))->toBeInstanceOf(CampaignParameter::class)
        ->and($registry->find('device'))->toBeInstanceOf(Device::class)
        ->and($registry->find('referrer'))->toBeInstanceOf(Referrer::class)
        ->and($registry->find('signed_in'))->toBeInstanceOf(SignedIn::class);
});
