<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Statamic\Auth\File\User as FileUser;
use Statamic\Facades\Fieldset;
use Statamic\Facades\User;
use Statamic\Fields\Fields;
use Statamic\Fields\Value;
use Statamic\StaticCaching\Cacher;
use Statamic\StaticCaching\Middleware\Cache as StaticCache;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\Fieldtypes\PageBuilder;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;

/**
 * The Targeted Content block's view: every row the browser can decide, inert, the default
 * content shown, and the browser script after it.
 *
 * @command  vendor/bin/pest tests/Integration/Delivery/BlockViewTest.php
 */
const VIEW_FIXTURE_BLOCK = 'uamsweb_block_fixture_text';

/** A stand-in block that renders its heading in an uncached region. */
const VIEW_FIXTURE_UNCACHED_BLOCK = 'uamsweb_block_fixture_uncached';

beforeEach(function (): void {
    // Register the page builder's fieldtype and a stand-in block with a view of its own
    PageBuilder::register();
    Fieldset::addNamespace('targeted-fixtures', __DIR__.'/../../Fixtures/fieldsets');
    app(BlockRegistry::class)->registerBlock(VIEW_FIXTURE_BLOCK, 'targeted-fixtures::fixture_text', ['display' => 'Fixture text', 'group' => 'text']);
    app(BlockRegistry::class)->registerBlock(VIEW_FIXTURE_UNCACHED_BLOCK, 'targeted-fixtures::fixture_text', ['display' => 'Fixture uncached text', 'group' => 'text']);
    View::addLocation(__DIR__.'/../../Fixtures/views');
});

/**
 * A stored stand-in block.
 *
 * @return array<string, mixed>
 */
function storedText(string $id, string $heading): array
{
    return ['id' => $id, 'type' => VIEW_FIXTURE_BLOCK, 'enabled' => true, 'heading' => $heading];
}

/**
 * A stored variant row.
 *
 * @param  list<array<string, mixed>>  $conditions  The row's stored conditions.
 * @param  list<array<string, mixed>>  $content  The row's stored blocks.
 * @return array<string, mixed>
 */
function storedVariant(string $id, string $match, array $conditions, array $content, bool $enabled = true): array
{
    return ['id' => $id, 'type' => 'variant', 'enabled' => $enabled, 'label' => $id, 'match' => $match, 'conditions' => $conditions, 'content' => $content];
}

/**
 * A stored Targeted Content block: a campaign row, a signed-in row the browser cannot decide,
 * a turned-off row and a device row, then the default content.
 *
 * @return array<string, mixed>
 */
function storedTargetedBlock(): array
{
    return [
        'id' => 'block-1',
        'type' => ServiceProvider::BLOCK,
        'enabled' => true,
        'variants' => [
            storedVariant('spring', 'all', [['id' => 'c-1', 'type' => 'campaign_parameter', 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => 'spring']], [storedText('t-1', 'Spring is here')]),
            storedVariant('from-google', 'all', [['id' => 'c-2', 'type' => 'referrer', 'enabled' => true, 'hosts' => ['google.com'], 'match' => 'domain']], [storedText('t-2', 'From Google')]),
            storedVariant('paused', 'all', [], [storedText('t-3', 'Paused row')], false),
            storedVariant('phones', 'any', [['id' => 'c-3', 'type' => 'device', 'enabled' => true, 'devices' => ['phone']]], [storedText('t-4', 'On the go')]),
        ],
        'default_content' => [storedText('t-5', 'Welcome')],
    ];
}

/**
 * A stored block with a row only a signed-in visitor matches, so the block needs the server.
 *
 * @return array<string, mixed>
 */
function storedServerBlock(): array
{
    $block = storedTargetedBlock();
    $block['variants'] = [
        storedVariant('spring', 'all', [['id' => 'c-1', 'type' => 'campaign_parameter', 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => 'spring']], [storedText('t-1', 'Spring is here')]),
        storedVariant('from-google', 'all', [['id' => 'c-2', 'type' => 'referrer', 'enabled' => true, 'hosts' => ['google.com'], 'match' => 'domain']], [storedText('t-2', 'From Google')]),
        storedVariant('members', 'all', [['id' => 'c-3', 'type' => 'signed_in', 'enabled' => true, 'state' => 'signed_in']], [storedText('t-3', 'Members only')]),
    ];

    return $block;
}

/**
 * An unsaved user to sign in as.
 */
