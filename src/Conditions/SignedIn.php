<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

/**
 * Matches a visit by whether a user is signed in and, optionally, by the user's roles.
 *
 * `signed_out` matches a guest, `signed_in` any signed-in user, and `roles` a
 * signed-in user holding any of the chosen roles, directly or through a group.
 * Roles are matched by handle only: a super user without the role does not
 * match. A guest's roles are never read.
 */
final class SignedIn implements Condition
{
    /**
     * The handle the condition is registered and stored under.
     */
    public const string HANDLE = 'signed_in';

    /**
     * The setting that matches a guest.
     */
    public const string SIGNED_OUT = 'signed_out';

    /**
     * The setting that matches any signed-in user.
     */
    public const string SIGNED_IN = 'signed_in';

    /**
     * The setting that matches a signed-in user with any of the chosen roles.
     */
    public const string ROLES = 'roles';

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
        return 'Signed-in state';
    }

    /**
     * {@inheritDoc}
     */
    public function fields(): array
    {
        return [
            'state' => [
                'type' => 'button_group',
                'display' => 'Visitor',
                'options' => [
                    self::SIGNED_OUT => 'Signed out',
                    self::SIGNED_IN => 'Signed in',
                    self::ROLES => 'Signed in with a role',
                ],
                'default' => self::SIGNED_IN,
            ],
            'roles' => [
                'type' => 'user_roles',
                'display' => 'Roles',
                'instructions' => 'Match a signed-in user with any of these roles.',
                'if' => ['state' => 'equals '.self::ROLES],
            ],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function rules(): array
    {
        return [
            'state' => ['required', 'in:'.self::SIGNED_OUT.','.self::SIGNED_IN.','.self::ROLES],
            'roles' => ['required_if:{this}.state,'.self::ROLES, 'array'],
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
        // Answer the two states that need no role
        $state = $settings['state'] ?? null;
        if ($state === self::SIGNED_OUT) {
            return ! $context->signedIn;
        }

        if ($state === self::SIGNED_IN) {
            return $context->signedIn;
        }

        // Read roles only for a signed-in user, and only when roles were chosen
        $roles = $settings['roles'] ?? null;
        if ($state !== self::ROLES || ! $context->signedIn || ! \is_array($roles)) {
            return false;
        }

        return array_intersect($context->roles, array_filter($roles, \is_string(...))) !== [];
    }
}
