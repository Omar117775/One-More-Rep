<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\FoodPortion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/** foods:import-arab-dishes: dry run writes nothing, apply creates unreviewed estimate dishes with pending aliases, idempotent, protects reviewed rows. */
class ArabDishesImportTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/arab-dishes-'.uniqid());
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function file(?array $rows = null): string
    {
        $header = 'slug,name_en,name_ar,aliases_en,aliases_ar,category,kind,kcal,protein_g,carbs_g,fat_g,fiber_g,portion_name_en,portion_name_ar,portion_grams,data_quality,source_note';
        $rows ??= [
            'koshari,"Koshari (test)",كشري,koshary|kushari|koshari,كشري مصري|كشرى,"Meals, entrees, and side dishes",dish,154,4.8,27,3,3,plate,طبق,350,estimate,"Estimate test note"',
            'falafel,Falafel,فلافل,felafel,,Snacks,dish,330,13,30,17.5,,piece,قطعة,17,estimate,"Estimate test note"',
        ];
        File::put($this->dir.'/d.csv', "# comment\n".$header."\n".implode("\n", $rows)."\n");

        return $this->dir.'/d.csv';
    }

    private function importFile(string $file, bool $apply = false, bool $update = false): int
    {
        return Artisan::call('foods:import-arab-dishes', ['file' => $file] + ($apply ? ['--apply' => true] : []) + ($update ? ['--update-unreviewed' => true] : []));
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->assertSame(0, $this->importFile($this->file()));
        $this->assertStringContainsString('Dry run', Artisan::output());
        $this->assertSame(0, Food::query()->count());
        $this->assertSame(0, FoodAlias::query()->count());
        $this->assertSame(0, FoodPortion::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'foods.arab_dishes_imported')->count());
    }

    public function test_apply_creates_unreviewed_estimate_dishes_with_pending_aliases_and_portion(): void
    {
        $this->assertSame(0, $this->importFile($this->file(), true));

        $food = Food::query()->where('source_ref', 'koshari')->firstOrFail();
        $this->assertSame('owner_dataset', $food->source->value);
        $this->assertSame('dish', $food->kind->value);
        $this->assertSame('estimate', $food->data_quality->value);
        $this->assertNull($food->reviewed_at);
        $this->assertTrue($food->is_active);
        $this->assertSame('كشري', $food->name_ar);
        $this->assertSame('كشري', $food->name_ar_normalized);
        $this->assertSame('koshari test', $food->name_en_normalized);
        $this->assertNull($food->sodium_mg);
        $this->assertSame(154.0, $food->kcal);

        $aliases = $food->aliases()->get();
        $this->assertEqualsCanonicalizing(['koshary', 'kushari', 'كشري مصري'], $aliases->where('alias_normalized', '!=', 'koshari')->pluck('alias')->all());
        $this->assertSame(['pending'], $aliases->map(fn ($a) => $a->status->value)->unique()->values()->all());
        $this->assertSame(['curated_list'], $aliases->map(fn ($a) => $a->source->value)->unique()->values()->all());
        $this->assertNull(Food::query()->where('source_ref', 'falafel')->firstOrFail()->fiber_g);

        $portion = $food->portions()->firstOrFail();
        $this->assertSame(350.0, $portion->grams);
        $this->assertTrue($portion->is_default);
        $this->assertNotEmpty($portion->source_note);
        $this->assertSame(1, AuditLog::query()->where('action', 'foods.arab_dishes_imported')->count());
    }

    public function test_second_apply_is_idempotent(): void
    {
        $this->importFile($this->file(), true);
        $counts = [Food::query()->count(), FoodAlias::query()->count(), FoodPortion::query()->count()];
        $this->importFile($this->file(), true);
        $this->assertSame($counts, [Food::query()->count(), FoodAlias::query()->count(), FoodPortion::query()->count()]);
    }

    public function test_reviewed_and_deleted_foods_are_never_overwritten_and_rejected_aliases_stay_rejected(): void
    {
        $this->importFile($this->file(), true);
        $koshari = Food::query()->where('source_ref', 'koshari')->firstOrFail();
        DB::table('foods')->where('id', $koshari->id)->update(['reviewed_at' => now(), 'reviewed_by' => $this->createSuperAdmin()->id]);

        $changed = $this->file([
            'koshari,"Koshari CHANGED",كشري,koshary,,"Meals, entrees, and side dishes",dish,999,9,9,9,,plate,طبق,350,estimate,"Estimate test note"',
            'falafel,Falafel,فلافل,felafel,,Snacks,dish,330,13,30,17.5,,piece,قطعة,17,estimate,"Estimate test note"',
        ]);
        $this->importFile($changed, true, true);
        $this->assertSame('Koshari (test)', $koshari->fresh()->name_en);
        $this->assertSame(154.0, $koshari->fresh()->kcal);
        $this->assertStringContainsString('foods skipped reviewed', Artisan::output());

        $falafel = Food::query()->where('source_ref', 'falafel')->firstOrFail();
        $falafel->delete();
        $this->importFile($changed, true, true);
        $this->assertNull(Food::query()->where('source_ref', 'falafel')->first());
        $this->assertSame(1, Food::withTrashed()->where('source_ref', 'falafel')->count());
    }

    public function test_existing_unreviewed_foods_change_only_with_the_update_flag(): void
    {
        $this->importFile($this->file(), true);
        $changed = $this->file(['koshari,"Koshari (test)",كشري,koshary,,"Meals, entrees, and side dishes",dish,160,5,28,3,3,plate,طبق,350,estimate,"Estimate test note"']);

        $this->importFile($changed, true);
        $this->assertSame(154.0, Food::query()->where('source_ref', 'koshari')->firstOrFail()->kcal);

        $this->importFile($changed, true, true);
        $this->assertSame(160.0, Food::query()->where('source_ref', 'koshari')->firstOrFail()->kcal);
        $this->assertSame(1, Food::query()->where('source_ref', 'koshari')->count());
    }

    public function test_rejected_alias_is_not_resurrected(): void
    {
        $this->importFile($this->file(), true);
        $food = Food::query()->where('source_ref', 'koshari')->firstOrFail();
        DB::table('food_aliases')->where('food_id', $food->id)->where('alias_normalized', 'koshary')->update(['status' => 'rejected', 'reviewed_by' => $this->createSuperAdmin()->id, 'reviewed_at' => now()]);
        $this->importFile($this->file(), true);
        $this->assertSame('rejected', FoodAlias::query()->where('food_id', $food->id)->where('alias_normalized', 'koshary')->firstOrFail()->status->value);
        $this->assertSame(1, FoodAlias::query()->where('food_id', $food->id)->where('alias_normalized', 'koshary')->count());
    }

    public function test_invalid_rows_are_reported_and_not_imported(): void
    {
        $file = $this->file([
            '=bad,"Bad",كشري,,,Snacks,dish,100,1,1,1,,,,,estimate,"Estimate x"',
            'no-arabic,"No arabic",english,,,Snacks,dish,100,1,1,1,,,,,estimate,"Estimate x"',
            'bad-kind,"Bad kind",كشري,,,Snacks,ingredient,100,1,1,1,,,,,estimate,"Estimate x"',
            'bad-q,"Bad quality",كشري,,,Snacks,dish,100,1,1,1,,,,,measured,"Estimate x"',
            'bad-portion,"Bad portion",كشري,,,Snacks,dish,100,1,1,1,,plate,,,estimate,"Estimate x"',
            'bad-energy,"Bad energy",كشري,,,Snacks,dish,400,1,1,1,,,,,estimate,"Estimate x"',
            'ok-row,"OK row",كشري,,,Snacks,dish,100,10,10,2.2,,,,,estimate,"Estimate x"',
        ]);
        $this->assertSame(0, $this->importFile($file, true));
        $this->assertSame(['ok-row'], Food::query()->pluck('source_ref')->all());
        $output = Artisan::output();
        $this->assertStringContainsString('rows invalid', $output);
        $this->assertStringContainsString('inconsistent with protein, carbs and fat', $output);
    }

    public function test_shipped_dataset_imports_on_sqlite_and_is_searchable(): void
    {
        $this->assertSame(0, Artisan::call('foods:import-arab-dishes', ['--apply' => true]));
        $this->assertGreaterThanOrEqual(90, Food::query()->where('source', 'owner_dataset')->count());
        $this->assertSame(0, Food::query()->whereNotNull('reviewed_at')->count());
        $this->assertSame(0, Artisan::call('foods:import-arab-dishes', ['--apply' => true]));
        $this->assertSame(Food::query()->count(), Food::query()->where('source', 'owner_dataset')->count());
    }
}
