<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Exercise;
use App\Models\ExerciseCategory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Support\ImageFixtures;

class ExerciseDetailContentTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function contentFile(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'omr_content_');
        file_put_contents($path, json_encode($entries));

        return $path;
    }

    private function entry(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Barbell Bench Press',
            'description' => 'A horizontal press.',
            'primary_muscles' => ['chest'],
            'secondary_muscles' => ['triceps', 'front_delts'],
            'difficulty' => 'intermediate',
            'instructions' => 'Press it.',
            'common_mistakes' => ['Bouncing the bar'],
            'safety_notes' => ['Use a spotter'],
            'video_url' => 'https://example.com/v',
        ], $overrides);
    }

    /** Valid tiny image built in code; PNG padding uses a private chunk so it stays parseable. */
    private function fakeImage(string $name, string $type = 'png', int $kb = 1): UploadedFile
    {
        $bytes = match ($type) {
            'gif' => base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'),
            'jpg' => ImageFixtures::jpeg(),
            default => ImageFixtures::png($kb > 1 ? [['prVt', str_repeat("\0", $kb * 1024)]] : []),
        };

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** Real temp file so MIME and extension detection use the content, not the client file name. */
    private function realUpload(string $clientName, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'omr_img_');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $clientName, null, null, true);
    }

    private function fullPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Barbell Bench Press',
            'muscle_group' => 'chest',
            'metric_type' => 'weight_reps',
            'description' => 'Desc',
            'difficulty' => 'beginner',
            'primary_muscles' => ['', 'chest'],
            'secondary_muscles' => ['triceps'],
            'common_mistakes' => "Arching\nBouncing",
            'safety_notes' => 'Use a spotter',
            'video_url' => 'https://example.com/v',
            'image_credit' => 'Licensed from Studio X',
        ], $overrides);
    }

    public function test_migration_adds_nullable_columns_with_draft_default(): void
    {
        foreach (['description', 'primary_muscles', 'secondary_muscles', 'difficulty', 'common_mistakes', 'safety_notes', 'image_path', 'image_credit', 'video_url', 'content_status', 'content_reviewed_by', 'content_reviewed_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('exercises', $column), $column);
        }

        $exercise = $this->makeExercise()->fresh();
        $this->assertSame('draft', $exercise->content_status->value);
        $this->assertNull($exercise->description);
        $this->assertNull($exercise->image_path);
        $this->assertNull($exercise->content_reviewed_by);
    }

    public function test_migration_down_refuses_when_data_exists(): void
    {
        $this->makeExercise(['description' => 'Has content']);

        $migration = require database_path('migrations/2026_11_07_100001_add_detail_fields_to_exercises_table.php');

        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_import_dry_run_writes_nothing_and_apply_fills_nulls_idempotently(): void
    {
        $exercise = $this->makeExercise();
        $file = $this->contentFile([$this->entry(), $this->entry(['name' => 'Ghost Lift'])]);

        $this->artisan('exercises:import-content', ['--file' => $file])
            ->expectsOutputToContain('Unknown exercise name: Ghost Lift')
            ->assertSuccessful();
        $this->assertNull($exercise->fresh()->description);

        $this->artisan('exercises:import-content', ['--file' => $file, '--apply' => true, '--operator' => 'tester'])->assertSuccessful();
        $fresh = $exercise->fresh();
        $this->assertSame('A horizontal press.', $fresh->description);
        $this->assertSame(['chest'], $fresh->primary_muscles);
        $this->assertSame('intermediate', $fresh->difficulty->value);
        $this->assertSame('draft', $fresh->content_status->value);
        $this->assertSame(1, AuditLog::where('action', 'exercise_content.imported')->count());

        $this->artisan('exercises:import-content', ['--file' => $file, '--apply' => true, '--operator' => 'tester'])->assertSuccessful();
        $this->assertSame(1, AuditLog::where('action', 'exercise_content.imported')->count());
    }

    public function test_import_never_overwrites_existing_or_reviewed_content(): void
    {
        $admin = $this->createSuperAdmin();
        $edited = $this->makeExercise(['name' => 'Edited Press', 'description' => 'Admin wrote this', 'instructions' => null]);
        $reviewed = $this->makeExercise(['name' => 'Reviewed Press']);
        $reviewed->forceFill(['content_status' => 'reviewed', 'content_reviewed_by' => $admin->id, 'content_reviewed_at' => now()])->save();

        $file = $this->contentFile([
            $this->entry(['name' => 'edited press']),
            $this->entry(['name' => 'Reviewed Press']),
        ]);
        $this->artisan('exercises:import-content', ['--file' => $file, '--apply' => true, '--operator' => 'tester'])->assertSuccessful();

        $edited = $edited->fresh();
        $this->assertSame('Admin wrote this', $edited->description);
        $this->assertSame('Press it.', $edited->instructions);
        $this->assertNull($reviewed->fresh()->description);
        $this->assertSame('reviewed', $reviewed->fresh()->content_status->value);
    }

    public function test_import_matches_public_exercises_only(): void
    {
        $private = $this->makeExercise(['is_public' => false]);
        $file = $this->contentFile([$this->entry()]);

        $this->artisan('exercises:import-content', ['--file' => $file, '--apply' => true, '--operator' => 'tester'])
            ->expectsOutputToContain('Unknown exercise name')
            ->assertSuccessful();

        $this->assertNull($private->fresh()->description);
    }

    public function test_import_rejects_bad_enums_and_http_video(): void
    {
        $exercise = $this->makeExercise();
        $bad = [
            $this->entry(['difficulty' => 'godlike']),
            $this->entry(['primary_muscles' => ['pecs']]),
            $this->entry(['video_url' => 'http://example.com/v']),
            $this->entry(['content_status' => 'reviewed']),
        ];

        foreach ($bad as $entry) {
            $this->artisan('exercises:import-content', ['--file' => $this->contentFile([$entry]), '--apply' => true, '--operator' => 'tester'])->assertFailed();
        }

        $this->assertNull($exercise->fresh()->description);
    }

    public function test_import_reports_missing_file(): void
    {
        $this->artisan('exercises:import-content', ['--file' => '/nonexistent/none.json'])->assertFailed();
    }

    public function test_content_report_prints_counts_without_pii(): void
    {
        $category = ExerciseCategory::create(['slug' => 'chest', 'name' => 'Chest', 'sort_order' => 1]);
        $exercise = $this->makeExercise();
        $category->exercises()->attach($exercise->id);

        $this->artisan('exercises:content-report')
            ->expectsOutputToContain('Public exercises: 1')
            ->assertSuccessful();
        $this->assertSame(0, Artisan::call('exercises:content-report'));
        $this->assertStringContainsString('Chest', Artisan::output());
        $this->assertStringNotContainsString('@', Artisan::output());
    }

    public function test_admin_can_edit_all_fields_and_upload_image(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();

        $this->actingAs($admin)->get("/admin/exercises/{$exercise->id}/edit")->assertOk()->assertSee('Primary muscles');

        $response = $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", $this->fullPayload([
            'image' => $this->fakeImage('bench.png', 'png', 500),
        ]));
        $response->assertRedirect('/admin/exercises');

        $fresh = $exercise->fresh();
        $this->assertSame(['chest'], $fresh->primary_muscles);
        $this->assertSame(['Arching', 'Bouncing'], $fresh->common_mistakes);
        $this->assertSame('beginner', $fresh->difficulty->value);
        $this->assertSame('Licensed from Studio X', $fresh->image_credit);
        $this->assertStringStartsWith('exercises/', $fresh->image_path);
        $this->assertStringNotContainsString('bench', $fresh->image_path);
        Storage::disk('public')->assertExists($fresh->image_path);
        $this->assertSame('draft', $fresh->content_status->value);

        $old = $fresh->image_path;
        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", [
            'image' => $this->fakeImage('b2.jpg', 'jpg'),
        ])->assertRedirect('/admin/exercises');
        Storage::disk('public')->assertMissing($old);
    }

    public function test_image_upload_is_refused_when_the_server_has_no_persistent_storage(): void
    {
        // Hosted staging (Render free) wipes its disk on every spin-down and redeploy (QA 2026-11-23).
        Storage::fake('public');
        config(['filesystems.persistent' => false]);
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();

        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", ['image' => $this->fakeImage('bench.png')])
            ->assertSessionHasErrors(['image' => 'File uploads are disabled on this server because it has no persistent storage.']);
        $this->assertNull($exercise->fresh()->image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_upload_validation_rejects_bad_files_and_client_review_fields(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();
        $url = "/admin/exercises/{$exercise->id}";

        $this->actingAs($admin)->put($url, ['image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('image');
        $this->actingAs($admin)->put($url, ['image' => $this->fakeImage('x.gif', 'gif')])->assertSessionHasErrors('image');
        $this->actingAs($admin)->put($url, ['image' => $this->fakeImage('x.png', 'png', 3000)])->assertSessionHasErrors('image');
        $this->actingAs($admin)->put($url, ['video_url' => 'http://example.com/v'])->assertSessionHasErrors('video_url');
        $this->actingAs($admin)->put($url, ['difficulty' => 'nope'])->assertSessionHasErrors('difficulty');
        $this->actingAs($admin)->put($url, ['primary_muscles' => ['pecs']])->assertSessionHasErrors('primary_muscles.0');
        $this->actingAs($admin)->put($url, ['content_status' => 'reviewed'])->assertSessionHasErrors('content_status');
        $this->actingAs($admin)->put($url, ['image_path' => 'x'])->assertSessionHasErrors('image_path');

        $this->assertNull($exercise->fresh()->image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_mark_reviewed_records_reviewer_and_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();

        $this->actingAs($admin)->post("/admin/exercises/{$exercise->id}/review")->assertSessionHasErrors('content');
        $this->assertSame('draft', $exercise->fresh()->content_status->value);

        $exercise->update(['description' => 'D', 'primary_muscles' => ['chest'], 'difficulty' => 'beginner']);
        $this->actingAs($admin)->post("/admin/exercises/{$exercise->id}/review")->assertRedirect();

        $fresh = $exercise->fresh();
        $this->assertSame('reviewed', $fresh->content_status->value);
        $this->assertSame($admin->id, $fresh->content_reviewed_by);
        $this->assertNotNull($fresh->content_reviewed_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'exercise.content_reviewed', 'actor_user_id' => $admin->id, 'entity_id' => $exercise->id]);
    }

    public function test_non_admins_cannot_edit_review_or_upload(): void
    {
        Storage::fake('public');
        $exercise = $this->makeExercise();

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            $this->actingAs($user)->get("/admin/exercises/{$exercise->id}/edit")->assertForbidden();
            $this->actingAs($user)->put("/admin/exercises/{$exercise->id}", ['description' => 'x', 'image' => $this->fakeImage('a.png')])->assertForbidden();
            $this->actingAs($user)->post("/admin/exercises/{$exercise->id}/review")->assertForbidden();
        }

        $this->assertNull($exercise->fresh()->description);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_admin_list_shows_status_and_filters_missing_image(): void
    {
        $admin = $this->createSuperAdmin();
        $this->makeExercise(['name' => 'With Image Row', 'image_path' => 'exercises/a.png']);
        $this->makeExercise(['name' => 'No Image Row']);

        $html = $this->actingAs($admin)->get('/admin/exercises')->assertOk()->assertSee('Draft')->getContent();
        $this->assertStringNotContainsString('style=', $html);

        $this->actingAs($admin)->get('/admin/exercises?missing_image=1')
            ->assertOk()->assertSee('No Image Row')->assertDontSee('With Image Row');
        $this->actingAs($admin)->get('/admin/exercises?content_status=reviewed')
            ->assertOk()->assertDontSee('No Image Row');
    }

    public function test_api_shape_and_filters(): void
    {
        Storage::fake('public');
        $trainee = $this->createTrainee();
        $this->makeExercise([
            'name' => 'Bench Press', 'description' => 'D', 'difficulty' => 'beginner',
            'primary_muscles' => ['chest'], 'image_path' => 'exercises/a.png', 'video_url' => 'https://example.com/v',
        ]);
        $this->makeExercise(['name' => 'Back Squat', 'difficulty' => 'advanced']);
        Sanctum::actingAs($trainee);

        $json = $this->getJson('/api/v1/exercises?q=BENCH')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        foreach (['description', 'primary_muscles', 'secondary_muscles', 'difficulty', 'common_mistakes', 'safety_notes', 'image_url', 'image_credit', 'video_url', 'content_status'] as $key) {
            $this->assertArrayHasKey($key, $json);
        }
        $this->assertSame('draft', $json['content_status']);
        $this->assertStringContainsString('exercises/a.png', $json['image_url']);
        $this->assertSame([], $json['secondary_muscles']);

        $this->getJson('/api/v1/exercises?difficulty=advanced')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Back Squat');
        $this->getJson('/api/v1/exercises?difficulty=bogus')->assertStatus(422);

        $squat = Exercise::where('name', 'Back Squat')->first();
        $this->assertNull($this->getJson("/api/v1/exercises/{$squat->id}")->assertOk()->json('data.image_url'));

        $category = ExerciseCategory::create(['slug' => 'legs', 'name' => 'Legs', 'sort_order' => 1]);
        $category->exercises()->attach($squat->id);
        $this->getJson('/api/v1/exercises?category=legs&difficulty=advanced')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/exercises?category=legs&difficulty=beginner')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_stored_upload_has_metadata_stripped_and_extension_from_content(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();
        $jpeg = ImageFixtures::jpeg([ImageFixtures::jpegSegment(0xE1, ImageFixtures::exifPayload())]);

        // Laravel refuses .php-named uploads outright (fails closed).
        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", [
            'image' => $this->realUpload('shell.php', $jpeg),
        ])->assertSessionHasErrors('image');
        $this->assertNull($exercise->fresh()->image_path);

        // A misleading name (.png / .phtml-like) with JPEG content is stored under the content extension.
        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", [
            'image' => $this->realUpload('shell.png', $jpeg),
        ])->assertSessionHasNoErrors();

        $path = $exercise->fresh()->image_path;
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertStringNotContainsString('shell', $path);
        $stored = Storage::disk('public')->get($path);
        $this->assertStringNotContainsString(ImageFixtures::GPS_SENTINEL, $stored);
        $this->assertSame(ImageFixtures::jpeg(), $stored);
    }

    public function test_svg_oversized_dimensions_and_unparseable_images_are_rejected(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();
        $url = "/admin/exercises/{$exercise->id}";

        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $this->actingAs($admin)->put($url, ['image' => UploadedFile::fake()->createWithContent('x.svg', $svg)])->assertSessionHasErrors('image');
        $this->actingAs($admin)->put($url, ['image' => UploadedFile::fake()->createWithContent('x.png', $svg)])->assertSessionHasErrors('image');
        $this->actingAs($admin)->put($url, ['image' => UploadedFile::fake()->createWithContent('big.png', ImageFixtures::png([], 4001, 10))])->assertSessionHasErrors('image');
        $this->actingAs($admin)->put($url, ['image' => UploadedFile::fake()->createWithContent('cut.png', substr(ImageFixtures::png(), 0, -6))])->assertSessionHasErrors('image');

        $this->assertNull($exercise->fresh()->image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_editing_reviewed_content_resets_to_draft_and_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise(['description' => 'D', 'primary_muscles' => ['chest'], 'difficulty' => 'beginner']);
        $this->actingAs($admin)->post("/admin/exercises/{$exercise->id}/review")->assertRedirect();
        $this->assertSame('reviewed', $exercise->fresh()->content_status->value);

        // Non-content change keeps the review.
        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", ['equipment' => 'dumbbell'])->assertRedirect();
        $this->assertSame('reviewed', $exercise->fresh()->content_status->value);

        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", ['description' => 'Changed'])->assertRedirect();

        $fresh = $exercise->fresh();
        $this->assertSame('draft', $fresh->content_status->value);
        $this->assertNull($fresh->content_reviewed_by);
        $this->assertNull($fresh->content_reviewed_at);
        $log = AuditLog::where('action', 'exercise.updated')->latest('id')->first();
        $this->assertTrue($log->metadata['content_reset_to_draft']);

        $this->actingAs($admin)->post("/admin/exercises/{$exercise->id}/review")->assertRedirect();
        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", ['instructions' => 'New steps'])->assertRedirect();
        $this->assertSame('draft', $exercise->fresh()->content_status->value);
    }

    public function test_coach_and_trainee_cannot_patch_exercise_detail_over_api(): void
    {
        $exercise = $this->makeExercise();

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            Sanctum::actingAs($user);
            $this->patchJson("/api/v1/admin/exercises/{$exercise->id}", [
                'description' => 'Hacked', 'difficulty' => 'advanced', 'primary_muscles' => ['chest'], 'video_url' => 'https://example.com/v',
            ])->assertForbidden();
        }

        $this->assertNull($exercise->fresh()->description);

        Sanctum::actingAs($this->createSuperAdmin());
        $this->patchJson("/api/v1/admin/exercises/{$exercise->id}", ['description' => 'Fine', 'content_status' => 'reviewed'])->assertStatus(422);
        $this->patchJson("/api/v1/admin/exercises/{$exercise->id}", ['description' => 'Fine'])->assertOk()->assertJsonPath('data.description', 'Fine');
    }

    public function test_exercise_request_approval_cannot_set_detail_or_review_fields(): void
    {
        $coach = $this->createCoach();
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($coach);
        $id = $this->postJson('/api/v1/coach/exercise-requests', [
            'name' => 'Cable Face Pull', 'muscle_group' => 'shoulders', 'equipment' => 'cable',
            'instructions' => 'Pull.', 'justification' => 'Missing.',
        ])->assertStatus(201)->json('data.id');

        Sanctum::actingAs($admin);
        $exerciseId = $this->postJson("/api/v1/admin/exercise-requests/{$id}/approve", [
            'description' => 'Injected', 'content_status' => 'reviewed', 'image_path' => 'exercises/evil.png',
            'content_reviewed_by' => $admin->id, 'difficulty' => 'advanced',
        ])->assertOk()->json('data.approved_exercise_id');

        $exercise = Exercise::findOrFail($exerciseId);
        $this->assertNull($exercise->description);
        $this->assertNull($exercise->image_path);
        $this->assertNull($exercise->difficulty);
        $this->assertNull($exercise->content_reviewed_by);
        $this->assertSame('draft', $exercise->content_status->value);
    }

    public function test_import_rejects_entries_that_try_to_set_review_or_image_fields(): void
    {
        $exercise = $this->makeExercise();

        foreach ([['content_status' => 'reviewed'], ['image_path' => 'exercises/x.png'], ['content_reviewed_by' => 1]] as $extra) {
            $this->artisan('exercises:import-content', ['--file' => $this->contentFile([$this->entry($extra)]), '--apply' => true, '--operator' => 'tester'])
                ->expectsOutputToContain('Invalid entry Barbell Bench Press')
                ->assertFailed();
        }

        $this->assertNull($exercise->fresh()->description);
        $this->assertSame('draft', $exercise->fresh()->content_status->value);
    }

    public function test_import_apply_requires_operator_and_records_it_in_audit(): void
    {
        $exercise = $this->makeExercise();
        $file = $this->contentFile([$this->entry()]);

        $this->artisan('exercises:import-content', ['--file' => $file, '--apply' => true])->assertFailed();
        $this->assertNull($exercise->fresh()->description);

        $this->artisan('exercises:import-content', ['--file' => $file, '--apply' => true, '--operator' => 'ops@example.com'])->assertSuccessful();
        $log = AuditLog::where('action', 'exercise_content.imported')->firstOrFail();
        $this->assertSame('ops@example.com', $log->metadata['operator']);
        $this->assertArrayHasKey('host', $log->metadata);
        $this->assertStringNotContainsString('horizontal press', json_encode($log->metadata));
    }

    public function test_q_search_treats_like_wildcards_literally(): void
    {
        Sanctum::actingAs($this->createTrainee());
        $this->makeExercise(['name' => '100% Effort Row']);
        $this->makeExercise(['name' => 'Plain Row']);
        $this->makeExercise(['name' => 'A_B Curl']);
        $this->makeExercise(['name' => 'AxB Curl']);

        $this->getJson('/api/v1/exercises?q='.urlencode('%'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', '100% Effort Row');
        $this->getJson('/api/v1/exercises?q='.urlencode('a_b'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'A_B Curl');
    }
}
