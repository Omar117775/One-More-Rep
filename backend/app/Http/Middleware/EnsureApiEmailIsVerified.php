<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The `verified` alias. Identical to Laravel's middleware, except that API requests get the stable machine-readable
 * error code `email_unverified` (403, `{message, code}`) so clients do not have to match the message text.
 */
class EnsureApiEmailIsVerified extends EnsureEmailIsVerified
{
    public const CODE = 'email_unverified';

    public function handle($request, Closure $next, $redirectToRoute = null): Response
    {
        $user = $request->user();

        if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail() && $this->isApi($request)) {
            throw new ApiException(403, __('Your email address is not verified.'), self::CODE);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }

    private function isApi(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }
}
