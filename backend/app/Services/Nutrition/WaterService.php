<?php

namespace App\Services\Nutrition;

use App\Http\Resources\WaterEntryResource;
use App\Models\TraineeProfile;
use App\Models\User;
use App\Models\WaterEntry;
use App\Services\Nutrition\Food\FoodLogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Trainee water tracking. Totals and the goal are computed here; every lookup is scoped to the user (others are 404). */
class WaterService
{
    public function __construct(private readonly FoodLogService $log) {}

    public function goalFor(User $user): int
    {
        $goal = TraineeProfile::query()->where('user_id', $user->id)->value('water_goal_ml');

        return $goal !== null ? (int) $goal : (int) config('nutrition.water.default_goal_ml');
    }

    /** @return array<string, mixed> */
    public function day(User $user, string $date): array
    {
        $entries = WaterEntry::query()->where('user_id', $user->id)->whereDate('logged_on', $date)->orderBy('id')->get();
        $total = (int) $entries->sum('amount_ml');
        $goal = $this->goalFor($user);

        return [
            'goal_ml' => $goal,
            'total_ml' => $total,
            'remaining_ml' => max(0, $goal - $total),
            'reached' => $total >= $goal,
            'entries' => WaterEntryResource::collection($entries)->resolve(),
        ];
    }

    /** @return array{0: WaterEntry, 1: bool} the entry and whether it was newly created (false = idempotent replay) */
    public function add(User $user, int $amountMl, ?string $date, ?string $clientId): array
    {
        $clientId = $clientId !== null ? strtolower($clientId) : null;

        try {
            return DB::transaction(function () use ($user, $amountMl, $date, $clientId) {
                User::query()->whereKey($user->id)->lockForUpdate()->first();

                if ($clientId !== null && ($existing = $this->byClientId($user, $clientId))) {
                    return [$this->assertSameRequest($existing, $amountMl, $date), false];
                }

                $date = $this->log->assertDate($user, $date ?? $this->log->today($user));
                $total = (int) WaterEntry::query()->where('user_id', $user->id)->whereDate('logged_on', $date)->sum('amount_ml');
                $max = (int) config('nutrition.water.max_day_ml');
                if ($total + $amountMl > $max) {
                    throw ValidationException::withMessages(['amount_ml' => __('The daily water total cannot exceed :max ml.', ['max' => $max])]);
                }

                $entry = new WaterEntry;
                $entry->forceFill(['user_id' => $user->id, 'logged_on' => $date, 'amount_ml' => $amountMl, 'client_entry_id' => $clientId])->save();

                return [$entry, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($clientId !== null && ($existing = $this->byClientId($user, $clientId))) {
                return [$this->assertSameRequest($existing, $amountMl, $date), false];
            }

            throw $e;
        }
    }

    public function delete(User $user, int $id): void
    {
        WaterEntry::query()->where('user_id', $user->id)->findOrFail($id)->delete();
    }

    public function setGoal(User $user, int $goalMl): int
    {
        $updated = TraineeProfile::query()->where('user_id', $user->id)->update(['water_goal_ml' => $goalMl]);
        if ($updated === 0) {
            $profile = new TraineeProfile;
            $profile->forceFill(['user_id' => $user->id, 'water_goal_ml' => $goalMl])->save();
        }

        return $goalMl;
    }

    /** A replayed client_entry_id must carry the same amount (and date when given), else 422. */
    private function assertSameRequest(WaterEntry $existing, int $amountMl, ?string $date): WaterEntry
    {
        if ($existing->amount_ml !== $amountMl || ($date !== null && $existing->logged_on->toDateString() !== $date)) {
            throw ValidationException::withMessages(['client_entry_id' => __('This client_entry_id was already used for a different request.')]);
        }

        return $existing;
    }

    private function byClientId(User $user, string $clientId): ?WaterEntry
    {
        return WaterEntry::query()->where('user_id', $user->id)->where('client_entry_id', $clientId)->first();
    }
}
