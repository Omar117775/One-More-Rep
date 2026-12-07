<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\ExerciseCategory;
use Illuminate\Support\Facades\Artisan;

/**
 * End-to-end check of the two data files that ship in database/data: the workbook catalog and the
 * drafted exercise content must import cleanly, together, into an empty database.
 */
class ExerciseShippedDataImportTest extends FeatureTestCase
{
    public function test_shipped_catalog_and_content_import_completely_as_draft(): void
    {
        $this->assertSame(0, Artisan::call('exercises:import-catalog', ['--apply' => true]), Artisan::output());
        $this->assertSame(1196, Exercise::count());

        $exit = Artisan::call('exercises:import-content', ['--apply' => true, '--operator' => 'tests']);
        $this->assertSame(0, $exit, Artisan::output());

        $this->assertSame(0, Exercise::whereNull('description')->count());
        $this->assertSame(0, Exercise::whereNull('difficulty')->count());
        $this->assertSame(0, Exercise::whereNull('primary_muscles')->count());
        $this->assertSame(1196, Exercise::where('content_status', 'draft')->count());
        $this->assertSame(0, Exercise::whereNotNull('content_reviewed_at')->count());
        $this->assertSame(0, Exercise::whereNotNull('video_url')->count());
        $this->assertSame(0, Exercise::whereNotNull('image_path')->count());

        // Idempotent: a second run changes nothing and still succeeds.
        $this->assertSame(0, Artisan::call('exercises:import-content', ['--apply' => true, '--operator' => 'tests']), Artisan::output());
    }

    public function test_expansion_rows_keep_their_explicit_attributes_and_arabic_imports_completely(): void
    {
        $this->assertSame(0, Artisan::call('exercises:import-catalog', ['--apply' => true]), Artisan::output());

        $treadmill = Exercise::query()->where('name', 'Running, Treadmill')->firstOrFail();
        $this->assertSame('distance_duration', $treadmill->metric_type->value);
        $this->assertSame('cardio', $treadmill->muscle_group);
        $this->assertSame('triceps', Exercise::query()->where('name', 'Triceps Pushdown')->value('muscle_group'));
        $this->assertSame('duration', Exercise::query()->where('name', 'Wall Sit')->firstOrFail()->metric_type->value);
        $this->assertSame(0, Exercise::whereNotNull('image_path')->count(), 'no images are imported from any source');

        $this->assertSame(0, Artisan::call('exercises:import-arabic'), Artisan::output());
        $this->assertSame(0, Exercise::whereNotNull('name_ar')->count(), 'dry run writes nothing');

        $this->assertSame(0, Artisan::call('exercises:import-arabic', ['--apply' => true, '--operator' => 'tests']), Artisan::output());
        $this->assertSame(1196, Exercise::whereNotNull('name_ar')->whereNotNull('instructions_ar')->count());
        $this->assertSame(1196, Exercise::where('content_ar_status', 'draft')->count());
        $this->assertSame(17, ExerciseCategory::whereNotNull('name_ar')->count());
        $this->assertSame(0, Exercise::whereNotNull('content_ar_reviewed_at')->count());
    }

    public function test_shipped_catalog_composition_dedupe_cardio_and_arabic_coverage(): void
    {
        $dir = database_path('data');
        $catalog = json_decode((string) file_get_contents("{$dir}/exercise_catalog.json"), true);
        $content = json_decode((string) file_get_contents("{$dir}/exercise_content.json"), true)['exercises'];
        $arabic = json_decode((string) file_get_contents("{$dir}/exercise_content_ar.json"), true)['exercises'];

        $unique = [];
        foreach ($catalog['exercises'] as $row) {
            $unique[mb_strtolower($row['name'])] ??= $row;
        }
        $this->assertSame(1206, $catalog['count']);
        $this->assertCount(1196, $unique);

        $bySource = array_count_values(array_map(fn ($r) => $r['source'] ?? 'workbook', $unique));
        $this->assertEqualsCanonicalizing(['free-exercise-db' => 785, 'in-house' => 248, 'workbook' => 163], $bySource);

        // No near-duplicates: names that normalise to the same key (case, punctuation, plural, word order) may only be the
        // known High-to-Low / Low-to-High pair, whose order is the whole point of the exercise.
        $normalise = function (string $name): string {
            preg_match_all('/[a-z0-9]+/', str_replace(["'", '’'], '', mb_strtolower($name)), $m);
            $tokens = array_map(fn ($t) => strlen($t) > 3 && str_ends_with($t, 's') && ! str_ends_with($t, 'ss') ? substr($t, 0, -1) : $t, $m[0]);
            sort($tokens);

            return implode(' ', $tokens);
        };
        $groups = [];
        foreach (array_keys($unique) as $name) {
            $groups[$normalise($name)][] = $name;
        }
        $collisions = array_values(array_filter($groups, fn ($g) => count($g) > 1));
        $this->assertSame([['low-to-high cable crossover', 'high-to-low cable crossover']], $collisions);

        // Content and Arabic files cover exactly the unique catalog names, every Arabic name is Arabic text.
        $names = array_keys($unique);
        sort($names);
        $contentNames = array_map(fn ($e) => mb_strtolower($e['name']), $content);
        $arabicNames = array_map(fn ($e) => mb_strtolower($e['name']), $arabic);
        sort($contentNames);
        sort($arabicNames);
        $this->assertSame($names, $contentNames);
        $this->assertSame($names, $arabicNames);
        foreach ($arabic as $entry) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $entry['name_ar'], $entry['name']);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $entry['instructions_ar'], $entry['name']);
        }

        // Cardio is tracked separately: Endurance Cardio rows are cardio and track distance + duration
        // (Water Aerobics is the one class-style entry with duration only).
        $endurance = array_filter($catalog['exercises'], fn ($r) => $r['category'] === 'Endurance Cardio');
        $this->assertCount(43, $endurance);
        foreach ($endurance as $row) {
            $this->assertSame($row['name'] === 'Water Aerobics' ? 'duration' : 'distance_duration', $row['metric_type'], $row['name']);
            $this->assertSame('cardio', $row['muscle_group'], $row['name']);
        }
        $this->assertSame(61, count(array_filter($unique, fn ($r) => ($r['metric_type'] ?? null) === 'distance_duration')));
    }

    public function test_expanded_library_imports_as_public_draft_with_arabic_and_no_images(): void
    {
        $this->assertSame(0, Artisan::call('exercises:import-catalog', ['--apply' => true]), Artisan::output());
        $this->assertSame(0, Artisan::call('exercises:import-content', ['--apply' => true, '--operator' => 'tests']), Artisan::output());
        $this->assertSame(0, Artisan::call('exercises:import-arabic', ['--apply' => true, '--operator' => 'tests']), Artisan::output());

        $this->assertSame(1196, Exercise::where('is_public', true)->count());
        $this->assertSame(0, Exercise::whereNull('name_ar')->count());
        $this->assertSame(1196, Exercise::where('content_ar_status', 'draft')->where('content_status', 'draft')->count());
        $this->assertSame(0, Exercise::whereNotNull('image_path')->count());
        $this->assertSame(61, Exercise::where('metric_type', 'distance_duration')->count());

        $run = Exercise::query()->where('name', 'Tempo Run')->firstOrFail();
        $this->assertSame('distance_duration', $run->metric_type->value);
        $this->assertSame('cardio', $run->muscle_group);
        $this->assertSame('جري التمبو', $run->name_ar);
    }
}
