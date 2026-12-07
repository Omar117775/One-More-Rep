<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMetricType;
use App\Enums\Enums\ExerciseMuscleGroup;
use App\Models\Exercise;
use App\Models\ExerciseCategory;
use App\Services\Audit\AuditLogger;
use App\Support\Catalog\ExerciseCatalogMapper;
use App\Support\Text\ExerciseAliases;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Imports the owner's workbook (database/data/exercise_catalog.json) as the shared public catalog.
 * Existing public exercises are matched case-insensitively and reused untouched; only categories,
 * missing exercises and category links are added. Idempotent.
 */
class ExerciseCatalogImporter
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public static function defaultPath(): string
    {
        return database_path('data/exercise_catalog.json');
    }

    /**
     * @return list<array{category: string, name: string}>
     */
    public function load(?string $path = null): array
    {
        $path ??= self::defaultPath();

        if (! is_file($path)) {
            throw new InvalidArgumentException('Catalog file not found.');
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (! is_array($data) || ! isset($data['count'], $data['exercises']) || ! is_array($data['exercises'])) {
            throw new InvalidArgumentException('Catalog file has an invalid structure.');
        }

        $rows = [];
        foreach ($data['exercises'] as $row) {
            if (! is_array($row) || ! is_string($row['category'] ?? null) || ! is_string($row['name'] ?? null)
                || trim($row['name']) === '' || mb_strlen($row['name']) > 120
                || ! in_array($row['category'], ExerciseCatalogMapper::categories(), true)) {
                throw new InvalidArgumentException('Catalog file contains an invalid exercise row.');
            }
            $rows[] = ['category' => $row['category'], 'name' => $row['name'], ...$this->explicitAttributes($row), ...$this->aliasAttributes($row)];
        }

        if ($rows === [] || $data['count'] !== count($rows)) {
            throw new InvalidArgumentException('Catalog count does not match the number of exercises.');
        }

        return $rows;
    }

    /**
     * Read-only plan.
     *
     * @param  list<array{category: string, name: string}>  $rows
     * @return array{rows: int, unique_names: int, categories_to_create: int, exercises_to_create: int, exercises_matched: int, links_to_add: int, aliases_to_fill: int}
     */
    public function plan(array $rows): array
    {
        [$names, $pairs] = $this->group($rows);

        $existingCategories = ExerciseCategory::query()->pluck('id', 'name');
        $existingByName = $this->publicExercisesByLowerName();

        $categoriesToCreate = count(array_filter(ExerciseCatalogMapper::categories(), fn ($c) => ! isset($existingCategories[$c])));
        $matched = 0;
        foreach (array_keys($names) as $lower) {
            if (isset($existingByName[$lower])) {
                $matched++;
            }
        }

        $aliasesToFill = 0;
        $existingAliases = $this->publicAliasColumnsByLowerName();
        foreach ($names as $lower => $row) {
            if ($this->aliasFill($row, $existingAliases[$lower] ?? null) !== []) {
                $aliasesToFill++;
            }
        }

        $existingLinks = $this->existingLinkKeys();
        $linksToAdd = 0;
        foreach ($pairs as [$lower, $category]) {
            $exerciseId = $existingByName[$lower] ?? null;
            $categoryId = $existingCategories[$category] ?? null;
            if ($exerciseId === null || $categoryId === null || ! isset($existingLinks["{$exerciseId}:{$categoryId}"])) {
                $linksToAdd++;
            }
        }

        return [
            'rows' => count($rows),
            'unique_names' => count($names),
            'categories_to_create' => $categoriesToCreate,
            'exercises_to_create' => count($names) - $matched,
            'exercises_matched' => $matched,
            'links_to_add' => $linksToAdd,
            'aliases_to_fill' => $aliasesToFill,
        ];
    }

    /**
     * @param  list<array{category: string, name: string}>  $rows
     * @return array{categories_created: int, exercises_created: int, links_added: int, aliases_filled: int}
     */
    public function apply(array $rows): array
    {
        return DB::transaction(function () use ($rows) {
            [$names, $pairs] = $this->group($rows);
            $stats = ['categories_created' => 0, 'exercises_created' => 0, 'links_added' => 0, 'aliases_filled' => 0];
            $createdCategoryIds = [];
            $createdExerciseIds = [];

            $categoryIds = [];
            foreach (ExerciseCatalogMapper::categories() as $index => $name) {
                $category = ExerciseCategory::query()->where('name', $name)->first();
                if ($category === null) {
                    $category = ExerciseCategory::create([
                        'slug' => ExerciseCatalogMapper::slug($name),
                        'name' => $name,
                        'sort_order' => $index + 1,
                    ]);
                    $stats['categories_created']++;
                    $createdCategoryIds[] = $category->id;
                }
                $categoryIds[$name] = $category->id;
            }

            $exerciseIds = [];
            foreach ($names as $lower => $row) {
                ExerciseService::lockPublicName($row['name']);
                $exercise = Exercise::query()
                    ->where('is_public', true)
                    ->whereRaw('lower(name) = ?', [$lower])
                    ->orderBy('id')
                    ->first();

                if ($exercise === null) {
                    $exercise = Exercise::create([
                        'created_by' => null,
                        'name' => $row['name'],
                        'muscle_group' => $row['muscle_group'] ?? ExerciseCatalogMapper::muscleGroup($row['category'])->value,
                        'equipment' => array_key_exists('equipment', $row) ? $row['equipment'] : ExerciseCatalogMapper::equipment($row['name'], $row['category'])?->value,
                        'metric_type' => $row['metric_type'] ?? ExerciseCatalogMapper::metricType($row['name'], $row['category']),
                        'instructions' => null,
                        'is_public' => true,
                    ]);
                    $stats['exercises_created']++;
                    $createdExerciseIds[] = $exercise->id;
                }

                // Fill-empty only: an existing alias list is never overwritten.
                $fill = $this->aliasFill($row, $exercise->only(['aliases', 'aliases_ar']));
                if ($fill !== []) {
                    $exercise->forceFill($fill)->save();
                    $stats['aliases_filled']++;
                }
                $exerciseIds[$lower] = $exercise->id;
            }

            $existingLinks = $this->existingLinkKeys();
            $now = now();
            $inserts = [];
            foreach ($pairs as [$lower, $category]) {
                $key = $exerciseIds[$lower].':'.$categoryIds[$category];
                if (isset($existingLinks[$key])) {
                    continue;
                }
                $existingLinks[$key] = true;
                $inserts[] = [
                    'exercise_id' => $exerciseIds[$lower],
                    'exercise_category_id' => $categoryIds[$category],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($inserts, 200) as $chunk) {
                DB::table('exercise_category_exercise')->insert($chunk);
            }
            $stats['links_added'] = count($inserts);

            if (array_sum($stats) > 0) {
                $this->auditLogger->log(null, AuditAction::EXERCISE_CATALOG_IMPORTED->value, ExerciseCategory::query()->findOrFail(reset($categoryIds)), [
                    ...$stats,
                    'category_ids_created' => $createdCategoryIds,
                    'exercise_ids_created' => $createdExerciseIds,
                ]);
            }

            return $stats;
        });
    }

    /**
     * Optional explicit attributes on a catalog row (library expansion rows); the keyword mapper is the fallback.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function explicitAttributes(array $row): array
    {
        $attributes = [];
        foreach (['muscle_group' => ExerciseMuscleGroup::class, 'equipment' => ExerciseEquipment::class, 'metric_type' => ExerciseMetricType::class] as $key => $enum) {
            if (! array_key_exists($key, $row)) {
                continue;
            }
            if (! is_string($row[$key]) || $enum::tryFrom($row[$key]) === null) {
                throw new InvalidArgumentException('Catalog file contains an invalid exercise row.');
            }
            $attributes[$key] = $row[$key];
        }

        return $attributes;
    }

    /**
     * Optional `aliases` / `aliases_ar` on a catalog row: arrays of strings, cleaned (trim, dedupe, capped).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, list<string>>
     */
    private function aliasAttributes(array $row): array
    {
        $attributes = [];
        foreach (['aliases', 'aliases_ar'] as $key) {
            if (! array_key_exists($key, $row)) {
                continue;
            }
            if (! is_array($row[$key])) {
                throw new InvalidArgumentException('Catalog file contains an invalid exercise row.');
            }
            $clean = ExerciseAliases::clean($row[$key]);
            if ($clean !== []) {
                $attributes[$key] = $clean;
            }
        }

        return $attributes;
    }

    /**
     * The alias columns to write: only those the catalog row has and the exercise has empty.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $current  the exercise's current alias columns (null = new exercise)
     * @return array<string, list<string>>
     */
    private function aliasFill(array $row, ?array $current): array
    {
        $fill = [];
        foreach (['aliases', 'aliases_ar'] as $key) {
            if (! empty($row[$key]) && empty($current[$key] ?? null)) {
                $fill[$key] = $row[$key];
            }
        }

        return $fill;
    }

    /** @return array<string, array{aliases: mixed, aliases_ar: mixed}> lower(name) => alias columns of the lowest public id */
    private function publicAliasColumnsByLowerName(): array
    {
        $map = [];
        foreach (Exercise::query()->where('is_public', true)->orderBy('id')->get(['id', 'name', 'aliases', 'aliases_ar']) as $exercise) {
            $map[mb_strtolower(trim($exercise->name))] ??= $exercise->only(['aliases', 'aliases_ar']);
        }

        return $map;
    }

    /**
     * @param  list<array{category: string, name: string}>  $rows
     * @return array{0: array<string, array{category: string, name: string}>, 1: list<array{0: string, 1: string}>}
     */
    private function group(array $rows): array
    {
        $names = [];
        $pairs = [];
        foreach ($rows as $row) {
            $lower = mb_strtolower(trim($row['name']));
            $names[$lower] ??= $row;
            // The same exercise listed under several categories: take aliases from whichever row carries them.
            foreach (['aliases', 'aliases_ar'] as $key) {
                if (empty($names[$lower][$key]) && ! empty($row[$key])) {
                    $names[$lower][$key] = $row[$key];
                }
            }
            $pairs["{$lower}|{$row['category']}"] = [$lower, $row['category']];
        }

        return [$names, array_values($pairs)];
    }

    /** @return array<string, int> lower(name) => lowest public exercise id */
    private function publicExercisesByLowerName(): array
    {
        $map = [];
        foreach (Exercise::query()->where('is_public', true)->orderBy('id')->get(['id', 'name']) as $exercise) {
            $map[mb_strtolower(trim($exercise->name))] ??= $exercise->id;
        }

        return $map;
    }

    /** @return array<string, true> */
    private function existingLinkKeys(): array
    {
        $keys = [];
        foreach (DB::table('exercise_category_exercise')->get(['exercise_id', 'exercise_category_id']) as $link) {
            $keys["{$link->exercise_id}:{$link->exercise_category_id}"] = true;
        }

        return $keys;
    }
}
