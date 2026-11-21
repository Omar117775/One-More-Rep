<?php

namespace Tests\Feature;

use App\Models\Exercise;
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
        $this->assertSame(163, Exercise::count());

        $exit = Artisan::call('exercises:import-content', ['--apply' => true, '--operator' => 'tests']);
        $this->assertSame(0, $exit, Artisan::output());

        $this->assertSame(0, Exercise::whereNull('description')->count());
        $this->assertSame(0, Exercise::whereNull('difficulty')->count());
        $this->assertSame(0, Exercise::whereNull('primary_muscles')->count());
        $this->assertSame(163, Exercise::where('content_status', 'draft')->count());
        $this->assertSame(0, Exercise::whereNotNull('content_reviewed_at')->count());
        $this->assertSame(0, Exercise::whereNotNull('video_url')->count());
        $this->assertSame(0, Exercise::whereNotNull('image_path')->count());

        // Idempotent: a second run changes nothing and still succeeds.
        $this->assertSame(0, Artisan::call('exercises:import-content', ['--apply' => true, '--operator' => 'tests']), Artisan::output());
    }
}
