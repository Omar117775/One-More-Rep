<?php

namespace App\Services\Nutrition\Food;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\EntryConfidence;
use App\Enums\Enums\EntrySource;
use App\Enums\Enums\FoodDataQuality;
use App\Enums\Enums\FoodKind;
use App\Enums\Enums\MealType;
use App\Models\Food;
use App\Models\FoodLogEntry;
use App\Models\FoodPortion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The trainee food log. Every number is computed by the NutritionEngine from the food (at creation) or from the
 * entry per-100 g snapshot (at edit), never from the client and never from the live foods table after creation.
 * All lookups are scoped to the authenticated user; another user entry is a 404.
 */
class FoodLogService
{
    public const MAX_ENTRIES_PER_DAY = 200;

    private const WINDOW_PAST_DAYS = 365;

    private const MAX_GRAMS = 20000;

    public function __construct(
        private readonly NutritionEngine $engine,
        private readonly AuditLogger $audit,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /** Today in the trainee timezone, as Y-m-d. */
    public function today(User $user): string
    {
        return CarbonImmutable::now($this->subscriptions->timezoneFor($user))->toDateString();
    }

    /** @return Collection<int, FoodLogEntry> */
    public function entriesOn(User $user, string $date): Collection
    {
        return FoodLogEntry::query()->where('user_id', $user->id)->whereDate('logged_on', $date)->orderBy('id')->get();
    }

    /** @return array<string, mixed> engine totals of the entries (six nutrients plus `unknown`) */
    public function totals(iterable $entries): array
    {
        $sets = [];
        foreach ($entries as $entry) {
            $sets[] = $entry->nutrients();
        }

        return $this->engine->sum($sets);
    }

    /**
     * @param  array<string, mixed>  $data  validated StoreFoodLogEntryRequest payload
     * @return array{0: FoodLogEntry, 1: bool} the entry and whether it was newly created (false = idempotent replay)
     */
    public function create(User $user, array $data, EntrySource $source = EntrySource::MANUAL, ?int $mealLogId = null): array
    {
        $clientId = isset($data['client_entry_id']) ? strtolower((string) $data['client_entry_id']) : null;

        if ($clientId !== null && ($existing = $this->findByClientId($user, $clientId))) {
            return [$existing, false];
        }

        try {
            return [$this->createEntry($user, $data, $clientId, $source, $mealLogId), true];
        } catch (UniqueConstraintViolationException $e) {
            if ($clientId !== null && ($existing = $this->findByClientId($user, $clientId))) {
                return [$existing, false];
            }

            throw $e;
        }
    }

    /** @param  array<string, mixed>  $data */
    private function createEntry(User $user, array $data, ?string $clientId, EntrySource $source, ?int $mealLogId = null): FoodLogEntry
    {
        return DB::transaction(function () use ($user, $data, $clientId, $source, $mealLogId) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            // A concurrent retry that committed while we waited for the lock.
            if ($clientId !== null && ($existing = $this->findByClientId($user, $clientId))) {
                return $existing;
            }

            $food = Food::query()->where('is_active', true)->find((int) $data['food_id']);
            if ($food === null) {
                throw ValidationException::withMessages(['food_id' => __('The selected food is not available.')]);
            }

            $date = $this->assertDate($user, $data['date'] ?? $this->today($user));
            $this->assertDayCapacity($user, $date);

            $portion = null;
            if (isset($data['portion_id'])) {
                $portion = FoodPortion::query()->where('food_id', $food->id)->find((int) $data['portion_id']);
                if ($portion === null) {
                    throw ValidationException::withMessages(['portion_id' => __('The selected portion does not belong to this food.')]);
                }
                $quantity = (float) $data['count'];
                $grams = $this->engine->gramsForPortion($portion->grams, $quantity);
            } else {
                $quantity = $grams = (float) $data['grams'];
            }
            $this->assertGrams($grams, isset($data['portion_id']) ? 'count' : 'grams');

            $per100 = $food->per100g();
            $nutrients = $this->engine->forGrams($per100, $grams);

            $entry = new FoodLogEntry;
            $entry->forceFill([
                'user_id' => $user->id,
                'logged_on' => $date,
                'meal' => MealType::from($data['meal']),
                'food_id' => $food->id,
                'food_name_snapshot' => $food->name_en,
                'quantity' => $quantity,
                'unit' => $portion ? 'portion' : 'g',
                'portion_id' => $portion?->id,
                'portion_name_snapshot' => $portion?->name_en,
                'grams' => $grams,
                ...$nutrients,
                'per100_snapshot' => $per100,
                'data_quality' => $food->data_quality,
                // Entries come from the structured database only. "estimate" foods, and "calculated" foods that are not our own
                // recipes (USDA FNDDS survey dishes: a typical recipe, not the user's), are medium confidence.
                'confidence' => $this->confidenceFor($food),
                'source' => $source,
                'client_entry_id' => $clientId,
                'nutrition_meal_log_id' => $mealLogId,
            ])->save();

            $this->audit->log($user, AuditAction::FOOD_LOG_CREATED->value, $entry, ['food_id' => $food->id, 'meal' => $data['meal']]);

            return $entry;
        });
    }

