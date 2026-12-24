<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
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
        $warnings[] = [$event->level, $event->context['condition'] ?? null, $event->context['path'] ?? null];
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

it('logs the handle again in the next request', function (): void {
    $warnings = missingWarnings();
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));

    // Clear the scoped instances, as the framework does between requests
    app()->forgetScopedInstances();
    app(MissingConditions::class)->report(rowNaming([['type' => 'weekday']]));

    expect(array_column($warnings->getArrayCopy(), 1))->toBe(['weekday', 'weekday']);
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
