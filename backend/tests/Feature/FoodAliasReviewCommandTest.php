<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/** foods:review-aliases: recorded review decisions applied to curated aliases through the audited approve path. */
class FoodAliasReviewCommandTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    private User $admin;

    private Food $food;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createSuperAdmin();
        $this->food = $this->makeFood(['name_en' => 'Rice, white, cooked', 'source' => 'usda_fdc', 'source_ref' => '2001']);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            File::delete($file);
        }
        parent::tearDown();
    }

    private function csv(string $body): string
    {
        $path = tempnam(sys_get_temp_dir(), 'review');
        file_put_contents($path, $body);
        $this->files[] = $path;

        return $path;
    }

    /** @return array{0: int, 1: string} */
    private function review(string $body, ?int $reviewer = null, bool $apply = false): array
    {
        $code = Artisan::call('foods:review-aliases', ['file' => $this->csv($body), '--reviewer' => (string) ($reviewer ?? $this->admin->id)] + ($apply ? ['--apply' => true] : []));

        return [$code, Artisan::output()];
    }

    private function stat(string $output, string $metric): int
    {
        preg_match('/'.preg_quote($metric, '/').'\s*\|\s*(\d+)/', $output, $m);

        return (int) ($m[1] ?? -1);
    }

    private const SAMPLE = "# decisions\nalias,locale,decision,reason\nرز,ar-EG,approve,common Egyptian word\nعيش,ar-EG,pending,ambiguous: bread or rice\nمجهول,ar,approve,nothing matches\n";

    private function seedAliases(): array
    {
        return [
            $this->makeAlias($this->food, 'رز', 'ar-EG', 'pending'),
            $this->makeAlias($this->food, 'عيش', 'ar-EG', 'pending'),
        ];
    }

    public function test_dry_run_writes_nothing(): void
    {
        [$rice] = $this->seedAliases();

        [$code, $output] = $this->review(self::SAMPLE);

        $this->assertSame(0, $code, $output);
        $this->assertSame('pending', $rice->fresh()->status->value);
        $this->assertSame('test fixture', $rice->fresh()->source_note);
        $this->assertSame(0, AuditLog::query()->where('action', 'food.alias_approved')->count());
        $this->assertSame(1, $this->stat($output, 'would approve'));
        $this->assertStringContainsString('Dry run', $output);
    }

    public function test_apply_approves_pending_matches_annotates_and_audits_with_the_reviewer(): void
    {
        [$rice, $bread] = $this->seedAliases();

        [$code, $output] = $this->review(self::SAMPLE, null, true);

        $this->assertSame(0, $code, $output);
        $rice = $rice->fresh();
        $this->assertSame('approved', $rice->status->value);
        $this->assertSame($this->admin->id, $rice->reviewed_by);
        $this->assertSame('test fixture | Review: common Egyptian word', $rice->source_note);

        $bread = $bread->fresh();
        $this->assertSame('pending', $bread->status->value);
        $this->assertNull($bread->reviewed_by);
        $this->assertSame('test fixture | Review: ambiguous: bread or rice', $bread->source_note);

        $this->assertSame(1, $this->stat($output, 'approved'));
        $this->assertSame(1, $this->stat($output, 'left pending'));
        $this->assertSame(1, $this->stat($output, 'not found'));
        $this->assertStringContainsString('مجهول (ar)', $output);

        $log = AuditLog::query()->where('action', 'food.alias_approved')->sole();
        $this->assertSame($this->admin->id, $log->actor_user_id);
    }

    public function test_rerun_is_a_no_op(): void
    {
        $this->seedAliases();
        $this->review(self::SAMPLE, null, true);
        $notes = FoodAlias::query()->orderBy('id')->pluck('source_note')->all();

        [$code, $output] = $this->review(self::SAMPLE, null, true);

        $this->assertSame(0, $code, $output);
        $this->assertSame(0, $this->stat($output, 'approved'));
        $this->assertSame(1, $this->stat($output, 'already approved'));
        $this->assertSame(0, $this->stat($output, 'notes updated'));
        $this->assertSame($notes, FoodAlias::query()->orderBy('id')->pluck('source_note')->all());
        $this->assertSame(1, AuditLog::query()->where('action', 'food.alias_approved')->count());
    }

    public function test_reviewer_must_be_an_active_super_admin(): void
    {
        [$rice] = $this->seedAliases();
        $coach = $this->createCoach();

        [$code, $output] = $this->review(self::SAMPLE, $coach->id, true);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('super admin', $output);

        $inactive = $this->createSuperAdmin(['is_active' => false]);
        [$code] = $this->review(self::SAMPLE, $inactive->id, true);
        $this->assertSame(1, $code);

        [$code, $output] = $this->review(self::SAMPLE, 999999, true);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('does not exist', $output);
        $this->assertSame('pending', $rice->fresh()->status->value);
    }

    public function test_rejected_and_admin_aliases_are_never_touched(): void
    {
        $rejected = $this->makeAlias($this->food, 'رز', 'ar-EG', 'rejected');
        $adminAlias = $this->makeAlias($this->food, 'عيش', 'ar-EG', 'approved');

        [$code, $output] = $this->review(self::SAMPLE, null, true);

        $this->assertSame(0, $code, $output);
        $this->assertSame('rejected', $rejected->fresh()->status->value);
        $this->assertSame('test fixture', $rejected->fresh()->source_note);
        $this->assertSame($adminAlias->source_note, $adminAlias->fresh()->source_note);
        $this->assertSame(1, $this->stat($output, 'rejected untouched'));
        // The admin alias is not a curated alias: its row counts as not found, together with the unknown one.
        $this->assertSame(2, $this->stat($output, 'not found'));
        $this->assertSame(0, AuditLog::query()->where('action', 'food.alias_approved')->count());
    }

    public function test_invalid_rows_are_reported_and_the_note_is_truncated(): void
    {
        $alias = $this->makeAlias($this->food, 'رز', 'ar-EG', 'pending');
        $alias->forceFill(['source_note' => str_repeat('n', 480)])->save();

        [$code, $output] = $this->review("alias,locale,decision,reason\nرز,ar-EG,approve,".str_repeat('r', 100)."\nx,fr,approve,bad locale\ny,ar,maybe,bad decision\n", null, true);

        $this->assertSame(0, $code, $output);
        $this->assertSame(2, $this->stat($output, 'invalid'));
        $this->assertSame(500, mb_strlen($alias->fresh()->source_note));
        $this->assertSame('approved', $alias->fresh()->status->value);
    }
}
