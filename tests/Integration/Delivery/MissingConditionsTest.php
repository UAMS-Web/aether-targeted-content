<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use UAMSWeb\Aether\TargetedContent\Delivery\MissingConditions;

/**
 * The log of a variant row left out for a condition the registry does not hold.
 *
 * @command  vendor/bin/pest tests/Integration/Delivery/MissingConditionsTest.php
 */

/**
 * The warnings logged from here on, each as its message, condition and path.
 *
 * @return ArrayObject<int, array{string, mixed, mixed}>
 */
function missingWarnings(): ArrayObject
{
    /** @var ArrayObject<int, array{string, mixed, mixed}> $warnings */
    $warnings = new ArrayObject;
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use ($warnings): void {
        // Only this add-on's warning; the framework may log deprecations on older dependencies
        if (str_starts_with($event->message, 'Targeted Content left out a variant row naming a condition')) {
            $warnings[] = [$event->level, $event->context['condition'] ?? null, $event->context['path'] ?? null];
        }
    });

    return $warnings;
}

/**
 * A stored row naming these condition types, each left on unless it says otherwise.
 *
 * @param  list<array<string, mixed>>  $conditions  The row's condition entries.
 * @return array<string, mixed>
 */
function rowNaming(array $conditions): array
{
    return ['match' => 'all', 'conditions' => $conditions];
}

beforeEach(function (): void {
    // Visit a page whose address carries a visitor's details in its query string
    app()->instance('request', Request::create('/offers/spring?email=someone%40example.test'));
});

it('logs a condition that is not registered, with its handle and the path, and nothing about the visitor', function (): void {
    $warnings = missingWarnings();

    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));

    expect($warnings->getArrayCopy())->toBe([['warning', 'weekday', 'offers/spring']]);
});

it('logs a registered condition the config turns off', function (): void {
    config()->set('aether-targeted-content.conditions.disabled', ['device']);
    $warnings = missingWarnings();

    app(MissingConditions::class)->report(rowNaming([['type' => 'campaign_parameter'], ['type' => 'device']]));

    expect($warnings->getArrayCopy())->toBe([['warning', 'device', 'offers/spring']]);
});

it('logs each handle once in a request, however many rows name it', function (): void {
    $warnings = missingWarnings();

    // Report three rows, two naming the same missing handle, through the request's one instance
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday'], ['type' => 'moon_phase']]));
    app(MissingConditions::class)->report(rowNaming([['type' => 'moon_phase']]));

    expect(array_column($warnings->getArrayCopy(), 1))->toBe(['weekday', 'moon_phase']);
});

it('keeps a logged handle quiet in later requests for an hour, then logs it again', function (): void {
    $warnings = missingWarnings();
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));

    // Clear the scoped instances, as the framework does between requests, just inside the hour
    app()->forgetScopedInstances();
    $this->travel(3599)->seconds();
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));
    $quiet = count($warnings);

    // And again once the hour is up
    app()->forgetScopedInstances();
    $this->travel(2)->seconds();
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));

    expect($quiet)->toBe(1)
        ->and(array_column($warnings->getArrayCopy(), 1))->toBe(['weekday', 'weekday']);
});

it("logs the page's path for Statamic's uncached-region request", function (string $url, string $path): void {
    $warnings = missingWarnings();

    // Post the uncached-region request as the page's script does under full static caching
    $request = Request::create('/!/nocache', 'POST', ['url' => $url]);
    $route = app('router')->getRoutes()->getByName('statamic.nocache');
    $request->setRouteResolver(static fn () => $route);
    app()->instance('request', $request);
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));

    expect($warnings->getArrayCopy())->toBe([['warning', 'weekday', $path]]);
})->with([
    'a page' => ['http://localhost/campaigns/monday/?email=someone%40example.test', 'campaigns/monday'],
    'the home page' => ['http://localhost/?utm_campaign=spring', '/'],
    'an address with no path' => ['http://localhost', '/'],
    'an address that cannot be read' => ['http:///campaigns', '/'],
]);

it('reads the path from the request itself on any other route', function (): void {
    $warnings = missingWarnings();

    // Post a page address on a request that is not Statamic's uncached-region route
    app()->instance('request', Request::create('/contact', 'POST', ['url' => 'http://localhost/elsewhere']));
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));

    expect($warnings->getArrayCopy())->toBe([['warning', 'weekday', 'contact']]);
});

it('logs nothing for a registered condition, one turned off on the row, or an unreadable entry', function (array $variant): void {
    $warnings = missingWarnings();

    app(MissingConditions::class)->report($variant);

    expect($warnings->getArrayCopy())->toBe([]);
})->with([
    'a registered condition the browser cannot decide' => [rowNaming([['type' => 'referrer']])],
    'a missing condition turned off on the row' => [rowNaming([['type' => 'weekday', 'enabled' => false]])],
    'an entry without a type' => [rowNaming([['enabled' => true]])],
    'an entry whose type is not a string' => [rowNaming([['type' => ['weekday']]])],
    'an entry that is not a list' => [['match' => 'all', 'conditions' => ['weekday']]],
    'conditions that are not a list' => [['match' => 'all', 'conditions' => 'weekday']],
    'no conditions' => [['match' => 'all']],
]);

it('looks past an entry turned off on the row to the missing condition after it', function (): void {
    $warnings = missingWarnings();

    app(MissingConditions::class)->report(rowNaming([['type' => 'moon_phase', 'enabled' => false], ['type' => 'weekday']]));

    expect(array_column($warnings->getArrayCopy(), 1))->toBe(['weekday']);
});

it("holds the quiet hour under the add-on's own cache key", function (): void {
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));

    expect(Cache::get('aether-targeted-content.missing-condition.'.sha1('weekday')))->toBeTrue();
});

it('gives one instance to a request, and a new one to the next', function (): void {
    $first = app(MissingConditions::class);
    $again = app(MissingConditions::class);
    app()->forgetScopedInstances();

    expect($again)->toBe($first)
        ->and(app(MissingConditions::class))->not->toBe($first);
});
