<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

/**
 * A cache-safe condition the visitor's browser can decide.
 *
 * The block renders every row into the cached page, and the browser script
 * (`resources/frontend/targeted-content.js`) picks the row. A condition goes to the
 * browser only when it implements this interface and its handle is one the script
 * decides (`BrowserPlan::BROWSER_HANDLES`); a row that carries any other condition is
 * left out of the page, so content behind a condition the browser cannot decide never
 * reaches it.
 */
interface BrowserCondition extends Condition
{
    /**
     * The settings the browser script decides this condition from.
     *
     * The values are normalized here, so the script repeats as little of `matches()` as it can.
     * Everything returned is written into the page, readable by every visitor.
     *
     * @param  array<string, mixed>  $settings  The settings stored on the entry.
     * @return array<string, mixed>|null The settings for the script, or `null` when they cannot be read, which never matches.
     */
    public function browserSettings(array $settings): ?array;
}
