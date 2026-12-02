<?php

namespace App\Services\AI\Grounding;

use App\Enums\Enums\ScheduleEntryStatus;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\NutritionPlan;
use App\Models\NutritionPlanDay;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgramDay;
use App\Services\AI\Guard\TextNormalizer;
use App\Services\Nutrition\NutritionTotals;
use App\Services\Subscriptions\SubscriptionService;
use App\Services\Training\ScheduleService;
use Carbon\CarbonImmutable;

/**
 * Grounding for questions about the asking trainee's OWN plans ("what's my workout today?", "explain my plan",
 * "وجبات النهارده"). The backend decides what is sent: only the authenticated trainee's rows, under the same
 * visibility rules as the trainee endpoints (assignments through SubscriptionService::applyTraineeVisibility, the
 * schedule through ScheduleService::range, nutrition plans scoped to trainee_id), in the trainee's own timezone.
 * Coarse and capped: plan / program / day / meal titles, exercise names, sets, reps, rest, food names, amounts and
 * per-day totals. Coach free text (descriptions, notes) and anything about other users is never included.
 * The model never requests data and has no tools.
 */
class PlanGrounding
{
    private const MAX_ASSIGNMENTS = 2;

    private const MAX_DAYS = 7;

    private const MAX_EXERCISES_PER_DAY = 10;

    private const MAX_MEALS_PER_DAY = 6;

    private const MAX_ITEMS_PER_MEAL = 8;

    private const MAX_CHARS = 3500;

    /** Own-plan phrases (matched on the normalized text). */
    private const WORKOUT_PATTERNS = [
        '/\b(?:my|today[\'’]?s?|current|assigned)\s+(?:\w+\s+)?(?:workouts?|training|routine|program(?:me)?|schedule|split)\b/u',
        '/\bwhat(?:[\'’]s| is| are)?\s+(?:my|the)\s+(?:workout|training|program(?:me)?|schedule|routine|exercises)\b/u',
        '/\bwhat\s+(?:do i|should i|am i (?:doing|supposed to))\s+(?:train|do|lift)\b.*\b(?:today|tomorrow|tonight)\b/u',
        '/\bexplain\s+(?:my|the|this)\s+(?:\w+\s+)?(?:program(?:me)?|routine|workout|split|schedule)\b/u',
        '/\b(?:workout|training|exercises?)\s+(?:for\s+)?(?:today|tomorrow)\b/u',
    ];

    private const WORKOUT_TERMS_AR = [
        'تمرين النهارده', 'تمرين انهارده', 'تمرين اليوم', 'تمارين النهارده', 'تمارين اليوم', 'تمرين بكره', 'تمرين غدا', 'ايه تمرين',
        'برنامجي', 'جدولي', 'جدول تمريني', 'برنامج التمرين', 'برنامج تمريني', 'خطه تمريني', 'خطتي التدريبيه', 'خطه التمرين', 'تمريني',
    ];

    private const NUTRITION_PATTERNS = [
        '/\b(?:my|today[\'’]?s?)\s+(?:\w+\s+)?(?:meals?|diet|menu|nutrition|food plan)\b/u',
        '/\bwhat\s+(?:should|can|do)\s+i\s+eat\b/u',
        '/\bexplain\s+(?:my|the|this)\s+(?:\w+\s+)?(?:diet|meal|nutrition|food)\b/u',
        '/\b(?:meals?|food)\s+(?:for\s+)?(?:today|tomorrow)\b/u',
        '/\b(?:meal|food|dinner|lunch|breakfast|snack)\s+(?:ideas?|suggestions?)\b/u',
        '/\bsuggest\b.*\b(?:meals?|food|dinner|lunch|breakfast|snack)\b/u',
    ];

    private const NUTRITION_TERMS_AR = [
        'وجبات النهارده', 'وجبات اليوم', 'وجباتي', 'وجبه النهارده', 'اكل النهارده', 'اكل اليوم', 'نظامي الغذائي', 'خطتي الغذائيه',
        'خطه التغذيه', 'خطه الاكل', 'برنامج الاكل', 'الدايت بتاعي', 'دايت النهارده', 'اقترح وجبه', 'اقتراح وجبات', 'وجبه تناسب', 'وجبات تناسب', 'اكل ايه',
    ];

