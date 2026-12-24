<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

/**
 * One kind of display condition a targeted content row can carry.
 *
 * A condition is registered by its handle on the {@see ConditionRegistry}. An
 * editor fills in the fields it declares, and the values arrive in
 * {@see self::matches()} as the settings of one entry in a row's condition list.
 * A site adds its own condition by implementing this interface and registering it.
 */
interface Condition
{
    /**
     * The handle the condition is registered and stored under, in snake case.
     */
    public function handle(): string;

    /**
     * The name an editor picks the condition by.
     */
    public function label(): string;

    /**
     * The Statamic field config of each setting an editor fills in, keyed by the setting's handle.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fields(): array;

    /**
     * The Laravel validation rules for the settings, keyed by the setting's handle.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array;

    /**
     * Whether the condition reads only what every visitor's browser also holds.
     *
     * True when the answer depends on nothing but the page's URL, the referrer,
     * the user agent and the clock, which a statically cached page can still read
     * in the visitor's browser. False when it needs something only the server
     * knows for this visitor, such as the signed-in user or a header set in front
     * of the site. It describes the condition's inputs; how a page delivers a
     * condition of either kind is decided elsewhere.
     */
    public function cacheSafe(): bool;

    /**
     * Whether a visit meets the condition with these settings.
     *
     * Settings that cannot be read (missing, of the wrong type or unparseable)
     * do not match: a condition fails closed rather than showing content to a
     * visitor it was not meant for.
     *
     * @param  VisitContext  $context  What the condition may read about the visit.
     * @param  array<string, mixed>  $settings  The values an editor filled in, by setting handle.
     */
    public function matches(VisitContext $context, array $settings): bool;
}
