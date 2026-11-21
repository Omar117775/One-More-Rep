<?php

namespace App\Services\Nutrition\Food;

use App\Enums\Enums\AliasLocale;
use App\Enums\Enums\AliasSource;
use App\Enums\Enums\AliasStatus;
use App\Enums\Enums\AuditAction;
use App\Enums\Enums\FoodRecordSource;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Services\Audit\AuditLogger;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Imports the curated alias list (UTF-8 CSV `fdc_id,alias,locale,note`; lines starting with `#` are comments) as PENDING
 * aliases. Pending aliases are searchable but never drive an automatic match until an admin approves them. Rows are
 * matched to existing, live, active USDA foods by FDC id. Duplicates (food, normalized alias, locale; any status) are
 * left unchanged (a rejected alias stays rejected: it is never resurrected) and admin-created aliases are never touched, so a
 * re-run is idempotent. Alias and note cells that start with = + - @ TAB or CR are rejected (spreadsheet formula injection).
 */
class FoodAliasImporter
{
    public const PROVENANCE_PREFIX = 'Curated name list (backend/database/data/food_aliases_ar.csv): ';

    private const MAX_FILE_BYTES = 5_000_000;

    private const MAX_NOTE = 400;

    private const HEADER = ['fdc_id', 'alias', 'locale', 'note'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{rows_read: int, valid: int, invalid: int, unknown_fdc: int, would_create: int, created: int, unchanged: int, problems: list<string>}
     */
    public function run(string $path, bool $apply): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException('The alias file does not exist or is not readable.');
        }
        if (filesize($path) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('The alias file is larger than 5 MB.');
        }
        $contents = (string) file_get_contents($path);
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        if (! mb_check_encoding($contents, 'UTF-8')) {
            throw new InvalidArgumentException('The alias file must be UTF-8.');
        }

        $stats = ['rows_read' => 0, 'valid' => 0, 'invalid' => 0, 'unknown_fdc' => 0, 'would_create' => 0, 'created' => 0, 'unchanged' => 0, 'problems' => []];
        $candidates = $this->parse($contents, $stats);
        $foods = $this->foodsByFdc(array_unique(array_column($candidates, 'fdc_id')));

        $rows = [];
        foreach ($candidates as $row) {
            $food = $foods[$row['fdc_id']] ?? null;
            if ($food === null) {
                $stats['unknown_fdc']++;
                $stats['problems'][] = "Line {$row['line']}: FDC id {$row['fdc_id']} is not in the food catalogue (ignored).";

                continue;
            }
            if ($food['deleted'] || ! $food['active']) {
                $this->invalid($stats, $row['line'], 'the food is inactive or deleted');

                continue;
            }
            $stats['valid']++;
            $rows[] = $row + ['food_id' => $food['id']];
        }

        $existing = $this->existingKeys(array_unique(array_column($rows, 'food_id')));
        $new = [];
        foreach ($rows as $row) {
            $key = $row['food_id'].'|'.$row['normalized'].'|'.$row['locale'];
            if (isset($existing[$key])) {
                $stats['unchanged']++;

                continue;
            }
            $existing[$key] = true;
            $new[] = $row;
        }