    /** "my plan" without saying workout or food: both plans are relevant. */
    private const GENERIC_PATTERNS = [
        '/\b(?:explain|show|summari[sz]e|describe|review|what(?:[\'’]s| is))\s+(?:me\s+)?(?:my|the)\s+plan\b/u',
        '/\bmy\s+plan\b/u',
    ];

    private const GENERIC_TERMS_AR = ['خطتي', 'اشرح خطتي', 'اشرح لي خطتي'];

    private const SUGGESTION_PATTERNS = ['/\bsuggest/u', '/\bideas?\b/u', '/\brecommend/u', '/\bwhat\s+(?:should|can)\s+i\s+eat\b/u', '/\bfit\s+my\b/u'];

    private const SUGGESTION_TERMS_AR = ['اقترح', 'اقتراح', 'رشح', 'ترشح', 'انصحني', 'اكل ايه', 'تناسب'];

    public function __construct(
        private readonly ScheduleService $schedule,
        private readonly SubscriptionService $subscriptions,
        private readonly NutritionTotals $totals,
    ) {}

    /**
     * @param  array<string, mixed>  $context  ClientContext::sanitize output (only `goal` is used)
     */
    public function prepare(string $message, User $trainee, array $context = []): ?LibraryContext
    {
        $normalized = TextNormalizer::normalize($message);
        if ($normalized === '') {
            return null;
        }

        $generic = $this->matches($normalized, self::GENERIC_PATTERNS, self::GENERIC_TERMS_AR);
        $workout = $this->matches($normalized, self::WORKOUT_PATTERNS, self::WORKOUT_TERMS_AR);
        $nutrition = $this->matches($normalized, self::NUTRITION_PATTERNS, self::NUTRITION_TERMS_AR);

        if ($generic && ! $workout && ! $nutrition) {
            $workout = $nutrition = true;
        }

        if (! $workout && ! $nutrition) {
            return null;
        }

        $blocks = [];
        $sources = [];
        $suggestion = false;

        if ($workout) {
            [$text, $labels] = $this->workoutBlock($trainee);
            $blocks[] = $text;
            array_push($sources, ...array_map(fn (string $label) => ['type' => 'workout_plan', 'label' => $label], $labels));
        }

        if ($nutrition) {
            [$text, $labels] = $this->nutritionBlock($trainee, (string) ($context['goal'] ?? ''));
            $blocks[] = $text;
            array_push($sources, ...array_map(fn (string $label) => ['type' => 'nutrition_plan', 'label' => $label], $labels));
            $suggestion = $this->matches($normalized, self::SUGGESTION_PATTERNS, self::SUGGESTION_TERMS_AR);
        }

        $text = mb_substr(implode("\n", $blocks), 0, self::MAX_CHARS);
        $kind = $workout && ! $nutrition ? LibraryContext::WORKOUT_PLAN : (! $workout ? LibraryContext::NUTRITION_PLAN : LibraryContext::WORKOUT_PLAN);

        return new LibraryContext($kind, $text, false, null, $sources, false, $suggestion);
    }

