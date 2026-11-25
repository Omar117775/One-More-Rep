<?php

namespace App\Services\AI\FoodParse;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\EntrySource;
use App\Exceptions\ApiException;
use App\Models\FoodLogEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Nutrition\Food\FoodLogService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The only way an AI parse reaches the food log. The client may only pick lines of the stored parse and confirm the
 * food and amount; the entry is created by the normal FoodLogService path (server-side nutrients, snapshots, bounds)
 * with source `ai_parsed`. One transaction, idempotent per client_entry_id, and a line of a parse is saved at most once.
 */
class FoodParseConfirmService
{
    public function __construct(
        private readonly FoodLogService $log,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated ConfirmFoodParseRequest payload
     * @return array{entries: list<FoodLogEntry>, created: bool, date: string}
     */
    public function confirm(User $user, array $data): array
    {
        $key = FoodParseService::cacheKey((string) $data['parse_id']);
        $this->load($user, $key);

        try {
            return Cache::lock('food_parse_confirm:'.$data['parse_id'], 30)->block(5, fn () => $this->confirmLocked($user, $key, $data));
        } catch (LockTimeoutException) {
            throw new ApiException(409, __('This meal is already being saved. Please try again.'), 'conflict');
        }
    }

    /** @return array<string, mixed> the stored parse of this user; anything else is a 404 */
    private function load(User $user, string $key): array
    {
        $parse = Cache::get($key);
        if (! is_array($parse) || ($parse['user_id'] ?? null) !== $user->id) {
            throw new NotFoundHttpException;
        }

        return $parse;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{entries: list<FoodLogEntry>, created: bool, date: string}
     */
    private function confirmLocked(User $user, string $key, array $data): array
    {
        $parse = $this->load($user, $key);
        $meal = $data['meal'] ?? $parse['meal'] ?? null;
        if ($meal === null) {
            throw ValidationException::withMessages(['meal' => __('Choose a meal.')]);
        }
        $date = $data['date'] ?? $parse['date'] ?? $this->log->today($user);
        $this->log->assertDate($user, $date);

        $lineIds = [];
        $clientIds = [];
        foreach ($data['items'] as $index => $item) {
            if (! isset($parse['lines'][$item['line_id']])) {
                throw ValidationException::withMessages(["items.{$index}.line_id" => __('This line is not part of the parse.')]);
            }
            if (isset($lineIds[$item['line_id']])) {
                throw ValidationException::withMessages(["items.{$index}.line_id" => __('Each line can be confirmed once.')]);
            }
            $id = strtolower((string) $item['client_entry_id']);
            if (isset($clientIds[$id])) {
                throw ValidationException::withMessages(["items.{$index}.client_entry_id" => __('Each item needs its own client_entry_id.')]);
            }
            $lineIds[$item['line_id']] = $clientIds[$id] = true;
        }

        $confirmed = (array) ($parse['confirmed'] ?? []);

        [$entries, $newLines] = DB::transaction(function () use ($user, $data, $parse, $meal, $date, $confirmed) {
            $entries = [];
            $new = [];
            $corrected = 0;

            foreach ($data['items'] as $index => $item) {
                $lineId = $item['line_id'];
                $clientId = strtolower((string) $item['client_entry_id']);

                // A line already saved under another client_entry_id (same parse confirmed twice) is never duplicated.
                if (isset($confirmed[$lineId]) && ! FoodLogEntry::query()->where('user_id', $user->id)->where('client_entry_id', $clientId)->exists()) {
                    $existing = FoodLogEntry::query()->where('user_id', $user->id)->find($confirmed[$lineId]);
                    if ($existing !== null) {
                        $entries[] = $existing;
                    }

                    continue;
                }

                $payload = ['food_id' => $item['food_id'], 'meal' => $meal, 'date' => $date, 'client_entry_id' => $clientId]
                    + (isset($item['portion_id']) ? ['portion_id' => $item['portion_id'], 'count' => $item['count']] : ['grams' => $item['grams']]);

                try {
                    [$entry, $created] = $this->log->create($user, $payload, EntrySource::AI_PARSED);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($messages, $field) => ["items.{$index}.{$field}" => $messages])->all());
                }

                $entries[] = $entry;
                $new[$lineId] = $entry->id;
                if ($created && ! in_array((int) $item['food_id'], (array) $parse['lines'][$lineId]['allowed'], true)) {
                    $corrected++;
                }
            }

            $createdEntries = array_filter($entries, fn (FoodLogEntry $e) => $e->wasRecentlyCreated);
            if ($createdEntries !== []) {
                $this->audit->log($user, AuditAction::FOOD_LOG_AI_CONFIRMED->value, array_values($createdEntries)[0], [
                    'lines' => count($createdEntries),
                    'corrected_lines' => $corrected,
                ]);
            }

            return [$entries, $new];
        });

        if ($newLines !== []) {
            $parse['confirmed'] = $newLines + $confirmed;
            // Written while the confirm lock is still held. If the cache write fails the lines stay protected by their
            // client_entry_id (an unchanged retry replays); only a crash between commit and this write could allow one
            // line to be saved again under a NEW client_entry_id (documented residual risk, AI_FOOD_PARSING.md).
            if (! Cache::put($key, $parse, now()->addMinutes((int) config('ai.food_parse.ttl_minutes', 30)))) {
                Log::warning('Food parse confirm marker not stored.', ['parse_id' => (string) $data['parse_id'], 'user_id' => $user->id]);
            }
        }

        return [
            'entries' => $entries,
            'created' => array_filter($entries, fn (FoodLogEntry $e) => $e->wasRecentlyCreated) !== [],
            'date' => $date,
        ];
    }
}