        if ($apply) {
            DB::transaction(function () use ($new, &$stats) {
                foreach ($new as $row) {
                    (new FoodAlias)->forceFill([
                        'food_id' => $row['food_id'],
                        'alias' => $row['alias'],
                        'alias_normalized' => $row['normalized'],
                        'locale' => $row['locale'],
                        'status' => AliasStatus::PENDING->value,
                        'source' => AliasSource::CURATED_LIST->value,
                        'source_note' => self::PROVENANCE_PREFIX.$row['note'],
                        'created_by' => null,
                    ])->save();
                    $stats['created']++;
                }
                $this->audit->log(null, AuditAction::FOOD_ALIASES_IMPORTED->value, new FoodAlias, [
                    'rows_read' => $stats['rows_read'], 'valid' => $stats['valid'], 'invalid' => $stats['invalid'],
                    'unknown_fdc' => $stats['unknown_fdc'], 'created' => $stats['created'], 'unchanged' => $stats['unchanged'],
                ]);
            });
        } else {
            $stats['would_create'] = count($new);
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return list<array{line: int, fdc_id: string, alias: string, normalized: string, locale: string, note: string}>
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
            $rawCells = array_map(fn ($c) => (string) $c, str_getcsv($line, ',', '"', ''));
            $cells = array_map('trim', $rawCells);

            if (! $headerSeen) {
                if (array_map('strtolower', $cells) !== self::HEADER) {
                    throw new InvalidArgumentException('The first line must be the header: '.implode(',', self::HEADER));
                }
                $headerSeen = true;

                continue;
            }

            $stats['rows_read']++;
            if (count($cells) !== 4) {
                $this->invalid($stats, $number, 'expected 4 columns (fdc_id,alias,locale,note)');

                continue;
            }
            [$fdc, $alias, $locale, $note] = $cells;

            if ($this->looksLikeFormula($rawCells[1]) || $this->looksLikeFormula($rawCells[3])) {
                $this->invalid($stats, $number, 'alias and note must not start with = + - @ or a tab/carriage return (spreadsheet formula)');
            } elseif ($fdc === '' || ! ctype_digit($fdc) || strlen($fdc) > 12) {
                $this->invalid($stats, $number, 'fdc_id must be a number');
            } elseif ($alias === '' || mb_strlen($alias) > 200) {
                $this->invalid($stats, $number, 'alias must be 1 to 200 characters');
            } elseif (AliasLocale::tryFrom($locale) === null) {
                $this->invalid($stats, $number, 'locale must be en, ar or ar-EG');
            } elseif ($note === '' || mb_strlen($note) > self::MAX_NOTE) {
                $this->invalid($stats, $number, 'note is required (at most '.self::MAX_NOTE.' characters)');
            } elseif (($normalized = FoodTextNormalizer::normalize($alias)) === '') {
                $this->invalid($stats, $number, 'alias must contain letters or digits');
            } else {
                $trimmed = ltrim($fdc, '0');
                $out[] = ['line' => $number, 'fdc_id' => $trimmed === '' ? '0' : $trimmed, 'alias' => $alias, 'normalized' => $normalized, 'locale' => $locale, 'note' => $note];
            }
        }

        if (! $headerSeen) {
            throw new InvalidArgumentException('The alias file has no header line.');
        }

        return $out;
    }

    /** CSV/formula-injection guard: a text cell that a spreadsheet would evaluate as a formula (checked before and after trimming). */
    private function looksLikeFormula(string $cell): bool
    {
        foreach ([$cell, ltrim($cell)] as $candidate) {
            if ($candidate !== '' && in_array($candidate[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $stats */
    private function invalid(array &$stats, int $line, string $reason): void
    {
        $stats['invalid']++;
        $stats['problems'][] = "Line {$line}: {$reason}.";
    }

    /**
     * USDA foods by FDC id, including inactive and soft-deleted ones (so they can be reported as such).
     *
     * @param  array<int, string>  $fdcIds
     * @return array<string, array{id: int, active: bool, deleted: bool}>
     */
    private function foodsByFdc(array $fdcIds): array
    {
        $out = [];
        foreach (array_chunk(array_values($fdcIds), 500) as $chunk) {
            $rows = Food::withTrashed()->where('source', FoodRecordSource::USDA_FDC->value)->whereIn('source_ref', $chunk)
                ->get(['id', 'source_ref', 'is_active', 'deleted_at']);
            foreach ($rows as $food) {
                // A live row wins over a deleted one with the same ref.
                if (! isset($out[$food->source_ref]) || $out[$food->source_ref]['deleted']) {
                    $out[$food->source_ref] = ['id' => $food->id, 'active' => (bool) $food->is_active, 'deleted' => $food->deleted_at !== null];
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int, int>  $foodIds
     * @return array<string, true>
     */
    private function existingKeys(array $foodIds): array
    {
        $keys = [];
        foreach (array_chunk(array_values($foodIds), 500) as $chunk) {
            foreach (DB::table('food_aliases')->whereIn('food_id', $chunk)->get(['food_id', 'alias_normalized', 'locale']) as $row) {
                $keys[$row->food_id.'|'.$row->alias_normalized.'|'.$row->locale] = true;
            }
        }

        return $keys;
    }
}
