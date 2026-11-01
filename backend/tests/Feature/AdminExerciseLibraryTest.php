<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Exercise;
use App\Services\Training\ExerciseService;
use Illuminate\Database\QueryException;
use Laravel\Sanctum\Sanctum;
use PDOException;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class AdminExerciseLibraryTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function programPayload(int $exerciseId): array
    {
        return [
            'name' => 'Block',
            'days' => [[
                'day_number' => 1,
                'name' => 'Push',
                'exercises' => [[
                    'exercise_id' => $exerciseId,
                    'sort_order' => 0,
                    'target_sets' => 3,
                    'target_reps_min' => 8,
                    'target_reps_max' => 12,
                ]],
            ]],
        ];
    }

    public function test_coach_exercise_mutation_routes_are_gone(): void
    {
        $coach = $this->createCoach();
        $exercise = $this->makeExercise(['created_by' => $coach->id, 'is_public' => false], $coach);
        Sanctum::actingAs($coach);

        $this->postJson('/api/v1/coach/exercises', ['name' => 'Sneaky', 'muscle_group' => 'chest'])->assertStatus(404);
        $this->patchJson("/api/v1/coach/exercises/{$exercise->id}", ['name' => 'Renamed'])->assertStatus(404);
        $this->deleteJson("/api/v1/coach/exercises/{$exercise->id}")->assertStatus(404);

        $this->assertDatabaseMissing('exercises', ['name' => 'Sneaky']);
        $this->assertDatabaseHas('exercises', ['id' => $exercise->id, 'name' => 'Barbell Bench Press']);
    }

    public function test_program_creation_and_update_accept_only_approved_exercises(): void
    {
        $coach = $this->createCoach();
        $other = $this->createCoach();
        $approved = $this->makeExercise(['name' => 'Approved Press']);
        $ownLegacy = $this->makeExercise(['name' => 'Own Legacy', 'is_public' => false, 'created_by' => $coach->id], $coach);
        $othersPrivate = $this->makeExercise(['name' => 'Others Private', 'is_public' => false, 'created_by' => $other->id], $other);
        Sanctum::actingAs($coach);

        $this->postJson('/api/v1/coach/programs', $this->programPayload($ownLegacy->id))
            ->assertStatus(422)->assertJsonValidationErrors('days');
        $this->postJson('/api/v1/coach/programs', $this->programPayload($othersPrivate->id))
            ->assertStatus(422)->assertJsonValidationErrors('days');

        $id = $this->postJson('/api/v1/coach/programs', $this->programPayload($approved->id))
            ->assertStatus(201)->json('data.id');

        $this->patchJson("/api/v1/coach/programs/{$id}", $this->programPayload($ownLegacy->id))
            ->assertStatus(422);
        $this->patchJson("/api/v1/coach/programs/{$id}", $this->programPayload($approved->id))
            ->assertStatus(200);
    }

    public function test_existing_program_with_legacy_private_exercise_still_works_end_to_end(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $legacy = $this->makeExercise(['name' => 'Legacy Row', 'is_public' => false, 'created_by' => $coach->id], $coach);
        $program = $this->makeProgram($coach, $legacy);

        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/coach/programs/{$program->id}")->assertStatus(200);
        $assignmentId = $this->postJson("/api/v1/coach/programs/{$program->id}/assignments", [
            'trainee_id' => $trainee->id,
            'starts_on' => now()->subDay()->toDateString(),
            'ends_on' => now()->addWeek()->toDateString(),
        ])->assertStatus(201)->json('data.id');

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignmentId,
            'started_at' => now()->subHour()->toIso8601String(),
            'completed_at' => now()->toIso8601String(),
            'sets' => [['exercise_id' => $legacy->id, 'set_number' => 1, 'reps' => 10, 'weight_kg' => 40, 'is_completed' => true]],
        ])->assertStatus(201);

        $this->assertDatabaseHas('exercises', ['id' => $legacy->id, 'is_public' => false]);
    }

    public function test_coach_picker_filter_returns_approved_only(): void
    {
        $coach = $this->createCoach();
        $approved = $this->makeExercise(['name' => 'Approved']);
        $legacy = $this->makeExercise(['name' => 'Legacy', 'is_public' => false, 'created_by' => $coach->id], $coach);
        Sanctum::actingAs($coach);

        $all = collect($this->getJson('/api/v1/exercises?per_page=50')->json('data'))->pluck('id')->all();
        $this->assertContains($legacy->id, $all);

        $ids = collect($this->getJson('/api/v1/exercises?per_page=50&approved_only=1')->json('data'))->pluck('id')->all();
        $this->assertSame([$approved->id], $ids);
    }

    public function test_coach_dashboard_lists_approved_and_labels_legacy(): void
    {
        $coach = $this->createCoach(['email_verified_at' => now()]);
        $this->makeExercise(['name' => 'Approved Squat']);
        $this->makeExercise(['name' => 'Legacy Curl', 'is_public' => false, 'created_by' => $coach->id], $coach);

        $this->actingAs($coach)->get(route('coach.exercises'))
            ->assertOk()
            ->assertSee('Approved Squat')
            ->assertSee('Legacy private exercises')
            ->assertSee('Legacy Curl');
    }

    public function test_admin_crud_happy_path_with_audit_rows(): void
    {
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);

        $id = $this->postJson('/api/v1/admin/exercises', [
            'name' => 'Pec Deck', 'muscle_group' => 'chest', 'equipment' => 'machine', 'instructions' => 'Squeeze.',
        ])->assertStatus(201)
            ->assertJsonPath('data.is_public', true)
            ->assertJsonPath('data.created_by', $admin->id)
            ->json('data.id');

        $this->postJson('/api/v1/admin/exercises', ['name' => 'Bad', 'muscle_group' => 'chest', 'is_public' => false])
            ->assertStatus(422)->assertJsonValidationErrors('is_public');

        $this->patchJson("/api/v1/admin/exercises/{$id}", ['name' => 'Pec Deck Fly', 'is_public' => false])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Pec Deck Fly')
            ->assertJsonPath('data.is_public', false);

        $this->getJson('/api/v1/admin/exercises?is_public=0')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/exercises?is_public=1')->assertStatus(200)->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/exercises?muscle_group=chest')->assertJsonCount(1, 'data');

        $this->deleteJson("/api/v1/admin/exercises/{$id}")->assertStatus(204);
        $this->assertDatabaseMissing('exercises', ['id' => $id]);

        foreach (['exercise.created', 'exercise.updated', 'exercise.deleted'] as $action) {
            $this->assertSame(1, AuditLog::where('action', $action)->where('actor_user_id', $admin->id)->where('entity_id', $id)->count(), $action);
        }
    }

    public function test_admin_cannot_delete_referenced_exercise_but_can_unpublish_it(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $exercise = $this->makeExercise();
        $this->makeProgram($coach, $exercise);
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/v1/admin/exercises/{$exercise->id}")
            ->assertStatus(422)->assertJsonValidationErrors('exercise');
        $this->assertDatabaseHas('exercises', ['id' => $exercise->id]);
        $this->assertSame(0, AuditLog::where('action', 'exercise.deleted')->count());

        $this->patchJson("/api/v1/admin/exercises/{$exercise->id}", ['is_public' => false])->assertStatus(200);

        Sanctum::actingAs($coach);
        $this->postJson('/api/v1/coach/programs', $this->programPayload($exercise->id))->assertStatus(422);
        $this->assertSame(1, Exercise::where('id', $exercise->id)->count());
    }

    public function test_admin_cannot_delete_exercise_referenced_only_by_logged_sets(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $trainee, $program);
        $logged = $this->makeExercise(['name' => 'Logged Only']);
        $this->makeSession($trainee, $assignment, [], [['exercise_id' => $logged->id, 'set_number' => 1, 'reps' => 5]]);
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/v1/admin/exercises/{$logged->id}")->assertStatus(422);
        $this->assertDatabaseHas('exercises', ['id' => $logged->id]);
    }

    public function test_coach_and_trainee_are_forbidden_on_admin_exercise_routes(): void
    {
        $exercise = $this->makeExercise();

        foreach ([$this->createCoach(), $this->createTrainee()] as $actor) {
            Sanctum::actingAs($actor);
            $this->getJson('/api/v1/admin/exercises')->assertStatus(403);
            $this->postJson('/api/v1/admin/exercises', ['name' => 'Nope', 'muscle_group' => 'chest'])->assertStatus(403);
            $this->patchJson("/api/v1/admin/exercises/{$exercise->id}", ['name' => 'Nope'])->assertStatus(403);
            $this->deleteJson("/api/v1/admin/exercises/{$exercise->id}")->assertStatus(403);
        }

        $this->assertDatabaseMissing('exercises', ['name' => 'Nope']);
        $this->assertDatabaseHas('exercises', ['id' => $exercise->id]);
    }

    public function test_admin_search_escapes_like_wildcards(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $this->makeExercise(['name' => 'Plain Row']);
        $this->makeExercise(['name' => '100% Effort']);
        $this->makeExercise(['name' => 'Snake_Case']);

        $this->getJson('/api/v1/admin/exercises?search='.urlencode('%'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', '100% Effort');
        $this->getJson('/api/v1/admin/exercises?search='.urlencode('_'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Snake_Case');
        $this->getJson('/api/v1/admin/exercises?search=row')->assertJsonCount(1, 'data');
    }

    public function test_only_foreign_key_violations_are_mapped_to_the_referenced_exercise_error(): void
    {
        $make = function (string $sqlState, string $message): QueryException {
            $pdo = new PDOException($message);
            $pdo->errorInfo = [$sqlState, 0, $message];

            return new QueryException('pgsql', 'delete from "exercises" where "id" = ?', [1], $pdo);
        };

        $this->assertTrue(ExerciseService::isForeignKeyViolation(
            $make('23503', 'update or delete on table "exercises" violates foreign key constraint')
        ));
        $this->assertTrue(ExerciseService::isForeignKeyViolation(
            $make('23000', 'SQLSTATE[23000]: Integrity constraint violation: 19 FOREIGN KEY constraint failed')
        ));

        // Other database failures must surface unchanged, not be misreported as "referenced".
        $this->assertFalse(ExerciseService::isForeignKeyViolation(
            $make('08006', 'connection failure')
        ));
        $this->assertFalse(ExerciseService::isForeignKeyViolation(
            $make('23505', 'duplicate key value violates unique constraint')
        ));
        $this->assertFalse(ExerciseService::isForeignKeyViolation(
            $make('23000', 'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed')
        ));
    }
}
