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
        $this->assertSame(468, Exercise::count());

        $exit = Artisan::call('exercises:import-content', ['--apply' => true, '--operator' => 'tests']);
        $this->assertSame(0, $exit, Artisan::output());

        $this->assertSame(0, Exercise::whereNull('description')->count());
        $this->assertSame(0, Exercise::whereNull('difficulty')->count());
        $this->assertSame(0, Exercise::whereNull('primary_muscles')->count());
        $this->assertSame(468, Exercise::where('content_status', 'draft')->count());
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
        $this->assertSame(468, Exercise::whereNotNull('name_ar')->whereNotNull('instructions_ar')->count());
        $this->assertSame(468, Exercise::where('content_ar_status', 'draft')->count());
        $this->assertSame(17, ExerciseCategory::whereNotNull('name_ar')->count());
        $this->assertSame(0, Exercise::whereNotNull('content_ar_reviewed_at')->count());
    }
}
