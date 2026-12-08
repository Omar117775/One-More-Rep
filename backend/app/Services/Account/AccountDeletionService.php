<?php

namespace App\Services\Account;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\RelationshipStatus;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Account deletion = de-identification of the (never hard-deleted) user row + hard deletion of the personal data
 * the user owns. This docblock is the AUTHORITATIVE delete/retain decision per table.
 *
 * Refused (nothing changes): super_admin accounts (403 account_deletion_forbidden), already-deleted accounts
 * (409 account_already_deleted), any ACTIVE coach-trainee relationship as trainee or coach (409
 * account_deletion_blocked_relationship: only a Super Admin ends relationships, never this service) and any payment
 * in `submitted` status (409 account_deletion_blocked_pending_payment).
 *
 * users                       DE-IDENTIFIED in place: name "Deleted user", unique `deleted-{id}-{random}@deleted.invalid`
 *                             email, random password hash, remember token / email verification / last login cleared,
 *                             is_active=false, account_deleted_at set. The id stays (history FKs are RESTRICT).
 * user_roles                  RETAINED (the account stays classified as trainee/coach; no personal data).
 * personal_access_tokens      DELETED (all Sanctum tokens).      sessions: DELETED (database driver).
 * password_reset_tokens       DELETED (rows of the old email).
 * trainee_profiles            DELETED (DOB, sex, height, weight are personal; every column is personal).
 * coach_profiles              KEPT but de-identified: display_name "Deleted coach", bio null, is_active=false.
 * body_measurements           DELETED (force, soft-deleted rows included).
 * cardio_sessions             DELETED (force).
 * workout_sets / personal_records / schedule_entries   DELETED.
 * workout_sessions            DELETED (force) EXCEPT sessions referenced by workout_set_revisions: those are KEPT as
 *                             scrubbed stubs (notes, program name snapshot, client id nulled; sets deleted) because the
 *                             revisions journal is append-only on PostgreSQL (trigger forbids DELETE/UPDATE) and
 *                             revisions.workout_session_id is RESTRICT. NEEDS OWNER DECISION: a migration relaxing the
 *                             trigger for erasure would let these be deleted too.
 * workout_set_revisions       RETAINED (immutable journal; holds set metrics and the optional reason text).
 * workout_assignments         DELETED where trainee_id is the user, EXCEPT those still referenced by a kept session stub.
 *                             Assignments of OTHER trainees authored (assigned_by) by this user are RETAINED.
 * workout_programs            Trainee-owned programs (trainee_owner_id) + days/exercises/cardio items DELETED (a program still
 *                             referenced by a kept assignment keeps a stub row: name "Deleted program", no days).
 *                             Coach-authored programs are RETAINED (trainees depend on them), also for a deleted coach.
 * user_achievements, food_log_entries, nutrition_meal_logs, water_entries   DELETED (force, soft-deleted rows included;
 *                             food entries first, then meal logs, before the plan/meal rows the logs reference).
 * nutrition_plans/days/meals/items  Every plan whose trainee_id is the user DELETED (force, bottom-up): they are health data of
 *                             that trainee even when a coach wrote them. Plans a deleted coach authored for OTHER trainees
 *                             are RETAINED (coach_id points to the de-identified coach).
 * ai_conversations / ai_messages / ai_plan_requests / ai_plan_adoptions   DELETED (force). Programs/plans the user adopted from
 *                             AI are their own copies and follow the program/plan rules above.
 * exercise_requests           DELETED where requested_by is the user (an approved public exercise stays in the library).
 * exercises                   Private custom exercises (is_public=false, created_by user) DELETED (+ category links) unless a
 *                             retained row still references them (then renamed "Deleted exercise", content cleared, archived,
 *                             created_by nulled). Public library exercises are RETAINED.
 * payments, receipts, receipt_lines, receipt_voids, subscriptions, relationship_services (entitlements), discounts,
 * activation_codes / activation_code_items / activation_code_batches, activation_requests, coach_plan_prices,
 * coach_trainee_relationships (history; pending ones are cancelled), audit_logs, foods/aliases/knowledge authorship,
 * exercises.content_reviewed_by           RETAINED, linked to the de-identified user. Payment evidence files are RETAINED
 *                             (owner decision D-R3 pending).
 *
 * KNOWINGLY RETAINED PII (not scrubbed; financial retention is an owner decision, D-R11). After deletion the following
 * still hold personal data of the de-identified user:
 *   receipts.customer_name / receipts.customer_email (immutable receipt snapshot of the name and email at issue time),
 *   payments.payer_identifier (payer phone/wallet number), payments.evidence_path (+ the evidence file itself),
 *   workout_set_revisions.reason (optional free text, immutable journal).
 * tests/Feature/AccountDeletionTest asserts exactly this list; adding or removing a retained PII column must change
 * both the test and docs/legal/DATA_RETENTION_DECISIONS.md.
 *
 * Sessions: browser sessions are revoked only with SESSION_DRIVER=database. Production must use the database driver;
 * with any other driver an existing browser session still dies on its next request because the `active` middleware
 * rejects the now-inactive account, and Sanctum tokens are always deleted.
 */
