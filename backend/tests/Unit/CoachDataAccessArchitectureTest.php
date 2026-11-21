<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Multi-coach guard: coach access to workout data must go through the per-service gates/policies
 * (CoachServiceAccess), never through "any active relationship" (`access-trainee` / `isCoaching(`).
 * Those two are allowed only for roster and identity.
 */
class CoachDataAccessArchitectureTest extends TestCase
{
    /** Roster / identity only; each entry is reviewed. */
    private const ROSTER_IDENTITY_ALLOWED = [
        'app/Models/User.php',                               // defines isCoaching() / isCoachingFor()
        'app/Providers/AppServiceProvider.php',              // defines the access-trainee gate
        'app/Http/Controllers/Api/V1/Coach/TraineeController.php', // roster + identity summary
        'app/Policies/UserPolicy.php',                       // identity (super admin web); no workout data
    ];

    /** @return list<string> repository-relative paths under app/ and routes/ */
    private function sources(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [];

        foreach (['app', 'routes'] as $dir) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
                }
            }
        }

        return $files;
    }

    public function test_access_trainee_and_plain_is_coaching_are_not_used_for_data_access(): void
    {
        $offenders = [];

        foreach ($this->sources() as $path) {
            if (in_array($path, self::ROSTER_IDENTITY_ALLOWED, true)) {
                continue;
            }

            $code = file_get_contents(dirname(__DIR__, 2).'/'.$path);

            if (str_contains($code, 'access-trainee') || preg_match('/->isCoaching\(/', $code) === 1) {
                $offenders[] = $path;
            }
        }

        $this->assertSame([], $offenders, 'Use coach-workout-access / coach-nutrition-access / isCoachingFor() for coach data access.');
    }

    public function test_workout_data_controllers_and_policies_use_the_per_service_checks(): void
    {
        $root = dirname(__DIR__, 2);
        $workoutData = [
            'app/Http/Controllers/Api/V1/Coach/TraineeAchievementController.php',
            'app/Http/Controllers/Api/V1/Coach/TraineeAnalyticsController.php',
            'app/Http/Controllers/Api/V1/Coach/TraineeCardioController.php',
            'app/Http/Controllers/Api/V1/Coach/TraineePersonalRecordController.php',
            'app/Http/Controllers/Api/V1/Coach/TraineeScheduleController.php',
            'app/Http/Controllers/Api/V1/Coach/TraineeWorkoutController.php',
            'app/Policies/WorkoutSessionPolicy.php',
            'app/Policies/CardioSessionPolicy.php',
            'app/Policies/PersonalRecordPolicy.php',
            'app/Policies/WorkoutAssignmentPolicy.php',
        ];

        foreach ($workoutData as $path) {
            $code = file_get_contents($root.'/'.$path);

            $this->assertDoesNotMatchRegularExpression('/access-trainee|->isCoaching\(/', $code, $path);
            $this->assertMatchesRegularExpression('/coach-workout-access|isCoachingFor\(/', $code, $path);
        }
    }

    public function test_nutrition_controllers_use_the_nutrition_gate_and_scoped_queries(): void
    {
        $root = dirname(__DIR__, 2);

        foreach (['app/Http/Controllers/Api/V1/Coach/TraineeNutritionPlanController.php'] as $path) {
            $code = file_get_contents($root.'/'.$path);

            $this->assertDoesNotMatchRegularExpression('/access-trainee|->isCoaching\(|coach-workout-access/', $code, $path);
            $this->assertStringContainsString('coach-nutrition-access', $code, $path);
            $this->assertStringContainsString('authoredByCoachFor', $code, $path);
            $this->assertDoesNotMatchRegularExpression('/withTrashed|ownedByTrainee|NutritionPlan::(find|where)\(/', $code, $path);
        }

        $web = file_get_contents($root.'/app/Http/Controllers/Web/Coach/CoachNutritionController.php');
        $this->assertStringContainsString('CoachService::NUTRITION', $web);
        $this->assertStringContainsString('authoredByCoachFor', $web);
        $this->assertDoesNotMatchRegularExpression('/access-trainee|->isCoaching\(|withTrashed|ownedByTrainee/', $web);

        $trainee = file_get_contents($root.'/app/Http/Controllers/Api/V1/Trainee/NutritionPlanController.php');
        $this->assertStringContainsString("where('trainee_id', \$request->user()->id)", $trainee);
        $this->assertStringContainsString('ownedByTrainee', $trainee);
        $this->assertDoesNotMatchRegularExpression('/withTrashed|authoredByCoachFor/', $trainee);

        $service = file_get_contents($root.'/app/Services/Nutrition/NutritionPlanService.php');
        $this->assertStringContainsString('CoachService::NUTRITION', $service);
        $this->assertStringContainsString('lockForUpdate', $service);
    }

    public function test_every_coach_nutrition_route_carries_the_service_middleware_and_writes_the_subscription_middleware(): void
    {
        $lines = file(dirname(__DIR__, 2).'/routes/api.php', FILE_IGNORE_NEW_LINES);
        $found = 0;

        foreach ($lines as $line) {
            if (! str_contains($line, '/trainees/{trainee}/nutrition-plans')) {
                continue;
            }

            $found++;
            $this->assertStringContainsString('coach.service:nutrition', $line);

            if (! str_contains($line, 'Route::get(')) {
                $this->assertStringContainsString('subscription.active:coach', $line);
            }
        }

        $this->assertSame(7, $found);
    }

    public function test_every_trainee_nutrition_write_route_carries_the_trainee_subscription_middleware(): void
    {
        $lines = file(dirname(__DIR__, 2).'/routes/api.php', FILE_IGNORE_NEW_LINES);
        $writes = array_filter($lines, fn (string $line) => str_contains($line, "'/nutrition-plans") && preg_match('/Route::(post|patch)\(/', $line) === 1);

        $this->assertCount(2, $writes);
        foreach ($writes as $line) {
            $this->assertStringContainsString('subscription.active:trainee', $line);
        }
    }

    /**
     * Files reviewed to query active relationships directly. Each either feeds a roster/identity view or
     * combines the relationship with a live entitlement (holdingService / CoachServiceAccess).
     */
    private const RAW_RELATIONSHIP_QUERY_ALLOWED = [
        'app/Console/Commands/ProvisionDevTestAccountsCommand.php',
        'app/Http/Controllers/Api/V1/Coach/TraineeController.php',
        'app/Http/Controllers/Api/V1/Coach/WorkoutAssignmentController.php',
        'app/Http/Controllers/Web/Coach/CoachDashboardController.php',
        'app/Http/Controllers/Web/Coach/CoachProgramController.php',
        'app/Services/Coaching/CoachTraineeAccess.php',
        'app/Services/Training/WorkoutProgramService.php',
        'app/Policies/ExercisePolicy.php',
        'app/Services/Training/ExerciseService.php',
    ];

    /** True when the code reads "any active relationship" directly instead of going through the entitlement checks. */
    private function usesRawRelationshipQuery(string $code): bool
    {
        return preg_match('/forCoach\([^)]*\)\s*->\s*active\(\)/', $code) === 1
            || preg_match('/whereHas\(\s*[\x27\x22](?:trainee\.)?traineeRelationships[\x27\x22]/', $code) === 1
            || str_contains($code, 'activeCoachingRelationships(');
    }

    public function test_raw_active_relationship_queries_are_confined_to_reviewed_files(): void
    {
        $offenders = [];

        foreach ($this->sources() as $path) {
            if (str_starts_with($path, 'app/Models/') || in_array($path, self::RAW_RELATIONSHIP_QUERY_ALLOWED, true)) {
                continue;
            }

            if ($this->usesRawRelationshipQuery(file_get_contents(dirname(__DIR__, 2).'/'.$path))) {
                $offenders[] = $path;
            }
        }

        $this->assertSame([], $offenders, 'Join the relationship with a live entitlement (holdingService / CoachServiceAccess) or add the file to the reviewed allowlist.');
    }

    public function test_the_raw_query_scanner_detects_planted_violations(): void
    {
        $this->assertTrue($this->usesRawRelationshipQuery('CoachTraineeRelationship::forCoach($coach)->active()->get();'));
        $this->assertTrue($this->usesRawRelationshipQuery("User::query()->whereHas('traineeRelationships', fn (\$q) => \$q);"));
        $this->assertTrue($this->usesRawRelationshipQuery('->whereHas("trainee.traineeRelationships", fn ($q) => $q)'));
        $this->assertTrue($this->usesRawRelationshipQuery('$coach->activeCoachingRelationships()->exists();'));
        $this->assertFalse($this->usesRawRelationshipQuery('$coach->isCoachingFor($trainee, CoachService::WORKOUT);'));

        // The same scanner flags the planted string for the access-trainee / isCoaching rule.
        $this->assertTrue(str_contains("Gate::authorize('access-trainee', \$t);", 'access-trainee'));
    }

    public function test_removed_single_coach_constructs_are_gone(): void
    {
        foreach ($this->sources() as $path) {
            $code = file_get_contents(dirname(__DIR__, 2).'/'.$path);

            $this->assertStringNotContainsString('hasActivePrimaryCoach', $code, $path);
            $this->assertStringNotContainsString('activePrimaryCoachRelationship', $code, $path);
            $this->assertStringNotContainsString('CoachManagedTraineeException', $code, $path);
            $this->assertStringNotContainsString('DuplicateActiveRelationshipResolver', $code, $path);
        }
    }
}
