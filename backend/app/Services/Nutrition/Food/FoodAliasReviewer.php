<?php

namespace App\Services\Nutrition\Food;

use App\Enums\Enums\AliasLocale;
use App\Enums\Enums\AliasSource;
use App\Enums\Enums\AliasStatus;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\User;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Applies a recorded review (UTF-8 CSV `alias,locale,decision,reason`; `#` lines are comments) to CURATED-LIST aliases.
 *
 * - approve: every matching alias that is still pending is approved through FoodService::approveAlias (so the audit
 *   entry `food.alias_approved` carries the reviewer), and " | Review: <reason>" is appended to its source_note.
 * - pending: the alias stays pending; the reason is appended to its source_note so admins see why.
 * Aliases are matched by normalized text + locale on live foods. Rejected aliases and admin-created aliases are never
 * touched. Idempotent: an approved alias is counted as already approved, and the same review note is never appended twice.
 * The reviewer must be an active super admin. Dry run unless $apply.
 */
class FoodAliasReviewer
{
    private const MAX_FILE_BYTES = 1_000_000;

    private const MAX_NOTE = 500;

    private const HEADER = ['alias', 'locale', 'decision', 'reason'];

    public function __construct(private readonly FoodService $foods) {}

    /**
     * @return array{rows: int, invalid: int, approved: int, would_approve: int, already_approved: int, left_pending: int, rejected_untouched: int, not_found: int, notes_updated: int, problems: list<string>, not_found_rows: list<string>}
     */
    public function run(string $path, User $reviewer, bool $apply): array
    {
        if (! $reviewer->is_active || ! $reviewer->isSuperAdmin()) {
            throw new InvalidArgumentException('The reviewer must be an active super admin.');
        }
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException('The review file does not exist or is not readable.');
        }
        if (filesize($path) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('The review file is larger than 1 MB.');
        }
        $contents = (string) file_get_contents($path);
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        if (! mb_check_encoding($contents, 'UTF-8')) {
            throw new InvalidArgumentException('The review file must be UTF-8.');
        }

        $stats = ['rows' => 0, 'invalid' => 0, 'approved' => 0, 'would_approve' => 0, 'already_approved' => 0, 'left_pending' => 0, 'rejected_untouched' => 0, 'not_found' => 0, 'notes_updated' => 0, 'problems' => [], 'not_found_rows' => []];

        foreach ($this->parse($contents, $stats) as $row) {
            $aliases = $this->matching($row['normalized'], $row['locale']);
            if ($aliases === []) {
                $stats['not_found']++;
                $stats['not_found_rows'][] = "Line {$row['line']}: {$row['alias']} ({$row['locale']})";

                continue;
            }
            foreach ($aliases as [$alias, $food]) {
                $this->review($alias, $food, $row, $reviewer, $apply, $stats);
            }
        }

        return $stats;
    }

    /**
     * @param  array{line: int, alias: string, decision: string, reason: string}  $row
     * @param  array<string, mixed>  $stats
     */
    private function review(FoodAlias $alias, Food $food, array $row, User $reviewer, bool $apply, array &$stats): void
    {
        if ($alias->status === AliasStatus::REJECTED) {
            $stats['rejected_untouched']++;

            return;
        }

        if ($row['decision'] === 'approve') {
            if ($alias->status === AliasStatus::APPROVED) {
                $stats['already_approved']++;

                return;
            }
            if (! $apply) {
                $stats['would_approve']++;

                return;
            }
            DB::transaction(function () use ($alias, $food, $row, $reviewer, &$stats) {
                $this->foods->approveAlias($reviewer, $food, $alias);
                $this->appendNote($alias, $row['reason'], $stats);
            });
            $stats['approved']++;

            return;
        }

        // decision = pending: only a still-pending alias is annotated; an approved one is left as it is.
        if ($alias->status === AliasStatus::APPROVED) {
            $stats['already_approved']++;

            return;
        }
        $stats['left_pending']++;
        if ($apply) {
            $this->appendNote($alias, $row['reason'], $stats);
        }
    }

    /** @param  array<string, mixed>  $stats */
    private function appendNote(FoodAlias $alias, string $reason, array &$stats): void
    {
        $fresh = FoodAlias::query()->findOrFail($alias->id);
        $suffix = ' | Review: '.$reason;
        $current = (string) $fresh->source_note;
        if (str_contains($current, $suffix)) {
            return;
        }
        $note = mb_substr($current.$suffix, 0, self::MAX_NOTE);
        if ($note === $current) {
            return;
        }
        $fresh->forceFill(['source_note' => $note])->save();
        $stats['notes_updated']++;
    }

    /**
     * Curated-list aliases (any status) on live foods with this normalized text and locale.
     *
     * @return list<array{0: FoodAlias, 1: Food}>
     */
    private function matching(string $normalized, string $locale): array
    {
        $out = [];
        $aliases = FoodAlias::query()->where('source', AliasSource::CURATED_LIST->value)
            ->where('alias_normalized', $normalized)->where('locale', $locale)->orderBy('id')->get();
        foreach ($aliases as $alias) {
            $food = Food::query()->find($alias->food_id); // soft-deleted foods are excluded
            if ($food !== null) {
                $out[] = [$alias, $food];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return list<array{line: int, alias: string, normalized: string, locale: string, decision: string, reason: string}>
     */
    private function parse(string $contents, array &$stats): array
    {
        $out = [];
        $headerSeen = false;

        foreach (preg_split('/\r\n|\n|\r/', $contents) ?: [] as $index => $line) {
            $number = $index + 1;
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            $cells = array_map(fn ($c) => trim((string) $c), str_getcsv($line, ',', '"', ''));

            if (! $headerSeen) {
                if (array_map('strtolower', $cells) !== self::HEADER) {
                    throw new InvalidArgumentException('The first line must be the header: '.implode(',', self::HEADER));
                }
                $headerSeen = true;

                continue;
            }

            $stats['rows']++;
            if (count($cells) !== 4) {
                $this->invalid($stats, $number, 'expected 4 columns (alias,locale,decision,reason)');

                continue;
            }
            [$alias, $locale, $decision, $reason] = $cells;
            $decision = strtolower($decision);

            if ($alias === '' || mb_strlen($alias) > 200 || ($normalized = FoodTextNormalizer::normalize($alias)) === '') {
                $this->invalid($stats, $number, 'alias must be 1 to 200 characters with letters or digits');
            } elseif (AliasLocale::tryFrom($locale) === null) {
                $this->invalid($stats, $number, 'locale must be en, ar or ar-EG');
            } elseif (! in_array($decision, ['approve', 'pending'], true)) {
                $this->invalid($stats, $number, 'decision must be approve or pending');
            } elseif ($reason === '' || mb_strlen($reason) > 400) {
                $this->invalid($stats, $number, 'reason is required (at most 400 characters)');
            } else {
                $out[] = ['line' => $number, 'alias' => $alias, 'normalized' => $normalized, 'locale' => $locale, 'decision' => $decision, 'reason' => $reason];
            }
        }

        if (! $headerSeen) {
            throw new InvalidArgumentException('The review file has no header line.');
        }

        return $out;
    }

    /** @param  array<string, mixed>  $stats */
    private function invalid(array &$stats, int $line, string $reason): void
    {
        $stats['invalid']++;
        $stats['problems'][] = "Line {$line}: {$reason}.";
    }
}
