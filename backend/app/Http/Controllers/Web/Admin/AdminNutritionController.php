<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\NutritionSource;
use App\Http\Controllers\Controller;
use App\Models\NutritionPlan;
use App\Services\Audit\AuditLogger;
use App\Services\Nutrition\NutritionTotals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Read-only nutrition audit view (super admin). There are no write routes. Opening a plan is itself audited
 * (IDs only). Soft-deleted plans and replaced days/meals/items are shown, marked as removed.
 */
class AdminNutritionController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly NutritionTotals $totals,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $filters = Validator::make($request->query(), [
            'source' => ['nullable', Rule::in([NutritionSource::COACH->value, NutritionSource::TRAINEE->value, NutritionSource::AI->value])],
            'trainee_id' => ['nullable', 'integer', 'min:1'],
            'coach_id' => ['nullable', 'integer', 'min:1'],
            'deleted' => ['nullable', 'boolean'],
        ])->validate();

        $plans = NutritionPlan::query()
            ->withTrashed()
            ->with(['trainee:id,name', 'coach:id,name'])
            ->when(! empty($filters['source']), fn ($q) => $q->where('source', $filters['source']))
            ->when(! empty($filters['trainee_id']), fn ($q) => $q->where('trainee_id', (int) $filters['trainee_id']))
            ->when(! empty($filters['coach_id']), fn ($q) => $q->where('coach_id', (int) $filters['coach_id']))
            ->when(array_key_exists('deleted', $filters) && $filters['deleted'] !== null, fn ($q) => $filters['deleted'] ? $q->whereNotNull('deleted_at') : $q->whereNull('deleted_at'))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $this->totals->attach($plans->items());

        return view('admin.nutrition.index', ['plans' => $plans, 'filters' => $filters]);
    }

    public function show(Request $request, int $id): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $plan = NutritionPlan::query()
            ->withTrashed()
            ->with([
                'trainee:id,name',
                'coach:id,name',
                'days' => fn ($q) => $q->withTrashed(),
                'days.meals' => fn ($q) => $q->withTrashed(),
                'days.meals.items' => fn ($q) => $q->withTrashed(),
            ])
            ->findOrFail($id);

        $this->totals->attach([$plan]);

        $this->auditLogger->log($request->user(), AuditAction::ADMIN_NUTRITION_VIEWED->value, $plan, [
            'trainee_id' => $plan->trainee_id,
            'coach_id' => $plan->coach_id,
        ]);

        return view('admin.nutrition.show', ['plan' => $plan]);
    }
}