function signedInMember(): Authenticatable
{
    $user = User::make();
    if (! $user instanceof FileUser) {
        throw new LogicException('The test application does not store users in files.');
    }

    $user->id('member-1');
    $user->email('member@example.test');

    return $user;
}

/**
 * Serve the next render to this visit.
 *
 * @param  string  $uri  The address visited.
 * @param  array<string, string>  $server  The request's server variables, such as `HTTP_REFERER`.
 */
function visiting(string $uri, array $server = []): void
{
    app()->instance('request', Request::create($uri, 'GET', [], [], [], $server));
}

/**
 * The page holding the block, rendered as a host's page template renders it.
 *
 * @param  array<string, mixed>|null  $block  The stored block, or null for `storedTargetedBlock()`.
 */
function renderedPage(?array $block = null): string
{
    $fields = new Fields([['handle' => 'page_builder', 'field' => ['type' => 'aether_page_builder']]]);
    $filled = $fields->addValues(['page_builder' => [$block ?? storedTargetedBlock()]]);
    $augmentedFields = $filled instanceof Fields ? $filled->augment() : null;
    $values = $augmentedFields instanceof Fields ? $augmentedFields->values() : null;
    $augmented = $values instanceof Collection ? $values->get('page_builder') : null;
    if (! $augmented instanceof Value) {
        throw new LogicException('The page builder did not augment to a value.');
    }

    return View::file(__DIR__.'/../../Fixtures/views/targeted_fixture_page.antlers.html', ['page_builder' => $augmented])->render();
}

it('renders each row the browser can decide as a template carrying its plan, in order', function (): void {
    $html = renderedPage();

    // Read the templates' plans
    preg_match_all('/<template data-aether-targeted-content-variant="([^"]*)">(.*?)<\/template>/s', $html, $templates);

    // Expect the campaign row then the device row, each with its own content
    expect(array_map(fn (string $plan): mixed => json_decode(html_entity_decode($plan), true), $templates[1]))->toBe([
        ['match' => 'all', 'conditions' => [['type' => 'campaign_parameter', 'parameter' => 'utm_campaign', 'value' => 'spring']]],
        ['match' => 'any', 'conditions' => [['type' => 'device', 'devices' => ['phone']]]],
    ])
        ->and($templates[2][0])->toContain('<p class="fixture-text">Spring is here</p>')
        ->and($templates[2][1])->toContain('<p class="fixture-text">On the go</p>');
});

it('leaves out a refused row and a turned-off row, content and all', function (): void {
    $html = renderedPage();

    // Expect neither row's content anywhere in the page
    expect($html)->not->toContain('From Google')
        ->and($html)->not->toContain('Paused row')
        ->and(substr_count($html, '<template'))->toBe(2);
});

it('shows the default content outside any template, and loads the browser script after the block', function (): void {
    $html = renderedPage();

    // Expect the default content in its own container, after the rows, and the script last
    expect($html)->toMatch('/<div data-aether-targeted-content-default>\s*<p class="fixture-text">Welcome<\/p>\s*<\/div>\s*<\/div>\s*<script src="http:\/\/localhost\/vendor\/aether-targeted-content\/frontend\/targeted-content.js"><\/script>/')
        ->and(strrpos($html, '</template>'))->toBeLessThan((int) strpos($html, 'data-aether-targeted-content-default'));
});

