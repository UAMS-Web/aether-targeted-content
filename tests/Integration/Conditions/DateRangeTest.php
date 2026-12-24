<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator;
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
    'late in the end minute' => ['2026-03-10 17:00:59 America/Chicago'],
    '20:00 UTC is 15:00 Central' => ['2026-03-10 20:00:00 UTC'],
]);

it('does not match outside the range, on the site clock', function (string $moment): void {
    // Expect no match
    expect(workdayMatches($moment))->toBeFalse();
})->with([
    'a second before the start' => ['2026-03-10 08:59:59 America/Chicago'],
    'the minute after the end' => ['2026-03-10 17:01:00 America/Chicago'],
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

/**
 * Validate one date range set's settings the way Statamic validates a replicator set.
 *
 * @param  array<string, mixed>  $settings  The set's start and end.
 */
function dateRangeSetPasses(array $settings): bool
{
    // Build a replicator holding the condition's fields, with its rules, as one set
    $condition = new DateRange;
    $fields = [];
    foreach ($condition->fields() as $handle => $config) {
        $fields[] = ['handle' => $handle, 'field' => [...$config, 'validate' => $condition->rules()[$handle]]];
    }
    $replicator = new Fields([['handle' => 'conditions', 'field' => ['type' => 'replicator', 'sets' => ['main' => ['sets' => ['date_range' => ['fields' => $fields]]]]]]]);

    // Fill it with a value whose top level carries a start that would satisfy a bare `start`
    $filled = $replicator->addValues(['start' => submitted('2000-01-01 00:00'), 'conditions' => [['id' => 'a', 'type' => 'date_range', 'enabled' => true, ...$settings]]]);
    if (! $filled instanceof Fields) {
        throw new LogicException('Fields::addValues() did not return fields.');
    }

    // Validate it the way the Control Panel does
    try {
        $validator = new Validator;
        $validator->fields($filled);
        $validator->validate();
    } catch (ValidationException) {
        return false;
    }

    return true;
}

/**
 * A site-clock date and time as the Control Panel submits a date field with time: UTC, ISO 8601, to the millisecond.
 *
 * @param  string  $moment  The moment on the site's clock, `Y-m-d H:i`.
 */
function submitted(string $moment): string
{
    return CarbonImmutable::parse($moment, config()->string('app.timezone'))->utc()->format('Y-m-d\\TH:i:s.v\\Z');
}

it('refuses an end before its start inside a replicator set', function (): void {
    // Expect a set ending before it starts refused, and an ordered or open set accepted
    expect(dateRangeSetPasses(['start' => submitted('2026-03-10 09:00'), 'end' => submitted('2026-03-10 17:00')]))->toBeTrue()
        ->and(dateRangeSetPasses(['start' => null, 'end' => submitted('2026-03-10 17:00')]))->toBeTrue()
        ->and(dateRangeSetPasses(['start' => submitted('2026-03-10 09:00'), 'end' => submitted('2026-03-09 17:00')]))->toBeFalse();
});

it('offers a start and an end date with time', function (): void {
    // Read the condition's description
    $condition = new DateRange;

    // Expect the handle, label, both fields and their rules
    expect($condition->handle())->toBe('date_range')
        ->and(DateRange::HANDLE)->toBe('date_range')
        ->and($condition->label())->toBe('Date range')
        ->and($condition->fields())->toBe([
            'start' => ['type' => 'date', 'display' => 'Start', 'instructions' => 'Show from this time on. Leave empty for no start.', 'time_enabled' => true],
            'end' => ['type' => 'date', 'display' => 'End', 'instructions' => 'Show until this time. Leave empty for no end.', 'time_enabled' => true],
        ])
        ->and($condition->rules())->toBe(['start' => ['nullable', 'date'], 'end' => ['nullable', 'date', 'after_or_equal:{this}.start']])
        ->and($condition->cacheSafe())->toBeTrue();
});

it("gives the browser each end as milliseconds since the epoch, read on the site's clock", function (): void {
    // Use the site's clock in a zone of its own, on a day of daylight saving time
    config(['app.timezone' => 'America/Chicago']);

    // Expect each end as the instant it names in that zone
    expect(new DateRange()->browserSettings(['start' => '2026-03-10 09:00', 'end' => '2026-03-10 17:30']))
        ->toBe(['start' => 1773151200000, 'end' => 1773181800000]);
});

it('gives the browser an open end as null', function (array $settings, array $expected): void {
    config(['app.timezone' => 'America/Chicago']);

    // Expect the open end as null
    expect(new DateRange()->browserSettings(stringKeyed($settings)))->toBe($expected);
})->with([
    'no start' => [['start' => null, 'end' => '2026-03-10 17:30'], ['start' => null, 'end' => 1773181800000]],
    'an empty end' => [['start' => '2026-03-10 09:00', 'end' => ''], ['start' => 1773151200000, 'end' => null]],
    'no settings' => [[], ['start' => null, 'end' => null]],
]);

it('gives the browser no settings for an end that cannot be read', function (array $settings): void {
    // Expect null, which the browser reads as never matching
    expect(new DateRange()->browserSettings(stringKeyed($settings)))->toBeNull();
})->with([
    'a start that is not a date' => [['start' => 'soon']],
    'an end that is not text' => [['end' => ['2026-03-10']]],
]);
