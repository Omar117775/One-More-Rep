<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Models\Exercise;
use App\Models\ExerciseCategory;
use App\Services\Audit\AuditLogger;
use App\Support\Catalog\ExerciseDetailRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Imports Arabic exercise content (database/data/exercise_content_ar.json) written in-house.
 *
 * Matches public exercises by lower(English name) and categories by slug. Fills only EMPTY Arabic fields, never
 * touches an exercise whose Arabic content is reviewed, never writes English fields or the English review state,
 * and marks what it writes as Arabic draft. Idempotent; dry run unless $apply.
 */
class ExerciseArabicImporter
{
    private const FIELDS = ['name_ar', 'description_ar', 'instructions_ar', 'common_mistakes_ar', 'safety_notes_ar'];

    private const MAX_FILE_BYTES = 4_000_000;

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public static function defaultPath(): string
    {
        return database_path('data/exercise_content_ar.json');
    }

    /** @return array{exercises: list<mixed>, categories: list<mixed>} */
    public function load(?string $path = null): array
    {
        $path ??= self::defaultPath();
        if (! is_file($path) || filesize($path) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('Arabic content file not found or larger than 4 MB.');
        }

        $data = json_decode((string) file_get_contents($path), true);
        $exercises = is_array($data) ? ($data['exercises'] ?? null) : null;
        $categories = is_array($data) ? ($data['categories'] ?? []) : null;
        if (! is_array($exercises) || ! array_is_list($exercises) || $exercises === [] || ! is_array($categories) || ! array_is_list($categories)) {
            throw new InvalidArgumentException('Arabic content file must be {"exercises": [...], "categories": [...]} with at least one exercise.');
        }

        return ['exercises' => $exercises, 'categories' => $categories];
    }

    /**
     * @param  array{exercises: list<mixed>, categories: list<mixed>}  $data
     * @return array{entries: int, invalid: list<array{name: string, errors: list<string>}>, unknown_names: list<string>, matched: int, skipped_reviewed: int, unchanged: int, exercises_to_update: int, fields_to_fill: int, categories_to_update: int, unknown_categories: list<string>}
     */
    public function run(array $data, bool $apply, ?string $operator = null): array
    {
        $stats = [
            'entries' => count($data['exercises']), 'invalid' => [], 'unknown_names' => [], 'matched' => 0,
            'skipped_reviewed' => 0, 'unchanged' => 0, 'exercises_to_update' => 0, 'fields_to_fill' => 0,
            'categories_to_update' => 0, 'unknown_categories' => [],
        ];

        $valid = [];
        foreach ($data['exercises'] as $index => $entry) {
            $name = is_array($entry) && is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
            $label = $name !== '' ? $name : "#{$index}";
            $errors = $this->validate($entry);
            if ($errors === [] && isset($valid[mb_strtolower($name)])) {
                $errors[] = 'Duplicate name in the Arabic content file.';
            }
            if ($errors !== []) {
                $stats['invalid'][] = ['name' => $label, 'errors' => $errors];

                continue;
            }
            $valid[mb_strtolower($name)] = $entry;
        }

        $categories = [];
        foreach ($data['categories'] as $index => $entry) {
            $validator = Validator::make(is_array($entry) ? $entry : [], [
                'slug' => ['required', 'string', 'max:80'],
                'name_ar' => ['required', 'string', 'min:2', 'max:120'],
            ]);
            if ($validator->fails() || ! preg_match('/\p{Arabic}/u', (string) $entry['name_ar'])) {
                $stats['invalid'][] = ['name' => "category #{$index}", 'errors' => $validator->fails() ? array_values($validator->errors()->all()) : ['name_ar contains no Arabic letters.']];

                continue;
            }
            $categories[$entry['slug']] = trim($entry['name_ar']);
        }

        $run = function () use ($valid, $categories, $apply, $operator, &$stats) {
            foreach ($valid as $lower => $entry) {
                $exercises = Exercise::query()
                    ->where('is_public', true)
                    ->whereRaw('lower(name) = ?', [$lower])
                    ->orderBy('id')
                    ->when($apply, fn ($q) => $q->lockForUpdate())
                    ->get();
                if ($exercises->isEmpty()) {
                    $stats['unknown_names'][] = trim((string) $entry['name']);

                    continue;
                }

                foreach ($exercises as $exercise) {
                    $stats['matched']++;
                    if ($exercise->content_ar_status === 'reviewed') {
                        $stats['skipped_reviewed']++;

                        continue;
                    }
                    $fill = $this->fillable($exercise, $entry);
                    if ($fill === []) {
                        $stats['unchanged']++;

                        continue;
                    }
                    $stats['exercises_to_update']++;
                    $stats['fields_to_fill'] += count($fill);

                    if ($apply) {
                        $exercise->forceFill([...$fill, 'content_ar_status' => 'draft'])->save();
                        $this->auditLogger->log(null, AuditAction::EXERCISE_ARABIC_IMPORTED->value, $exercise, [
                            'fields' => array_keys($fill),
                            'content_ar_status' => 'draft',
                            'operator' => $operator,
                            'host' => gethostname() ?: null,
                        ]);
                    }
                }
            }

            foreach ($categories as $slug => $nameAr) {
                $category = ExerciseCategory::query()->where('slug', $slug)->first();
                if ($category === null) {
                    $stats['unknown_categories'][] = $slug;

                    continue;
                }
                if ($category->name_ar !== null && $category->name_ar !== '') {
                    continue;
                }
                $stats['categories_to_update']++;
                if ($apply) {
                    $category->forceFill(['name_ar' => $nameAr])->save();
                    $this->auditLogger->log(null, AuditAction::EXERCISE_ARABIC_IMPORTED->value, $category, [
                        'fields' => ['name_ar'],
                        'operator' => $operator,
                        'host' => gethostname() ?: null,
                    ]);
                }
            }
        };

        $apply ? DB::transaction($run) : $run();

        return $stats;
    }

    /** @return list<string> */
    private function validate(mixed $entry): array
    {
        if (! is_array($entry)) {
            return ['Entry is not an object.'];
        }

        $rules = ExerciseDetailRules::arabicRules();
        $rules['name'] = ['required', 'string', 'min:2', 'max:120'];
        $rules['name_ar'] = ['required', 'string', 'min:2', 'max:200'];
        // Only the documented keys: an English field in this file is a mistake, not something to import.
        $unknown = array_diff(array_keys($entry), ['name', ...self::FIELDS]);
        $validator = Validator::make($entry, $rules);
        $errors = $validator->fails() ? array_values($validator->errors()->all()) : [];
        if ($unknown !== []) {
            $errors[] = 'Unknown keys: '.implode(', ', $unknown).'.';
        }
        // The Arabic text must actually be Arabic (catches a pasted English string).
        if (is_string($entry['name_ar'] ?? null) && ! preg_match('/\p{Arabic}/u', $entry['name_ar'])) {
            $errors[] = 'name_ar contains no Arabic letters.';
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function fillable(Exercise $exercise, array $entry): array
    {
        $fill = [];
        foreach (self::FIELDS as $field) {
            $incoming = $entry[$field] ?? null;
            if (is_string($incoming)) {
                $incoming = trim($incoming);
            }
            if ($incoming === null || $incoming === '' || $incoming === []) {
                continue;
            }
            $current = $exercise->getAttribute($field);
            if ($current === null || $current === '' || $current === []) {
                $fill[$field] = $incoming;
            }
        }

        return $fill;
    }
}
