<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use UAMSWeb\Aether\TargetedContent\Conditions\SignedIn;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * The signed-in state condition matches a guest, any signed-in user, or a signed-in user with a chosen role.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/SignedInTest.php
 */

/**
 * A visit context carrying only whether a user is signed in and the user's roles.
 *
 * @param  bool  $signedIn  Whether a user is signed in.
 * @param  list<string>  $roles  The user's role handles.
 */
function visitAs(bool $signedIn, array $roles = []): VisitContext
{
    return new VisitContext([], null, null, null, CarbonImmutable::parse('2026-03-10 12:00', 'UTC'), $roles, $signedIn);
}

it('matches each state for the visitors it names', function (array $settings, bool $guest, bool $user, bool $editor): void {
    // Evaluate the settings for a guest, a user with no roles and an editor
    $condition = new SignedIn;

    // Expect each visitor's answer
    $settings = stringKeyed($settings);
    expect($condition->matches(visitAs(false), $settings))->toBe($guest)
        ->and($condition->matches(visitAs(true), $settings))->toBe($user)
        ->and($condition->matches(visitAs(true, ['author', 'editor']), $settings))->toBe($editor);
})->with([
    'signed out' => [['state' => 'signed_out'], true, false, false],
    'signed in' => [['state' => 'signed_in'], false, true, true],
    'a role held' => [['state' => 'roles', 'roles' => ['editor']], false, false, true],
    'any of several roles' => [['state' => 'roles', 'roles' => ['publisher', 'editor']], false, false, true],
    'a role not held' => [['state' => 'roles', 'roles' => ['publisher']], false, false, false],
    'no roles chosen' => [['state' => 'roles', 'roles' => []], false, false, false],
    'roles not a list' => [['state' => 'roles', 'roles' => 'editor'], false, false, false],
    'roles left unset' => [['state' => 'roles'], false, false, false],
    'unreadable role entries' => [['state' => 'roles', 'roles' => [['editor'], 1]], false, false, false],
    'roles chosen under another state' => [['state' => 'signed_out', 'roles' => ['editor']], true, false, false],
    'no state' => [[], false, false, false],
    'an unknown state' => [['state' => 'admin'], false, false, false],
    'an unknown state with a held role' => [['state' => 'admin', 'roles' => ['editor']], false, false, false],
]);

it('does not read a role for a signed-out visit', function (): void {
    // Give a signed-out visit a role it could only have from a mistake upstream
    $guest = visitAs(false, ['editor']);

    // Expect the role ignored
    expect(new SignedIn()->matches($guest, ['state' => 'roles', 'roles' => ['editor']]))->toBeFalse();
});

it('offers the state as a choice and the roles when a role is chosen, and is not cache safe', function (): void {
    // Read the condition's description
    $condition = new SignedIn;

    // Expect the handle, label, fields, rules and cache answer
    expect($condition->handle())->toBe('signed_in')
        ->and(SignedIn::HANDLE)->toBe('signed_in')
        ->and($condition->label())->toBe('Signed-in state')
        ->and($condition->fields())->toBe([
            'state' => [
                'type' => 'button_group',
                'display' => 'Visitor',
                'options' => ['signed_out' => 'Signed out', 'signed_in' => 'Signed in', 'roles' => 'Signed in with a role'],
                'default' => 'signed_in',
            ],
            'roles' => [
                'type' => 'user_roles',
                'display' => 'Roles',
                'instructions' => 'Match a signed-in user with any of these roles.',
                'if' => ['state' => 'equals roles'],
            ],
        ])
        ->and($condition->rules())->toBe([
            'state' => ['required', 'in:signed_out,signed_in,roles'],
            'roles' => ['required_if:{this}.state,roles', 'array'],
        ])
        ->and(Validator::make(['state' => 'signed_out'], $condition->rules())->passes())->toBeTrue()
        ->and(Validator::make(['state' => 'admin'], $condition->rules())->passes())->toBeFalse()
        ->and($condition->cacheSafe())->toBeFalse();
});
