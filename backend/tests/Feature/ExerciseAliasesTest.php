<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Services\Training\ExerciseCatalogImporter;
use App\Support\Text\ExerciseAliases;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class ExerciseAliasesTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function withAliases(array $attributes, ?array $aliases, ?array $aliasesAr = null): Exercise
    {
        $exercise = $this->makeExercise($attributes);
        $exercise->forceFill(['aliases' => $aliases, 'aliases_ar' => $aliasesAr])->save();

        return $exercise->fresh();
    }

    private function searchIds(string $term): array
    {
        return collect($this->getJson('/api/v1/exercises?q='.urlencode($term))->assertOk()->json('data'))->pluck('id')->all();
    }

    public function test_migration_adds_alias_columns(): void
    {
        foreach (['aliases', 'aliases_ar', 'aliases_search'] as $column) {
            $this->assertTrue(Schema::hasColumn('exercises', $column), $column);
        }
    }

    public function test_english_and_egyptian_arabic_aliases_find_the_exercise(): void
    {
        $rdl = $this->withAliases(['name' => 'Romanian Deadlift'], ['RDL'], ['أرنولد برس', 'رفعة ميتة']);
        $this->makeExercise(['name' => 'Squat']);
        Sanctum::actingAs($this->createCoach());

        $this->assertSame([$rdl->id], $this->searchIds('rdl'));
        $this->assertSame([$rdl->id], $this->searchIds('RDL'));
        $this->assertSame([$rdl->id], $this->searchIds('ارنولد برس'));
        $this->assertSame([$rdl->id], $this->searchIds('رفعه ميته'));
        $this->assertSame([], $this->searchIds('%'));
    }

    public function test_search_text_is_rebuilt_from_arrays_and_not_mass_assignable(): void
    {
        $exercise = $this->withAliases(['name' => 'Cable Fly'], ['Pec Fly', 'pec fly'], ['فلاي كابل']);
        $this->assertSame(['Pec Fly'], $exercise->aliases);
        $this->assertStringContainsString('pec fly', $exercise->aliases_search);

        $exercise->forceFill(['aliases' => ['Crossover'], 'aliases_ar' => null])->save();
        $this->assertSame('|crossover|', $exercise->fresh()->aliases_search);

        $exercise->forceFill(['aliases' => null])->save();
        $this->assertNull($exercise->fresh()->aliases_search);

        $created = Exercise::create([
            'name' => 'Mass Assign', 'muscle_group' => 'chest', 'is_public' => true,
            'aliases' => ['x'], 'aliases_ar' => ['y'], 'aliases_search' => 'forged',
        ]);
        $this->assertNull($created->fresh()->aliases);
        $this->assertNull($created->fresh()->aliases_search);
    }

    public function test_caps_are_enforced(): void
    {
        $many = array_map(fn ($i) => "alias {$i}", range(1, 30));
        $many[] = str_repeat('x', 101);
        $exercise = $this->withAliases(['name' => 'Capped'], $many);

        $this->assertCount(ExerciseAliases::MAX_ENTRIES, $exercise->aliases);
        $this->assertNotContains(str_repeat('x', 101), $exercise->aliases);
        $this->assertSame(['A', 'b'], ExerciseAliases::clean([' A ', 'a', 'b', '', 5]));
    }

    public function test_resource_exposes_aliases_but_not_search_text(): void
    {
        $exercise = $this->withAliases(['name' => 'Face Pull X'], ['FP'], ['فيس بول']);
        Sanctum::actingAs($this->createTrainee());

        $json = $this->getJson('/api/v1/exercises/'.$exercise->id)->assertOk()->json('data');
        $this->assertSame(['FP'], $json['aliases']);
        $this->assertSame(['فيس بول'], $json['aliases_ar']);
        $this->assertArrayNotHasKey('aliases_search', $json);
    }

    public function test_importer_fills_empty_aliases_only_and_dry_run_writes_nothing(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cat');
        file_put_contents($path, json_encode(['count' => 3, 'exercises' => [
            ['category' => 'Chest Workouts', 'name' => 'Alias New', 'aliases' => ['an'], 'aliases_ar' => ['جديد']],
            ['category' => 'Chest Workouts', 'name' => 'Alias Empty', 'aliases' => ['ae'], 'aliases_ar' => ['فارغ']],
            ['category' => 'Chest Workouts', 'name' => 'Alias Kept', 'aliases' => ['new'], 'aliases_ar' => ['جديد2']],
        ]]));
        $empty = $this->makeExercise(['name' => 'alias empty']);
        $kept = $this->withAliases(['name' => 'Alias Kept'], ['mine'], null);
        $importer = app(ExerciseCatalogImporter::class);
        $rows = $importer->load($path);

        $plan = $importer->plan($rows);
        $this->assertSame(3, $plan['aliases_to_fill']);
        $this->assertNull($empty->fresh()->aliases);
        $this->assertSame(0, Exercise::where('name', 'Alias New')->count());

        $stats = $importer->apply($rows);
        $this->assertSame(3, $stats['aliases_filled']);
        $this->assertSame(['ae'], $empty->fresh()->aliases);
        $this->assertSame(['فارغ'], $empty->fresh()->aliases_ar);
        $this->assertSame(['mine'], $kept->fresh()->aliases);
        $this->assertSame(['جديد2'], $kept->fresh()->aliases_ar);
        $this->assertSame(['an'], Exercise::where('name', 'Alias New')->firstOrFail()->aliases);

        $this->assertSame(0, $importer->apply($rows)['aliases_filled']);
        unlink($path);
    }

    public function test_command_dry_run_reports_alias_count_and_writes_nothing(): void
    {
        $this->artisan('exercises:import-catalog')
            ->expectsOutputToContain('aliases_to_fill')
            ->assertSuccessful();
        $this->assertSame(0, Exercise::count());

        $this->artisan('exercises:import-catalog', ['--apply' => true])->assertSuccessful();
        $importer = app(ExerciseCatalogImporter::class);
        $inFile = collect($importer->load())->filter(fn ($r) => ! empty($r['aliases']) || ! empty($r['aliases_ar']))->pluck('name')->unique()->count();
        $this->assertGreaterThan(0, $inFile);
        $this->assertSame($inFile, Exercise::where(fn ($q) => $q->whereNotNull('aliases')->orWhereNotNull('aliases_ar'))->count());
        $this->assertSame(0, DB::table('exercises')->whereNotNull('aliases')->whereNull('aliases_search')->count());
    }
}
