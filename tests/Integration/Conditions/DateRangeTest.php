<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * The date range condition reads its ends on the site's clock and includes both.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/DateRangeTest.php
 */
beforeEach(function (): void {
    // Run the site on Central time, which is UTC-5 on 2026-03-10
    config()->set('app.timezone', 'America/Chicago');
});

/**
 * Whether the condition matches 9:00 to 17:00 Central on 2026-03-10 at a moment.
 *
 * @param  string  $moment  The visit's moment, with its zone.
 */
function workdayMatches(string $moment): bool
{
    return new DateRange()->matches(visitContext(now: CarbonImmutable::parse($moment)), ['start' => '2026-03-10 09:00', 'end' => '2026-03-10 17:00']);
}

it('matches inside the range and at each boundary, on the site clock', function (string $moment): void {
    // Expect a match
    expect(workdayMatches($moment))->toBeTrue();
})->with([
    'at the start' => ['2026-03-10 09:00:00 America/Chicago'],
    'inside' => ['2026-03-10 12:00:00 America/Chicago'],
    'at the end' => ['2026-03-10 17:00:00 America/Chicago'],
    '20:00 UTC is 15:00 Central' => ['2026-03-10 20:00:00 UTC'],
]);

it('does not match outside the range, on the site clock', function (string $moment): void {
    // Expect no match
    expect(workdayMatches($moment))->toBeFalse();
})->with([
    'a second before the start' => ['2026-03-10 08:59:59 America/Chicago'],
    'a second after the end' => ['2026-03-10 17:00:01 America/Chicago'],
    '10:00 UTC is 5:00 Central' => ['2026-03-10 10:00:00 UTC'],
    'the next day' => ['2026-03-11 12:00:00 America/Chicago'],
]);

it('leaves a side open when its end is empty or missing', function (): void {
    // Evaluate around a single bound on each side
    $condition = new DateRange;
    $at = fn (string $moment): VisitContext => visitContext(now: CarbonImmutable::parse($moment.' America/Chicago'));

    // Expect only the given bound to apply, and no bound at all to match always
    expect($condition->matches($at('2030-01-01 00:00'), ['start' => '2026-03-10 09:00', 'end' => '']))->toBeTrue()
        ->and($condition->matches($at('2026-03-10 08:00'), ['start' => '2026-03-10 09:00']))->toBeFalse()
        ->and($condition->matches($at('2020-01-01 00:00'), ['start' => null, 'end' => '2026-03-10 17:00']))->toBeTrue()
        ->and($condition->matches($at('2026-03-10 18:00'), ['end' => '2026-03-10 17:00']))->toBeFalse()
        ->and($condition->matches($at('2026-03-10 18:00'), []))->toBeTrue();
});

it('does not match when an end is not a date', function (array $settings): void {
    // Expect an unreadable setting to fail closed, at a moment inside any readable range
    expect(new DateRange()->matches(visitContext(now: CarbonImmutable::parse('2026-03-10 12:00 America/Chicago')), stringKeyed($settings)))->toBeFalse();
})->with([
    'unparseable start' => [['start' => 'not a date', 'end' => '2026-03-10 17:00']],
    'unparseable end' => [['start' => '2026-03-10 09:00', 'end' => 'soon']],
    'number' => [['start' => 20260310]],
    'list' => [['end' => ['2026-03-10 17:00']]],
]);

it('offers a start and an end date with time, and validates the end against the start', function (): void {
    // Read the condition's description and validate two sets of settings with its rules
    $condition = new DateRange;
    $passes = fn (array $settings): bool => Validator::make($settings, $condition->rules())->passes();

    // Expect the handle, label, both fields, and the end refused before the start
    expect($condition->handle())->toBe('date_range')
        ->and(DateRange::HANDLE)->toBe('date_range')
        ->and($condition->label())->toBe('Date range')
        ->and($condition->fields())->toBe([
            'start' => ['type' => 'date', 'display' => 'Start', 'instructions' => 'Show from this time on. Leave empty for no start.', 'time_enabled' => true],
            'end' => ['type' => 'date', 'display' => 'End', 'instructions' => 'Show until this time. Leave empty for no end.', 'time_enabled' => true],
        ])
        ->and($condition->rules())->toBe(['start' => ['nullable', 'date'], 'end' => ['nullable', 'date', 'after_or_equal:start']])
        ->and($passes(['start' => '2026-03-10 09:00', 'end' => '2026-03-10 17:00']))->toBeTrue()
        ->and($passes(['start' => null, 'end' => null]))->toBeTrue()
        ->and($passes(['start' => '2026-03-10 09:00', 'end' => '2026-03-09 17:00']))->toBeFalse()
        ->and($passes(['start' => 'soon']))->toBeFalse();
});
