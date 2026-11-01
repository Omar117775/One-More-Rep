<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionDurationUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubscriptionPlanRequest;
use App\Http\Requests\Admin\UpdateSubscriptionPlanRequest;
use App\Models\SubscriptionPlan;
use App\Services\Subscriptions\SubscriptionPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Plan management only. There is deliberately no delete action: deactivate a plan instead. */
class AdminSubscriptionPlanController extends Controller
{
    public function __construct(private readonly SubscriptionPlanService $plans) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', SubscriptionPlan::class);

        $filters = $request->validate([
            'account_type' => ['nullable', Rule::enum(SubscriptionAccountType::class)],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $query = [];
        if (! empty($filters['account_type'])) {
            $query['account_type'] = $filters['account_type'];
        }
        if (! empty($filters['status'])) {
            $query['is_active'] = $filters['status'] === 'active';
        }

        return view('admin.subscription-plans.index', [
            'plans' => $this->plans->adminQuery($query)->paginate(20)->withQueryString(),
            'filters' => $filters,
            'accountTypes' => SubscriptionAccountType::values(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', SubscriptionPlan::class);

        return view('admin.subscription-plans.form', $this->formData(null));
    }

    public function store(StoreSubscriptionPlanRequest $request): RedirectResponse
    {
        $this->authorize('create', SubscriptionPlan::class);

        $plan = $this->plans->create($request->user(), $request->planData());

        return redirect()->route('admin.subscription-plans')->with('success', "Plan {$plan->name} was created.");
    }

    public function edit(int $id): View
    {
        $plan = SubscriptionPlan::query()->findOrFail($id);
        $this->authorize('update', $plan);

        return view('admin.subscription-plans.form', $this->formData($plan));
    }

    public function update(UpdateSubscriptionPlanRequest $request, int $id): RedirectResponse
    {
        $plan = SubscriptionPlan::query()->findOrFail($id);
        $this->authorize('update', $plan);

        $updated = $this->plans->update($request->user(), $plan, $request->planData());

        return redirect()->route('admin.subscription-plans')->with('success', "Plan {$updated->name} was updated. Existing subscriptions are unchanged.");
    }

    public function activate(Request $request, int $id): RedirectResponse
    {
        return $this->toggle($request, $id, true);
    }

    public function deactivate(Request $request, int $id): RedirectResponse
    {
        return $this->toggle($request, $id, false);
    }

    private function toggle(Request $request, int $id, bool $active): RedirectResponse
    {
        $plan = SubscriptionPlan::query()->findOrFail($id);
        $this->authorize('update', $plan);

        $this->plans->setActive($request->user(), $plan, $active);

        return back()->with('success', 'Plan '.$plan->name.($active ? ' activated.' : ' deactivated.'));
    }

    /** @return array<string, mixed> */
    private function formData(?SubscriptionPlan $plan): array
    {
        return [
            'plan' => $plan,
            'accountTypes' => SubscriptionAccountType::values(),
            'durationUnits' => SubscriptionDurationUnit::values(),
        ];
    }
}