    /** @param  array<string, mixed>  $data  validated UpdateFoodLogEntryRequest payload */
    public function update(User $user, int $id, array $data): FoodLogEntry
    {
        return DB::transaction(function () use ($user, $id, $data) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $entry = FoodLogEntry::query()->where('user_id', $user->id)->lockForUpdate()->findOrFail($id);

            if (isset($data['meal'])) {
                $entry->meal = MealType::from($data['meal']);
            }
            if (isset($data['date'])) {
                $date = $this->assertDate($user, $data['date']);
                if ($date !== $entry->logged_on->toDateString()) {
                    $this->assertDayCapacity($user, $date);
                }
                $entry->logged_on = $date;
            }

            $grams = null;
            if (isset($data['grams'])) {
                $quantity = $grams = (float) $data['grams'];
                $entry->forceFill(['unit' => 'g', 'portion_id' => null, 'portion_name_snapshot' => null]);
            } elseif (isset($data['portion_id'])) {
                $portion = FoodPortion::query()->where('food_id', $entry->food_id)->find((int) $data['portion_id']);
                if ($portion === null) {
                    throw ValidationException::withMessages(['portion_id' => __('The selected portion does not belong to this food.')]);
                }
                $quantity = (float) $data['count'];
                $grams = $this->engine->gramsForPortion($portion->grams, $quantity);
                $entry->forceFill(['unit' => 'portion', 'portion_id' => $portion->id, 'portion_name_snapshot' => $portion->name_en]);
            } elseif (isset($data['count'])) {
                if ($entry->unit !== 'portion') {
                    throw ValidationException::withMessages(['count' => __('Only an entry logged by portion has a count. Send grams instead.')]);
                }
                $quantity = (float) $data['count'];
                $grams = $this->engine->gramsForPortion($entry->grams / $entry->quantity, $quantity);
            }

            if ($grams !== null) {
                $this->assertGrams($grams, isset($data['grams']) ? 'grams' : 'count');
                $entry->forceFill([
                    'quantity' => $quantity,
                    'grams' => $grams,
                    ...$this->engine->forGrams($entry->per100_snapshot, $grams),
                ]);
            }

            if ($entry->isDirty()) {
                $entry->save();
                $this->audit->log($user, AuditAction::FOOD_LOG_UPDATED->value, $entry, ['fields' => array_values(array_diff(array_keys($entry->getChanges()), ['updated_at']))]);
            }

            return $entry;
        });
    }

    public function delete(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id) {
            $entry = FoodLogEntry::query()->where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
            $entry->delete();
            $this->audit->log($user, AuditAction::FOOD_LOG_DELETED->value, $entry, []);
        });
    }

    public function find(User $user, int $id): FoodLogEntry
    {
        return FoodLogEntry::query()->where('user_id', $user->id)->findOrFail($id);
    }

    private function findByClientId(User $user, string $clientId): ?FoodLogEntry
    {
        return FoodLogEntry::query()->where('user_id', $user->id)->where('client_entry_id', $clientId)->first();
    }

    /** Dates are bounded to [today - 365 days, today + 1 day] in the trainee timezone. */
    public function assertDate(User $user, string $date): string
    {
        $tz = $this->subscriptions->timezoneFor($user);
        $today = CarbonImmutable::now($tz)->startOfDay();
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date, $tz)->startOfDay();

        if ($day->lt($today->subDays(self::WINDOW_PAST_DAYS)) || $day->gt($today->addDay())) {
            throw ValidationException::withMessages(['date' => __('The date must be within the last year and no later than tomorrow.')]);
        }

        return $day->toDateString();
    }

    private function assertDayCapacity(User $user, string $date): void
    {
        if (FoodLogEntry::query()->where('user_id', $user->id)->whereDate('logged_on', $date)->count() >= self::MAX_ENTRIES_PER_DAY) {
            throw ValidationException::withMessages(['date' => __('This day already has the maximum number of entries (:max).', ['max' => self::MAX_ENTRIES_PER_DAY])]);
        }
    }

    private function assertGrams(float $grams, string $field): void
    {
        if ($grams > self::MAX_GRAMS) {
            throw ValidationException::withMessages([$field => __('The amount exceeds the maximum of :max g per entry.', ['max' => self::MAX_GRAMS])]);
        }
    }

    private function confidenceFor(Food $food): EntryConfidence
    {
        return match (true) {
            $food->data_quality === FoodDataQuality::ESTIMATE => EntryConfidence::MEDIUM,
            $food->data_quality === FoodDataQuality::CALCULATED && $food->kind !== FoodKind::RECIPE => EntryConfidence::MEDIUM,
            default => EntryConfidence::HIGH,
        };
    }
}
