<?php

namespace Tests\Concerns;

use App\Models\Exercise;
use App\Models\PersonalRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fills EVERY personal-data table of one trainee (account deletion tests, SQLite and PostgreSQL). Rows are valid for
 * the PostgreSQL CHECKs. Requires CreatesUsers, CreatesTrainingData and CreatesFoods in the using class.
 */
trait PopulatesUserData
{
    /**
     * The trainee has an ENDED relationship with $coach (coach program + coach nutrition plan exist for them).
     *
     * @return array<string, mixed> ids of the created rows
     */
    protected function populateTrainee(User $trainee, User $coach): array
    {
        $now = now();
        $trainee->traineeProfile()->update(['date_of_birth' => '1990-01-01', 'sex' => 'male', 'height_cm' => 180, 'initial_weight_kg' => 80]);

        $exercise = $this->makeExercise(['name' => 'Populated Press '.Str::random(6)]);
        $relationship = $this->linkCoach($coach, $trainee, 'ended');

        // Assignment A: its session is pinned by a revisions row; assignment B: everything deletable.
        $programA = $this->makeProgram($coach, $exercise, ['name' => 'Coach program A']);
        $programB = $this->makeProgram($coach, $exercise, ['name' => 'Coach program B']);
        $assignmentA = $this->makeAssignment($coach, $trainee, $programA);
        $assignmentB = $this->makeAssignment($coach, $trainee, $programB);
        $sessionB = $this->makeSession($trainee, $assignmentB, ['notes' => 'private note B']);
        $sessionA = $this->makeSession($trainee, $assignmentA, ['notes' => 'private note A']);
        DB::table('workout_sessions')->where('id', $sessionA->id)->update(['program_name_snapshot' => 'Coach program A']);
        $setB = $sessionB->sets->first();
        $setA = $sessionA->sets->first();

        $record = PersonalRecord::create([
            'trainee_id' => $trainee->id, 'exercise_id' => $exercise->id, 'record_type' => 'max_weight', 'value' => 60,
            'reps' => 10, 'workout_session_id' => $sessionB->id, 'workout_set_id' => $setB->id, 'achieved_at' => $now,
        ]);

        DB::table('workout_set_revisions')->insert([
            'original_set_id' => $setA->id, 'workout_session_id' => $sessionA->id, 'trainee_id' => $trainee->id,
            'exercise_id' => $exercise->id, 'edit_batch_id' => (string) Str::uuid(), 'change_type' => 'added', 'before' => null,
            'after' => json_encode(['reps' => 10, 'weight_kg' => 60]), 'reason' => null, 'changed_by' => $trainee->id, 'changed_at' => $now,
        ]);

        $cardio = $this->makeCardio($trainee);
        $schedule = DB::table('schedule_entries')->insertGetId([
            'trainee_id' => $trainee->id, 'workout_assignment_id' => $assignmentB->id, 'scheduled_date' => $now->toDateString(),
            'status' => 'scheduled', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $measurement = DB::table('body_measurements')->insertGetId([
            'trainee_id' => $trainee->id, 'weight_kg' => 80, 'measured_on' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $achievement = DB::table('user_achievements')->insertGetId([
            'user_id' => $trainee->id, 'achievement_key' => 'first_workout', 'earned_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $food = $this->makeFood();
        $foodLog = DB::table('food_log_entries')->insertGetId([
            'user_id' => $trainee->id, 'logged_on' => $now->toDateString(), 'meal' => 'lunch', 'food_id' => $food->id,
            'food_name_snapshot' => 'Test food', 'quantity' => 100, 'unit' => 'g', 'grams' => 100, 'kcal' => 100,
            'protein_g' => 10, 'carbs_g' => 20, 'fat_g' => 5, 'per100_snapshot' => json_encode(['kcal' => 100]),
            'data_quality' => 'measured', 'confidence' => 'high', 'source' => 'manual', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $coachPlan = $this->insertNutritionPlan($trainee->id, 'coach', $coach->id, $relationship->id);
        $ownPlan = $this->insertNutritionPlan($trainee->id, 'trainee', null, null);

        // Trainee-owned (AI adopted) program, never assigned: fully deletable.
        $ownProgram = $this->makeProgram($coach, $exercise, ['owner_type' => 'trainee', 'coach_id' => null, 'trainee_owner_id' => $trainee->id, 'origin' => 'ai', 'name' => 'My own program']);

        $conversation = DB::table('ai_conversations')->insertGetId(['user_id' => $trainee->id, 'title' => 'Private chat', 'created_at' => $now, 'updated_at' => $now]);
        $userMessage = DB::table('ai_messages')->insertGetId(['ai_conversation_id' => $conversation, 'role' => 'user', 'content' => 'private question', 'kind' => 'text', 'created_at' => $now]);
        $planMessage = DB::table('ai_messages')->insertGetId([
            'ai_conversation_id' => $conversation, 'role' => 'assistant', 'content' => 'plan', 'kind' => 'workout_plan',
            'structured' => json_encode(['name' => 'plan']), 'created_at' => $now,
        ]);
        $adoption = DB::table('ai_plan_adoptions')->insertGetId([
            'ai_message_id' => $planMessage, 'user_id' => $trainee->id, 'plan_type' => 'workout', 'workout_program_id' => $ownProgram->id, 'created_at' => $now,
        ]);
        $planRequest = (string) Str::uuid();
        DB::table('ai_plan_requests')->insert([
            'id' => $planRequest, 'user_id' => $trainee->id, 'conversation_id' => $conversation, 'intent' => 'workout_plan',
            'status' => 'succeeded', 'content' => 'private goal', 'result_message_id' => $planMessage, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $exerciseRequest = DB::table('exercise_requests')->insertGetId([
            'requested_by' => $trainee->id, 'name' => 'Private move request', 'muscle_group' => 'chest', 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $custom = Exercise::create(['name' => 'My secret move', 'muscle_group' => 'chest', 'created_by' => $trainee->id, 'is_public' => false]);

        return [
            'exercise' => $exercise, 'relationship' => $relationship, 'programA' => $programA, 'programB' => $programB,
            'assignmentA' => $assignmentA, 'assignmentB' => $assignmentB, 'sessionA' => $sessionA, 'sessionB' => $sessionB,
            'setA' => $setA, 'setB' => $setB, 'record' => $record->id, 'cardio' => $cardio->id, 'schedule' => $schedule,
            'measurement' => $measurement, 'achievement' => $achievement, 'foodLog' => $foodLog, 'coachPlan' => $coachPlan,
            'ownPlan' => $ownPlan, 'ownProgram' => $ownProgram, 'conversation' => $conversation, 'userMessage' => $userMessage,
            'planMessage' => $planMessage, 'adoption' => $adoption, 'planRequest' => $planRequest,
            'exerciseRequest' => $exerciseRequest, 'custom' => $custom,
        ];
    }

    /** @return int nutrition plan id (with one day, meal and item) */
    protected function insertNutritionPlan(int $traineeId, string $source, ?int $coachId, ?int $relationshipId): int
    {
        $now = now();
        $plan = DB::table('nutrition_plans')->insertGetId([
            'trainee_id' => $traineeId, 'source' => $source, 'coach_id' => $coachId, 'relationship_id' => $relationshipId,
            'title' => 'Plan '.$source, 'is_active' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $day = DB::table('nutrition_plan_days')->insertGetId(['nutrition_plan_id' => $plan, 'created_at' => $now, 'updated_at' => $now]);
        $meal = DB::table('nutrition_meals')->insertGetId(['nutrition_plan_day_id' => $day, 'name' => 'Meal', 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('nutrition_items')->insert([
            'nutrition_meal_id' => $meal, 'food_name' => 'Rice', 'quantity' => 100, 'unit' => 'g', 'kcal' => 130, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $plan;
    }

    /** Every personal-data table holds zero rows for the user; coach-authored content and the pinned journal remain. */
    protected function assertPersonalDataErased(User $trainee, array $d): void
    {
        $id = $trainee->id;
        $count = fn (string $table, string $column, mixed $value = null): int => DB::table($table)->where($column, $value ?? $id)->count();

        foreach ([
            ['trainee_profiles', 'user_id'], ['body_measurements', 'trainee_id'], ['cardio_sessions', 'trainee_id'],
            ['personal_records', 'trainee_id'], ['schedule_entries', 'trainee_id'], ['user_achievements', 'user_id'],
            ['food_log_entries', 'user_id'], ['nutrition_plans', 'trainee_id'], ['ai_conversations', 'user_id'],
            ['ai_plan_requests', 'user_id'], ['ai_plan_adoptions', 'user_id'], ['exercise_requests', 'requested_by'],
            ['workout_assignments', 'trainee_id'],
        ] as [$table, $column]) {
            $expected = $table === 'workout_assignments' ? 1 : 0;
            $this->assertSame($expected, $count($table, $column), "{$table} should hold {$expected} row(s) for the deleted user");
        }

        $this->assertSame(0, DB::table('ai_messages')->whereIn('id', [$d['userMessage'], $d['planMessage']])->count());
        $this->assertSame(0, DB::table('nutrition_items')->count());
        $this->assertSame(0, DB::table('nutrition_meals')->count());
        $this->assertSame(0, DB::table('nutrition_plan_days')->count());
        $this->assertSame(0, DB::table('workout_programs')->where('id', $d['ownProgram']->id)->count());
        $this->assertSame(0, DB::table('workout_program_days')->where('workout_program_id', $d['ownProgram']->id)->count());
        $this->assertSame(0, DB::table('workout_sessions')->where('id', $d['sessionB']->id)->count());
        $this->assertSame(0, DB::table('workout_sets')->whereIn('id', [$d['setA']->id, $d['setB']->id])->count());
        $this->assertSame(0, DB::table('exercises')->where('id', $d['custom']->id)->count());
    }
}
