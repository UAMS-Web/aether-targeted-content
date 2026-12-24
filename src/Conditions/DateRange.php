<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Matches a visit between a start and an end time, both inclusive, either one optional.
 *
 * The settings are read in the site's time zone (`app.timezone`), the zone
 * Statamic's date fieldtype saves a date and time in, so "9:00" means 9:00 on
 * the site's clock whatever zone the server runs in. The fieldtype saves to the
 * minute, so an end of 17:00 includes the whole of that minute. A setting that
 * is not a date does not match.
 */
final class DateRange implements BrowserCondition
{
    /**
     * The handle the condition is registered and stored under.
     */
    public const string HANDLE = 'date_range';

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
        return 'Date range';
    }

    /**
     * {@inheritDoc}
     */
    public function fields(): array
    {
        return [
            'start' => [
                'type' => 'date',
                'display' => 'Start',
                'instructions' => 'Show from this time on. Leave empty for no start.',
                'time_enabled' => true,
            ],
            'end' => [
                'type' => 'date',
                'display' => 'End',
                'instructions' => 'Show until this time. Leave empty for no end.',
                'time_enabled' => true,
            ],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function rules(): array
    {
        return [
            'start' => ['nullable', 'date'],
            'end' => ['nullable', 'date', 'after_or_equal:{this}.start'],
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
        // An unreadable end does not match
        $bounds = self::bounds($settings);
        if ($bounds === null) {
            return false;
        }
        [$start, $end] = $bounds;

        // Match from the start to the end, both inclusive, to the minute the fieldtype saves
        $now = $context->now->startOfMinute();

        return (! $start instanceof CarbonImmutable || $now->greaterThanOrEqualTo($start))
            && (! $end instanceof CarbonImmutable || $now->lessThanOrEqualTo($end));
    }

    /**
     * {@inheritDoc}
     *
     * Each end is the moment it names in the site's time zone, as milliseconds since the Unix
     * epoch, so the browser compares it with its own clock whatever zone the visitor is in.
     */
    public function browserSettings(array $settings): ?array
    {
        // An unreadable end never matches
        $bounds = self::bounds($settings);
        if ($bounds === null) {
            return null;
        }

        return [
            'start' => $bounds[0]?->getTimestampMs(),
            'end' => $bounds[1]?->getTimestampMs(),
        ];
    }

    /**
     * Both ends of the range, read in the site's time zone.
     *
     * @param  array<string, mixed>  $settings  The stored settings.
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null The start and the end, either open, or `null` when one cannot be read.
     */
    private static function bounds(array $settings): ?array
    {
        $timezone = config()->string('app.timezone');
        try {
            return [
                self::moment($settings['start'] ?? null, $timezone),
                self::moment($settings['end'] ?? null, $timezone),
            ];
        } catch (InvalidFormatException) {
            return null;
        }
    }

    /**
     * The moment a setting names, or null for an empty one.
     *
     * @param  mixed  $value  The setting's value.
     * @param  string  $timezone  The zone to read it in.
     *
     * @throws InvalidFormatException When the value is not a date.
     */
    private static function moment(mixed $value, string $timezone): ?CarbonImmutable
    {
        // An empty end leaves that side open
        if ($value === null || $value === '') {
            return null;
        }

        // Anything but a string is not a date
        if (! \is_string($value)) {
            throw new InvalidFormatException('A date setting must be a string.');
        }

        return CarbonImmutable::parse($value, $timezone);
    }
}
