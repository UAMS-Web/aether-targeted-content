<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Preview;

use Carbon\CarbonImmutable;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * Builds the visit an editor chooses to preview a block as.
 *
 * The values come from the preview request alone and go into a `VisitContext`, which is
 * never stored: nothing here reads or writes the entry, the session or a cookie. A condition
 * reads the simulated visit exactly as it reads a real one, so a device class becomes a
 * user agent of that class, a referrer host a referring address, and a campaign parameter
 * a query parameter.
 */
final readonly class SimulatedVisit
{
    /**
     * A user agent of each device class, as `DeviceClass::fromUserAgent()` reads it.
     *
     * @var array<string, string>
     */
    public const array USER_AGENTS = [
        'phone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
        'tablet' => 'Mozilla/5.0 (iPad; CPU OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
        'desktop' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
    ];

    /**
     * The validation rules for the simulated values, keyed by field.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'visit' => ['required', 'array'],
            'visit.at' => ['required', 'date'],
            'visit.device' => ['nullable', 'in:'.implode(',', array_keys(self::USER_AGENTS))],
            'visit.referrer' => ['nullable', 'string', 'max:255'],
            'visit.signed_in' => ['boolean'],
            'visit.roles' => ['array'],
            'visit.roles.*' => ['string'],
            'visit.campaign_parameter' => ['nullable', 'string', 'max:255'],
            'visit.campaign_value' => ['nullable', 'string', 'max:255'],
            'visit.country' => ['nullable', 'string', 'max:2'],
            'visit.subdivision' => ['nullable', 'string', 'max:6'],
        ];
    }

    /**
     * The visit the simulated values describe.
     *
     * The time is read in the site's time zone, as a date condition's settings are. Roles
     * count only for a signed-in visit, and a campaign parameter only when it has a name.
     *
     * @param  array<array-key, mixed>  $visit  The validated `visit` values.
     */
    public static function context(array $visit): VisitContext
    {
        // The moment of the visit, in the site's time zone
        $now = CarbonImmutable::parse(self::text($visit, 'at') ?? 'now', config()->string('app.timezone'));

        // The campaign parameter, when it has a name
        $parameter = self::text($visit, 'campaign_parameter');
        $query = $parameter === null ? [] : [$parameter => self::text($visit, 'campaign_value') ?? ''];

        // A device class as a user agent of that class; no class is a visit whose device cannot be told
        $device = self::text($visit, 'device');
        $userAgent = $device === null ? null : (self::USER_AGENTS[$device] ?? null);

        // A referrer host as the address the visit came from; a full address is kept as given
        $referrer = self::text($visit, 'referrer');
        if ($referrer !== null && ! str_contains($referrer, '://')) {
            $referrer = 'https://'.$referrer.'/';
        }

        // A signed-in visit and its roles; a guest has none
        $signedIn = filter_var($visit['signed_in'] ?? false, FILTER_VALIDATE_BOOL);
        $roles = $signedIn && \is_array($visit['roles'] ?? null) ? array_values(array_unique(array_filter($visit['roles'], \is_string(...)))) : [];

        return new VisitContext(
            $query,
            $referrer,
            $userAgent,
            self::text($visit, 'country'),
            $now,
            $roles,
            $signedIn,
            self::text($visit, 'subdivision'),
        );
    }

    /**
     * A simulated value as trimmed text, or null when it is not a string or is empty.
     *
     * @param  array<array-key, mixed>  $visit  The simulated values.
     * @param  string  $key  The value's key.
     */
    private static function text(array $visit, string $key): ?string
    {
        $value = $visit[$key] ?? null;
        $value = \is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
