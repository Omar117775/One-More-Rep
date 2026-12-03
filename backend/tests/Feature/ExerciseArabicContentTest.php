<?php

namespace Tests\Feature;

use App\Enums\Enums\ExerciseContentStatus;
use App\Models\AuditLog;
use App\Models\Exercise;
use App\Models\ExerciseCategory;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Bilingual exercise library: Arabic columns, search, admin editing, Arabic review and the Arabic importer. */
class ExerciseArabicContentTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function arabicFile(array $exercises, array $categories = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'omr_ar_');
        file_put_contents($path, json_encode(['exercises' => $exercises, 'categories' => $categories], JSON_UNESCAPED_UNICODE));

        return $path;
    }

    private function arEntry(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Barbell Bench Press',
            'name_ar' => 'ضغط البنش بالبار',
            'description_ar' => 'تمرين ضغط أفقي للصدر.',
            'instructions_ar' => 'استلقِ على البنش وادفع البار لأعلى.',
            'common_mistakes_ar' => ['ارتداد البار عن الصدر'],
            'safety_notes_ar' => ['استخدم مساعدًا مع الأوزان الثقيلة'],
        ], $overrides);
    }

    public function test_migration_adds_nullable_arabic_columns(): void
    {
        foreach (['name_ar', 'name_ar_normalized', 'description_ar', 'instructions_ar', 'common_mistakes_ar', 'safety_notes_ar', 'content_ar_status', 'content_ar_reviewed_at', 'content_ar_reviewed_by'] as $column) {
            $this->assertTrue(Schema::hasColumn('exercises', $column), $column);
        }
        $this->assertTrue(Schema::hasColumn('exercise_categories', 'name_ar'));

        $exercise = $this->makeExercise()->fresh();
        $this->assertNull($exercise->name_ar);
        $this->assertNull($exercise->content_ar_status);
    }

    public function test_migration_down_refuses_when_arabic_data_exists(): void
    {
        $this->makeExercise(['name_ar' => 'ضغط']);
        $migration = require database_path('migrations/2026_12_04_100001_add_arabic_fields_to_exercises_table.php');

        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_normalized_arabic_name_is_derived_on_save(): void
    {
        $exercise = $this->makeExercise(['name_ar' => 'رَفْعَة أمامية']);
        $this->assertSame('رفعه اماميه', $exercise->fresh()->name_ar_normalized);

        $exercise->update(['name_ar' => null]);
        $this->assertNull($exercise->fresh()->name_ar_normalized);
    }

    public function test_directory_search_matches_arabic_spelling_variants_and_english(): void
    {
        $coach = $this->createCoach();
        $front = $this->makeExercise(['name' => 'Front Raise', 'name_ar' => 'رفعة أمامية']);
        $this->makeExercise(['name' => 'Squat', 'name_ar' => 'سكوات']);
        Sanctum::actingAs($coach);

        foreach (['رفعه اماميه', 'رفعة', 'أمامية', 'front'] as $term) {
            $ids = collect($this->getJson('/api/v1/exercises?q='.urlencode($term))->assertOk()->json('data'))->pluck('id')->all();
            $this->assertSame([$front->id], $ids, $term);
        }

        $this->getJson("/api/v1/exercises/{$front->id}")->assertOk()
            ->assertJsonPath('data.name_ar', 'رفعة أمامية')
            ->assertJsonPath('data.content_ar_status', null)
            ->assertJsonPath('data.common_mistakes_ar', []);
    }

    public function test_admin_search_matches_arabic_and_wildcards_stay_literal(): void
    {
        $this->makeExercise(['name' => 'Deadlift', 'name_ar' => 'رفعة ميتة']);
        Sanctum::actingAs($this->createSuperAdmin());

        $this->getJson('/api/v1/admin/exercises?search='.urlencode('ميته'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/exercises?search='.urlencode('%'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_category_resource_exposes_arabic_name(): void
    {
        ExerciseCategory::query()->create(['slug' => 'strength', 'name' => 'Strength', 'sort_order' => 1])->forceFill(['name_ar' => 'القوة'])->save();
        Sanctum::actingAs($this->createTrainee());

        $this->getJson('/api/v1/exercise-categories')->assertOk()->assertJsonFragment(['slug' => 'strength', 'name_ar' => 'القوة']);
    }

    public function test_admin_writes_arabic_as_draft_and_review_states_stay_independent(): void
    {
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);

        $id = $this->postJson('/api/v1/admin/exercises', [
            'name' => 'Pec Deck', 'muscle_group' => 'chest', 'name_ar' => 'جهاز الفراشة', 'instructions_ar' => 'اضغط ببطء.',
            'common_mistakes_ar' => "سرعة زائدة\n\nتقويس الظهر",
        ])->assertCreated()
            ->assertJsonPath('data.name_ar', 'جهاز الفراشة')
            ->assertJsonPath('data.common_mistakes_ar', ['سرعة زائدة', 'تقويس الظهر'])
            ->assertJsonPath('data.content_ar_status', 'draft')
            ->json('data.id');

        // The Arabic review state is never client-writable.
        $this->patchJson("/api/v1/admin/exercises/{$id}", ['content_ar_status' => 'reviewed'])->assertStatus(422)->assertJsonValidationErrors('content_ar_status');
        $this->patchJson("/api/v1/admin/exercises/{$id}", ['name_ar_normalized' => 'x'])->assertStatus(422);

        // Reviewed English + reviewed Arabic; an Arabic edit resets only the Arabic review.
        Exercise::query()->whereKey($id)->update([
            'description' => 'D', 'primary_muscles' => json_encode(['chest']), 'difficulty' => 'beginner',
            'content_status' => 'reviewed', 'content_reviewed_by' => $admin->id, 'content_reviewed_at' => now(),
            'content_ar_status' => 'reviewed', 'content_ar_reviewed_by' => $admin->id, 'content_ar_reviewed_at' => now(),
        ]);
        $this->patchJson("/api/v1/admin/exercises/{$id}", ['name_ar' => 'فراشة الصدر'])->assertOk()
            ->assertJsonPath('data.content_ar_status', 'draft')
            ->assertJsonPath('data.content_status', 'reviewed');
        $this->assertNull(Exercise::query()->find($id)->content_ar_reviewed_by);

        $audit = AuditLog::query()->where('action', 'exercise.updated')->latest('id')->first();
        $this->assertTrue($audit->metadata['content_ar_reset_to_draft']);
        $this->assertFalse($audit->metadata['content_reset_to_draft']);

        // An English edit leaves the Arabic state alone.
        Exercise::query()->whereKey($id)->update(['content_ar_status' => 'reviewed', 'content_ar_reviewed_by' => $admin->id, 'content_ar_reviewed_at' => now()]);
        $this->patchJson("/api/v1/admin/exercises/{$id}", ['description' => 'New English'])->assertOk()
            ->assertJsonPath('data.content_status', 'draft')
            ->assertJsonPath('data.content_ar_status', 'reviewed');
    }

    public function test_arabic_review_action_requires_content_and_is_admin_only_and_audited(): void
    {
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise(['name_ar' => 'ضغط البنش']);
        $exercise->forceFill(['content_ar_status' => 'draft'])->save();

        $this->actingAs($admin)->post(route('admin.exercises.review-arabic', $exercise->id))->assertSessionHasErrors('content_ar');
        $this->assertSame('draft', $exercise->fresh()->content_ar_status);

        $this->actingAs($this->createCoach())->post(route('admin.exercises.review-arabic', $exercise->id))->assertForbidden();

        $exercise->update(['instructions_ar' => 'ادفع البار.']);
        $this->actingAs($admin)->post(route('admin.exercises.review-arabic', $exercise->id))->assertRedirect(route('admin.exercises.edit', $exercise->id));

        $fresh = $exercise->fresh();
        $this->assertSame('reviewed', $fresh->content_ar_status);
        $this->assertSame($admin->id, $fresh->content_ar_reviewed_by);
        $this->assertSame(ExerciseContentStatus::DRAFT, $fresh->content_status);
        $this->assertTrue(AuditLog::query()->where('action', 'exercise.content_ar_reviewed')->where('entity_id', $exercise->id)->exists());
    }

    public function test_admin_edit_form_shows_arabic_fields_rtl(): void
    {
        $exercise = $this->makeExercise(['name_ar' => 'ضغط البنش']);

        $this->actingAs($this->createSuperAdmin())->get(route('admin.exercises.edit', $exercise->id))->assertOk()
            ->assertSee('name="name_ar"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee('ضغط البنش');
    }

    public function test_importer_dry_run_writes_nothing_and_apply_fills_only_empty_arabic_fields(): void
    {
        $exercise = $this->makeExercise(['description' => 'English stays']);
        $exercise->update(['instructions_ar' => 'نص كتبه المسؤول']);
        ExerciseCategory::query()->create(['slug' => 'strength', 'name' => 'Strength', 'sort_order' => 1]);
        $file = $this->arabicFile([$this->arEntry()], [['slug' => 'strength', 'name_ar' => 'القوة'], ['slug' => 'nope', 'name_ar' => 'لا']]);

        $this->artisan('exercises:import-arabic', ['--file' => $file])->assertSuccessful();
        $this->assertNull($exercise->fresh()->name_ar);
        $this->assertNull(ExerciseCategory::query()->where('slug', 'strength')->value('name_ar'));

        $this->artisan('exercises:import-arabic', ['--file' => $file, '--apply' => true])->assertFailed();

        $this->artisan('exercises:import-arabic', ['--file' => $file, '--apply' => true, '--operator' => 'tester'])->assertSuccessful();
        $fresh = $exercise->fresh();
        $this->assertSame('ضغط البنش بالبار', $fresh->name_ar);
        $this->assertSame('نص كتبه المسؤول', $fresh->instructions_ar, 'existing Arabic text is never overwritten');
        $this->assertSame(['ارتداد البار عن الصدر'], $fresh->common_mistakes_ar);
        $this->assertSame('draft', $fresh->content_ar_status);
        $this->assertSame('English stays', $fresh->description);
        $this->assertSame(ExerciseContentStatus::DRAFT, $fresh->content_status);
        $this->assertSame('القوة', ExerciseCategory::query()->where('slug', 'strength')->value('name_ar'));
        $this->assertSame(1, AuditLog::query()->where('action', 'exercise_arabic.imported')->where('entity_type', (new ExerciseCategory)->getMorphClass())->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'exercise_arabic.imported')->count());

        // Idempotent.
        $this->artisan('exercises:import-arabic', ['--file' => $file, '--apply' => true, '--operator' => 'tester'])->assertSuccessful();
        $this->assertSame(2, AuditLog::query()->where('action', 'exercise_arabic.imported')->count());
    }

    public function test_importer_skips_reviewed_arabic_and_private_exercises(): void
    {
        $reviewed = $this->makeExercise(['name' => 'Barbell Bench Press']);
        $reviewed->forceFill(['content_ar_status' => 'reviewed', 'content_ar_reviewed_by' => $this->createSuperAdmin()->id, 'content_ar_reviewed_at' => now()])->save();
        $private = $this->makeExercise(['name' => 'Secret Move', 'is_public' => false]);

        $file = $this->arabicFile([$this->arEntry(), $this->arEntry(['name' => 'Secret Move'])]);
        $this->artisan('exercises:import-arabic', ['--file' => $file, '--apply' => true, '--operator' => 'tester'])
            ->expectsOutputToContain('Unknown exercise name: Secret Move')
            ->assertSuccessful();

        $this->assertNull($reviewed->fresh()->name_ar);
        $this->assertNull($private->fresh()->name_ar);
    }

    public function test_importer_rejects_english_keys_non_arabic_text_and_review_state(): void
    {
        $this->makeExercise();
        foreach ([
            $this->arEntry(['description' => 'English sneaks in']),
            $this->arEntry(['name_ar' => 'Bench press']),
            $this->arEntry(['content_ar_status' => 'reviewed']),
            $this->arEntry(['common_mistakes_ar' => 'not a list']),
        ] as $entry) {
            $this->artisan('exercises:import-arabic', ['--file' => $this->arabicFile([$entry]), '--apply' => true, '--operator' => 'tester'])->assertFailed();
        }
        $this->assertNull(Exercise::query()->first()->name_ar);
    }

    public function test_review_arabic_is_refused_to_trainees_and_hides_trainee_private_exercises(): void
    {
        $exercise = $this->makeExercise(['name_ar' => 'ضغط البنش', 'instructions_ar' => 'ادفع البار.']);
        $this->actingAs($this->createTrainee())->post(route('admin.exercises.review-arabic', $exercise->id))->assertForbidden();

        $trainee = $this->createTrainee();
        $private = $this->makeExercise(['name' => 'My Move', 'is_public' => false, 'name_ar' => 'حركتي', 'instructions_ar' => 'نص.'], $trainee);
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin)->post(route('admin.exercises.review-arabic', $private->id))->assertNotFound();
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/exercises/{$private->id}", ['name_ar' => 'تغيير'])->assertNotFound();
        $this->assertNull($private->fresh()->content_ar_status);
        $this->assertSame('حركتي', $private->fresh()->name_ar);
    }

    public function test_arabic_review_fields_are_refused_on_admin_store(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        foreach (['content_ar_status' => 'reviewed', 'content_ar_reviewed_by' => 1, 'content_ar_reviewed_at' => '2026-01-01', 'name_ar_normalized' => 'x'] as $field => $value) {
            $this->postJson('/api/v1/admin/exercises', ['name' => 'Probe '.$field, 'muscle_group' => 'chest', $field => $value])
                ->assertStatus(422)->assertJsonValidationErrors($field);
        }
        $this->assertSame(0, Exercise::query()->where('name', 'like', 'Probe %')->count());
    }

    public function test_arabic_directory_search_never_returns_another_trainees_private_exercise(): void
    {
        $owner = $this->createTrainee();
        $this->makeExercise(['name' => 'Hidden Row', 'is_public' => false, 'name_ar' => 'تجديف سري'], $owner);
        $public = $this->makeExercise(['name' => 'Seated Row', 'name_ar' => 'تجديف جالس']);

        Sanctum::actingAs($this->createTrainee());
        $ids = collect($this->getJson('/api/v1/exercises?q='.urlencode('تجديف'))->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$public->id], $ids);

        // Wildcards never act as wildcards: the normalizer drops % and turns _ into a space, and the LIKE escapes the rest.
        $this->getJson('/api/v1/exercises?q='.urlencode('%'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/exercises?q='.urlencode('تج_يف'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_importer_rejects_non_arabic_category_names(): void
    {
        $this->makeExercise();
        ExerciseCategory::query()->create(['slug' => 'strength', 'name' => 'Strength', 'sort_order' => 1]);
        $file = $this->arabicFile([$this->arEntry()], [['slug' => 'strength', 'name_ar' => 'Strength']]);

        $this->artisan('exercises:import-arabic', ['--file' => $file, '--apply' => true, '--operator' => 'tester'])->assertFailed();
        $this->assertNull(ExerciseCategory::query()->where('slug', 'strength')->value('name_ar'));
    }
}