it('renders the same page for every visitor', function (): void {
    // Render for a phone visitor arriving from the spring campaign, signed out
    app()->instance('request', Request::create('/?utm_campaign=spring', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) Mobile/15E148', 'HTTP_REFERER' => 'https://www.google.com/']));
    $campaign = renderedPage();

    // Render for a desktop visitor with no campaign
    app()->instance('request', Request::create('/', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)']));
    $plain = renderedPage();

    // Expect identical HTML
    expect($campaign)->toBe($plain);
});

it('carries a setting with markup characters to the browser unchanged', function (): void {
    // Store a campaign value made of characters HTML and JSON both treat specially
    $value = 'a&lt;b & "c" <d> \'e\' </template>';
    $block = storedTargetedBlock();
    $block['variants'] = [storedVariant('odd', 'all', [['id' => 'c-1', 'type' => 'campaign_parameter', 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => $value]], [storedText('t-1', 'Odd')])];

    // Read the row's plan the way a browser does: parse the page, then decode the attribute's JSON
    $document = new DOMDocument;
    @$document->loadHTML('<!DOCTYPE html>'.renderedPage($block));
    $template = $document->getElementsByTagName('template')->item(0);
    $plan = json_decode((string) $template?->getAttribute('data-aether-targeted-content-variant'), true);

    // Expect the value exactly as stored
    expect(data_get($plan, 'conditions.0.value'))->toBe($value);
});

it('plans a row stored without an enabled flag', function (): void {
    // Store the one row with no `enabled` key, which the replicator reads as turned on
    $variant = storedVariant('open', 'all', [], [storedText('t-1', 'Open row')]);
    unset($variant['enabled']);
    $block = storedTargetedBlock();
    $block['variants'] = [$variant];

    // Expect its template, carrying its plan
    expect(renderedPage($block))->toContain('<template data-aether-targeted-content-variant="{&quot;match&quot;:&quot;all&quot;,&quot;conditions&quot;:[]}">');
});

it('leaves out a row of a set type the block does not define, and still plans the rows after it', function (): void {
    // Store a row of an unknown set type that would match everyone, then a real row
    $unknown = storedVariant('stray', 'all', [], [storedText('t-1', 'Stray row')]);
    $unknown['type'] = 'not_a_variant';
    $block = storedTargetedBlock();
    $block['variants'] = [$unknown, storedVariant('real', 'all', [], [storedText('t-2', 'Real row')])];
    $html = renderedPage($block);

    // Expect only the real row, in a template
    expect(substr_count($html, '<template'))->toBe(1)
        ->and($html)->toContain('Real row')
        ->and($html)->not->toContain('Stray row');
});

it('leaves out a row whose plan cannot be encoded', function (): void {
    // Store a campaign value that is not valid UTF-8
    $block = storedTargetedBlock();
    $block['variants'] = [
        storedVariant('broken', 'all', [['id' => 'c-1', 'type' => 'campaign_parameter', 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => "spring\xB1"]], [storedText('t-1', 'Broken row')]),
    ];
    $html = renderedPage($block);

    // Expect no template and none of the row's content
    expect($html)->not->toContain('<template')
        ->and($html)->not->toContain('Broken row');
});

it('renders a block with a row that needs the server on the server, with no rows or script in the page', function (): void {
    // Render for a guest with no campaign
    visiting('/');
    $html = renderedPage(storedServerBlock());

    // Expect the server container holding only the default content
    expect($html)->toContain('data-aether-targeted-content-server')
        ->and($html)->toContain('<p class="fixture-text">Welcome</p>')
        ->and($html)->not->toContain('<template')
        ->and($html)->not->toContain('targeted-content.js')
        ->and($html)->not->toContain('Spring is here')
        ->and($html)->not->toContain('Members only');
});

it('shows a signed-in visitor the row only signed-in visitors match, and nothing else', function (): void {
    // Render for a signed-in visitor with no campaign
    test()->actingAs(signedInMember());
    visiting('/');
    $html = renderedPage(storedServerBlock());

    // Expect the members row in place of the default content
    expect($html)->toContain('<p class="fixture-text">Members only</p>')
        ->and($html)->not->toContain('Welcome')
        ->and($html)->not->toContain('Spring is here');
});

it('decides the rows on the server from top to bottom, the cache-safe ones included', function (): void {
    // Render for a signed-in visitor on the spring campaign, which both the first and last rows match
    test()->actingAs(signedInMember());
    visiting('/?utm_campaign=spring');
    $html = renderedPage(storedServerBlock());

    // Expect the first row only
    expect($html)->toContain('<p class="fixture-text">Spring is here</p>')
        ->and($html)->not->toContain('Members only')
        ->and($html)->not->toContain('Welcome');
});

it('leaves out a row with a condition neither path decides, on the server too', function (): void {
    // Render for a guest arriving from Google, whom only the referrer row matches
    visiting('/', ['HTTP_REFERER' => 'https://www.google.com/']);
    $html = renderedPage(storedServerBlock());

    // Expect the default content, not the referrer row
    expect($html)->not->toContain('From Google')
        ->and($html)->toContain('<p class="fixture-text">Welcome</p>');
});

it('keeps a block whose rows need nothing from the server on the browser path', function (): void {
    // Render the browser-path fixture, whose refused referrer row needs nothing from the server
    $html = renderedPage();

    // Expect the browser path
    expect($html)->toContain('data-aether-targeted-content>')
        ->and($html)->not->toContain('data-aether-targeted-content-server');
});

it("keeps a member's row out of the static cache, and serves a guest the default content from it", function (): void {
    // Cache a route that renders the server block, as a site's page under half static caching
    config(['statamic.static_caching.strategy' => 'half']);
    $route = Route::get('/targeted-cached', static fn (): string => renderedPage(storedServerBlock()))->middleware(StaticCache::class);

    // Match it ahead of Statamic's catch-all front-end route
    $routes = new RouteCollection;
    $routes->add($route);
    foreach (app('router')->getRoutes()->getRoutes() as $existing) {
        if ($existing !== $route) {
            $routes->add($existing);
        }
    }

    app('router')->setRoutes($routes);

    // Visit first as a member, then as a guest, who gets the cached page
    $member = test()->actingAs(signedInMember())->get('/targeted-cached');
    app('auth')->guard()->logout();
    $guest = test()->get('/targeted-cached');
    $cached = app(Cacher::class)->getCachedPage(Request::create('http://localhost/targeted-cached'))->content;

    // Expect each visitor their own row, and the cache holding only the uncached region's placeholder
    expect($member->getContent())->toContain('Members only')
        ->and($guest->getContent())->toContain('<p class="fixture-text">Welcome</p>')
        ->and($guest->getContent())->not->toContain('Members only')
        ->and($cached)->toContain('data-nocache=')
        ->and($cached)->not->toContain('Members only')
        ->and($cached)->not->toContain('Welcome');
});

it('leaves out a row whose content would close its template, keeping its markup out of the page', function (): void {
    // Store a row whose block renders a raw end tag, followed by markup that would run
    $block = storedTargetedBlock();
    $block['variants'] = [
        storedVariant('breakout', 'all', [['id' => 'c-1', 'type' => 'campaign_parameter', 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => 'spring']], [storedText('t-1', 'Escaped</TEMPLATE><script>leaked()</script>')]),
        storedVariant('phones', 'any', [['id' => 'c-2', 'type' => 'device', 'enabled' => true, 'devices' => ['phone']]], [storedText('t-2', 'On the go')]),
    ];

    // Watch the log
    $rows = [];
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$rows): void {
        $rows[] = $event->context['row'] ?? null;
    });

    $html = renderedPage($block);

    // Expect the row gone, content and all, named in the log, and the next row and the default content kept
    expect($rows)->toBe(['breakout'])
        ->and($html)->not->toContain('leaked()')
        ->and($html)->not->toContain('Escaped')
        ->and(substr_count($html, '<template'))->toBe(1)
        ->and($html)->toContain('<p class="fixture-text">On the go</p>')
        ->and($html)->toContain('<p class="fixture-text">Welcome</p>');
});

