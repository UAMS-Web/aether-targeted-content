<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

/**
 * Matches a visit from one of the chosen classes of device: phone, tablet or desktop.
 *
 * The class is read from the user agent by {@see DeviceClass}. A visit whose
 * agent is empty or not recognized matches no class.
 */
final class Device implements BrowserCondition
{
    /**
     * The handle the condition is registered and stored under.
     */
    public const string HANDLE = 'device';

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
        return 'Device';
    }

    /**
     * {@inheritDoc}
     */
    public function fields(): array
    {
        return [
            'devices' => [
                'type' => 'checkboxes',
                'display' => 'Devices',
                'instructions' => 'Match a visit from any of these. A visit whose device cannot be told matches none.',
                'inline' => true,
                'options' => [
                    DeviceClass::Phone->value => 'Phone',
                    DeviceClass::Tablet->value => 'Tablet',
                    DeviceClass::Desktop->value => 'Desktop',
                ],
            ],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function rules(): array
    {
        return [
            'devices' => ['required', 'array', 'min:1'],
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
        // The setting must be a list
        $devices = $settings['devices'] ?? null;
        if (! \is_array($devices)) {
            return false;
        }

        // Match when the visit's class is one of those chosen
        $class = DeviceClass::fromUserAgent($context->userAgent);

        return $class instanceof DeviceClass && \in_array($class->value, $devices, true);
    }

    /**
     * {@inheritDoc}
     *
     * The browser reads the class from its own user agent with the same tokens as
     * `DeviceClass::fromUserAgent()`.
     */
    public function browserSettings(array $settings): ?array
    {
        // The setting must be a list
        $devices = $settings['devices'] ?? null;
        if (! \is_array($devices)) {
            return null;
        }

        // Keep only the classes the browser can name
        $classes = array_map(static fn (DeviceClass $class): string => $class->value, DeviceClass::cases());

        return ['devices' => array_values(array_filter($classes, static fn (string $class): bool => \in_array($class, $devices, true)))];
    }
}
