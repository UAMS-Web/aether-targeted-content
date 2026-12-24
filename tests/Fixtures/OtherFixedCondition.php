<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Tests\Fixtures;

use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * A second condition class that claims the `fixed` handle, for the registry's duplicate check.
 */
final class OtherFixedCondition implements Condition
{
    public function handle(): string
    {
        return 'fixed';
    }

    public function label(): string
    {
        return 'Other fixed';
    }

    public function fields(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [];
    }

    /**
     * {@inheritDoc}
     */
    public function cacheSafe(): bool
    {
        return true;
    }

    public function matches(VisitContext $context, array $settings): bool
    {
        return false;
    }
}
