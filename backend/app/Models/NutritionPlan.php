<?php

namespace App\Models;

use App\Enums\Enums\NutritionSource;
use App\Models\Concerns\RecordsSoftDeleter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A nutrition plan for one trainee. Coach plans carry coach_id/relationship_id; trainee plans carry neither.
 * Ownership and source are never mass assignable from requests: the service sets them explicitly.
 */
class NutritionPlan extends Model
{
    use RecordsSoftDeleter;
    use SoftDeletes;

    protected $guarded = ['*'];

    /** Totals computed by NutritionTotals (never stored). */
    public ?array $computedTotals = null;

    /** Day summary computed by NutritionTotals (never stored): day_count, every_day, per_day_totals. */
    public ?array $computedSummary = null;

    protected function casts(): array
    {
        return [
            'source' => NutritionSource::class,
            'is_active' => 'boolean',
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Plans a coach authored for exactly this trainee under the CURRENT live relationship (active, not ended).
     * Plans from an earlier, ended relationship are never visible to or editable by the coach again, even after a
     * re-link; the trainee keeps them as read-only history through the trainee API. Every coach-facing query uses this scope.
     */
    public function scopeAuthoredByCoachFor(Builder $query, int $coachId, int $traineeId): Builder
    {
        return $query->where('nutrition_plans.source', NutritionSource::COACH->value)
            ->where('nutrition_plans.coach_id', $coachId)
            ->where('nutrition_plans.trainee_id', $traineeId)
            ->whereIn('nutrition_plans.relationship_id', fn ($sub) => $sub->select('r.id')
                ->from('coach_trainee_relationships as r')
                ->where('r.coach_id', $coachId)
                ->where('r.trainee_id', $traineeId)
                ->where('r.status', 'active')
                ->whereNull('r.ended_at'));
    }

    /** The trainee's own plans: written by the trainee or adopted from a Spartan AI plan (never coach plans). */
    public function scopeOwnedByTrainee(Builder $query, int $traineeId): Builder
    {
        return $query->whereIn('nutrition_plans.source', [NutritionSource::TRAINEE->value, NutritionSource::AI->value])
            ->where('nutrition_plans.trainee_id', $traineeId);
    }

    public function scopeActiveFirst(Builder $query): Builder
    {
        return $query->orderByDesc('nutrition_plans.is_active')->orderByDesc('nutrition_plans.id');
    }

    /** The Spartan AI adoption that created this plan (source `ai` only). */
    public function adoption(): HasOne
    {
        return $this->hasOne(AiPlanAdoption::class, 'nutrition_plan_id');
    }

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainee_id');
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coach_id');
    }

    public function days(): HasMany
    {
        return $this->hasMany(NutritionPlanDay::class, 'nutrition_plan_id')->orderByRaw('day_of_week IS NOT NULL')->orderBy('day_of_week')->orderBy('id');
    }
}
