<?php

declare(strict_types=1);

use UAMSWeb\Aether\TargetedContent\Conditions\Combinator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionEvaluator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Tests\Fixtures\FixedCondition;

/**
 * A row's conditions combine under all or any, and an entry that names no enabled condition fails closed.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/ConditionEvaluatorTest.php
 */

/**
 * An evaluator over a registry holding one fixed condition.
 *
 * @param  FixedCondition  $condition  The condition to register.
 */
function fixedEvaluator(FixedCondition $condition = new FixedCondition): ConditionEvaluator
{
    $registry = new ConditionRegistry;
    $registry->register($condition);

    return new ConditionEvaluator($registry);
}

it('matches a row with no conditions under either combinator', function (Combinator $combinator): void {
    // Expect an empty condition list to match
    expect(fixedEvaluator()->matches(visitContext(), $combinator, []))->toBeTrue();
})->with(Combinator::cases());

it('matches under all only when every entry matches', function (): void {
    // Evaluate rows whose failing entry comes first, last, or nowhere
    $evaluator = fixedEvaluator();
    $yes = ['type' => 'fixed', 'result' => true];
    $no = ['type' => 'fixed', 'result' => false];

    // Expect a match only for the row with no failing entry
    expect($evaluator->matches(visitContext(), Combinator::All, [$yes, $yes]))->toBeTrue()
        ->and($evaluator->matches(visitContext(), Combinator::All, [$no, $yes]))->toBeFalse()
        ->and($evaluator->matches(visitContext(), Combinator::All, [$yes, $no]))->toBeFalse()
        ->and($evaluator->matches(visitContext(), Combinator::All, [$no]))->toBeFalse();
});

it('matches under any when one entry matches', function (): void {
    // Evaluate rows whose matching entry comes first, last, or nowhere
    $evaluator = fixedEvaluator();
    $yes = ['type' => 'fixed', 'result' => true];
    $no = ['type' => 'fixed', 'result' => false];

    // Expect a match for every row with a matching entry
    expect($evaluator->matches(visitContext(), Combinator::Any, [$yes, $no]))->toBeTrue()
        ->and($evaluator->matches(visitContext(), Combinator::Any, [$no, $yes]))->toBeTrue()
        ->and($evaluator->matches(visitContext(), Combinator::Any, [$no, $no]))->toBeFalse()
        ->and($evaluator->matches(visitContext(), Combinator::Any, [$yes]))->toBeTrue();
});

it('stops at the first entry that decides the row', function (): void {
    // Evaluate a row under each combinator where the first entry decides it
    $condition = new FixedCondition;
    $evaluator = fixedEvaluator($condition);
    $evaluator->matches(visitContext(), Combinator::Any, [['type' => 'fixed', 'result' => true], ['type' => 'fixed', 'result' => false]]);
    $evaluator->matches(visitContext(), Combinator::All, [['type' => 'fixed', 'result' => false], ['type' => 'fixed', 'result' => true]]);

    // Expect one call per row
    expect($condition->calls)->toHaveCount(2);
});

it('passes an entry its settings without the replicator keys', function (): void {
    // Evaluate one entry carrying two settings beside the replicator's type, id and enabled
    $condition = new FixedCondition;
    fixedEvaluator($condition)->matches(visitContext(), Combinator::All, [['id' => 'abc', 'type' => 'fixed', 'enabled' => true, 'result' => true, 'extra' => 'x']]);

    // Expect the settings alone
    expect($condition->calls)->toBe([['result' => true, 'extra' => 'x']]);
});

it('fails closed on an entry whose type is missing, not a string, unknown or disabled', function (array $entry, bool $disable): void {
    // Turn the fixed condition off for the disabled case
    if ($disable) {
        config()->set('aether-targeted-content.conditions.disabled', ['fixed']);
    }
    $evaluator = fixedEvaluator();
    $yes = ['type' => 'fixed', 'result' => true];
    $entry = stringKeyed($entry);

    // Expect the entry to fail a row alone under all, and not to stop a matching entry under any
    expect($evaluator->matches(visitContext(), Combinator::All, [$entry]))->toBeFalse()
        ->and($evaluator->matches(visitContext(), Combinator::Any, [$entry, ['type' => 'other', 'result' => true]]))->toBeFalse()
        ->and($evaluator->matches(visitContext(), Combinator::Any, [$entry, $yes]))->toBe(! $disable);
})->with([
    'missing type' => [['result' => true], false],
    'type not a string' => [['type' => ['fixed'], 'result' => true], false],
    'unknown type' => [['type' => 'device', 'result' => true], false],
    'disabled type' => [['type' => 'fixed', 'result' => true], true],
]);

it('reads its combinators from the stored values all and any', function (): void {
    // Expect the stored values to map to the two cases
    expect(Combinator::from('all'))->toBe(Combinator::All)
        ->and(Combinator::from('any'))->toBe(Combinator::Any)
        ->and(Combinator::cases())->toHaveCount(2);
});

it('leaves out the entries the editor turned off', function (): void {
    // Turn off a matching entry and a failing one
    $condition = new FixedCondition;
    $evaluator = fixedEvaluator($condition);
    $offYes = ['type' => 'fixed', 'enabled' => false, 'result' => true];
    $offNo = ['type' => 'fixed', 'enabled' => false, 'result' => false];
    $no = ['type' => 'fixed', 'result' => false];

    // Expect a turned-off match not to carry any, a turned-off miss not to fail all, a row of only turned-off entries to match, and no call for any of them
    expect($evaluator->matches(visitContext(), Combinator::Any, [$offYes, $no]))->toBeFalse()
        ->and($evaluator->matches(visitContext(), Combinator::All, [$offNo, ['type' => 'fixed', 'result' => true]]))->toBeTrue()
        ->and($evaluator->matches(visitContext(), Combinator::All, [$offNo]))->toBeTrue()
        ->and($evaluator->matches(visitContext(), Combinator::Any, [$offNo, $offNo]))->toBeTrue()
        ->and(array_column($condition->calls, 'result'))->toBe([false, true]);
});
