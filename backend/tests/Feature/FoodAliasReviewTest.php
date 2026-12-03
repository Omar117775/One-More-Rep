<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\User;
use App\Services\AI\FoodParse\FoodMatcher;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/** Alias review: curated-list import (pending), approve single/bulk, web queue, search and automatic-match semantics. */
class FoodAliasReviewTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    private User $admin;

    private Food $tuna;

    private Food $chicken;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createSuperAdmin();
        $this->tuna = $this->makeFood(['name_en' => 'Fish, tuna, light, canned in water, drained solids', 'category' => 'Finfish and Shellfish Products', 'source' => 'usda_fdc', 'source_ref' => '1001']);
        $this->chicken = $this->makeFood(['name_en' => 'Chicken, breast, boneless, skinless, raw', 'category' => 'Poultry Products', 'source' => 'usda_fdc', 'source_ref' => '1002']);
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
        $path = tempnam(sys_get_temp_dir(), 'alias');
        file_put_contents($path, $body);
        $this->files[] = $path;

        return $path;
    }

    /** @return array{0: int, 1: string} */
    private function import(string $path, bool $apply): array
    {
        $code = Artisan::call('foods:import-aliases', ['file' => $path] + ($apply ? ['--apply' => true] : []));

        return [$code, Artisan::output()];
    }

    private function sample(): string
    {
        return "# curated list\nfdc_id,alias,locale,note\n1001,تونة,ar-EG,common Egyptian name\n\n1002,صدور فراخ,ar-EG,common Egyptian name\n1002,صدور فراخ,ar,\"same alias, other locale\"\n";
    }

    // ------------------------------------------------------------------ importer

    public function test_dry_run_reports_and_writes_nothing(): void
    {
        [$code, $out] = $this->import($this->csv($this->sample()), false);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Dry run', $out);
        $this->assertMatchesRegularExpression('/would create\s*\|\s*3/', $out);
        $this->assertSame(0, FoodAlias::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'food_aliases.imported')->count());
    }

    public function test_apply_inserts_pending_curated_rows_and_is_idempotent(): void
    {
        [$code] = $this->import($this->csv($this->sample()), true);
        $this->assertSame(0, $code);

        $this->assertSame(3, FoodAlias::query()->count());
        $row = FoodAlias::query()->where('food_id', $this->tuna->id)->firstOrFail();
        $this->assertSame('pending', $row->status->value);
        $this->assertSame('curated_list', $row->source->value);
        $this->assertSame('Curated name list (backend/database/data/food_aliases_ar.csv): common Egyptian name', $row->source_note);
        $this->assertNull($row->created_by);
        $this->assertNull($row->reviewed_by);
        $this->assertNull($row->reviewed_at);
        $this->assertSame(FoodTextNormalizer::normalize('تونة'), $row->alias_normalized);

        $audit = AuditLog::query()->where('action', 'food_aliases.imported')->sole();
        $this->assertSame(3, $audit->metadata['created']);
        $this->assertArrayNotHasKey('problems', $audit->metadata);

        [, $out] = $this->import($this->csv($this->sample()), true);
        $this->assertSame(3, FoodAlias::query()->count());
        $this->assertMatchesRegularExpression('/unchanged\s*\|\s*3/', $out);
        $this->assertMatchesRegularExpression('/created\s*\|\s*0/', $out);
    }

    public function test_invalid_rows_are_reported_with_line_numbers_and_valid_rows_still_import(): void
    {
        $body = "fdc_id,alias,locale,note\n"
            ."1001,تونة,fr,bad locale\n"        // line 2
            ."abc,تونة,ar,bad id\n"             // line 3
            ."1001,,ar,empty alias\n"           // line 4
            ."1001,تونة,ar,\n"                  // line 5 (no note)
            ."1001,--,ar,no letters\n"          // line 6
            .'1001,'.str_repeat('a', 201).",en,too long\n"   // line 7
            ."1001,only three,ar\n"             // line 8
            ."1001,تونة بالزيت,ar,fine\n";      // line 9

        [$code, $out] = $this->import($this->csv($body), true);

        $this->assertSame(0, $code);
        foreach ([2, 3, 4, 5, 6, 7, 8] as $line) {
            $this->assertStringContainsString("Line {$line}:", $out);
        }
        $this->assertStringNotContainsString('Line 9:', $out);
        $this->assertMatchesRegularExpression('/invalid\s*\|\s*7/', $out);
        $this->assertSame(1, FoodAlias::query()->count());
    }

    public function test_a_bad_header_aborts_without_writing(): void
    {
        [$code, $out] = $this->import($this->csv("id,name\n1001,x\n"), true);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('header', $out);
        $this->assertSame(0, FoodAlias::query()->count());

        [$code] = $this->import(sys_get_temp_dir().'/does-not-exist-'.uniqid().'.csv', true);
        $this->assertSame(1, $code);
    }

    public function test_unknown_fdc_is_ignored_and_reported_and_inactive_or_deleted_foods_are_rejected(): void
    {
        $inactive = $this->makeFood(['name_en' => 'Inactive thing', 'source' => 'usda_fdc', 'source_ref' => '2001', 'is_active' => false]);
        $deleted = $this->makeFood(['name_en' => 'Deleted thing', 'source' => 'usda_fdc', 'source_ref' => '2002']);
        $deleted->delete();
        $this->makeFood(['name_en' => 'Admin food', 'source' => 'admin', 'source_ref' => '2003']);

        $body = "fdc_id,alias,locale,note\n999999,مجهول,ar,x\n2001,خامل,ar,x\n2002,محذوف,ar,x\n2003,ادمن,ar,x\n1001,تونة,ar,ok\n";
        [, $out] = $this->import($this->csv($body), true);

        $this->assertMatchesRegularExpression('/unknown fdc\s*\|\s*2/', $out);
        $this->assertMatchesRegularExpression('/invalid\s*\|\s*2/', $out);
        $this->assertStringContainsString('Line 2:', $out);
        $this->assertSame(['تونة'], FoodAlias::query()->pluck('alias')->all());
        $this->assertSame(0, FoodAlias::query()->whereIn('food_id', [$inactive->id, $deleted->id])->count());
    }

    public function test_admin_rows_are_never_touched_and_count_as_unchanged(): void
    {
        $this->actingAs($this->admin);
        $admin = $this->makeAlias($this->tuna, 'تونة', 'ar-EG');
        $before = $admin->fresh()->getAttributes();

        [, $out] = $this->import($this->csv("fdc_id,alias,locale,note\n1001,تُونة,ar-EG,dup\n"), true);

        $this->assertMatchesRegularExpression('/unchanged\s*\|\s*1/', $out);
        $this->assertSame(1, FoodAlias::query()->count());
        $this->assertSame($before, $admin->fresh()->getAttributes());
    }

    public function test_a_duplicate_inside_the_file_is_created_once(): void
    {
        $this->import($this->csv("fdc_id,alias,locale,note\n1001,تونة,ar,a\n1001,التونة,ar,b\n1001,تونة,ar,c\n"), true);

        $this->assertSame(2, FoodAlias::query()->count());
    }

    // ------------------------------------------------------------------ admin-created aliases

    public function test_an_admin_created_alias_is_approved_by_that_admin(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/foods/{$this->tuna->id}/aliases", ['alias' => 'تونة', 'locale' => 'ar-EG'])->assertCreated()
            ->assertJsonPath('data.aliases.0.status', 'approved')->assertJsonPath('data.aliases.0.source', 'admin');

        $alias = FoodAlias::query()->sole();
        $this->assertSame('approved', $alias->status->value);
        $this->assertSame('admin', $alias->source->value);
        $this->assertSame($this->admin->id, $alias->reviewed_by);
        $this->assertNotNull($alias->reviewed_at);
        $this->assertSame($this->admin->id, $alias->created_by);
    }

    public function test_only_admins_see_alias_status_in_the_food_resource(): void
    {
        $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/admin/foods/{$this->tuna->id}")->assertOk()
            ->assertJsonPath('data.aliases.0.status', 'pending')->assertJsonPath('data.aliases.0.source', 'curated_list')
            ->assertJsonPath('data.aliases.0.source_note', 'test fixture');

        Sanctum::actingAs($this->createTrainee());
        $this->assertArrayNotHasKey('aliases', $this->getJson("/api/v1/foods/{$this->tuna->id}")->assertOk()->json('data'));
    }

    // ------------------------------------------------------------------ approve

    public function test_a_super_admin_approves_one_pending_alias_with_an_audit_entry(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$alias->id}/approve")->assertOk()
            ->assertJsonPath('data.aliases.0.status', 'approved');

        $alias->refresh();
        $this->assertSame('approved', $alias->status->value);
        $this->assertSame('curated_list', $alias->source->value);
        $this->assertSame($this->admin->id, $alias->reviewed_by);
        $this->assertNotNull($alias->reviewed_at);
        $log = AuditLog::query()->where('action', 'food.alias_approved')->sole();
        $this->assertSame($this->admin->id, $log->actor_user_id);
        $this->assertSame($alias->id, $log->metadata['alias_id']);

        // Approving again is a no-op (no second audit entry).
        $this->postJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$alias->id}/approve")->assertOk();
        $this->assertSame(1, AuditLog::query()->where('action', 'food.alias_approved')->count());
    }

    public function test_an_alias_cannot_be_approved_through_another_food(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/foods/{$this->chicken->id}/aliases/{$alias->id}/approve")->assertNotFound();
        $this->assertSame('pending', $alias->fresh()->status->value);
    }

    public function test_bulk_approve_approves_pending_ids_only_and_audits_once(): void
    {
        $a = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        $b = $this->makeAlias($this->chicken, 'فراخ', 'ar-EG', 'pending');
        $keep = $this->makeAlias($this->chicken, 'دجاج', 'ar', 'pending');
        $gone = $this->makeFood(['name_en' => 'Gone food']);
        $orphan = $this->makeAlias($gone, 'غائب', 'ar', 'pending');
        $gone->delete();
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => [$a->id, $b->id, $orphan->id, 99999]])->assertOk()->assertJsonPath('data.approved', 2);

        $this->assertSame('approved', $a->fresh()->status->value);
        $this->assertSame('approved', $b->fresh()->status->value);
        $this->assertSame($this->admin->id, $b->fresh()->reviewed_by);
        $this->assertSame('pending', $keep->fresh()->status->value);
        $this->assertSame('pending', $orphan->fresh()->status->value);
        $this->assertSame(1, AuditLog::query()->where('action', 'food_aliases.bulk_approved')->count());
    }

    public function test_bulk_approve_validates_ids(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/food-aliases/approve', [])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => []])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => ['x']])->assertUnprocessable()->assertJsonValidationErrors('ids.0');
        $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => range(1, 201)])->assertUnprocessable()->assertJsonValidationErrors('ids');
    }

    public function test_coaches_and_trainees_cannot_approve_and_guests_are_rejected(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            Sanctum::actingAs($user);
            $this->postJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$alias->id}/approve")->assertForbidden();
            $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => [$alias->id]])->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => [$alias->id]])->assertUnauthorized();
        $this->assertSame('pending', $alias->fresh()->status->value);
        $this->assertSame(0, AuditLog::query()->where('action', 'like', '%approved')->count());
    }

    public function test_rejecting_a_curated_alias_keeps_a_tombstone_and_an_admin_alias_is_deleted(): void
    {
        $curated = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        $admin = $this->makeAlias($this->tuna, 'سمك', 'ar');
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$curated->id}")->assertNoContent();

        $curated->refresh();
        $this->assertSame('rejected', $curated->status->value);
        $this->assertSame($this->admin->id, $curated->reviewed_by);
        $this->assertNotNull($curated->reviewed_at);
        $log = AuditLog::query()->where('action', 'food.alias_rejected')->sole();
        $this->assertSame(['alias_id' => $curated->id], $log->metadata);

        // Rejecting again is a no-op.
        $this->deleteJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$curated->id}")->assertNoContent();
        $this->assertSame(1, AuditLog::query()->where('action', 'food.alias_rejected')->count());

        $this->deleteJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$admin->id}")->assertNoContent();
        $this->assertNull(FoodAlias::query()->find($admin->id));
        $this->assertSame(1, AuditLog::query()->where('action', 'food.alias_removed')->count());
    }

    public function test_a_rejected_alias_is_never_searched_or_matched_and_admins_see_its_status(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'rejected');

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/admin/foods?q='.urlencode('تونة'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/admin/foods/{$this->tuna->id}")->assertOk()->assertJsonPath('data.aliases.0.status', 'rejected');

        Sanctum::actingAs($this->createTrainee());
        $this->getJson('/api/v1/foods?q='.urlencode('تونة'))->assertOk()->assertJsonCount(0, 'data');
        $this->assertArrayNotHasKey('aliases', $this->getJson("/api/v1/foods/{$this->tuna->id}")->assertOk()->json('data'));

        $matcher = app(FoodMatcher::class);
        $this->assertNull($matcher->matchPhrase('تونة')['match']);
        $this->assertSame([], $matcher->matchPhrase('تونة')['candidates']);
        $this->assertSame([], $matcher->foodsNamedIn('اكلت تونة'));
        $this->assertSame('rejected', $alias->fresh()->status->value);
    }

    public function test_a_rejected_alias_can_be_approved_again(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'rejected');
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$alias->id}/approve")->assertOk()->assertJsonPath('data.aliases.0.status', 'approved');

        $this->assertSame('approved', $alias->fresh()->status->value);
        $this->assertSame($this->admin->id, $alias->fresh()->reviewed_by);
        $this->assertSame($this->tuna->id, app(FoodMatcher::class)->matchPhrase('تونة')['match']?->id);
        $audit = AuditLog::query()->where('action', 'food.alias_approved')->latest('id')->firstOrFail();
        $this->assertSame('rejected', $audit->metadata['from_status'] ?? null, 'the audit trail shows a reversed rejection');

        // The bulk endpoint only approves pending aliases: a stale queue cannot resurrect a rejection.
        $other = $this->makeAlias($this->chicken, 'فراخ', 'ar-EG', 'rejected');
        $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => [$other->id]])->assertOk()->assertJsonPath('data.approved', 0);
        $this->assertSame('rejected', $other->fresh()->status->value);
    }

    public function test_the_web_reject_marks_a_curated_alias_rejected_and_the_queue_filters_rejected(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        $this->actingAs($this->admin);

        $this->delete("/admin/foods/{$this->tuna->id}/aliases/{$alias->id}")->assertRedirect();
        $this->assertSame('rejected', $alias->fresh()->status->value);

        $this->get('/admin/food-aliases?status=rejected')->assertOk()->assertSee('تونة')->assertSee('Rejected');
        $this->get('/admin/food-aliases?status=pending')->assertOk()->assertDontSee('تونة');
        $this->get("/admin/foods/{$this->tuna->id}")->assertOk()->assertSee('Rejected');

        $this->post("/admin/foods/{$this->tuna->id}/aliases/{$alias->id}/approve")->assertRedirect();
        $this->assertSame('approved', $alias->fresh()->status->value);
    }

    // ------------------------------------------------------------------ web

    public function test_web_alias_pages_are_admin_only(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');

        foreach ([$this->createTrainee(), $this->createCoach()] as $user) {
            $this->actingAs($user)->get('/admin/food-aliases')->assertForbidden();
            $this->actingAs($user)->post('/admin/food-aliases/approve', ['ids' => [$alias->id]])->assertForbidden();
            $this->actingAs($user)->post("/admin/foods/{$this->tuna->id}/aliases/{$alias->id}/approve")->assertForbidden();
        }

        $this->assertSame('pending', $alias->fresh()->status->value);
    }

    public function test_the_web_queue_lists_pending_aliases_escaped_and_approves_single_and_bulk(): void
    {
        $a = $this->makeAlias($this->tuna, '<b>تونة</b>', 'ar-EG', 'pending');
        $b = $this->makeAlias($this->chicken, 'فراخ', 'ar-EG', 'pending');
        $c = $this->makeAlias($this->chicken, 'دجاج', 'ar', 'pending');
        $approved = $this->makeAlias($this->chicken, 'معتمد', 'ar');
        $this->actingAs($this->admin);

        $page = $this->get('/admin/food-aliases?status=pending')->assertOk();
        $page->assertSee('Fish, tuna, light', false)->assertSee('فراخ')->assertSee('test fixture')->assertSee('Approve selected')
            ->assertSee('&lt;b&gt;', false)->assertDontSee('<b>تونة</b>', false)->assertDontSee('معتمد');
        $this->get('/admin/food-aliases?status=approved')->assertOk()->assertSee('معتمد');
        $this->get('/admin/food-aliases?status=bogus')->assertSessionHasErrors('status');

        $this->post("/admin/foods/{$this->tuna->id}/aliases/{$a->id}/approve")->assertRedirect();
        $this->assertSame('approved', $a->fresh()->status->value);

        $this->post('/admin/food-aliases/approve', ['ids' => [$b->id, $c->id]])->assertRedirect();
        $this->assertSame(0, FoodAlias::query()->where('status', 'pending')->count());
        $this->assertSame(3, $approved->newQuery()->where('reviewed_by', $this->admin->id)->count());

        $this->get('/admin/food-aliases')->assertOk()->assertSee('No pending aliases');
    }

    public function test_the_food_page_shows_alias_status_and_an_approve_button(): void
    {
        $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        $this->actingAs($this->admin);

        $this->get("/admin/foods/{$this->tuna->id}")->assertOk()->assertSee('Pending')->assertSee('curated_list')->assertSee('>Approve<', false);
        $this->get('/admin/foods')->assertOk()->assertSee('Food Aliases');
    }

    // ------------------------------------------------------------------ search and matching semantics

    public function test_search_finds_a_food_by_a_pending_alias_but_not_when_the_alias_is_deleted(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/foods?q='.urlencode('تونة'))->assertOk()->assertJsonPath('data.0.id', $this->tuna->id);

        Sanctum::actingAs($this->createTrainee());
        $this->getJson('/api/v1/foods?q='.urlencode('تونة'))->assertOk()->assertJsonPath('data.0.id', $this->tuna->id);

        $alias->delete();
        $this->getJson('/api/v1/foods?q='.urlencode('تونة'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_matcher_never_auto_selects_through_a_pending_alias_but_does_once_approved(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        $matcher = app(FoodMatcher::class);

        $pending = $matcher->matchPhrase('تونة');
        $this->assertNull($pending['match']);
        $this->assertSame([$this->tuna->id], array_map(fn (Food $f) => $f->id, $pending['candidates']));

        $alias->forceFill(['status' => 'approved', 'reviewed_by' => $this->admin->id, 'reviewed_at' => now()])->save();

        $approved = $matcher->matchPhrase('تونة');
        $this->assertSame($this->tuna->id, $approved['match']?->id);
    }

    public function test_a_pending_alias_does_not_make_a_second_food_win_an_otherwise_exact_match(): void
    {
        $other = $this->makeFood(['name_en' => 'Fish, tuna, bluefin, canned', 'category' => 'Finfish and Shellfish Products']);
        $this->makeAlias($this->tuna, 'تونة', 'ar-EG');
        $this->makeAlias($other, 'تونة', 'ar-EG', 'pending');

        $result = app(FoodMatcher::class)->matchPhrase('تونة');

        $this->assertSame($this->tuna->id, $result['match']?->id);
        $this->assertSame([$other->id], array_map(fn (Food $f) => $f->id, $result['candidates']));
    }

    public function test_state_rules_still_apply_to_an_approved_alias(): void
    {
        $this->makeAlias($this->chicken, 'صدور فراخ', 'ar-EG');
        $matcher = app(FoodMatcher::class);

        $this->assertNull($matcher->matchPhrase('صدور فراخ مشوية')['match']);
        $this->assertNull($matcher->matchPhrase('صدور فراخ')['match']);

        $pending = $this->makeFood(['name_en' => 'Pending chicken', 'category' => 'Poultry Products']);
        $this->makeAlias($pending, 'صدور فراخ مشوية', 'ar-EG', 'pending');
        $this->assertNull($matcher->matchPhrase('صدور فراخ مشوية')['match']);
    }

    public function test_foods_named_in_ignores_pending_aliases(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        $matcher = app(FoodMatcher::class);

        $this->assertSame([], $matcher->foodsNamedIn('اكلت تونة'));

        $alias->forceFill(['status' => 'approved', 'reviewed_by' => $this->admin->id, 'reviewed_at' => now()])->save();

        $this->assertSame([$this->tuna->id], array_map(fn (Food $f) => $f->id, $matcher->foodsNamedIn('اكلت تونة')));
    }

    // ------------------------------------------------------------------ authorization, bulk and import hardening

    public function test_web_approve_endpoints_reject_guests_and_non_admins(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');

        $this->post('/admin/food-aliases/approve', ['ids' => [$alias->id]])->assertRedirect('/login');
        $this->post("/admin/foods/{$this->tuna->id}/aliases/{$alias->id}/approve")->assertRedirect('/login');
        $this->get('/admin/food-aliases')->assertRedirect('/login');

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            $this->actingAs($user)->post('/admin/food-aliases/approve', ['ids' => [$alias->id]])->assertForbidden();
            $this->actingAs($user)->delete("/admin/foods/{$this->tuna->id}/aliases/{$alias->id}")->assertForbidden();
        }

        $this->assertSame('pending', $alias->fresh()->status->value);
        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'food%alias%')->count());
    }

    public function test_api_alias_endpoints_are_forbidden_for_non_admins_and_unauthenticated_for_guests(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$alias->id}/approve")->assertUnauthorized();
        $this->deleteJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$alias->id}")->assertUnauthorized();

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            Sanctum::actingAs($user);
            $this->deleteJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$alias->id}")->assertForbidden();
        }

        $this->assertSame('pending', $alias->fresh()->status->value);
    }

    public function test_the_web_approve_through_another_food_is_404_and_changes_nothing(): void
    {
        $alias = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        $this->actingAs($this->admin);

        $this->post("/admin/foods/{$this->chicken->id}/aliases/{$alias->id}/approve")->assertNotFound();
        $this->delete("/admin/foods/{$this->chicken->id}/aliases/{$alias->id}")->assertNotFound();

        $fresh = $alias->fresh();
        $this->assertSame('pending', $fresh->status->value);
        $this->assertNull($fresh->reviewed_by);
        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'food%alias%')->count());
    }

    public function test_bulk_approve_counts_only_pending_ids_and_audits_ids_and_counts_only(): void
    {
        $a = $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        $b = $this->makeAlias($this->chicken, 'فراخ', 'ar-EG', 'pending');
        $already = $this->makeAlias($this->chicken, 'دجاج', 'ar');
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => [$a->id, $b->id, $already->id, 987654, $a->id]])
            ->assertOk()->assertJsonPath('data.approved', 2);

        $this->assertSame([$this->admin->id, $this->admin->id], [$a->fresh()->reviewed_by, $b->fresh()->reviewed_by]);
        $this->assertNull($already->fresh()->reviewed_by);

        $log = AuditLog::query()->where('action', 'food_aliases.bulk_approved')->sole();
        $this->assertSame($this->admin->id, $log->actor_user_id);
        $this->assertEqualsCanonicalizing(['count', 'alias_ids'], array_keys($log->metadata));
        $this->assertSame(2, $log->metadata['count']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $log->metadata['alias_ids']);

        // Nothing left to approve: no new audit entry.
        $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => [$a->id, 987654]])->assertOk()->assertJsonPath('data.approved', 0);
        $this->assertSame(1, AuditLog::query()->where('action', 'food_aliases.bulk_approved')->count());

        // 201 ids is rejected up front.
        $this->postJson('/api/v1/admin/food-aliases/approve', ['ids' => range(1, 201)])->assertUnprocessable();
        $this->post('/admin/food-aliases/approve', ['ids' => range(1, 201)])->assertSessionHasErrors('ids');
    }

    public function test_a_trainee_never_receives_alias_status_source_or_notes(): void
    {
        $this->makeAlias($this->tuna, 'تونة', 'ar-EG', 'pending');
        $this->makeAlias($this->tuna, 'سمك', 'ar');
        Sanctum::actingAs($this->createTrainee());

        foreach (["/api/v1/foods/{$this->tuna->id}", '/api/v1/foods?q='.urlencode('تونة')] as $url) {
            $body = $this->getJson($url)->assertOk()->getContent();
            foreach (['aliases', 'curated_list', 'pending', 'reviewed_by'] as $leak) {
                $this->assertStringNotContainsString($leak, $body, "{$url} leaks {$leak}");
            }
        }
    }

    public function test_import_applied_twice_creates_no_extra_rows_and_a_non_utf8_file_fails(): void
    {
        $path = $this->csv($this->sample());
        $this->import($path, true);
        $this->import($path, true);
        $this->assertSame(3, FoodAlias::query()->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'food_aliases.imported')->count());

        [$code, $out] = $this->import($this->csv("fdc_id,alias,locale,note\n1001,caf\xE9,en,latin-1 bytes\n"), true);
        $this->assertSame(1, $code, $out);
        $this->assertStringContainsString('UTF-8', $out);
        $this->assertSame(3, FoodAlias::query()->count());
    }

    public function test_spreadsheet_formula_cells_are_rejected_without_echoing_the_content(): void
    {
        $body = "fdc_id,alias,locale,note\n"
            ."1001,=HYPERLINK(\"http://evil\"),en,note\n"   // line 2
            ."1001,+cmd,en,note\n"                           // line 3
            ."1001,@SUM,en,note\n"                           // line 4
            ."1001,-2+3,en,note\n"                           // line 5
            ."1001,fine one,en,=1+1\n"                       // line 6
            ."1001,fine two,en,\"\ttab note\"\n"             // line 7
            ."1001,fine three,en,ok\n";                      // line 8

        [$code, $out] = $this->import($this->csv($body), true);

        $this->assertSame(0, $code, $out);
        foreach ([2, 3, 4, 5, 6, 7] as $line) {
            $this->assertStringContainsString("Line {$line}:", $out);
        }
        $this->assertStringNotContainsString('Line 8:', $out);
        $this->assertStringNotContainsString('HYPERLINK', $out);
        $this->assertStringNotContainsString('evil', $out);
        $this->assertSame(['fine three'], FoodAlias::query()->pluck('alias')->all());
    }

    public function test_a_rejected_curated_alias_is_never_resurrected_by_a_re_import(): void
    {
        $path = $this->csv($this->sample());
        $this->import($path, true);

        $alias = FoodAlias::query()->where('food_id', $this->tuna->id)->sole();
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/v1/admin/foods/{$this->tuna->id}/aliases/{$alias->id}")->assertNoContent();

        [, $out] = $this->import($path, true);

        $this->assertMatchesRegularExpression('/created\s*\|\s*0/', $out);
        $this->assertSame(3, FoodAlias::query()->count());
        $this->assertSame('rejected', $alias->fresh()->status->value);
        $this->assertSame($this->admin->id, $alias->fresh()->reviewed_by);
        $this->getJson('/api/v1/admin/foods?q='.urlencode('تونة'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_pending_aliases_cannot_crowd_an_approved_exact_food_out_of_the_candidate_window(): void
    {
        // Pending-alias foods are created first (and have shorter names), so a plain id/length ordering would list them first.
        for ($i = 0; $i < 8; $i++) {
            $this->makeAlias($this->makeFood(['name_en' => "P{$i}"]), 'تونة', 'ar-EG', 'pending');
        }
        $second = $this->makeFood(['name_en' => 'Fish, tuna, bluefin, canned']);
        $matcher = app(FoodMatcher::class);

        // One approved-exact food among many pending ones: it is the (only) automatic match.
        $this->makeAlias($this->tuna, 'تونة', 'ar-EG');
        $this->assertSame($this->tuna->id, $matcher->matchPhrase('تونة')['match']?->id);

        // A second approved-exact food makes it ambiguous again, however many pending ones there are.
        $this->makeAlias($second, 'تونة', 'ar-EG');
        $result = $matcher->matchPhrase('تونة');
        $this->assertNull($result['match']);
        $this->assertEqualsCanonicalizing([$this->tuna->id, $second->id], array_map(fn (Food $f) => $f->id, array_slice($result['candidates'], 0, 2)));
    }

    /** E2E 2026-12-03: rejecting a curated alias kept it as rejected but the flash said "Alias removed". */
    public function test_the_flash_says_rejected_for_a_curated_alias_and_removed_for_an_admin_alias(): void
    {
        $admin = $this->createSuperAdmin();
        $food = $this->makeFood();
        $curated = $this->makeAlias($food, 'curated name', 'en', 'pending');
        $manual = $this->makeAlias($food, 'manual name', 'en');

        $this->actingAs($admin)->delete("/admin/foods/{$food->id}/aliases/{$curated->id}")
            ->assertSessionHas('success', __('Alias rejected. It stays hidden from search and matching.'));
        $this->assertSame('rejected', $curated->fresh()->status->value);

        $this->actingAs($admin)->delete("/admin/foods/{$food->id}/aliases/{$manual->id}")
            ->assertSessionHas('success', __('Alias removed.'));
        $this->assertNull(FoodAlias::query()->find($manual->id));
    }
}