    /**
     * @param  list<string>  $patterns
     * @param  list<string>  $arabicTerms
     */
    private function matches(string $normalized, array $patterns, array $arabicTerms): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return TextNormalizer::containsAny($normalized, $arabicTerms);
    }

    /** @return array{0: string, 1: list<string>} the data block and the plan titles it came from */
    private function workoutBlock(User $trainee): array
    {
        $today = CarbonImmutable::parse($this->schedule->todayFor($trainee->id), $this->schedule->timezoneFor($trainee->id));

        $assignments = $this->subscriptions->applyTraineeVisibility(
            WorkoutAssignment::query()->where('trainee_id', $trainee->id)->where('status', WorkoutAssignmentStatus::ACTIVE->value),
            $trainee,
        )
            ->whereHas('program', fn ($program) => $program->where('is_active', true))
            ->with(['program.days.exercises.exercise', 'program.days.cardioItems'])
            ->orderByDesc('id')
            ->limit(self::MAX_ASSIGNMENTS)
            ->get();

        $labels = [];
        $out = "WORKOUT PLAN DATA OF THIS TRAINEE (read-only facts from the app; plan contents come ONLY from here):\n";
        $out .= 'TODAY: '.$today->toDateString().' ('.$today->format('l').")\n";

        // Today's schedule entry (same visibility as the trainee schedule endpoint).
        $entries = $this->schedule->range($trainee->id, $today->toDateString(), $today->toDateString(), null, $trainee)
            ->filter(fn (ScheduleEntry $e) => $e->status !== ScheduleEntryStatus::CANCELED);

        $todayDays = [];
        $restDay = false;
        foreach ($entries as $entry) {
            if ($entry->status === ScheduleEntryStatus::REST_DAY) {
                $restDay = true;

                continue;
            }
            $day = $entry->workout_program_day_id === null ? null : WorkoutProgramDay::query()
                ->with(['program', 'exercises.exercise', 'cardioItems'])
                ->whereKey($entry->workout_program_day_id)
                ->whereHas('program.assignments', fn ($a) => $a->where('trainee_id', $trainee->id))
                ->first();
            if ($day !== null) {
                $todayDays[] = [$day, $entry->status->value];
            }
        }

        // Nothing on the schedule: the day the active program has for today's weekday (not yet scheduled).
        if ($todayDays === [] && ! $restDay) {
            foreach ($assignments as $assignment) {
                if ($assignment->starts_on !== null && $today->toDateString() < $assignment->starts_on->toDateString()) {
                    continue;
                }
                if ($assignment->ends_on !== null && $today->toDateString() > $assignment->ends_on->toDateString()) {
                    continue;
                }
                $day = $assignment->program->days->firstWhere('day_number', $today->dayOfWeekIso);
                if ($day !== null) {
                    $todayDays[] = [$day, 'not scheduled yet (from the active program)'];
                }
            }
        }

        if ($todayDays !== []) {
            foreach ($todayDays as [$day, $status]) {
                $out .= "TODAY'S WORKOUT (status: {$status}):\n".$this->dayLines($day, '  ');
                $labels[] = $this->clean((string) $day->program->name);
            }
        } elseif ($restDay) {
            $out .= "TODAY'S WORKOUT: a scheduled REST DAY (no training planned).\n";
        } else {
            $out .= "TODAY'S WORKOUT: none planned for today.\n";
        }

        if ($assignments->isEmpty()) {
            $out .= "ACTIVE PROGRAMS: none. The trainee has no active workout program in the app.\n";
        } else {
            $out .= "ACTIVE PROGRAMS:\n";
            foreach ($assignments as $assignment) {
                $program = $assignment->program;
                $labels[] = $this->clean((string) $program->name);
                $out .= '- program "'.$this->clean((string) $program->name).'" ('.($program->isTraineeOwned() ? 'own program' : 'assigned by a coach').")\n";
                foreach ($program->days->take(self::MAX_DAYS) as $day) {
                    $out .= $this->dayLines($day, '    ');
                }
            }
        }

        return [$out, array_values(array_unique($labels))];
    }

    private function dayLines(WorkoutProgramDay $day, string $indent): string
    {
        $out = $indent.'Day '.(int) $day->day_number.' "'.$this->clean((string) $day->name)."\":\n";

        foreach ($day->exercises->take(self::MAX_EXERCISES_PER_DAY) as $item) {
            $reps = $item->target_reps_min === null ? null : ($item->target_reps_max !== null && $item->target_reps_max !== $item->target_reps_min ? $item->target_reps_min.'-'.$item->target_reps_max : (string) $item->target_reps_min);
            $parts = [];
            if ($item->target_sets !== null) {
                $parts[] = $item->target_sets.' sets';
            }
            if ($reps !== null) {
                $parts[] = $reps.' reps';
            }
            if ($item->target_duration_seconds !== null) {
                $parts[] = $item->target_duration_seconds.' s';
            }
            if ($item->rest_seconds !== null) {
                $parts[] = 'rest '.$item->rest_seconds.' s';
            }
            $out .= $indent.'  - '.$this->clean((string) ($item->exercise->name ?? 'exercise')).($parts === [] ? '' : ': '.implode(', ', $parts))."\n";
        }

        foreach ($day->cardioItems as $cardio) {
            $minutes = $cardio->target_duration_seconds === null ? null : (int) round($cardio->target_duration_seconds / 60);
            $out .= $indent.'  - cardio: '.($cardio->activity_type->value ?? 'cardio').($minutes === null ? '' : ", {$minutes} min").($cardio->target_distance_km === null ? '' : ", {$cardio->target_distance_km} km")."\n";
        }

        return $out;
    }

    /** @return array{0: string, 1: list<string>} */
    private function nutritionBlock(User $trainee, string $goal): array
    {
        $plan = NutritionPlan::query()
            ->where('trainee_id', $trainee->id)
            ->where('is_active', true)
            ->with('days.meals.items')
            ->activeFirst()
            ->first();

        $out = "NUTRITION PLAN DATA OF THIS TRAINEE (read-only facts from the app; plan contents come ONLY from here):\n";

        if ($plan === null) {
            return [$out."ACTIVE NUTRITION PLAN: none. The trainee has no active nutrition plan in the app.\n", []];
        }

        $this->totals->attach([$plan]);
        $title = $this->clean((string) $plan->title);
        $out .= 'ACTIVE PLAN: "'.$title.'" ('.($plan->source->value === 'coach' ? 'written by a coach' : ($plan->source->value === 'ai' ? 'adopted from an AI plan' : 'own plan')).")\n";

        $summary = $plan->computedSummary['per_day_totals'] ?? null;
        if (is_array($summary)) {
            $out .= 'DAILY TARGET (plan total per day, computed by the app): '.$this->totalsLine($summary)."\n";
        }
        if ($goal !== '') {
            $out .= 'Goal (user-provided, unverified): '.$this->clean($goal)."\n";
        }

        $today = CarbonImmutable::parse($this->schedule->todayFor($trainee->id), $this->schedule->timezoneFor($trainee->id));
        $days = $plan->days;
        $day = $days->first(fn (NutritionPlanDay $d) => $d->day_of_week === null)
            ?? $days->first(fn (NutritionPlanDay $d) => (int) $d->day_of_week === $today->dayOfWeekIso)
            ?? $days->first();

        if ($day === null) {
            return [$out."The plan has no days yet.\n", [$title]];
        }

        $out .= 'MEALS ('.($day->day_of_week === null ? 'the same every day' : 'day '.$day->day_of_week).'): '.$this->totalsLine((array) ($day->computedTotals ?? []))."\n";
        foreach ($day->meals->take(self::MAX_MEALS_PER_DAY) as $meal) {
            $out .= '- '.$this->clean((string) $meal->name).($meal->timeLabel() !== null ? ' ('.$meal->timeLabel().')' : '').': ';
            $items = [];
            foreach ($meal->items->take(self::MAX_ITEMS_PER_MEAL) as $item) {
                $items[] = $this->clean((string) $item->food_name).' '.rtrim(rtrim(number_format((float) $item->quantity, 2, '.', ''), '0'), '.').' '.$item->unit->value.' ('.(int) round((float) $item->kcal).' kcal)';
            }
            $out .= ($items === [] ? 'no items' : implode('; ', $items))."\n";
        }

        return [$out, [$title]];
    }

    /** @param  array<string, mixed>  $t */
    private function totalsLine(array $t): string
    {
        $v = fn (string $k) => (int) round((float) ($t[$k] ?? 0));

        return $v('kcal').' kcal, '.$v('protein_g').' g protein, '.$v('carbs_g').' g carbs, '.$v('fat_g').' g fat';
    }

    /** One short line of plain text: titles and names are data, never able to start a new line of instructions. */
    private function clean(string $text): string
    {
        $text = preg_replace('/[\p{Cf}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text) ?? $text;
        $text = str_replace(['"', '<', '>'], ["'", '', ''], $text);

        return mb_substr(trim(preg_replace('/[\s\x{0000}-\x{001F}]+/u', ' ', $text) ?? $text), 0, 80);
    }
}
