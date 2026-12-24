<?php

declare(strict_types=1);

use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\Device;
use UAMSWeb\Aether\TargetedContent\Conditions\Referrer;
use UAMSWeb\Aether\TargetedContent\Conditions\Region;
use UAMSWeb\Aether\TargetedContent\Conditions\SignedIn;
use UAMSWeb\Aether\TargetedContent\Delivery\BrowserPlan;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;
use UAMSWeb\Aether\TargetedContent\Tests\Fixtures\FixedBrowserCondition;
use UAMSWeb\Aether\TargetedContent\Tests\Fixtures\FixedCondition;

/**
 * A variant row's browser plan: the conditions the browser decides it from, or a refusal.
 *
 * @command  vendor/bin/pest tests/Integration/Delivery/BrowserPlanTest.php
 */

/**
 * A plan built over the registry the provider fills.
 */
function browserPlan(): BrowserPlan
{
    return new BrowserPlan(app(ConditionRegistry::class));
}

/**
 * A stored condition entry, with the replicator's own keys.
 *
 * @param  string  $type  The condition's handle.
 * @param  array<string, mixed>  $settings  The condition's settings.
 * @return array<string, mixed>
 */
function storedCondition(string $type, array $settings = [], bool $enabled = true): array
{
    return ['id' => 'c-'.$type, 'type' => $type, 'enabled' => $enabled, ...$settings];
}

it('plans each cache-safe condition with its browser settings, in order, under the row combinator', function (string $match): void {
    // Use the site's clock in a zone of its own
    config(['app.timezone' => 'America/Chicago']);

    $plan = browserPlan()->row(['match' => $match, 'conditions' => [
        storedCondition(DateRange::HANDLE, ['start' => '2026-03-10 09:00', 'end' => null]),
        storedCondition(CampaignParameter::HANDLE, ['parameter' => 'utm_campaign', 'value' => 'spring']),
        storedCondition(Device::HANDLE, ['devices' => ['tablet', 'phone']]),
    ]]);

    // Expect each condition's normalized settings, without the replicator's keys
    expect($plan)->toBe(['match' => $match, 'conditions' => [
        ['type' => 'date_range', 'start' => 1773151200000, 'end' => null],
        ['type' => 'campaign_parameter', 'parameter' => 'utm_campaign', 'value' => 'spring'],
        ['type' => 'device', 'devices' => ['phone', 'tablet']],
    ]]);
})->with(['all', 'any']);

it('plans a row with no conditions, or only turned-off ones, as always matching', function (mixed $conditions): void {
    // Expect an empty list of conditions
    expect(browserPlan()->row(['match' => 'any', 'conditions' => $conditions]))->toBe(['match' => 'any', 'conditions' => []]);
})->with([
    'none stored' => [null],
    'an empty list' => [[]],
    'only a turned-off signed-in condition' => [[storedCondition(SignedIn::HANDLE, ['state' => 'signed_in'], false)]],
    'an entry that is not a list' => [['not an entry']],
]);

it('marks a condition whose settings cannot be read as never matching', function (): void {
    // Expect the never type in its place, and the row kept
    expect(browserPlan()->row(['match' => 'all', 'conditions' => [
        storedCondition(CampaignParameter::HANDLE, ['parameter' => '']),
        storedCondition(Device::HANDLE, ['devices' => ['desktop']]),
    ]]))->toBe(['match' => 'all', 'conditions' => [['type' => 'never'], ['type' => 'device', 'devices' => ['desktop']]]]);
});

it('refuses a row carrying a condition the browser cannot decide', function (array $condition): void {
    // Turn the region condition on, so it is registered
    config(['aether-targeted-content.region.country_header' => 'CF-IPCountry']);
    $registry = new ConditionRegistry;
    ServiceProvider::registerConditions($registry);

    // Put the condition after one the browser can decide
    $row = ['match' => 'any', 'conditions' => [storedCondition(Device::HANDLE, ['devices' => ['phone']]), $condition]];

    // Expect no plan
    expect(new BrowserPlan($registry)->row($row))->toBeNull();
})->with([
    'signed in' => [storedCondition(SignedIn::HANDLE, ['state' => 'signed_in'])],
    'region' => [storedCondition(Region::HANDLE, ['countries' => ['USA']])],
    'referrer' => [storedCondition(Referrer::HANDLE, ['hosts' => ['google.com'], 'match' => 'domain'])],
    'an unknown condition' => [storedCondition('weather', ['sky' => 'clear'])],
    'no type' => [['parameter' => 'utm_campaign', 'value' => 'spring']],
    'a type that is not text' => [['type' => ['device'], 'devices' => ['phone']]],
]);

