<?php

namespace App\Services\AI\Grounding;

use App\Models\Exercise;
use App\Services\AI\Guard\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Retrieves exercise-library records for a chat question (English, Arabic or mixed). Only exercises visible to the
 * asking user are considered: public ones plus the user's OWN active custom ones, never another user's.
 * Alternatives are chosen from the library by structured attributes (primary muscle, muscle group, the user's
 * equipment, metric type, difficulty), never by name similarity.
 */
class ExerciseGrounding
{
    private const MAX_MATCHES = 2;

    private const MAX_LIBRARY_ROWS = 3000;

    /** Equipment words that appear in exercise names; they do not have to be typed for a name to match. */
    private const EQUIPMENT_WORDS = ['barbell', 'dumbbell', 'machine', 'cable', 'kettlebell', 'band', 'bodyweight'];

    /** @var array<string, list<string>> ClientContext equipment => library equipment values */
    private const EQUIPMENT_MAP = [
        'bodyweight' => ['bodyweight'], 'dumbbells' => ['dumbbell'], 'barbell' => ['barbell'], 'machines' => ['machine'],
        'cables' => ['cable'], 'kettlebells' => ['kettlebell'], 'bands' => ['resistance_band'],
        'full_gym' => ['barbell', 'dumbbell', 'machine', 'cable', 'bodyweight', 'kettlebell', 'resistance_band', 'other'],
        'home_gym' => ['bodyweight', 'dumbbell', 'kettlebell', 'resistance_band'],
    ];

    /** Arabic phrases (normalized on use) => English name words, so Arabic questions reach the English library names. */
    private const GLOSSARY = [
        'سكوات' => 'squat', 'اسكوات' => 'squat', 'سكوت' => 'squat', 'القرفصاء' => 'squat', 'قرفصاء' => 'squat',
        'بنش بريس' => 'bench press', 'بنش' => 'bench press', 'ضغط الصدر' => 'bench press',
        'ديدليفت' => 'deadlift', 'ديد ليفت' => 'deadlift', 'ديدلفت' => 'deadlift', 'الرفعه الميته' => 'deadlift', 'رفعه ميته' => 'deadlift',
        'بول اب' => 'pull up', 'عقله' => 'pull up', 'العقله' => 'pull up',
        'بوش اب' => 'push up', 'تمرين الضغط' => 'push up', 'تمارين الضغط' => 'push up',
        'ضغط الكتف' => 'shoulder press', 'شولدر بريس' => 'shoulder press',
        'لات بول داون' => 'lat pulldown', 'سحب علوي' => 'lat pulldown',
        'بايسبس كيرل' => 'curl', 'كيرل' => 'curl',
        'لانجز' => 'lunge', 'لانج' => 'lunge', 'طعنات' => 'lunge',
        'بلانك' => 'plank', 'تجديف' => 'row', 'كرنش' => 'crunch', 'غطس' => 'dip', 'ديبس' => 'dip',
        'رفع جانبي' => 'lateral raise', 'ليج بريس' => 'leg press', 'هيب ثرست' => 'hip thrust',
    ];

    /** Words that never name an exercise (question words, body parts, plan words). */
    private const STOP_WORDS = [
        'the', 'a', 'an', 'to', 'do', 'does', 'did', 'i', 'how', 'for', 'of', 'in', 'on', 'is', 'it', 'what', 'are', 'my', 'me', 'can', 'you',
        'tell', 'about', 'exercise', 'exercises', 'workout', 'workouts', 'alternative', 'alternatives', 'substitute', 'substitutes', 'replacement',
        'proper', 'form', 'technique', 'correct', 'right', 'way', 'perform', 'which', 'muscles', 'muscle', 'work', 'works', 'target', 'targets',
        'instead', 'good', 'best', 'any', 'some', 'please', 'explain', 'show', 'give', 'with', 'and', 'or', 'this', 'that', 'should', 'use', 'when',
        'plan', 'routine', 'program', 'day', 'week', 'home', 'gym', 'beginner', 'beginners', 'intermediate', 'advanced', 'new', 'one', 'another',
        'chest', 'back', 'shoulder', 'shoulders', 'arm', 'arms', 'bicep', 'biceps', 'tricep', 'triceps', 'leg', 'legs', 'glute', 'glutes', 'abs', 'core', 'cardio', 'body', 'full',
        'much', 'many', 'sets', 'reps', 'set', 'rep', 'safe', 'safely', 'hurt', 'hurts', 'pain', 'avoid', 'mistakes', 'mistake', 'common', 'if', 'but', 'not', 'no', 'have', 'dont', 'cant',
        'و', 'في', 'من', 'عن', 'على', 'علي', 'ما', 'هو', 'هي', 'كيف', 'اعمل', 'ادي', 'اودي', 'اؤدي', 'طريقه', 'عمل', 'اداء', 'الصحيحه', 'الصحيح', 'ايه', 'اي', 'ايش',
        'يشتغل', 'عضلات', 'بيشغل', 'لو', 'سمحت', 'ممكن', 'لي', 'ل', 'ب', 'انا', 'عندي', 'بدون', 'مع', 'او', 'ده', 'دي', 'هذا', 'هذه', 'صدر', 'ظهر', 'كتف', 'اكتاف',
        'ذراع', 'باي', 'ترايسبس', 'رجل', 'ارجل', 'بطن', 'جيم', 'بيت', 'المنزل', 'خطه', 'جدول', 'مبتدئ', 'افضل', 'احسن', 'اخطاء', 'خطا', 'شائعه', 'الاخطاء', 'عضله', 'العضله', 'العضلات',
    ];

