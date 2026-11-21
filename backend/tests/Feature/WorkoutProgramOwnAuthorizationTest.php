<?php

namespace Tests\Feature;

use App\Services\Training\WorkoutProgramService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * D25 (found by PHPStan level 0, 2026-11-14): WorkoutProgramService::createOwn threw an un-imported
 * `AuthorizationException`, so a non-trainee reaching it raised a fatal "class not found" Error (HTTP 500)
 * instead of the intended authorization failure (403).
 */
class WorkoutProgramOwnAuthorizationTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    public function test_a_coach_cannot_create_an_own_program_and_gets_an_authorization_exception(): void
    {
        $coach = $this->createCoach();

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Only trainees can create their own programs.');

        app(WorkoutProgramService::class)->createOwn($coach, ['name' => 'Not allowed', 'days' => []]);
    }
}
