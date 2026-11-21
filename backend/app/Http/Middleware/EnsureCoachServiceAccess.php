<?php

namespace App\Http\Middleware;

use App\Enums\Enums\CoachService;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * `coach.service:workout|nutrition|any` (any = either service, D-3) on coach routes carrying `{trainee}`. Delegates to the per-service
 * gate, so "unrelated trainee" and "related but service missing" produce the identical 403 response
 * and relationship existence is never revealed.
 */
class EnsureCoachServiceAccess
{
    public function handle(Request $request, Closure $next, string $service): Response
    {
        $user = $request->user();
        $ability = match ($service) {
            'any' => 'coach-any-service-access',
            default => 'coach-'.(CoachService::tryFrom($service) ?? throw new \InvalidArgumentException("Unknown coach service [{$service}]."))->value.'-access',
        };

        $trainee = $request->route('trainee');
        $trainee = $trainee instanceof User ? $trainee : User::query()->find($trainee);

        if ($user === null || $trainee === null) {
            throw new AuthorizationException;
        }

        Gate::forUser($user)->authorize($ability, $trainee);

        return $next($request);
    }
}
