<?php

namespace App\Support\Catalog;

use App\Enums\Enums\ExerciseDifficulty;
use App\Enums\Enums\ExerciseMuscle;
use App\Support\Uploads;
use Illuminate\Validation\Rule;

/** Validation rules and input normalisation for exercise detail metadata (admin form, API and importer). */
class ExerciseDetailRules
{
    public const IMAGE_MAX_KB = 2048;

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'description' => ['nullable', 'string', 'max:5000'],
            'primary_muscles' => ['nullable', 'array', 'max:8'],
            'primary_muscles.*' => ['string', 'distinct', Rule::enum(ExerciseMuscle::class)],
            'secondary_muscles' => ['nullable', 'array', 'max:12'],
            'secondary_muscles.*' => ['string', 'distinct', Rule::enum(ExerciseMuscle::class)],
            'difficulty' => ['nullable', Rule::enum(ExerciseDifficulty::class)],
            'common_mistakes' => ['nullable', 'array', 'max:12'],
            'common_mistakes.*' => ['string', 'min:2', 'max:300'],
            'safety_notes' => ['nullable', 'array', 'max:12'],
            'safety_notes.*' => ['string', 'min:2', 'max:300'],
            'image_credit' => ['nullable', 'string', 'max:255'],
            'video_url' => ['nullable', 'string', 'max:255', 'url:https'],
            'image' => ['sometimes', self::uploadsGate(), 'file', 'mimes:jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=4000,max_height=4000', 'max:'.self::IMAGE_MAX_KB],

            'image_path' => ['prohibited'],
            'content_status' => ['prohibited'],
            'content_reviewed_by' => ['prohibited'],
            'content_reviewed_at' => ['prohibited'],
        ];
    }

    /**
     * Arabic content an admin may write. The Arabic review state is never client-writable.
     *
     * @return array<string, list<mixed>>
     */
    public static function arabicRules(): array
    {
        return [
            'name_ar' => ['nullable', 'string', 'min:2', 'max:200'],
            'description_ar' => ['nullable', 'string', 'max:5000'],
            'instructions_ar' => ['nullable', 'string', 'max:5000'],
            'common_mistakes_ar' => ['nullable', 'array', 'max:12'],
            'common_mistakes_ar.*' => ['string', 'min:2', 'max:300'],
            'safety_notes_ar' => ['nullable', 'array', 'max:12'],
            'safety_notes_ar.*' => ['string', 'min:2', 'max:300'],

            'name_ar_normalized' => ['prohibited'],
            'content_ar_status' => ['prohibited'],
            'content_ar_reviewed_by' => ['prohibited'],
            'content_ar_reviewed_at' => ['prohibited'],
        ];
    }

    /** Refuses any image while uploads are disabled (422, before anything is written). */
    private static function uploadsGate(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! Uploads::enabled()) {
                $fail(__('Image uploads are temporarily disabled on this server.'));
            }
        };
    }

    /**
     * Turn textarea input (one item per line) into arrays and blank strings into null.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalise(array $input): array
    {
        $out = [];
        foreach (['common_mistakes', 'safety_notes', 'common_mistakes_ar', 'safety_notes_ar'] as $key) {
            if (array_key_exists($key, $input) && is_string($input[$key])) {
                $lines = preg_split('/\r\n|\r|\n/', $input[$key]) ?: [];
                $out[$key] = array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== ''));
            }
        }
        foreach (['primary_muscles', 'secondary_muscles'] as $key) {
            if (array_key_exists($key, $input) && is_array($input[$key])) {
                $out[$key] = array_values(array_filter($input[$key], fn ($v) => $v !== null && $v !== ''));
            }
        }
        foreach (['description', 'difficulty', 'image_credit', 'video_url', 'name_ar', 'description_ar', 'instructions_ar'] as $key) {
            if (array_key_exists($key, $input) && is_string($input[$key]) && trim($input[$key]) === '') {
                $out[$key] = null;
            }
        }

        return $out;
    }
}