class AccountDeletionService
{
    public const ORIGIN_SELF_APP = 'self_app';

    public const ORIGIN_SELF_WEB = 'self_web';

    public const ORIGIN_ADMIN = 'admin';

    public function __construct(private readonly AuditLogger $audit) {}

    public function delete(User $user, string $origin, ?User $actor = null, ?string $reason = null): void
    {
        if (! in_array($origin, [self::ORIGIN_SELF_APP, self::ORIGIN_SELF_WEB, self::ORIGIN_ADMIN], true)) {
            throw new InvalidArgumentException('Unknown account deletion origin.');
        }

        if ($origin === self::ORIGIN_ADMIN && $actor === null) {
            throw new InvalidArgumentException('An administrator actor is required for admin deletion.');
        }

        DB::transaction(function () use ($user, $origin, $actor, $reason): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $locked->load('roles');

            if ($locked->isSuperAdmin()) {
                throw new ApiException(403, __('Super admin accounts cannot be deleted.'), 'account_deletion_forbidden');
            }

            if ($locked->account_deleted_at !== null) {
                throw new ApiException(409, __('This account has already been deleted.'), 'account_already_deleted');
            }

            $id = $locked->id;

            $hasActiveLink = DB::table('coach_trainee_relationships')
                ->where('status', RelationshipStatus::ACTIVE->value)
                ->whereNull('ended_at')
                ->where(fn (Builder $q) => $q->where('trainee_id', $id)->orWhere('coach_id', $id))
                ->exists();

            if ($hasActiveLink) {
                throw new ApiException(409, __('An active coaching relationship must be ended by an administrator before the account can be deleted.'), 'account_deletion_blocked_relationship');
            }

            // A manual payment awaiting review, or an online checkout still open (it could be paid after deletion).
            if (DB::table('payments')->where('user_id', $id)->whereIn('status', [PaymentStatus::SUBMITTED->value, PaymentStatus::PENDING->value])->exists()) {
                throw new ApiException(409, __('A payment awaiting review or completion must be resolved before the account can be deleted.'), 'account_deletion_blocked_pending_payment');
            }

            $this->releaseVoucherReservations($id);

            $oldEmail = (string) $locked->email;
            $auditActor = $actor ?? $locked;

            $cancelledRelationshipIds = $this->cancelPendingRelationships($id);
            $this->eraseAiData($id);
            $this->eraseTrainingData($id);
            $this->eraseNutritionData($id);
            $this->eraseMiscPersonalData($id);
            $this->eraseProfiles($id);
            $this->deidentify($id, $oldEmail);

            $this->audit->log($auditActor, AuditAction::ACCOUNT_DELETED->value, $locked, [
                'origin' => $origin,
                'actor_user_id' => $auditActor->id,
                'reason' => $reason === null ? null : Str::limit(trim($reason), 500, ''),
                'cancelled_pending_relationship_ids' => $cancelledRelationshipIds,
            ]);
        });
    }

    /**
     * Defensive: a reserved voucher slot only exists for a pending checkout (which blocks deletion above), but a stray
     * reservation must never keep a slot of someone else's voucher locked forever.
     */
    private function releaseVoucherReservations(int $id): void
    {
        $voucherIds = DB::table('discount_voucher_redemptions')->where('user_id', $id)->where('status', 'reserved')->pluck('voucher_id');

        foreach ($voucherIds as $voucherId) {
            DB::table('discount_vouchers')->where('id', $voucherId)->where('redeemed_count', '>', 0)->decrement('redeemed_count');
        }

        DB::table('discount_voucher_redemptions')->where('user_id', $id)->where('status', 'reserved')
            ->update(['status' => 'released', 'released_at' => now(), 'updated_at' => now()]);
    }

    /**
     * A pending request is not an active link; it is cancelled so it can never be approved for a deleted account.
     *
     * @return list<int> ids of the cancelled relationships (recorded in the audit entry)
     */
    private function cancelPendingRelationships(int $id): array
    {
        $ids = [];

        // One UPDATE per side: an OR across both columns trips a SQLite planner error with the partial pending indexes.
        foreach (['trainee_id', 'coach_id'] as $column) {
            // Lock the rows read, then update exactly those ids, so the audit list always equals the cancelled set.
            $sideIds = DB::table('coach_trainee_relationships')
                ->where('status', RelationshipStatus::PENDING->value)
                ->where($column, $id)
                ->lockForUpdate()
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();

            if ($sideIds !== []) {
                DB::table('coach_trainee_relationships')
                    ->whereIn('id', $sideIds)
                    ->where('status', RelationshipStatus::PENDING->value)
                    ->update(['status' => RelationshipStatus::CANCELLED->value, 'ended_at' => now(), 'updated_at' => now()]);
            }

            $ids = [...$ids, ...$sideIds];
        }

        sort($ids);

        return $ids;
    }

    private function eraseAiData(int $id): void
    {
        $conversations = fn (Builder $q) => $q->select('id')->from('ai_conversations')->where('user_id', $id);

        DB::table('ai_plan_adoptions')->where('user_id', $id)->delete();
        DB::table('ai_plan_requests')->where('user_id', $id)->delete();
        DB::table('ai_messages')->whereIn('ai_conversation_id', $conversations)->delete();
        DB::table('ai_conversations')->where('user_id', $id)->delete();
    }

    private function eraseTrainingData(int $id): void
    {
        $sessions = fn (Builder $q) => $q->select('id')->from('workout_sessions')->where('trainee_id', $id);
        // Sessions pinned by the append-only revisions journal (see class docblock) cannot be deleted.
        $pinned = fn (Builder $q) => $q->select('workout_session_id')->from('workout_set_revisions')->where('trainee_id', $id);

        DB::table('cardio_sessions')->where('trainee_id', $id)->delete();
        DB::table('schedule_entries')->where('trainee_id', $id)->delete();
        DB::table('personal_records')->where('trainee_id', $id)->delete();
        DB::table('workout_sets')->where(fn (Builder $q) => $q->where('trainee_id', $id)->orWhereIn('workout_session_id', $sessions))->delete();

        DB::table('workout_sessions')->where('trainee_id', $id)->whereNotIn('id', $pinned)->delete();
        DB::table('workout_sessions')->where('trainee_id', $id)->update(['notes' => null, 'program_name_snapshot' => null, 'client_session_id' => null]);

        $keptAssignments = fn (Builder $q) => $q->select('workout_assignment_id')->from('workout_sessions')->where('trainee_id', $id);
        DB::table('workout_assignments')->where('trainee_id', $id)->whereNotIn('id', $keptAssignments)->delete();

        $ownPrograms = fn (Builder $q) => $q->select('id')->from('workout_programs')->where('trainee_owner_id', $id);
        $ownDays = fn (Builder $q) => $q->select('id')->from('workout_program_days')->whereIn('workout_program_id', $ownPrograms);
        DB::table('workout_day_cardio_items')->whereIn('workout_program_day_id', $ownDays)->delete();
        DB::table('workout_day_exercises')->whereIn('workout_program_day_id', $ownDays)->delete();
        DB::table('workout_program_days')->whereIn('workout_program_id', $ownPrograms)->delete();

        $usedPrograms = fn (Builder $q) => $q->select('workout_program_id')->from('workout_assignments');
        DB::table('workout_programs')->where('trainee_owner_id', $id)->whereNotIn('id', $usedPrograms)->delete();
        DB::table('workout_programs')->where('trainee_owner_id', $id)->update(['name' => 'Deleted program', 'description' => null, 'is_active' => false, 'updated_at' => now()]);

        DB::table('body_measurements')->where('trainee_id', $id)->delete();
        DB::table('user_achievements')->where('user_id', $id)->delete();
    }

    private function eraseNutritionData(int $id): void
    {
        $plans = fn (Builder $q) => $q->select('id')->from('nutrition_plans')->where('trainee_id', $id);
        $days = fn (Builder $q) => $q->select('id')->from('nutrition_plan_days')->whereIn('nutrition_plan_id', $plans);
        $meals = fn (Builder $q) => $q->select('id')->from('nutrition_meals')->whereIn('nutrition_plan_day_id', $days);

        // Order matters (restrictive FKs): food entries -> meal logs (entries point to logs) -> items/meals/plans (logs point to meals/plans).
        // Meal logs only ever reference meals of the logging trainee own plans (ActivePlanResolver), so no other user's log blocks this.
        DB::table('food_log_entries')->where('user_id', $id)->delete();
        DB::table('nutrition_meal_logs')->where('user_id', $id)->delete();
        DB::table('water_entries')->where('user_id', $id)->delete();

        DB::table('nutrition_items')->whereIn('nutrition_meal_id', $meals)->delete();
        DB::table('nutrition_meals')->whereIn('nutrition_plan_day_id', $days)->delete();
        DB::table('nutrition_plan_days')->whereIn('nutrition_plan_id', $plans)->delete();
        DB::table('nutrition_plans')->where('trainee_id', $id)->delete();
    }

    private function eraseMiscPersonalData(int $id): void
    {
        DB::table('exercise_requests')->where('requested_by', $id)->delete();

        $private = fn () => DB::table('exercises')->where('created_by', $id)->where('is_public', false);

        // Ids of private exercises still referenced by a RETAINED row (restrictive foreign keys).
        $referenced = DB::table('workout_day_exercises')->select('exercise_id')
            ->union(DB::table('workout_sets')->select('exercise_id'))
            ->union(DB::table('personal_records')->select('exercise_id'))
            ->union(DB::table('workout_set_revisions')->select('exercise_id'))
            ->union(DB::table('exercise_requests')->select('approved_exercise_id')->whereNotNull('approved_exercise_id'))
            ->pluck('exercise_id')->all();

        $unused = $private()->whereNotIn('id', $referenced)->pluck('id')->all();

        if ($unused !== []) {
            DB::table('exercise_category_exercise')->whereIn('exercise_id', $unused)->delete();
            DB::table('exercises')->whereIn('id', $unused)->delete();
        }

        $private()->update([
            'name' => 'Deleted exercise', 'instructions' => null, 'description' => null, 'image_path' => null,
            'image_credit' => null, 'video_url' => null, 'archived_at' => now(), 'created_by' => null, 'updated_at' => now(),
        ]);
    }

    private function eraseProfiles(int $id): void
    {
        DB::table('trainee_profiles')->where('user_id', $id)->delete();
        DB::table('coach_profiles')->where('user_id', $id)->update(['display_name' => 'Deleted coach', 'bio' => null, 'is_active' => false, 'updated_at' => now()]);
    }

    private function deidentify(int $id, string $oldEmail): void
    {
        DB::table('users')->where('id', $id)->update([
            'name' => 'Deleted user',
            'email' => 'deleted-'.$id.'-'.strtolower(Str::random(16)).'@deleted.invalid',
            'password' => Hash::make(Str::random(64)),
            'remember_token' => null,
            'email_verified_at' => null,
            'is_active' => false,
            'last_login_at' => null,
            'account_deleted_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [strtolower($oldEmail)])->delete();
        DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->where('tokenable_id', $id)->delete();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $id)
                ->delete();
        }
    }
}
