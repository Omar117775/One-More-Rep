<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Exercise;
use App\Models\ExerciseCategory;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class ExerciseCatalogImportTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function import(bool $apply): void
    {
        $this->artisan('exercises:import-catalog', $apply ? ['--apply' => true] : [])->assertSuccessful();
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->import(false);

        $this->assertSame(0, ExerciseCategory::count());
        $this->assertSame(0, Exercise::count());
        $this->assertSame(0, DB::table('exercise_category_exercise')->count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_apply_creates_catalog_on_empty_database(): void
    {
        $this->import(true);

        $this->assertSame(17, ExerciseCategory::count());
        $this->assertSame(1196, Exercise::count());
        $this->assertSame(1206, DB::table('exercise_category_exercise')->count());
        $this->assertSame(1196, Exercise::where('is_public', true)->whereNull('created_by')->count());
        $this->assertSame('chest-workouts', ExerciseCategory::orderBy('sort_order')->first()->slug);
        $this->assertSame(1, AuditLog::where('action', 'exercise_catalog.imported')->count());

        // Face Pull appears in Back and Shoulder; muscle group follows the first category.
        $facePull = Exercise::where('name', 'Face Pull')->firstOrFail();
        $this->assertSame('back', $facePull->muscle_group);
        $this->assertCount(2, $facePull->categories);
    }

    public function test_apply_is_idempotent(): void
    {
        $this->import(true);
        $this->import(true);

        $this->assertSame(17, ExerciseCategory::count());
        $this->assertSame(1196, Exercise::count());
        $this->assertSame(1206, DB::table('exercise_category_exercise')->count());
        $this->assertSame(1, AuditLog::where('action', 'exercise_catalog.imported')->count());
    }

    public function test_existing_exercise_is_reused_and_not_modified(): void
    {
        $existing = $this->makeExercise([
            'name' => 'face pull',
            'muscle_group' => 'shoulders',
            'equipment' => 'cable',
            'instructions' => 'Keep elbows high.',
        ]);
        $fields = ['name', 'muscle_group', 'equipment', 'instructions', 'is_public', 'created_by'];
        $before = $existing->fresh()->only($fields);

        $this->import(true);

        $this->assertSame(1196, Exercise::count());
        $this->assertSame(1, Exercise::whereRaw('lower(name) = ?', ['face pull'])->count());
        $this->assertSame($before, $existing->fresh()->only($fields));
        $this->assertCount(2, $existing->fresh()->categories);
    }

    public function test_private_exercise_with_same_name_does_not_block_public_creation(): void
    {
        $coach = $this->createCoach();
        $this->makeExercise(['name' => 'Face Pull', 'is_public' => false, 'created_by' => $coach->id], $coach);

        $this->import(true);

        $this->assertSame(1197, Exercise::count());
        $this->assertSame(1, Exercise::where('name', 'Face Pull')->where('is_public', true)->count());
    }

    public function test_categories_endpoint_and_filter(): void
    {
        $this->import(true);
        $trainee = $this->createTrainee();

        $this->getJson('/api/v1/exercise-categories')->assertStatus(401);
        $this->getJson('/api/v1/exercises?category=chest-workouts')->assertStatus(401);

        Sanctum::actingAs($trainee);

        $response = $this->getJson('/api/v1/exercise-categories')->assertOk();
        $this->assertCount(17, $response->json('data'));
        $this->assertSame('chest-workouts', $response->json('data.0.slug'));
        $this->assertSame(82, $response->json('data.0.exercises_count'));
        $this->assertSame(
            ['id', 'slug', 'name', 'name_ar', 'sort_order', 'exercises_count'],
            array_keys($response->json('data.0'))
        );

        $filtered = $this->getJson('/api/v1/exercises?category=chest-workouts&per_page=100')->assertOk();
        $this->assertCount(82, $filtered->json('data'));
        $this->assertSame(['slug', 'name', 'name_ar'], array_keys($filtered->json('data.0.categories.0')));

        $this->getJson('/api/v1/exercises?category=unknown')->assertStatus(422);
    }

    public function test_categories_endpoint_counts_only_public_exercises_and_admin_can_read(): void
    {
        $category = ExerciseCategory::create(['slug' => 'chest-workouts', 'name' => 'Chest Workouts', 'sort_order' => 1]);
        $public = $this->makeExercise(['name' => 'A Press']);
        $private = $this->makeExercise(['name' => 'B Press', 'is_public' => false]);
        $category->exercises()->attach([$public->id, $private->id]);

        Sanctum::actingAs($this->createSuperAdmin());

        $this->getJson('/api/v1/exercise-categories')->assertOk()->assertJsonPath('data.0.exercises_count', 1);
    }

    public function test_admin_web_list_shows_categories_and_filters(): void
    {
        $this->import(true);
        $this->actingAs($this->createSuperAdmin());

        $this->get('/admin/exercises?category=chest-workouts&search=Incline')
            ->assertOk()
            ->assertSee('Incline Barbell Bench Press')
            ->assertDontSee('Zumba');
    }
}
