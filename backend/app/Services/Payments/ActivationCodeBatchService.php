<?php

namespace App\Services\Payments;

use App\Enums\Enums\ActivationCodeSource;
use App\Enums\Enums\ActivationCodeState;
use App\Enums\Enums\AuditAction;
use App\Exceptions\ApiException;
use App\Models\ActivationCode;
use App\Models\ActivationCodeBatch;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Payments\ActivationCodeFormat;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plan-based batch codes (docs/architecture/PLAN_CODES.md decision 4): generation, admin views of the unused plaintext,
 * CSV export, bulk revoke and the expiry sweep. Redemption lives in {@see ActivationCodeService::redeem()}.
 *
 * Plaintext handling: a code is generated with the CSPRNG format, stored as HMAC(code, pepper) for lookup and, for an
 * UNUSED code only, as a Laravel-encrypted copy so an admin can view/copy/export it. The copy is wiped on redemption,
 * revocation and by the expiry sweep (a CHECK forbids a copy on a redeemed/revoked code). The plaintext is never
 * written to a log or an audit row.
 */
class ActivationCodeBatchService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Generate `$quantity` unowned codes for a platform trainee plan in one transaction (all or nothing).
     *
     * @param  int|null  $expiresInDays  null = the codes never expire
     */
    public function generate(User $admin, SubscriptionPlan $plan, int $quantity, ?int $expiresInDays, ?string $note): ActivationCodeBatch
    {
        $this->assertAdmin($admin);

        $max = (int) config('activation.batch.max_quantity', 5000);
        $minDays = (int) config('activation.batch.min_expiry_days', 1);
        $maxDays = (int) config('activation.batch.max_expiry_days', 730);

        if ($quantity < 1 || $quantity > $max) {
            throw ValidationException::withMessages(['quantity' => __('Quantity must be between 1 and :max.', ['max' => $max])]);
        }

        if ($expiresInDays !== null && ($expiresInDays < $minDays || $expiresInDays > $maxDays)) {
            throw ValidationException::withMessages(['expires_in_days' => __('Expiry must be between :minDays and :maxDays days, or empty for no expiry.', ['minDays' => $minDays, 'maxDays' => $maxDays])]);
        }

        return DB::transaction(function () use ($admin, $plan, $quantity, $expiresInDays, $note): ActivationCodeBatch {
            // Lock + re-read: a plan deactivated or edited meanwhile must not receive codes.
            $locked = SubscriptionPlan::query()->lockForUpdate()->findOrFail($plan->id);

            if (! $locked->isPlatformTraineePlan() || ! $locked->is_active) {
                throw ValidationException::withMessages(['plan_id' => __('Codes can only be generated for an active platform trainee plan.')]);
            }

            $now = CarbonImmutable::now();
            $expiresAt = $expiresInDays === null ? null : $now->addDays($expiresInDays);

            $batch = new ActivationCodeBatch;
            $batch->forceFill([
                'plan_id' => $locked->id,
                'quantity' => $quantity,
                'expires_at' => $expiresAt,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'created_by' => $admin->id,
                // What the batch sells, frozen now: a later edit of the plan never changes what these codes grant.
                'duration_unit' => $locked->duration_unit->value,
                'duration_value' => $locked->duration_value,
                'includes_workout' => $locked->includes_workout,
                'includes_nutrition' => $locked->includes_nutrition,
                'price_minor' => $locked->price_minor,
                'currency' => $locked->currency,
            ])->save();

            $chunk = max(1, (int) config('activation.batch.chunk_size', 500));

            for ($remaining = $quantity; $remaining > 0; $remaining -= $chunk) {
                DB::table('activation_codes')->insert($this->buildChunk($batch, $admin, min($chunk, $remaining), $expiresAt, $now));
            }

            $this->auditLogger->log($admin, AuditAction::ACTIVATION_BATCH_GENERATED->value, $batch, [
                'batch_id' => $batch->id,
                'plan_id' => $locked->id,
                'quantity' => $quantity,
                'expires_at' => $expiresAt?->toIso8601String(),
            ]);

            return $batch;
        }, attempts: 3);
    }

    /**
     * Build `$count` rows with distinct hashes. A hash that already exists (or repeats in this chunk) is regenerated,
     * so a collision never aborts the transaction.
     *
     * @return list<array<string, mixed>>
     */
    private function buildChunk(ActivationCodeBatch $batch, User $admin, int $count, ?CarbonInterface $expiresAt, CarbonInterface $now): array
    {
        $rows = [];
        $seen = [];

        for ($round = 0; count($rows) < $count; $round++) {
            if ($round >= 5) {
                throw new RuntimeException('Could not generate unique activation codes.');
            }

            $candidates = [];
            for ($i = count($rows); $i < $count; $i++) {
                $plain = ActivationCodeFormat::generate();
                $hash = ActivationCodeFormat::hash($plain);

                if (! isset($seen[$hash])) {
                    $candidates[$hash] = $plain;
                }
            }

            foreach (DB::table('activation_codes')->whereIn('code_hash', array_keys($candidates))->pluck('code_hash') as $taken) {
                unset($candidates[$taken]);
            }

            foreach ($candidates as $hash => $plain) {
                $seen[$hash] = true;
                $rows[] = [
                    'source' => ActivationCodeSource::BATCH->value,
                    'payment_id' => null,
                    'user_id' => null,
                    'plan_id' => $batch->plan_id,
                    'batch_id' => $batch->id,
                    'code_hash' => $hash,
                    'prefix' => ActivationCodeFormat::prefix($plain),
                    'code_encrypted' => Crypt::encryptString($plain),
                    'issued_by' => $admin->id,
                    'expires_at' => $expiresAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        return $rows;
    }

    /** @param array{plan_id?: int|string} $filters */
    public function batchQuery(array $filters = []): Builder
    {
        return ActivationCodeBatch::query()
            ->with(['plan:id,name'])
            ->when(isset($filters['plan_id']), fn (Builder $q) => $q->where('plan_id', (int) $filters['plan_id']))
            ->orderByDesc('id');
    }

    /**
     * Attach per-state code counts (`counts`) to a page of batches with one grouped query.
     *
     * @param  iterable<ActivationCodeBatch>  $batches
     */
    public function attachCounts(iterable $batches): void
    {
        $ids = collect($batches)->pluck('id')->all();

        if ($ids === []) {
            return;
        }

        $rows = $this->countsQuery(ActivationCode::query()->whereIn('batch_id', $ids))
            ->addSelect('batch_id')->groupBy('batch_id')->get()->keyBy('batch_id');

        foreach ($batches as $batch) {
            $batch->setAttribute('counts', $this->countsFrom($rows->get($batch->id)));
        }
    }

    /** @return array{total: int, unused: int, redeemed: int, expired: int, revoked: int} */
    public function countsForPlan(int $planId): array
    {
        return $this->countsFrom($this->countsQuery(ActivationCode::query()->where('plan_id', $planId)->where('source', ActivationCodeSource::BATCH->value))->first());
    }

    private function countsQuery(Builder $base): Builder
    {
        $now = CarbonImmutable::now();

        return $base->selectRaw(
            'COUNT(*) AS total,'
            .' SUM(CASE WHEN redeemed_at IS NOT NULL THEN 1 ELSE 0 END) AS redeemed,'
            .' SUM(CASE WHEN redeemed_at IS NULL AND revoked_at IS NOT NULL THEN 1 ELSE 0 END) AS revoked,'
            .' SUM(CASE WHEN redeemed_at IS NULL AND revoked_at IS NULL AND expires_at IS NOT NULL AND expires_at <= ? THEN 1 ELSE 0 END) AS expired,'
            .' SUM(CASE WHEN redeemed_at IS NULL AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?) THEN 1 ELSE 0 END) AS unused',
            [$now, $now],
        );
    }

    /** @return array{total: int, unused: int, redeemed: int, expired: int, revoked: int} */
    private function countsFrom(mixed $row): array
    {
        return [
            'total' => (int) ($row->total ?? 0),
            'unused' => (int) ($row->unused ?? 0),
            'redeemed' => (int) ($row->redeemed ?? 0),
            'expired' => (int) ($row->expired ?? 0),
            'revoked' => (int) ($row->revoked ?? 0),
        ];
    }

    /**
     * Decrypt one UNUSED code for an admin (audited). A redeemed, revoked, expired or already-wiped code is refused.
     */
    public function reveal(User $admin, ActivationCode $code): string
    {
        $this->assertAdmin($admin);

        if ($code->source !== ActivationCodeSource::BATCH || $code->code_encrypted === null || $code->state() !== ActivationCodeState::UNUSED) {
            throw new ApiException(409, __('This code can no longer be viewed.'), 'code_not_viewable');
        }

        try {
            $plain = Crypt::decryptString($code->code_encrypted);
        } catch (DecryptException) {
            throw new ApiException(409, __('This code can no longer be viewed.'), 'code_not_viewable');
        }

        $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODE_VIEWED->value, $code, [
            'activation_code_id' => $code->id,
            'batch_id' => $code->batch_id,
            'plan_id' => $code->plan_id,
        ]);

        return $plain;
    }

    /** @param array{plan_id?: int|string, batch_id?: int|string} $filters */
    private function exportQuery(array $filters): Builder
    {
        return ActivationCode::query()
            ->where('source', ActivationCodeSource::BATCH->value)
            ->inState(ActivationCodeState::UNUSED)
            ->whereNotNull('code_encrypted')
            ->when(isset($filters['plan_id']), fn (Builder $q) => $q->where('plan_id', (int) $filters['plan_id']))
            ->when(isset($filters['batch_id']), fn (Builder $q) => $q->where('batch_id', (int) $filters['batch_id']));
    }

    /**
     * Stream the unused codes of a plan/batch as CSV (chunked, never held in memory). The export is audited BEFORE
     * streaming with the count and filters only.
     *
     * @param  array{plan_id?: int|string, batch_id?: int|string}  $filters
     */
    public function exportCsv(User $admin, array $filters): StreamedResponse
    {
        $this->assertAdmin($admin);

        if (! isset($filters['plan_id']) && ! isset($filters['batch_id'])) {
            throw ValidationException::withMessages(['batch_id' => __('Choose a plan or a batch to export.')]);
        }

        // Pre-pass: count the rows whose encrypted copy cannot be decrypted (e.g. APP_KEY rotated without
        // APP_PREVIOUS_KEYS). They are skipped in the file; the count is audited and logged (never a code).
        $count = 0;
        $undecryptable = 0;
        $this->exportQuery($filters)->chunkById(500, function ($codes) use (&$count, &$undecryptable): void {
            foreach ($codes as $code) {
                try {
                    Crypt::decryptString($code->code_encrypted);
                    $count++;
                } catch (DecryptException) {
                    $undecryptable++;
                }
            }
        }, 'id');

        $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODES_EXPORTED->value, $admin, [
            'plan_id' => isset($filters['plan_id']) ? (int) $filters['plan_id'] : null,
            'batch_id' => isset($filters['batch_id']) ? (int) $filters['batch_id'] : null,
            'code_count' => $count,
            'undecryptable_count' => $undecryptable,
        ]);

        if ($undecryptable > 0) {
            Log::warning('Activation code export skipped rows that could not be decrypted (check APP_KEY / APP_PREVIOUS_KEYS).', [
                'undecryptable_count' => $undecryptable,
                'admin_id' => $admin->id,
            ]);
        }

        $query = $this->exportQuery($filters)->with(['plan:id,name']);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['code', 'plan', 'batch_id', 'expires_at_utc'], ',', '"', '');

            $query->chunkById(500, function ($codes) use ($out): void {
                foreach ($codes as $code) {
                    try {
                        $plain = Crypt::decryptString($code->code_encrypted);
                    } catch (DecryptException) {
                        continue;
                    }

                    fputcsv($out, [$plain, self::csvSafe((string) $code->plan?->name), $code->batch_id, $code->expires_at?->utc()->toIso8601String() ?? ''], ',', '"', '');
                }
            }, 'id');

            fclose($out);
        }, 'activation-codes-'.CarbonImmutable::now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /** Neutralise spreadsheet formulas in admin-authored text. */
    private static function csvSafe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /**
     * Revoke unused batch codes in bulk, by explicit ids (at most `max_bulk_revoke_ids`) or every unused code of a
     * batch. One guarded UPDATE: a code redeemed meanwhile is untouched. The encrypted copy is wiped.
     *
     * @param  list<int>  $ids
     * @return int the number of codes revoked
     */
    public function bulkRevoke(User $admin, array $ids, ?int $batchId, string $reason): int
    {
        $this->assertAdmin($admin);

        $maxIds = (int) config('activation.batch.max_bulk_revoke_ids', 500);

        if (($ids === []) === ($batchId === null)) {
            throw ValidationException::withMessages(['ids' => __('Provide either a list of code ids or a batch id.')]);
        }

        if (count($ids) > $maxIds) {
            throw ValidationException::withMessages(['ids' => __('At most :maxIds codes can be revoked by id at once. Revoke a whole batch instead.', ['maxIds' => $maxIds])]);
        }

        return DB::transaction(function () use ($admin, $ids, $batchId, $reason): int {
            $now = CarbonImmutable::now();

            $revoked = ActivationCode::query()
                ->where('source', ActivationCodeSource::BATCH->value)
                ->whereNull('redeemed_at')
                ->whereNull('revoked_at')
                ->when($ids !== [], fn (Builder $q) => $q->whereIn('id', $ids))
                ->when($batchId !== null, fn (Builder $q) => $q->where('batch_id', $batchId))
                ->update([
                    'revoked_at' => $now,
                    'revoked_by' => $admin->id,
                    'revoke_reason' => $reason,
                    'code_encrypted' => null,
                    'updated_at' => $now,
                ]);

            if ($revoked === 0) {
                throw ValidationException::withMessages(['ids' => __('No unused codes matched.')]);
            }

            $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODES_BULK_REVOKED->value, $admin, [
                'batch_id' => $batchId,
                'code_ids' => $ids === [] ? null : $ids,
                'revoked_count' => $revoked,
                'revoke_reason' => $reason,
            ]);

            return $revoked;
        }, attempts: 3);
    }

    /**
     * Revoke every unused batch code of a plan (deactivation with `revoke_unused_codes`). Zero matches is fine.
     *
     * @return int the number of codes revoked
     */
    public function revokeUnusedForPlan(User $admin, int $planId, string $reason): int
    {
        $this->assertAdmin($admin);

        $now = CarbonImmutable::now();

        $revoked = ActivationCode::query()
            ->where('source', ActivationCodeSource::BATCH->value)
            ->where('plan_id', $planId)
            ->whereNull('redeemed_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'revoked_by' => $admin->id, 'revoke_reason' => $reason, 'code_encrypted' => null, 'updated_at' => $now]);

        $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODES_BULK_REVOKED->value, $admin, [
            'plan_id' => $planId,
            'revoked_count' => $revoked,
            'revoke_reason' => $reason,
            'trigger' => 'plan_deactivated',
        ]);

        return $revoked;
    }

    /**
     * Wipe the encrypted copy of every expired, unredeemed code. Idempotent (a wiped code no longer matches) and
     * chunked, so a large backlog never holds one long lock.
     *
     * @return int the number of copies wiped
     */
    public function sweepExpiredCopies(int $chunk = 1000): int
    {
        $total = 0;
        $firstId = null;

        while (true) {
            $now = CarbonImmutable::now();

            $ids = DB::table('activation_codes')
                ->whereNotNull('code_encrypted')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', $now)
                ->orderBy('id')
                ->limit($chunk)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $firstId ??= (int) $ids->first();
            $total += DB::table('activation_codes')->whereIn('id', $ids)->update(['code_encrypted' => null, 'updated_at' => $now]);
        }

        if ($total > 0 && $firstId !== null) {
            $this->auditLogger->log(null, AuditAction::ACTIVATION_CODES_SWEPT->value, ActivationCode::query()->findOrFail($firstId), [
                'wiped_count' => $total,
            ]);
        }

        return $total;
    }

    private function assertAdmin(User $admin): void
    {
        if (! $admin->isSuperAdmin()) {
            abort(403);
        }
    }
}
