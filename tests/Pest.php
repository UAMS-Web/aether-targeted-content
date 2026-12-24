<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use Carbon\CarbonImmutable;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;
use UAMSWeb\Aether\TargetedContent\Tests\TestCase;

pest()->extend(TestCase::class)->in('Integration');

/**
 * A visit context for the condition tests, with only what a test sets.
 *
 * @param  array<array-key, mixed>  $query  The query parameters.
 * @param  ?CarbonImmutable  $now  The moment of the visit; 2026-03-10 12:00 UTC when null.
 */
function visitContext(array $query = [], ?CarbonImmutable $now = null): VisitContext
{
    return new VisitContext($query, null, null, null, $now ?? CarbonImmutable::parse('2026-03-10 12:00', 'UTC'), []);
}

/**
 * The entries of a dataset array whose keys are strings, as a condition's settings are.
 *
 * @param  array<array-key, mixed>  $value  The array a dataset passed.
 * @return array<string, mixed>
 */
function stringKeyed(array $value): array
{
    return array_filter($value, is_string(...), ARRAY_FILTER_USE_KEY);
}
