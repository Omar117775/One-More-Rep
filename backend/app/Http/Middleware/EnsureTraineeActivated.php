<?php

namespace App\Http\Middleware;

use App\Services\Activation\ActivationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Strict activation gate (owner decision H). A trainee that has never been activated gets
 * 403 {message, code:'activation_required', activation:{status:'none'|'pending'}}. Coaches and super admins are
 * exempt; ACTIVATION_GATE_ENABLED=false is the operational kill-switch. It runs after `active` (a disabled account
 * gets `account_disabled`, see the priority list in bootstrap/app.php) and normally after `verified` and `role`.
 */
class EnsureTraineeActivated
{
    public const CODE = 'activation_required';

    public const MESSAGE = 'Choose a plan to activate your account.';

    public function __construct(private readonly ActivationService $activation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => __('Unauthenticated.'), 'code' => 'unauthenticated'], 401);
        }

        if (! $this->activation->requiresActivation($user)) {
            return $next($request);
        }

        $payload = $this->activation->payload($user);

        return response()->json([
            'message' => __(self::MESSAGE),
            'code' => self::CODE,
            'activation' => ['status' => $payload['status']],
        ], 403);
    }
}