it('keeps a row whose blocks use balanced templates, as Alpine does', function (): void {
    // Store a row whose block renders an Alpine template pair
    $block = storedTargetedBlock();
    $block['variants'] = [
        storedVariant('video', 'all', [['id' => 'c-1', 'type' => 'campaign_parameter', 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => 'spring']], [storedText('t-1', 'Video<template x-if="!loaded"><b>Poster</b></template><template x-if="loaded"><b>Player</b></template>')]),
    ];

    // Read the row the way a browser does
    $document = new DOMDocument;
    @$document->loadHTML('<!DOCTYPE html>'.renderedPage($block));
    $rows = $document->getElementsByTagName('template');

    // Expect the row kept, with both of its own templates inside it
    expect($rows->length)->toBe(3)
        ->and($rows->item(0)?->getAttribute('data-aether-targeted-content-variant'))->not->toBe('')
        ->and($rows->item(0)?->textContent)->toContain('Poster')
        ->and($rows->item(0)?->textContent)->toContain('Player');
});

it('leaves out a row holding an uncached region on a cached route, whose filled-in content is never checked', function (): void {
    // Store a browser-path row whose block renders a raw end tag inside an uncached region
    $block = storedTargetedBlock();
    $block['variants'] = [
        storedVariant('uncached', 'all', [['id' => 'c-1', 'type' => 'campaign_parameter', 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => 'spring']], [
            ['id' => 't-1', 'type' => VIEW_FIXTURE_UNCACHED_BLOCK, 'enabled' => true, 'heading' => 'Filled</template><script>leaked()</script>'],
        ]),
        storedVariant('phones', 'any', [['id' => 'c-2', 'type' => 'device', 'enabled' => true, 'devices' => ['phone']]], [storedText('t-2', 'On the go')]),
    ];

    // Cache a route that renders it, as a site's page under half static caching
    config(['statamic.static_caching.strategy' => 'half']);
    $route = Route::get('/targeted-uncached-row', static fn (): string => renderedPage($block))->middleware(StaticCache::class);
    $routes = new RouteCollection;
    $routes->add($route);
    foreach (app('router')->getRoutes()->getRoutes() as $existing) {
        if ($existing !== $route) {
            $routes->add($existing);
        }
    }

    app('router')->setRoutes($routes);

    // Watch the log, and visit
    $rows = [];
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$rows): void {
        $rows[] = [$event->context['row'] ?? null, str_contains($event->message, 'uncached region')];
    });
    $html = (string) test()->get('/targeted-uncached-row')->getContent();

    // Expect the row gone with its region, named in the log, and the next row and the default content kept
    expect($rows)->toBe([['uncached', true]])
        ->and($html)->not->toContain('leaked()')
        ->and($html)->not->toContain('fixture-uncached')
        ->and(substr_count($html, '<template'))->toBe(1)
        ->and($html)->toContain('<p class="fixture-text">On the go</p>')
        ->and($html)->toContain('<p class="fixture-text">Welcome</p>');
});

