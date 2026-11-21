<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\ExerciseContentStatus;
use App\Enums\Enums\ExerciseEquipment;
use App\Models\Exercise;
use App\Services\Audit\AuditLogger;
use App\Support\Catalog\ExerciseDetailRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Imports drafted detail content (database/data/exercise_content.json) into public exercises.
 * Matches by lower(name), fills only empty fields, never touches reviewed content and never
 * sets content_status to reviewed. Idempotent.
 */
class ExerciseContentImporter
{
    private const FILLABLE = ['description', 'primary_muscles', 'secondary_muscles', 'difficulty', 'equipment', 'instructions', 'common_mistakes', 'safety_notes', 'video_url'];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public static function defaultPath(): string
    {
        return database_path('data/exercise_content.json');
    }

    /**
     * Accepts either a list of entries or {"exercises": [...]}.
     *
     * @return list<mixed>
     */
    public function load(?string $path = null): array
    {
        $path ??= self::defaultPath();

        if (! is_file($path)) {
            throw new InvalidArgumentException('Content file not found.');
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (is_array($data) && isset($data['exercises']) && is_array($data['exercises'])) {
            $data = $data['exercises'];
        }

        if (! is_array($data) || ! array_is_list($data) || $data === []) {
            throw new InvalidArgumentException('Content file must contain a non-empty list of exercise entries.');
        }

        return $data;
    }

    /**
     * @param  list<mixed>  $entries
     * @return array{entries: int, invalid: list<array{name: string, errors: list<string>}>, unknown_names: list<string>, matched: int, skipped_reviewed: int, unchanged: int, exercises_to_update: int, fields_to_fill: int}
     */
    public function run(array $entries, bool $apply, ?string $operator = null): array
    {
        $stats = [
            'entries' => count($entries), 'invalid' => [], 'unknown_names' => [], 'matched' => 0,
            'skipped_reviewed' => 0, 'unchanged' => 0, 'exercises_to_update' => 0, 'fields_to_fill' => 0,
        ];

        $valid = [];
        foreach ($entries as $index => $entry) {
            $name = is_array($entry) && is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
            $label = $name !== '' ? $name : "#{$index}";
            $lower = mb_strtolower($name);
            $errors = $this->validate($entry);
            if ($errors === [] && isset($valid[$lower])) {
                $errors[] = 'Duplicate name in the content file.';
            }
            if ($errors !== []) {
                $stats['invalid'][] = ['name' => $label, 'errors' => $errors];

                continue;
            }
            $valid[$lower] = $entry;
        }

        $run = function () use ($valid, $apply, $operator, &$stats) {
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
                    if ($exercise->content_status === ExerciseContentStatus::REVIEWED) {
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
                        $exercise->forceFill([...$fill, 'content_status' => ExerciseContentStatus::DRAFT])->save();
                        $this->auditLogger->log(null, AuditAction::EXERCISE_CONTENT_IMPORTED->value, $exercise, [
                            'fields' => array_keys($fill),
                            'content_status' => ExerciseContentStatus::DRAFT->value,
                            'operator' => $operator,
                            'host' => gethostname() ?: null,
                        ]);
                    }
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

        $rules = [
            ...ExerciseDetailRules::rules(),
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'equipment' => ['nullable', Rule::enum(ExerciseEquipment::class)],
            'instructions' => ['nullable', 'string', 'max:5000'],
        ];
        unset($rules['image'], $rules['image_credit']);

        $validator = Validator::make($entry, $rules);

        return $validator->fails() ? array_values($validator->errors()->all()) : [];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function fillable(Exercise $exercise, array $entry): array
    {
        $fill = [];
        foreach (self::FILLABLE as $field) {
            $incoming = $entry[$field] ?? null;
            if ($incoming === null || $incoming === '' || $incoming === []) {
                continue;
            }
            $current = $exercise->getAttribute($field);
            if ($current instanceof \BackedEnum) {
                $current = $current->value;
            }
            if ($current === null || $current === '' || $current === []) {
                $fill[$field] = $incoming;
            }
        }

        return $fill;
    }
}