it('refuses a row whose condition the config turned off', function (): void {
    // Turn the device condition off
    config(['aether-targeted-content.conditions.disabled' => [Device::HANDLE]]);

    // Expect no plan
    expect(browserPlan()->row(['match' => 'all', 'conditions' => [storedCondition(Device::HANDLE, ['devices' => ['phone']])]]))->toBeNull();
});

it('refuses a row whose browser condition says it is not cache-safe', function (): void {
    // Register a browser condition that is not cache-safe, under a handle the script decides
    $registry = new ConditionRegistry;
    $registry->register(new FixedBrowserCondition(Device::HANDLE, cacheSafe: false));

    // Expect no plan
    expect(new BrowserPlan($registry)->row(['match' => 'all', 'conditions' => [storedCondition(Device::HANDLE)]]))->toBeNull();
});

it('refuses a row whose refused condition follows a turned-off one', function (): void {
    // Expect the turned-off entry skipped and the refused one after it still read
    expect(new BrowserPlan(app(ConditionRegistry::class))->row(['match' => 'any', 'conditions' => [
        ['id' => 'c-1', 'type' => Device::HANDLE, 'enabled' => false, 'devices' => ['phone']],
        storedCondition('signed_in'),
    ]]))->toBeNull();
});

it('refuses a row whose cache-safe browser condition is one the script does not decide', function (): void {
    // Register a site's own browser condition, cache-safe and enabled
    $condition = new FixedBrowserCondition;
    $registry = new ConditionRegistry;
    $registry->register($condition);

    // Expect no plan, and the condition never asked for its settings
    expect(new BrowserPlan($registry)->row(['match' => 'any', 'conditions' => [storedCondition('fixed_browser')]]))->toBeNull()
        ->and($condition->calls)->toBe([]);
});

it('decides only the date range, the campaign parameter and the device in the browser', function (): void {
    // Expect the cache-safe list the project owner chose
    expect(BrowserPlan::BROWSER_HANDLES)->toBe(['date_range', 'campaign_parameter', 'device']);
});

it('refuses a row whose condition is cache-safe but not a browser condition', function (): void {
    // Register a cache-safe condition that has no browser settings
    $registry = new ConditionRegistry;
    $registry->register(new FixedCondition);

    // Expect no plan
    expect(new BrowserPlan($registry)->row(['match' => 'all', 'conditions' => [storedCondition('fixed', ['result' => true])]]))->toBeNull();
});

it('passes a browser condition only its own settings, keyed by name', function (): void {
    // Register a browser condition that records what it is asked about, under a handle the script decides
    $condition = new FixedBrowserCondition(Device::HANDLE);
    $registry = new ConditionRegistry;
    $registry->register($condition);

    $plan = new BrowserPlan($registry)->row(['match' => 'all', 'conditions' => [
        ['id' => 'c-1', 'type' => Device::HANDLE, 'enabled' => true, 'color' => 'blue', 0 => 'numbered'],
    ]]);

    // Expect the settings without the replicator's keys or a numbered key, and its answer in the plan
    expect($condition->calls)->toBe([['color' => 'blue']])
        ->and($plan)->toBe(['match' => 'all', 'conditions' => [['type' => Device::HANDLE, 'answer' => 'yes']]]);
});

it('refuses a row whose match setting or condition list cannot be read', function (array $row): void {
    // Expect no plan
    expect(browserPlan()->row($row))->toBeNull();
})->with([
    'no match' => [['conditions' => []]],
    'an unknown match' => [['match' => 'most', 'conditions' => []]],
    'a match that is not text' => [['match' => ['all'], 'conditions' => []]],
    'conditions that are not a list' => [['match' => 'all', 'conditions' => 'device']],
]);
