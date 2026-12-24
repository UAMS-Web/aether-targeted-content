<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Statamic\Contracts\Auth\Role;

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
     * @param  list<string>  $roles  The handles of the authenticated user's roles; empty for a guest.
     */
    public function __construct(
        public array $query,
        public ?string $referrer,
        public ?string $userAgent,
        public ?string $region,
        public CarbonImmutable $now,
        public array $roles,
    ) {}

    /**
     * Build the context for a request.
     *
     * Pass the authenticated user's `roles()`, which in Statamic already holds
     * the roles the user has through a group, or nothing for a guest.
     *
     * @param  Request  $request  The request being served.
     * @param  CarbonImmutable  $now  The moment of the visit.
     * @param  ?string  $regionHeader  The name of the header that carries the visitor's region, or null when none is configured.
     * @param  iterable<Role>  $roles  The authenticated user's roles.
     */
    public static function fromRequest(Request $request, CarbonImmutable $now, ?string $regionHeader = null, iterable $roles = []): self
    {
        return new self(
            $request->query->all(),
            $request->headers->get('Referer'),
            $request->headers->get('User-Agent'),
            $regionHeader === null || $regionHeader === '' ? null : $request->headers->get($regionHeader),
            $now,
            self::roleHandles($roles),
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
