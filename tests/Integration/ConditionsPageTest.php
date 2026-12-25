<?php

declare(strict_types=1);

use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;

/**
 * The wiki's Conditions page lists every condition the add-on registers, with the
 * `cacheSafe()` answer the condition gives.
 *
 * @command  vendor/bin/pest tests/Integration/ConditionsPageTest.php
 */

/**
 * The `cacheSafe()` column of the page's shipped-conditions table, by handle.
 *
 * @return array<string, bool> Each listed handle and the answer the page gives for it.
 */
function conditionsPageAnswers(): array
{
    // Read the table under the shipped-conditions heading
    $page = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 2).'/docs/wiki/Conditions.md'));
    $section = explode("\n## ", explode("## The shipped conditions\n", $page, 2)[1] ?? '', 2)[0];

    // Keep each row whose first cell is a handle, with its last cell read as the answer
    $answers = [];
    foreach (explode("\n", $section) as $line) {
        if (preg_match('/^\| `([a-z_]+)` \|.*\| `(true|false)` \|$/', $line, $match) === 1) {
            $answers[$match[1]] = $match[2] === 'true';
        }
    }

    return $answers;
}

it('lists every registered condition with the cacheSafe answer it gives', function (): void {
    // Register every condition, the region condition included
    config()->set('aether-targeted-content.region.country_header', 'CF-IPCountry');
    $registry = new ConditionRegistry;
    ServiceProvider::registerConditions($registry);

    // Read each condition's own answer
    $registered = [];
    foreach ($registry->handles() as $handle) {
        $registered[$handle] = $registry->find($handle)?->cacheSafe();
    }

    // Expect the page to give exactly those handles and answers
    $listed = conditionsPageAnswers();
    ksort($registered);
    ksort($listed);
    expect($registered)->toHaveCount(6)
        ->and($listed)->toBe($registered);
});

it('reads a handle and its answer from a row of the table', function (): void {
    // Expect the reader to find a known row, so an empty result above is not a blind reader
    expect(conditionsPageAnswers())->toHaveKey('signed_in', false)
        ->and(conditionsPageAnswers())->toHaveKey('date_range', true);
});
