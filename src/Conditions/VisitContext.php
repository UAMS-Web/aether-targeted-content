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
     * @param  ?string  $region  The value of the configured region header, if one is configured and sent.
     * @param  CarbonImmutable  $now  The moment of the visit.
     * @param  list<string>  $roles  The handles of the signed-in user's roles; empty for a guest.
     * @param  bool  $signedIn  Whether a user is signed in.
     */
    public function __construct(
        public array $query,
        public ?string $referrer,
        public ?string $userAgent,
        public ?string $region,
        public CarbonImmutable $now,
        public array $roles,
        public bool $signedIn = false,
    ) {}

    /**
     * Build the context for a request.
     *
     * Pass the signed-in user, or nothing for a guest. A guest's roles are never
     * read. A user's `roles()` in Statamic already holds the roles the user has
     * through a group.
     *
     * @param  Request  $request  The request being served.
     * @param  CarbonImmutable  $now  The moment of the visit.
     * @param  ?string  $regionHeader  The name of the header that carries the visitor's region, or null when none is configured.
     * @param  ?User  $user  The signed-in user, or null for a guest.
     */
    public static function fromRequest(Request $request, CarbonImmutable $now, ?string $regionHeader = null, ?User $user = null): self
    {
        return new self(
            $request->query->all(),
            $request->headers->get('Referer'),
            $request->headers->get('User-Agent'),
            $regionHeader === null ? null : $request->headers->get($regionHeader),
            $now,
            $user instanceof User ? self::roleHandles($user->roles()) : [],
            $user instanceof User,
        );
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
