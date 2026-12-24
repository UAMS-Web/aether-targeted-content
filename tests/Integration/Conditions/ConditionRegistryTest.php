<?php

declare(strict_types=1);

use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Tests\Fixtures\FixedCondition;
use UAMSWeb\Aether\TargetedContent\Tests\Fixtures\OtherFixedCondition;

/**
 * The registry holds conditions by handle and drops the ones the config turns off.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/ConditionRegistryTest.php
 */
it('returns a registered condition by its handle, and nothing for an unregistered handle', function (): void {
    // Register two conditions on a fresh registry
    $registry = new ConditionRegistry;
    $dates = new DateRange;
    $campaign = new CampaignParameter;
    $registry->register($dates);
    $registry->register($campaign);

    // Expect each by its handle, in registration order, and no other
    expect($registry->find('date_range'))->toBe($dates)
        ->and($registry->find('campaign_parameter'))->toBe($campaign)
        ->and($registry->find('device'))->toBeNull()
        ->and($registry->handles())->toBe(['date_range', 'campaign_parameter'])
        ->and($registry->enabled())->toBe(['date_range' => $dates, 'campaign_parameter' => $campaign]);
});

it('drops a condition listed in conditions.disabled, while it stays registered', function (): void {
    // Register two conditions, then turn one off by config
    $registry = new ConditionRegistry;
    $campaign = new CampaignParameter;
    $registry->register(new DateRange);
    $registry->register($campaign);

    $before = $registry->find('date_range');
    config()->set('aether-targeted-content.conditions.disabled', ['date_range']);

    // Expect it found before, absent after, still among the registered handles, and the other untouched
    expect($before)->toBeInstanceOf(DateRange::class)
        ->and($registry->find('date_range'))->toBeNull()
        ->and($registry->enabled())->toBe(['campaign_parameter' => $campaign])
        ->and($registry->handles())->toBe(['date_range', 'campaign_parameter']);
});

it('ignores entries in conditions.disabled that are not handles', function (): void {
    // List a number and a nested list beside a real handle
    $registry = new ConditionRegistry;
    $registry->register(new DateRange);
    $registry->register(new CampaignParameter);

    config()->set('aether-targeted-content.conditions.disabled', [7, ['campaign_parameter'], 'date_range']);

    // Expect only the named handle turned off
    expect(array_keys($registry->enabled()))->toBe(['campaign_parameter']);
});

it('reads a single handle in conditions.disabled as a list of one, and any other value as none', function (mixed $disabled, array $expected): void {
    // Set the disabled setting to something other than a list
    $registry = new ConditionRegistry;
    $registry->register(new DateRange);
    $registry->register(new CampaignParameter);

    config()->set('aether-targeted-content.conditions.disabled', $disabled);

    // Expect the enabled handles, and no exception
    expect(array_keys($registry->enabled()))->toBe($expected);
})->with([
    'a handle' => ['date_range', ['campaign_parameter']],
    'null' => [null, ['date_range', 'campaign_parameter']],
    'a number' => [3, ['date_range', 'campaign_parameter']],
]);

it('treats a config without a disabled list as nothing disabled', function (): void {
    // Publish a conditions section with no disabled key
    $registry = new ConditionRegistry;
    $registry->register(new DateRange);

    config()->set('aether-targeted-content.conditions', []);

    // Expect the condition still found
    expect($registry->find('date_range'))->toBeInstanceOf(DateRange::class);
});

it('refuses a handle that is not snake case', function (string $handle): void {
    // Expect registration to fail, naming the handle
    expect(fn () => new ConditionRegistry()->register(new FixedCondition($handle)))
        ->toThrow(InvalidArgumentException::class, "Condition handle [{$handle}] must be snake case, starting with a letter.");
})->with(['', 'Date_range', '9lives', '_date', 'date-range', 'date range', "date\n"]);

it('accepts snake case handles', function (string $handle): void {
    // Register the handle
    $registry = new ConditionRegistry;
    $registry->register(new FixedCondition($handle));

    // Expect it held
    expect($registry->handles())->toBe([$handle]);
})->with(['a', 'date_range', 'utm2_campaign']);

it('replaces a condition registered again by the same class, and refuses another class on the same handle', function (): void {
    // Register the same class twice
    $registry = new ConditionRegistry;
    $first = new FixedCondition;
    $second = new FixedCondition;
    $registry->register($first);
    $registry->register($second);

    // Expect one handle holding the later instance, and a second class refused with both names
    expect($registry->handles())->toBe(['fixed'])
        ->and($registry->find('fixed'))->toBe($second)
        ->and(fn () => $registry->register(new OtherFixedCondition))
        ->toThrow(InvalidArgumentException::class, 'Condition handle [fixed] is already registered by ['.FixedCondition::class.'].');
});
