<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** I-8: a trainee with an active coach cannot author own programs. Rendered as 403 with a stable code. */
class CoachManagedTraineeException extends AuthorizationException
{
    public const CODE = 'coach_managed_trainee';

    public const MESSAGE = 'You are managed by a coach, so you cannot create your own programs. Your coach assigns your training.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return null;
        }

        return response()->json(['message' => $this->getMessage(), 'code' => self::CODE], 403);
    }
}