it('keeps a row whose uncached region renders in place, on a route without the static cache middleware, and checks it there', function (): void {
    // Store a browser-path row whose uncached region renders safe text, rendered with no route, as outside Statamic's front end
    $block = storedTargetedBlock();
    $block['variants'] = [
        storedVariant('inline', 'all', [['id' => 'c-1', 'type' => 'campaign_parameter', 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => 'spring']], [
            ['id' => 't-1', 'type' => VIEW_FIXTURE_UNCACHED_BLOCK, 'enabled' => true, 'heading' => 'Rendered in place'],
        ]),
    ];

    // Expect the row kept, its region rendered inside the template
    expect(renderedPage($block))->toMatch('/<template data-aether-targeted-content-variant="[^"]*">\s*<p class="fixture-uncached">Rendered in place<\/p>\s*<\/template>/');
});

it('logs a condition that is not registered once, from a block on either path, and leaves its rows out', function (): void {
    // Store a browser-path block and a server-path block, each with a row naming a missing condition
    $browser = storedTargetedBlock();
    $browser['variants'] = [storedVariant('weekday-browser', 'all', [['id' => 'c-9', 'type' => 'weekday', 'enabled' => true, 'days' => ['monday']]], [storedText('t-9', 'Happy Monday')])];
    $server = storedServerBlock();
    $server['variants'] = [
        storedVariant('members', 'all', [['id' => 'c-3', 'type' => 'signed_in', 'enabled' => true, 'state' => 'signed_in']], [storedText('t-3', 'Members only')]),
        storedVariant('weekday-server', 'all', [['id' => 'c-10', 'type' => 'weekday', 'enabled' => true, 'days' => ['monday']]], [storedText('t-10', 'Monday members')]),
    ];

    // Watch the log, and render both for one visit
    $conditions = [];
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$conditions): void {
        if (\array_key_exists('condition', $event->context)) {
            $conditions[] = $event->context['condition'];
        }
    });
    visiting('/campaigns/monday?utm_campaign=spring');
    $html = renderedPage($browser).renderedPage($server);

    // Expect one warning for the handle, and neither row in the page
    expect($conditions)->toBe(['weekday'])
        ->and($html)->not->toContain('Happy Monday')
        ->and($html)->not->toContain('Monday members');
});

it('logs a condition that is not registered once, however many visits render a server-path block', function (): void {
    // Store a server-path block with a row naming a missing condition
    $block = storedServerBlock();
    $block['variants'] = [
        storedVariant('members', 'all', [['id' => 'c-3', 'type' => 'signed_in', 'enabled' => true, 'state' => 'signed_in']], [storedText('t-3', 'Members only')]),
        storedVariant('weekday-server', 'all', [['id' => 'c-10', 'type' => 'weekday', 'enabled' => true, 'days' => ['monday']]], [storedText('t-10', 'Monday members')]),
    ];

    // Watch the log, and render it for three visits, each its own request, as its uncached region is
    $conditions = [];
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$conditions): void {
        if (\array_key_exists('condition', $event->context)) {
            $conditions[] = $event->context['condition'];
        }
    });
    foreach (['/one', '/two', '/three'] as $uri) {
        app()->forgetScopedInstances();
        visiting($uri);
        renderedPage($block);
    }

    // Expect one warning, from the first visit
    expect($conditions)->toBe(['weekday']);
});
