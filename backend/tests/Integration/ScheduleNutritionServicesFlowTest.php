<?php

namespace Tests\Integration;

use App\Enums\Enums\CoachService;
use App\Models\NutritionItem;
use App\Models\NutritionMeal;
use App\Models\NutritionPlan;
use App\Models\NutritionPlanDay;
use App\Models\ScheduleEntry;
use App\Models\ServiceEntitlement;
use App\Models\WorkoutSession;
use App\Services\Relationships\RelationshipService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Schedule, session idempotency index, nutrition plan trees and relationship service grants on PostgreSQL. */
class ScheduleNutritionServicesFlowTest extends FlowTestCase
{
    protected bool $autoSubscribe = true;

    private function coachContext(): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $trainee, $program, ['starts_on' => '2026-11-01', 'ends_on' => '2026-12-31']);

        return compact('coach', 'trainee', 'program', 'assignment');
    }

    private function range(): array
    {
        return ['from' => '2026-11-04', 'to' => '2026-11-10'];
    }

    public function test_schedule_generate_is_idempotent_and_cancel_is_never_resurrected(): void
    {
        $c = $this->coachContext();
        $path = "/api/v1/coach/trainees/{$c['trainee']->id}/schedule";

        $this->as($c['coach'])->postJson("{$path}/generate", ['assignment_id' => $c['assignment']->id] + $this->range())
            ->assertCreated()->assertJsonPath('data.created', 1)->assertJsonPath('data.rest_days', 6);
        $this->postJson("{$path}/generate", ['assignment_id' => $c['assignment']->id] + $this->range())
            ->assertCreated()->assertJsonPath('data.created', 0)->assertJsonPath('data.skipped', 7);
        $this->assertSame(7, ScheduleEntry::query()->count());

        $entry = ScheduleEntry::query()->where('status', 'scheduled')->firstOrFail();
        $this->postJson("{$path}/{$entry->id}/cancel")->assertOk()->assertJsonPath('data.status', 'canceled');
        $this->postJson("{$path}/{$entry->id}/cancel")->assertUnprocessable();
        $this->postJson("{$path}/generate", ['assignment_id' => $c['assignment']->id] + $this->range())->assertCreated()->assertJsonPath('data.created', 0);
        $this->assertSame('canceled', $entry->fresh()->status->value);

        $this->as($c['trainee'])->getJson('/api/v1/trainee/schedule?from=2026-11-04&to=2026-11-04')->assertOk()->assertJsonPath('data.0.status', 'rest_day');
    }

    public function test_client_session_id_index_makes_retries_idempotent_per_trainee(): void
    {
        $c = $this->coachContext();
        $exerciseId = $c['program']->days->first()->exercises->first()->exercise_id;
        $uuid = (string) Str::uuid();
        $payload = [
            'client_session_id' => $uuid,
            'assignment_id' => $c['assignment']->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 10]],
        ];

        $first = $this->as($c['trainee'])->postJson('/api/v1/trainee/sessions', $payload)->assertCreated();
        $second = $this->postJson('/api/v1/trainee/sessions', ['client_session_id' => strtoupper($uuid)] + $payload)->assertOk();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, WorkoutSession::query()->where('trainee_id', $c['trainee']->id)->count());

        // Same key, different trainee: their own session.
        $other = $this->createTrainee();
        $otherAssignment = $this->makeAssignment($c['coach'], $other, $c['program']);
        $this->linkCoach($c['coach'], $other);
        $this->as($other)->postJson('/api/v1/trainee/sessions', ['assignment_id' => $otherAssignment->id] + $payload)->assertCreated();
        $this->assertSame(2, WorkoutSession::query()->count());
    }

    private function nutritionPayload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Cutting plan',
            'days' => [[
                'day_of_week' => null,
                'meals' => [
                    ['name' => 'Breakfast', 'meal_time' => '08:00', 'sort_order' => 0, 'items' => [
                        ['food_name' => 'Oats', 'quantity' => 80.5, 'unit' => 'g', 'kcal' => 300.55, 'protein_g' => 10.25, 'carbs_g' => 50.5, 'fat_g' => 5.1],
                        ['food_name' => 'Milk', 'quantity' => 1, 'unit' => 'cup', 'kcal' => 120.45, 'protein_g' => 8.1, 'carbs_g' => 12.2, 'fat_g' => 4.35],
                    ]],
                    ['name' => 'Lunch', 'meal_time' => '13:30', 'sort_order' => 1, 'items' => [
                        ['food_name' => 'Rice', 'quantity' => 150, 'unit' => 'g', 'kcal' => 200.1, 'protein_g' => 4.05, 'carbs_g' => 44.7, 'fat_g' => 0.45],
                    ]],
                ],
            ]],
        ], $overrides);
    }

    public function test_nutrition_plan_create_replace_tree_and_totals(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $base = "/api/v1/coach/trainees/{$trainee->id}/nutrition-plans";

        $created = $this->as($coach)->postJson($base, $this->nutritionPayload())->assertCreated()
            ->assertJsonPath('data.source', 'coach')->assertJsonPath('data.is_active', true)->assertJsonPath('data.totals.item_count', 3);
        $this->assertEquals(621.1, $created->json('data.totals.kcal'));
        $id = $created->json('data.id');
        $this->assertSame(3, NutritionItem::query()->count());

        // Replacing the tree with the same day/meal sort slots must not hit the partial unique indexes.
        $day = fn (int $dow, float $kcal) => ['day_of_week' => $dow, 'meals' => [['name' => 'Meal', 'sort_order' => 0, 'items' => [
            ['food_name' => 'Food', 'quantity' => 1, 'unit' => 'serving', 'kcal' => $kcal],
        ]]]];
        $this->patchJson("{$base}/{$id}", ['days' => [$day(1, 100.25), $day(3, 200.5)]])->assertOk()->assertJsonPath('data.totals.item_count', 2);
        $this->assertEquals(300.75, $this->getJson("{$base}/{$id}")->json('data.totals.kcal'));
        $this->patchJson("{$base}/{$id}", ['days' => [$day(1, 10), $day(3, 20)]])->assertOk();
        $this->assertEquals(30.0, $this->getJson("{$base}/{$id}")->json('data.totals.kcal'));

        $this->assertSame(2, NutritionPlanDay::query()->where('nutrition_plan_id', $id)->count(), 'Replaced days are soft-deleted, not visible');
        $this->assertGreaterThan(2, NutritionPlanDay::withTrashed()->where('nutrition_plan_id', $id)->count());
        $this->assertSame(2, NutritionMeal::query()->count());

        // Rejected input is a clean 422, never a database error, and leaves the stored tree untouched.
        $dup = $this->patchJson("{$base}/{$id}", ['days' => [$day(1, 1), $day(1, 2)]]);
        $this->assertContains($dup->status(), [422]);
        $this->patchJson("{$base}/{$id}", ['title' => '   '])->assertStatus(422);
        $this->postJson($base, $this->nutritionPayload(['days' => [['day_of_week' => 9, 'meals' => []]]]))->assertStatus(422);
        $this->assertEquals(30.0, $this->getJson("{$base}/{$id}")->json('data.totals.kcal'));

        $this->postJson("{$base}/{$id}/deactivate")->assertOk();
        $this->postJson("{$base}/{$id}/activate")->assertOk();
        $this->deleteJson("{$base}/{$id}")->assertSuccessful();
        $this->assertNull(NutritionPlan::query()->find($id));
        $this->assertNotNull(NutritionPlan::withTrashed()->find($id));
    }

    public function test_trainee_own_nutrition_plan_on_postgres(): void
    {
        $trainee = $this->createTrainee();
        $id = $this->as($trainee)->postJson('/api/v1/trainee/nutrition-plans', $this->nutritionPayload(['title' => 'Mine']))
            ->assertCreated()->assertJsonPath('data.source', 'trainee')->json('data.id');
        $this->patchJson("/api/v1/trainee/nutrition-plans/{$id}", ['title' => 'Edited', 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->getJson('/api/v1/trainee/nutrition-plans')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_relationship_services_grant_overlap_extend_and_revoke(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $rel = $this->linkCoach($coach, $trainee, 'active', 'primary', []);
        $svc = app(RelationshipService::class);
        $workout = CoachService::WORKOUT;

        $first = $svc->grantService($admin, $rel, $workout, now(), now()->addDays(30), 'Paid offline');
        foreach ([[now()->addDays(10), now()->addDays(40)], [now()->subDay(), now()->addDay()], [now()->addDays(5), null]] as [$from, $to]) {
            try {
                $svc->grantService($admin, $rel, $workout, $from, $to, 'Overlap');
                $this->fail('Overlap must be rejected.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('service', $e->errors());
            }
        }

        $second = $svc->grantService($admin, $rel, $workout, now()->addDays(30), now()->addDays(60), 'Renewal');
        $svc->grantService($admin, $rel, CoachService::NUTRITION, null, null, 'Nutrition');
        $this->assertSame(3, ServiceEntitlement::query()->where('relationship_id', $rel->id)->count());

        // Extending into the next period overlaps; extending a last period is fine.
        try {
            $svc->extendService($admin, $first, now()->addDays(45), 'Too far');
            $this->fail('Extension overlapping the next period must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $extended = $svc->extendService($admin, $second, now()->addDays(90), 'Goodwill');
        $this->assertSame(now()->addDays(90)->toDateString(), $extended->ends_at->toDateString());

        // After a revoke the period no longer blocks a new grant.
        $svc->revokeService($admin, $second, 'Chargeback');
        $again = $svc->grantService($admin, $rel, $workout, now()->addDays(30), now()->addDays(60), 'Replacement');
        $this->assertNotSame($second->id, $again->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'relationship_service.revoked', 'entity_id' => $second->id]);

        // Over the API: duplicate open-ended grant is a 422, not a database error.
        $other = $this->createTrainee();
        $relId = $this->adminLink($admin, $this->createCoach(), $other);
        $this->as($admin)->postJson("/api/v1/admin/relationships/{$relId}/services", ['service' => 'workout', 'reason' => 'Cash'])->assertCreated();
        $this->postJson("/api/v1/admin/relationships/{$relId}/services", ['service' => 'workout', 'reason' => 'Again'])->assertStatus(422);
    }
}
