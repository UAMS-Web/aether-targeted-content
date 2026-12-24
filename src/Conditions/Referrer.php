<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

/**
 * Matches a visit referred from one of a list of hosts.
 *
 * Only the host of the `Referer` header is read; its path and query string are
 * ignored and nothing is kept. `exact` matches a host that is one of the list;
 * `domain` also matches any subdomain of one, so `google.com` matches
 * `www.google.com` but not `cdn-google.com`. Hosts compare without regard to
 * case, and an entry typed as a full URL is read for its host.
 */
final class Referrer implements Condition
{
    /**
     * The handle the condition is registered and stored under.
     */
    public const string HANDLE = 'referrer';

    /**
     * The setting that matches a host on the list only.
     */
    public const string EXACT = 'exact';

    /**
     * The setting that also matches a subdomain of a host on the list.
     */
    public const string DOMAIN = 'domain';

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
        return 'Referrer';
    }

    /**
     * {@inheritDoc}
     */
    public function fields(): array
    {
        return [
            'hosts' => [
                'type' => 'list',
                'display' => 'Hosts',
                'instructions' => 'The hosts a visit may come from, such as `google.com`. Paths are ignored.',
            ],
            'match' => [
                'type' => 'button_group',
                'display' => 'Match',
                'options' => [
                    self::DOMAIN => 'The host or a subdomain',
                    self::EXACT => 'The host only',
                ],
                'default' => self::DOMAIN,
            ],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function rules(): array
    {
        return [
            'hosts' => ['required', 'array', 'min:1'],
            'match' => ['required', 'in:'.self::DOMAIN.','.self::EXACT],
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
        // Both settings must be readable, and the visit must have a referring host
        $hosts = $settings['hosts'] ?? null;
        $match = $settings['match'] ?? null;
        $referrer = self::host($context->referrer);
        if (! \is_array($hosts) || ! \in_array($match, [self::DOMAIN, self::EXACT], true) || $referrer === null) {
            return false;
        }

        // Match the referring host against each readable entry
        foreach ($hosts as $entry) {
            $host = \is_string($entry) ? self::host($entry) : null;
            if ($host === null) {
                continue;
            }

            if ($referrer === $host || ($match === self::DOMAIN && str_ends_with($referrer, '.'.$host))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The lower-case host of a URL or a bare host name, without a trailing dot, or null when it has none.
     *
     * @param  ?string  $value  A URL such as `https://www.google.com/search?q=x`, or a host such as `google.com`.
     */
    private static function host(?string $value): ?string
    {
        // Read a bare host as a URL's host
        $value = trim((string) $value);
        $url = str_contains($value, '://') ? $value : 'http://'.$value;
        $host = parse_url($url, PHP_URL_HOST);
        if (! \is_string($host)) {
            return null;
        }

        // Drop the root's trailing dot; a host of dots alone is no host
        $host = rtrim(strtolower($host), '.');

        return $host === '' ? null : $host;
    }
}
