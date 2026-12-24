<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Tests\Fixtures;

use UAMSWeb\Aether\TargetedContent\Conditions\BrowserCondition;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * A browser condition whose cache safety and browser settings a test chooses, recording the
 * settings it was asked about.
 */
final class FixedBrowserCondition implements BrowserCondition
{
    /**
     * The settings of each call to {@see self::browserSettings()}, in order.
     *
     * @var list<array<string, mixed>>
     */
    public array $calls = [];

    /**
     * @param  string  $handle  The handle to register under.
     * @param  bool  $cacheSafe  What `cacheSafe()` answers.
     * @param  array<string, mixed>|null  $settings  What `browserSettings()` answers.
     */
    public function __construct(
        private readonly string $handle = 'fixed_browser',
        private readonly bool $cacheSafe = true,
        private readonly ?array $settings = ['answer' => 'yes'],
    ) {}

    public function handle(): string
    {
        return $this->handle;
    }

    public function label(): string
    {
        return 'Fixed browser';
    }

    public function fields(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [];
    }

    public function cacheSafe(): bool
    {
        return $this->cacheSafe;
    }

    public function matches(VisitContext $context, array $settings): bool
    {
        return false;
    }

    public function browserSettings(array $settings): ?array
    {
        $this->calls[] = $settings;

        return $this->settings;
    }
}
