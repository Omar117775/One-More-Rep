<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => __('Unauthenticated.'), 'code' => 'unauthenticated'], 401);
            }

            return redirect()->guest('/login');
        }

        if (! $user->is_active) {
            $token = $user->currentAccessToken();
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => __('Account is disabled.'), 'code' => 'account_disabled'], 403);
            }

            // Web: end the browser session immediately.
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()
                ->route('login')
                ->withErrors(['email' => __('Your account has been disabled.')]);
        }

        return $next($request);
    }
}
