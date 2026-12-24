<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

use Statamic\Dictionaries\Countries;
use Statamic\Dictionaries\Item;

/**
 * Matches a visit from one of the chosen countries and, optionally, one of the chosen subdivisions.
 *
 * The add-on never looks up an address: the country and subdivision are read
 * from request headers the site's edge already sets, named in the add-on's
 * `region` config. The provider registers the condition only while a country
 * header is configured. The country header carries an ISO 3166-1 alpha-2 code
 * (`US`); the subdivision header carries an ISO 3166-2 code, either whole
 * (`US-AR`) or without its country (`AR`). Editors choose countries from
 * Statamic's `countries` dictionary, which stores alpha-3 codes, and enter
 * subdivisions as whole ISO 3166-2 codes. Subdivisions narrow only their own
 * country: a chosen country with none chosen in it matches as a whole, and an
 * entry that is not a whole code is ignored. A header that is missing, empty or
 * not a code the dictionary knows does not match.
 */
final class Region implements Condition
{
    /**
     * The handle the condition is registered and stored under.
     */
    public const string HANDLE = 'region';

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
        return 'Region';
    }

    /**
     * {@inheritDoc}
     */
    public function fields(): array
    {
        return [
            'countries' => [
                'type' => 'dictionary',
                'display' => 'Countries',
                'instructions' => 'Match a visit from any of these countries.',
                'dictionary' => ['type' => 'countries', 'emojis' => false],
            ],
            'subdivisions' => [
                'type' => 'list',
                'display' => 'Subdivisions',
                'instructions' => 'Optional. Match only these states or provinces, as ISO 3166-2 codes such as `US-AR`. A chosen country with none listed here matches as a whole.',
            ],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function rules(): array
    {
        return [
            'countries' => ['required', 'array', 'min:1'],
            'subdivisions' => ['nullable', 'array'],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function cacheSafe(): bool
    {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function matches(VisitContext $context, array $settings): bool
    {
        // The countries must be a list, and the visit's country one the dictionary knows
        $countries = $settings['countries'] ?? null;
        $country = self::country($context->country);
        if (! \is_array($countries) || $country === null || ! \in_array($country['alpha3'], $countries, true)) {
            return false;
        }

        // Unreadable subdivisions match nothing
        $subdivisions = $settings['subdivisions'] ?? [];
        if (! \is_array($subdivisions)) {
            return false;
        }

        // Keep the subdivisions chosen in the visit's country; with none, the whole country matches
        $prefix = $country['alpha2'].'-';
        $chosen = [];
        foreach ($subdivisions as $entry) {
            if (\is_string($entry) && str_starts_with($code = strtoupper(trim($entry)), $prefix)) {
                $chosen[] = $code;
            }
        }

        if ($chosen === []) {
            return true;
        }

        // Otherwise the visit's subdivision must be one of them. Strict or not, a string or null
        // compared with whole codes gives the same answer.
        // @pest-mutate-ignore: TrueToFalse
        return \in_array(self::subdivision($country['alpha2'], $context->subdivision), $chosen, true);
    }

    /**
     * The alpha-2 and alpha-3 codes of the country a header names, or null when it names none the dictionary knows.
     *
     * @param  ?string  $value  The country header's value, such as `US`.
     * @return ?array{alpha2: string, alpha3: mixed}
     */
    private static function country(?string $value): ?array
    {
        // Find the dictionary's country with this alpha-2 code
        $alpha2 = strtoupper(trim((string) $value));
        /** @var Item $item */
        foreach (app(Countries::class)->optionItems() as $item) {
            if (($item->data()['iso2'] ?? null) === $alpha2) {
                return ['alpha2' => $alpha2, 'alpha3' => $item->value()];
            }
        }

        return null;
    }

    /**
     * The whole ISO 3166-2 code of the subdivision a header names, or null when it is not one in the visit's country.
     *
     * @param  string  $country  The visit's alpha-2 country code.
     * @param  ?string  $value  The subdivision header's value, such as `AR` or `US-AR`.
     */
    private static function subdivision(string $country, ?string $value): ?string
    {
        // Read a code given without its country as one in the visit's country
        $value = strtoupper(trim((string) $value));
        if (preg_match('/\A[A-Z0-9]{1,3}\z/', $value) === 1) {
            return $country.'-'.$value;
        }

        // A whole code must be in the visit's country
        return preg_match('/\A'.$country.'-[A-Z0-9]{1,3}\z/', $value) === 1 ? $value : null;
    }
}
