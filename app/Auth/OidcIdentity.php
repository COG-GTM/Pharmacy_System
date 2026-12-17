<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;

class OidcIdentity
{
    public const USER = 'oidc.user';

    public const CLAIMS = 'oidc.claims';

    /**
     * The user resolved from the validated OIDC token claims of the current request.
     *
     * @throws AuthenticationException outside routes guarded by the auth.oidc middleware
     */
    public static function user(): User
    {
        $user = request()->attributes->get(self::USER);

        if (! $user instanceof User) {
            throw new AuthenticationException('Unauthenticated.', [], route('oidc.login'));
        }

        return $user;
    }

    /**
     * Map validated claims to the local, non-banned account with the same verified e-mail.
     */
    public static function resolve(object $claims): ?User
    {
        $email = $claims->{config('oidc.email_claim', 'email')} ?? null;

        if (! is_string($email) || ($claims->email_verified ?? null) !== true) {
            return null;
        }

        $user = User::where('email', $email)->first();

        // The column collation is case-insensitive; require the exact verified address.
        return $user && $user->email === $email && ! $user->isBanned() ? $user : null;
    }
}
