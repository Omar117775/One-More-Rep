<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CoachTraineeRelationship;
use App\Models\Exercise;
use Tests\Concerns\CreatesUsers;

class AdminOperationsWebTest extends FeatureTestCase
{
    use CreatesUsers;

    private function pages(): array
    {
        return ['/admin/relationships', '/admin/exercises', '/admin/exercises/create', '/admin/audit'];
    }

    public function test_pages_render_for_super_admin_and_block_others(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $exercise = Exercise::create(['name' => 'Row', 'muscle_group' => 'back', 'created_by' => $admin->id, 'is_public' => true]);
        $pages = [...$this->pages(), "/admin/users/{$trainee->id}", "/admin/exercises/{$exercise->id}/edit"];

        foreach ($pages as $page) {
            $this->get($page)->assertRedirect('/login');
            $this->actingAs($admin)->get($page)->assertOk();
            $this->actingAs($coach)->get($page)->assertForbidden();
            $this->actingAs($trainee)->get($page)->assertForbidden();
            auth()->logout();
        }
    }

    public function test_all_posts_require_super_admin(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $rel = CoachTraineeRelationship::create(['coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'relationship_type' => 'primary', 'status' => 'active', 'started_at' => now()]);
        $ex = Exercise::create(['name' => 'Row', 'muscle_group' => 'back', 'created_by' => $coach->id, 'is_public' => true]);

        $requests = [
            ['post', '/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id]],
            ['post', "/admin/relationships/{$rel->id}/end", []],
            ['post', '/admin/exercises', ['name' => 'X1', 'muscle_group' => 'back']],
            ['put', "/admin/exercises/{$ex->id}", ['is_public' => '0']],
        ];

        foreach ($requests as [$method, $url, $data]) {
            $this->{$method}($url, $data)->assertRedirect('/login');
            $this->actingAs($coach)->{$method}($url, $data)->assertForbidden();
            $this->actingAs($trainee)->{$method}($url, $data)->assertForbidden();
            auth()->logout();
        }

        $this->assertTrue($rel->fresh()->isActive());
        $this->assertTrue($ex->fresh()->is_public);
    }

    public function test_assign_end_and_duplicate_assign(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $other = $this->createCoach();
        $trainee = $this->createTrainee();

        $this->actingAs($admin)->post('/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id])
            ->assertRedirect('/admin/relationships')->assertSessionHasNoErrors();
        $rel = CoachTraineeRelationship::where('trainee_id', $trainee->id)->firstOrFail();
        $this->assertTrue($rel->isActive());
        $this->assertSame(1, AuditLog::where('action', 'coach_relationship.assigned')->count());

        $this->from('/admin/relationships')->post('/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id])
            ->assertRedirect('/admin/relationships')->assertSessionHasErrors('trainee_id');
        $this->assertSame(1, CoachTraineeRelationship::count());

        $this->get('/admin/relationships')->assertOk()->assertSee($trainee->name);
        $this->get('/admin/relationships?search='.urlencode(substr($coach->name, 0, 4)))->assertOk()->assertSee($trainee->name);
        $this->get('/admin/relationships?status=ended')->assertOk()->assertDontSee(route('admin.users.show', $trainee->id));

        $this->from('/admin/relationships')->post("/admin/relationships/{$rel->id}/end")->assertRedirect('/admin/relationships');
        $this->assertSame('ended', $rel->fresh()->status->value);
        $this->assertSame(1, CoachTraineeRelationship::count());
        $this->assertSame(1, AuditLog::where('action', 'coach_relationship.ended')->count());

        $this->from('/admin/relationships')->post("/admin/relationships/{$rel->id}/end")->assertSessionHasErrors('status');
        $this->assertSame(1, AuditLog::where('action', 'coach_relationship.ended')->count());
    }

    public function test_exercise_create_edit_and_unpublish(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)->post('/admin/exercises', ['name' => 'Cable Row', 'muscle_group' => 'back', 'equipment' => 'cable'])
            ->assertRedirect('/admin/exercises');
        $exercise = Exercise::where('name', 'Cable Row')->firstOrFail();
        $this->assertTrue($exercise->is_public);

        $this->from('/admin/exercises/create')->post('/admin/exercises', ['name' => 'X', 'muscle_group' => 'nope'])
            ->assertSessionHasErrors(['name', 'muscle_group']);
        $this->post('/admin/exercises', ['name' => 'Hack', 'muscle_group' => 'back', 'is_public' => 0])
            ->assertSessionHasErrors('is_public');

        $this->put("/admin/exercises/{$exercise->id}", ['name' => 'Seated Row', 'muscle_group' => 'back', 'is_public' => '0'])
            ->assertRedirect('/admin/exercises');
        $exercise->refresh();
        $this->assertSame('Seated Row', $exercise->name);
        $this->assertFalse($exercise->is_public);
        $this->assertSame(1, AuditLog::where('action', 'exercise.updated')->count());

        $this->get('/admin/exercises?visibility=unpublished')->assertOk()->assertSee('Seated Row');
        $this->get('/admin/exercises?visibility=public')->assertOk()->assertDontSee('Seated Row');
        $this->get('/admin/exercises?muscle_group=back&search=seated')->assertOk()->assertSee('Seated Row');
        $this->get('/admin/exercises')->assertDontSee('Delete');
        $this->delete("/admin/exercises/{$exercise->id}")->assertStatus(405);
    }

    public function test_exercise_public_name_uniqueness_and_update_audit_changes(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);
        $bench = Exercise::create(['name' => 'Bench Press', 'muscle_group' => 'chest', 'created_by' => $admin->id, 'is_public' => true]);
        $squat = Exercise::create(['name' => 'Squat', 'muscle_group' => 'legs', 'created_by' => $admin->id, 'is_public' => false]);

        $this->from('/admin/exercises/create')->post('/admin/exercises', ['name' => ' bench press ', 'muscle_group' => 'chest'])
            ->assertSessionHasErrors('name');
        $this->assertSame(2, Exercise::count());

        // Rename to an existing public name is rejected; so is re-publishing under a taken name.
        $this->put("/admin/exercises/{$squat->id}", ['name' => 'BENCH PRESS', 'muscle_group' => 'legs', 'is_public' => '1'])
            ->assertSessionHasErrors('name');
        $this->assertSame('Squat', $squat->fresh()->name);

        // Saving the same public name on itself is allowed and a no-op is not audited.
        $this->put("/admin/exercises/{$bench->id}", ['name' => 'Bench Press', 'muscle_group' => 'chest', 'is_public' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, AuditLog::where('action', 'exercise.updated')->count());

        $this->put("/admin/exercises/{$bench->id}", ['name' => 'Flat Bench Press', 'muscle_group' => 'chest', 'is_public' => '1'])
            ->assertSessionHasNoErrors();
        $log = AuditLog::where('action', 'exercise.updated')->sole();
        $this->assertSame(['from' => 'Bench Press', 'to' => 'Flat Bench Press'], $log->metadata['changes']['name']);
        $this->assertSame(['name'], $log->metadata['fields']);
    }

    public function test_assign_rejects_invalid_parties_and_prohibited_fields(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $inactiveTrainee = $this->createTrainee(['is_active' => false]);
        $this->actingAs($admin)->from('/admin/relationships');

        $this->post('/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $inactiveTrainee->id])->assertSessionHasErrors();
        $this->post('/admin/relationships', ['coach_id' => $trainee->id, 'trainee_id' => $trainee->id])->assertSessionHasErrors();
        $this->post('/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $coach->id])->assertSessionHasErrors();
        $this->post('/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'status' => 'ended'])->assertSessionHasErrors('status');
        $this->assertSame(0, CoachTraineeRelationship::count());
    }

    public function test_audit_filters_pagination_and_invalid_ranges(): void
    {
        $admin = $this->createSuperAdmin();
        $other = $this->createCoach();

        for ($i = 0; $i < 30; $i++) {
            AuditLog::create(['actor_user_id' => $admin->id, 'action' => 'exercise.created', 'entity_type' => 'App\\Models\\Exercise', 'entity_id' => $i + 1, 'metadata' => ['note' => '<b>x</b>', 'flag' => true], 'created_at' => '2026-03-10 12:00:00']);
        }
        AuditLog::create(['actor_user_id' => $other->id, 'action' => 'user.status_changed', 'entity_type' => 'App\\Models\\User', 'entity_id' => 5, 'metadata' => [], 'created_at' => '2025-01-01 00:00:00']);

        $this->actingAs($admin);
        $response = $this->get('/admin/audit')->assertOk();
        $this->assertCount(25, $response->viewData('logs')->items());
        $this->assertSame(31, $response->viewData('logs')->total());
        $response->assertDontSee('<b>x</b>', false)->assertSee('&lt;b&gt;x&lt;/b&gt;', false);

        $this->assertSame(1, $this->get('/admin/audit?action=user.status_changed')->viewData('logs')->total());
        $this->assertSame(1, $this->get('/admin/audit?actor_id='.$other->id)->viewData('logs')->total());
        $this->assertSame(1, $this->get('/admin/audit?entity_type=User')->viewData('logs')->total());
        $this->assertSame(30, $this->get('/admin/audit?from=2026-03-10&to=2026-03-10')->viewData('logs')->total());
        $this->assertSame(6, $this->get('/admin/audit?page=2')->viewData('logs')->count());

        $this->get('/admin/audit?action=bogus')->assertSessionHasErrors('action');
        $this->get('/admin/audit?from=2026-03-10&to=2026-03-01')->assertSessionHasErrors('to');
        $this->get('/admin/audit?from=2024-01-01&to=2026-01-01')->assertSessionHasErrors('to');
        $this->get('/admin/audit?from=not-a-date')->assertSessionHasErrors('from');
    }

    public function test_user_detail_shows_history_and_omits_secrets(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach(['name' => 'Coach Carter']);
        $trainee = $this->createTrainee(['remember_token' => 'REMEMBER_SECRET_TOKEN_123']);
        $this->actingAs($admin)->post('/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id]);

        $response = $this->get("/admin/users/{$trainee->id}")->assertOk()
            ->assertSee('Coach Carter')->assertSee($trainee->email)
            ->assertDontSee($trainee->password, false)
            ->assertDontSee('REMEMBER_SECRET_TOKEN_123')
            ->assertDontSee('remember_token');
        $this->assertStringNotContainsString('$2y$', $response->getContent());

        $this->get("/admin/users/{$coach->id}")->assertOk()->assertSee($trainee->name);
        $this->get('/admin/users/999999')->assertNotFound();
    }
}
