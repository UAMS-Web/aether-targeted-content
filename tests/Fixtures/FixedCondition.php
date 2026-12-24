<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Tests\Fixtures;

use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * A condition whose result is its `result` setting, recording the settings it was asked about.
 *
 * It lets a test decide which entries match without depending on a real condition.
 */
final class FixedCondition implements Condition
{
    /**
     * The settings of each call to {@see self::matches()}, in order.
     *
     * @var list<array<string, mixed>>
     */
    public array $calls = [];

    /**
     * @param  string  $handle  The handle to register under.
     */
    public function __construct(private readonly string $handle = 'fixed') {}

    public function handle(): string
    {
        return $this->handle;
    }

    public function label(): string
    {
        return 'Fixed';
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
        $this->calls[] = $settings;

        return ($settings['result'] ?? false) === true;
    }
}
