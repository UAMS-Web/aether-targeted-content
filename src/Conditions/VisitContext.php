<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Statamic\Contracts\Auth\Role;
use Statamic\Contracts\Auth\User;

/**
 * What a condition may read about one visit, and nothing else.
 *
 * It is built per request from values already in hand and is never stored. It
 * holds plain values only, so building or reading it touches no database, cache,
 * cookie or session.
 */
final readonly class VisitContext
{
    /**
     * @param  array<array-key, mixed>  $query  The request's query parameters.
     * @param  ?string  $referrer  The `Referer` header, if sent.
     * @param  ?string  $userAgent  The `User-Agent` header, if sent.
     * @param  ?string  $country  The value of the configured country header, if one is configured and sent.
     * @param  CarbonImmutable  $now  The moment of the visit.
     * @param  list<string>  $roles  The handles of the signed-in user's roles; empty for a guest.
     * @param  bool  $signedIn  Whether a user is signed in.
     * @param  ?string  $subdivision  The value of the configured subdivision header, if one is configured and sent.
     */
    public function __construct(
        public array $query,
        public ?string $referrer,
        public ?string $userAgent,
        public ?string $country,
        public CarbonImmutable $now,
        public array $roles,
        public bool $signedIn = false,
        public ?string $subdivision = null,
    ) {}

    /**
     * Build the context for a request.
     *
     * Pass the signed-in user, or nothing for a guest. A guest's roles are never
     * read. A user's `roles()` in Statamic already holds the roles the user has
     * through a group. Pass the header names the site configures under
     * `aether-targeted-content.region`; a header that is not configured is not read.
     *
     * @param  Request  $request  The request being served.
     * @param  CarbonImmutable  $now  The moment of the visit.
     * @param  ?User  $user  The signed-in user, or null for a guest.
     * @param  ?string  $countryHeader  The name of the header that carries the visitor's country, or null when none is configured.
     * @param  ?string  $subdivisionHeader  The name of the header that carries the visitor's subdivision, or null when none is configured.
     */
    public static function fromRequest(Request $request, CarbonImmutable $now, ?User $user = null, ?string $countryHeader = null, ?string $subdivisionHeader = null): self
    {
        return new self(
            $request->query->all(),
            $request->headers->get('Referer'),
            $request->headers->get('User-Agent'),
            self::header($request, $countryHeader),
            $now,
            $user instanceof User ? self::roleHandles($user->roles()) : [],
            $user instanceof User,
            self::header($request, $subdivisionHeader),
        );
    }

    /**
     * The value of a configured header, or null when no header is configured or it is not sent.
     *
     * @param  Request  $request  The request being served.
     * @param  ?string  $name  The header's name, or null or empty when none is configured.
     */
    private static function header(Request $request, ?string $name): ?string
    {
        $name = trim((string) $name);

        return $name === '' ? null : $request->headers->get($name);
    }

    /**
     * The value of a query parameter when it is a single string, or null.
     *
     * @param  string  $name  The parameter's name.
     */
    public function queryValue(string $name): ?string
    {
        $value = $this->query[$name] ?? null;

        return \is_string($value) ? $value : null;
    }

    /**
     * The handles of some roles, each once, in the order given.
     *
     * @param  iterable<Role>  $roles  The roles.
     * @return list<string>
     */
    private static function roleHandles(iterable $roles): array
    {
        // Keep each role's handle
        $handles = [];
        foreach ($roles as $role) {
            $handle = $role->handle();
            if (\is_string($handle)) {
                $handles[] = $handle;
            }
        }

        return array_values(array_unique($handles));
    }
}