    /** Words that make a message an exercise question (so a missing library record can be reported). */
    private const TRIGGERS_EN = ['exercise', 'alternative', 'substitute', 'replacement', 'form', 'technique'];

    private const TRIGGER_PATTERN_EN = '/\b(?:how (?:do i|to|can i) (?:do|perform)|alternatives? (?:to|for)|substitutes? for|replacement for|instead of)\b/u';

    private const TRIGGERS_AR = ['تمرين', 'تمارين', 'بديل', 'بدائل', 'طريقه عمل', 'كيف اعمل', 'كيف ادي', 'كيف اودي', 'كيف اؤدي', 'اداء'];

    /**
     * @param  array<string, mixed>  $context  ClientContext::sanitize output (only `equipment` is used)
     */
    public function prepare(string $message, int $userId, array $context = []): ?LibraryContext
    {
        $normalized = TextNormalizer::normalize($message);
        if ($normalized === '') {
            return null;
        }

        $tokens = $this->tokens($normalized);
        $expanded = $this->expandArabic($normalized, $tokens);
        $library = $this->candidates($userId, [...$this->rawTokens($normalized), ...$expanded]);
        $matches = $this->match($library, $expanded);

        if ($matches->isEmpty()) {
            $asked = $this->askedName($normalized, $tokens);

            return $asked === null ? null : new LibraryContext(LibraryContext::EXERCISE, "NOT FOUND: the user asked about \"{$asked}\", but no exercise with that name exists in the app's exercise library (for this user). Do not invent facts about it.");
        }

        $text = "EXERCISE RECORDS FROM THE APP LIBRARY (facts you may use):\n";
        foreach ($matches as $exercise) {
            $text .= $this->record($exercise)."\n";
        }

        $alternatives = $this->alternatives($matches->first(), $matches->pluck('id')->all(), $userId, $context);
        $text .= $alternatives->isEmpty()
            ? "ALTERNATIVES FROM THE LIBRARY: none found for this exercise.\n"
            : "ALTERNATIVES FROM THE LIBRARY (these are SUGGESTIONS, not facts about the asked exercise: the only alternatives you may suggest, chosen by muscle, equipment and difficulty; present them in a separate section labelled \"AI suggestion:\"):\n".$alternatives->map(fn (Exercise $e) => '- '.$this->oneLine($e))->implode("\n")."\n";

        $sources = $matches->map(fn (Exercise $e) => ['type' => 'exercise', 'label' => (string) $e->name])->values()->all();

        return new LibraryContext(LibraryContext::EXERCISE, $text, false, null, $sources, false, $alternatives->isNotEmpty());
    }

    /**
     * Rows that can possibly match: the user's own custom exercises (few; their text is not pre-normalized, so no
     * pre-filter) plus public exercises whose name contains at least one word of the question (SQL LIKE, so the
     * whole library is never loaded per turn).
     *
     * @param  list<string>  $words
     * @return Collection<int, Exercise>
     */
    private function candidates(int $userId, array $words): Collection
    {
        $needles = array_slice(array_values(array_unique(array_filter(
            array_map('mb_strtolower', $words),
            fn (string $w) => mb_strlen($w) >= 2 && preg_match('/^[\p{L}\p{N}]+$/u', $w) === 1,
        ))), 0, 60);

        return Exercise::query()
            ->where(function (Builder $q) use ($userId, $needles) {
                $q->where(fn (Builder $own) => $own->customOf($userId)->whereNull('archived_at'));

                if ($needles !== []) {
                    $q->orWhere(function (Builder $public) use ($needles) {
                        $public->where('is_public', true)->where(function (Builder $names) use ($needles) {
                            foreach ($needles as $needle) {
                                $names->orWhereRaw('LOWER(exercises.name) LIKE ?', ['%'.$needle.'%']);
                            }
                        });
                    });
                }
            })
            ->orderBy('id')
            ->limit(self::MAX_LIBRARY_ROWS)
            ->get();
    }

