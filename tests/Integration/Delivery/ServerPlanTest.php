<?php

declare(strict_types=1);

use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\Device;
use UAMSWeb\Aether\TargetedContent\Conditions\Referrer;
use UAMSWeb\Aether\TargetedContent\Conditions\SignedIn;
use UAMSWeb\Aether\TargetedContent\Delivery\ServerPlan;
use UAMSWeb\Aether\TargetedContent\Tests\Fixtures\FixedBrowserCondition;

/**
 * A variant row's path: whether it needs the server, and what the server decides it from.
 *
 * @command  vendor/bin/pest tests/Integration/Delivery/ServerPlanTest.php
 */

/**
 * A plan built over the registry the provider fills.
 */
function serverPlan(): ServerPlan
{
    return new ServerPlan(app(ConditionRegistry::class));
}

/**
 * A stored condition entry for the server plan, with the replicator's own keys.
 *
 * @param  string  $type  The condition's handle.
 * @param  array<string, mixed>  $settings  The condition's settings.
 * @param  bool  $enabled  Whether the editor left it on.
 * @return array<string, mixed>
 */
function serverCondition(string $type, array $settings = [], bool $enabled = true): array
{
    return ['id' => 'c-'.$type, 'type' => $type, 'enabled' => $enabled, ...$settings];
}

it('says a row needs the server when it carries a condition that is not cache-safe', function (): void {
    // Expect signed_in to need the server beside a cache-safe condition, under either combinator
    expect(serverPlan()->needsServer(['match' => 'any', 'conditions' => [serverCondition(Device::HANDLE, ['devices' => ['phone']]), serverCondition(SignedIn::HANDLE, ['state' => 'signed_in'])]]))->toBeTrue()
        ->and(serverPlan()->needsServer(['match' => 'all', 'conditions' => [serverCondition(SignedIn::HANDLE, ['state' => 'guest'])]]))->toBeTrue();
});

it('says a row needs nothing from the server when every condition it carries is cache-safe', function (array $conditions): void {
    // Expect no server
    expect(serverPlan()->needsServer(['match' => 'all', 'conditions' => $conditions]))->toBeFalse();
})->with([
    'browser conditions' => [[serverCondition(DateRange::HANDLE), serverCondition(CampaignParameter::HANDLE)]],
    'a referrer' => [[serverCondition(Referrer::HANDLE, ['hosts' => ['google.com'], 'match' => 'domain'])]],
    'no conditions' => [[]],
    'a turned-off signed_in' => [[serverCondition(SignedIn::HANDLE, ['state' => 'signed_in'], false)]],
    'an unknown condition' => [[serverCondition('weekday')]],
    'an entry that is not a set' => [['signed_in']],
]);

it('says a row needs nothing from the server when its conditions are not a list', function (): void {
    // Expect no server
    expect(serverPlan()->needsServer(['match' => 'all', 'conditions' => 'signed_in']))->toBeFalse()
        ->and(serverPlan()->needsServer(['match' => 'all']))->toBeFalse();
});

it('says a row needs the server for a site condition that is not cache-safe', function (): void {
    // Register a site's own condition that needs the server
    $registry = new ConditionRegistry;
    $registry->register(new FixedBrowserCondition('membership', cacheSafe: false));

    // Expect the server
    expect(new ServerPlan($registry)->needsServer(['match' => 'all', 'conditions' => [serverCondition('membership')]]))->toBeTrue();
});

it('plans a row from the entries the editor left on, as stored, under the row combinator', function (string $match): void {
    // Store a browser condition, a server one, and a turned-off referrer
    $campaign = serverCondition(CampaignParameter::HANDLE, ['parameter' => 'utm_campaign', 'value' => 'spring']);
    $signedIn = serverCondition(SignedIn::HANDLE, ['state' => 'roles', 'roles' => ['editor']]);
    $plan = serverPlan()->row(['match' => $match, 'conditions' => [$campaign, serverCondition(Referrer::HANDLE, [], false), $signedIn]]);

    // Expect the two entries left on, unchanged, in order
    expect($plan)->toBe(['match' => $match, 'conditions' => [$campaign, $signedIn]]);
})->with(['all', 'any']);

it('plans a row with no conditions', function (): void {
    // Expect an empty list
    expect(serverPlan()->row(['match' => 'all', 'conditions' => []]))->toBe(['match' => 'all', 'conditions' => []])
        ->and(serverPlan()->row(['match' => 'any']))->toBe(['match' => 'any', 'conditions' => []]);
});

it('refuses a row with a condition neither path decides', function (array $entry): void {
    // Expect a refusal, whatever condition the row also carries
    expect(serverPlan()->row(['match' => 'any', 'conditions' => [serverCondition(SignedIn::HANDLE, ['state' => 'signed_in']), $entry]]))->toBeNull();
})->with([
    'a referrer' => [serverCondition(Referrer::HANDLE, ['hosts' => ['google.com'], 'match' => 'domain'])],
    'an unknown condition' => [serverCondition('weekday')],
    'a missing type' => [['id' => 'c-1', 'enabled' => true]],
    'a type that is not a string' => [['id' => 'c-1', 'type' => 3, 'enabled' => true]],
]);

it('refuses a row with a site condition that is cache-safe but not one the browser decides', function (): void {
    // Register a site's own cache-safe condition beside signed_in
    $registry = new ConditionRegistry;
    $registry->register(new FixedBrowserCondition('weekday'));
    $registry->register(new SignedIn);

    // Expect a refusal
    expect(new ServerPlan($registry)->row(['match' => 'any', 'conditions' => [serverCondition('weekday'), serverCondition(SignedIn::HANDLE, ['state' => 'signed_in'])]]))->toBeNull();
});

it('refuses a row with a condition the configuration turns off', function (): void {
    // Turn off the device condition
    config(['aether-targeted-content.conditions.disabled' => [Device::HANDLE]]);
    $registry = new ConditionRegistry;
    $registry->register(new Device);

    // Expect a refusal
    expect(new ServerPlan($registry)->row(['match' => 'all', 'conditions' => [serverCondition(Device::HANDLE, ['devices' => ['phone']])]]))->toBeNull();
});

it('refuses a row whose combinator or condition list cannot be read', function (array $variant): void {
    // Expect a refusal
    expect(serverPlan()->row($variant))->toBeNull();
})->with([
    'no combinator' => [['conditions' => []]],
    'an unknown combinator' => [['match' => 'most', 'conditions' => []]],
    'a combinator that is not a string' => [['match' => 1, 'conditions' => []]],
    'conditions that are not a list' => [['match' => 'all', 'conditions' => 'signed_in']],
]);

it('skips a stored entry that is not a set', function (): void {
    // Expect the plan without it
    expect(serverPlan()->row(['match' => 'all', 'conditions' => ['signed_in', serverCondition(SignedIn::HANDLE, ['state' => 'guest'])]]))
        ->toBe(['match' => 'all', 'conditions' => [serverCondition(SignedIn::HANDLE, ['state' => 'guest'])]]);
});

it('reads a condition stored without its switch as left on', function (): void {
    // Store a signed-in condition with no `enabled` key
    $entry = ['id' => 'c-1', 'type' => SignedIn::HANDLE, 'state' => 'signed_in'];

    // Expect the row on the server path, planned with that condition
    expect(serverPlan()->needsServer(['match' => 'all', 'conditions' => [$entry]]))->toBeTrue()
        ->and(serverPlan()->row(['match' => 'all', 'conditions' => [$entry]]))->toBe(['match' => 'all', 'conditions' => [$entry]]);
});
