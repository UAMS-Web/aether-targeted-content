<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

/**
 * Matches a visit whose URL carries a named query parameter with a given value,
 * such as `utm_campaign=spring`. The comparison is exact and case sensitive.
 */
final class CampaignParameter implements BrowserCondition
{
    /**
     * The handle the condition is registered and stored under.
     */
    public const string HANDLE = 'campaign_parameter';

    /**
     * {@inheritDoc}
     */
    public function handle(): string
    {
        return self::HANDLE;
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return 'Campaign parameter';
    }

    /**
     * {@inheritDoc}
     */
    public function fields(): array
    {
        return [
            'parameter' => [
                'type' => 'text',
                'display' => 'Parameter',
                'instructions' => 'The query parameter to read, such as `utm_campaign`.',
            ],
            'value' => [
                'type' => 'text',
                'display' => 'Value',
                'instructions' => 'The value it must have, exactly.',
            ],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function rules(): array
    {
        return [
            'parameter' => ['required', 'string'],
            'value' => ['required', 'string'],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function cacheSafe(): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function matches(VisitContext $context, array $settings): bool
    {
        // Both settings must be filled in
        $wanted = self::wanted($settings);
        if ($wanted === null) {
            return false;
        }

        // Match the parameter's value exactly
        return $context->queryValue($wanted['parameter']) === $wanted['value'];
    }

    /**
     * {@inheritDoc}
     */
    public function browserSettings(array $settings): ?array
    {
        return self::wanted($settings);
    }

    /**
     * The parameter and the value it must have.
     *
     * @param  array<string, mixed>  $settings  The stored settings.
     * @return array{parameter: string, value: string}|null Both, or `null` when either is not filled in.
     */
    private static function wanted(array $settings): ?array
    {
        $parameter = $settings['parameter'] ?? null;
        $value = $settings['value'] ?? null;
        if (! \is_string($parameter) || $parameter === '' || ! \is_string($value)) {
            return null;
        }

        return ['parameter' => $parameter, 'value' => $value];
    }
}