    /** @return Builder<Exercise> public exercises plus the user's own active custom ones; never another user's private rows */
    private function visible(int $userId): Builder
    {
        return Exercise::query()->where(function (Builder $q) use ($userId) {
            $q->where('is_public', true)
                ->orWhere(fn (Builder $own) => $own->customOf($userId)->whereNull('archived_at'));
        });
    }

    /**
     * @param  Collection<int, Exercise>  $library
     * @param  list<string>  $tokens  stemmed message tokens (Arabic terms expanded to English name words)
     * @return Collection<int, Exercise>
     */
    private function match(Collection $library, array $tokens): Collection
    {
        $have = array_flip($tokens);
        $hits = [];

        foreach ($library as $exercise) {
            $name = $this->tokens(TextNormalizer::normalize($exercise->name));
            $core = array_values(array_filter($name, fn (string $t) => mb_strlen($t) >= 2 && ! in_array($t, self::EQUIPMENT_WORDS, true)));
            if ($core === [] || array_diff($core, array_keys($have)) !== []) {
                continue;
            }

            $equipmentBonus = count(array_filter(array_intersect($name, self::EQUIPMENT_WORDS), fn (string $t) => isset($have[$t])));
            $hits[] = ['exercise' => $exercise, 'score' => count($core) * 10 + $equipmentBonus, 'core' => $core];
        }

        // A more specific name hides the generic one it contains ("incline bench press" over "bench press").
        $hits = array_values(array_filter($hits, function (array $hit) use ($hits) {
            foreach ($hits as $other) {
                if (count($other['core']) > count($hit['core']) && array_diff($hit['core'], $other['core']) === []) {
                    return false;
                }
            }

            return true;
        }));

        usort($hits, fn (array $a, array $b) => [$b['score'], mb_strlen($a['exercise']->name), $a['exercise']->id] <=> [$a['score'], mb_strlen($b['exercise']->name), $b['exercise']->id]);

        return collect(array_slice($hits, 0, self::MAX_MATCHES))->map(fn (array $hit) => $hit['exercise'])->values();
    }

    /**
     * @param  list<int>  $excludeIds
     * @param  array<string, mixed>  $context
     * @return Collection<int, Exercise>
     */
    private function alternatives(Exercise $source, array $excludeIds, int $userId, array $context): Collection
    {
        $limit = max(0, (int) config('ai.grounding.exercise_alternatives', 3));
        if ($limit === 0) {
            return collect();
        }

        $allowed = [];
        foreach ((array) ($context['equipment'] ?? []) as $item) {
            array_push($allowed, ...(self::EQUIPMENT_MAP[$item] ?? []));
        }
        $allowed = $allowed === [] ? null : array_values(array_unique([...$allowed, 'bodyweight']));
        $sourcePrimary = $this->muscles($source->primary_muscles);

        $scored = $this->visible($userId)
            ->whereNotIn('id', $excludeIds)
            ->where('muscle_group', $source->muscle_group)
            ->orderBy('id')
            ->limit(500)
            ->get()
            ->map(function (Exercise $candidate) use ($source, $sourcePrimary, $allowed) {
                $score = 3; // same muscle group
                if ($sourcePrimary !== [] && array_intersect($sourcePrimary, $this->muscles($candidate->primary_muscles)) !== []) {
                    $score += 5;
                }
                if ($allowed !== null) {
                    $score += in_array($candidate->equipment, $allowed, true) ? 3 : -4;
                }
                $score += $candidate->metric_type === $source->metric_type ? 1 : 0;
                $score += ($source->difficulty !== null && $candidate->difficulty === $source->difficulty) ? 1 : 0;

                return ['exercise' => $candidate, 'score' => $score];
            })
            ->all();

        usort($scored, fn (array $a, array $b) => [$b['score'], $a['exercise']->name] <=> [$a['score'], $b['exercise']->name]);

        return collect(array_slice($scored, 0, $limit))->map(fn (array $row) => $row['exercise'])->values();
    }

    /** @return list<string> */
    private function muscles(mixed $value): array
    {
        return array_values(array_unique(array_map(fn ($m) => mb_strtolower(trim((string) $m)), array_filter((array) $value, 'is_string'))));
    }

    private function record(Exercise $e): string
    {
        $lines = ['<exercise_record>', 'name: '.$e->name, 'muscle_group: '.$e->muscle_group];
        $primary = $this->muscles($e->primary_muscles);
        $secondary = $this->muscles($e->secondary_muscles);
        $lines[] = 'primary_muscles: '.($primary === [] ? 'not listed' : implode(', ', $primary));
        $lines[] = 'secondary_muscles: '.($secondary === [] ? 'not listed' : implode(', ', $secondary));
        $lines[] = 'equipment: '.($e->equipment ?? 'not listed');
        $lines[] = 'difficulty: '.($e->difficulty?->value ?? 'not listed');
        $lines[] = 'instructions: '.mb_substr(trim((string) ($e->instructions ?? '')) ?: 'not listed', 0, 700);

        foreach (['common_mistakes', 'safety_notes'] as $field) {
            $items = array_slice(array_values(array_filter((array) $e->{$field}, 'is_string')), 0, 4);
            $lines[] = $field.': '.($items === [] ? 'not listed' : implode(' | ', array_map(fn (string $s) => mb_substr($s, 0, 160), $items)));
        }

        $lines[] = 'content_review: '.($e->content_status?->value ?? 'draft').($e->is_public ? '' : ' (user custom exercise)');
        $lines[] = '</exercise_record>';

        return implode("\n", $lines);
    }

    private function oneLine(Exercise $e): string
    {
        $primary = $this->muscles($e->primary_muscles);

        return $e->name.' (muscle: '.($primary === [] ? $e->muscle_group : implode('/', $primary)).'; equipment: '.($e->equipment ?? 'n/a').'; difficulty: '.($e->difficulty?->value ?? 'n/a').')';
    }

    /**
     * The name the user asked about when the message is clearly an exercise question; null otherwise.
     *
     * @param  list<string>  $tokens  stemmed tokens of the original message
     */
    private function askedName(string $normalized, array $tokens): ?string
    {
        $isQuestion = preg_match(self::TRIGGER_PATTERN_EN, $normalized) === 1
            || array_intersect($tokens, self::TRIGGERS_EN) !== []
            || TextNormalizer::containsAny($normalized, self::TRIGGERS_AR);

        if (! $isQuestion) {
            return null;
        }

        $stop = array_flip(array_map(fn (string $w) => TextNormalizer::normalize($w), self::STOP_WORDS));
        $rest = array_values(array_filter($this->rawTokens($normalized), function (string $t) use ($stop) {
            return mb_strlen($t) >= 3
                && ! isset($stop[$t])
                && ! isset($stop[$this->stem($t)])
                && ! str_contains($t, 'تمرين') && ! str_contains($t, 'تمارين') && ! str_contains($t, 'بديل') && ! str_contains($t, 'بدائل');
        }));

        if ($rest === [] || count($rest) > 4) {
            return null;
        }

        // Letters and digits only: the echoed name can never carry markup or instructions.
        $name = mb_substr(trim(preg_replace('/[^\p{L}\p{N} ]+/u', '', implode(' ', $rest)) ?? ''), 0, 50);

        return $name === '' ? null : $name;
    }

    /** @return list<string> */
    private function rawTokens(string $normalized): array
    {
        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', $normalized) ?: [], fn ($t) => $t !== ''));
    }

    /** @return list<string> stemmed tokens */
    private function tokens(string $normalized): array
    {
        return array_values(array_unique(array_map(fn (string $t) => $this->stem($t), $this->rawTokens($normalized))));
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string> the message tokens plus English name words for known Arabic phrases
     */
    private function expandArabic(string $normalized, array $tokens): array
    {
        if (preg_match('/\p{Arabic}/u', $normalized) !== 1) {
            return $tokens;
        }

        $extra = [];
        $rest = $normalized;
        $keys = array_keys(self::GLOSSARY);
        usort($keys, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a)); // longest phrase first

        foreach ($keys as $key) {
            $term = TextNormalizer::normalize($key);
            if (str_contains($rest, $term)) {
                $extra = array_merge($extra, $this->tokens(self::GLOSSARY[$key]));
                $rest = str_replace($term, ' ', $rest);
            }
        }

        return array_values(array_unique([...$tokens, ...$extra]));
    }

    private function stem(string $token): string
    {
        if (preg_match('/^\p{Arabic}+$/u', $token) === 1) {
            return mb_strlen($token) > 4 && str_starts_with($token, 'ال') ? mb_substr($token, 2) : $token;
        }
        if (mb_strlen($token) <= 3) {
            return $token;
        }
        if (str_ends_with($token, 'ies')) {
            return mb_substr($token, 0, -3).'y';
        }
        if (str_ends_with($token, 'sses')) {
            return mb_substr($token, 0, -2);
        }

        return (str_ends_with($token, 's') && ! str_ends_with($token, 'ss')) ? mb_substr($token, 0, -1) : $token;
    }
}
