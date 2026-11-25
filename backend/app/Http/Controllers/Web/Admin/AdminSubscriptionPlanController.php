<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionDurationUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubscriptionPlanRequest;
use App\Http\Requests\Admin\UpdateSubscriptionPlanRequest;
use App\Models\SubscriptionPlan;
use App\Services\Payments\ActivationCodeBatchService;
use App\Services\Subscriptions\SubscriptionPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Plan management only. There is deliberately no delete action: deactivate a plan instead. */
class AdminSubscriptionPlanController extends Controller
{
    public function __construct(
        private readonly SubscriptionPlanService $plans,
        private readonly ActivationCodeBatchService $batches,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', SubscriptionPlan::class);

        $filters = $request->validate([
            'account_type' => ['nullable', Rule::enum(SubscriptionAccountType::class)],
            'service' => ['nullable', Rule::in(['platform', ...array_map(fn (CoachService $s) => $s->value, CoachService::cases())])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $query = [];
        if (! empty($filters['account_type'])) {
            $query['account_type'] = $filters['account_type'];
        }
        if (! empty($filters['service'])) {
            $query['service'] = $filters['service'];
        }
        if (! empty($filters['status'])) {
            $query['is_active'] = $filters['status'] === 'active';
        }

        return view('admin.subscription-plans.index', [
            'plans' => $this->plans->adminQuery($query)->paginate(20)->withQueryString(),
            'filters' => $filters,
            'accountTypes' => SubscriptionAccountType::values(),
            'services' => array_map(fn (CoachService $s) => $s->value, CoachService::cases()),
        ]);
    }

    /** Plan detail: code summary, batches, redemptions and subscription history (latest 10 each; full lists on the code pages). */
    public function show(int $id): View
    {
        $plan = SubscriptionPlan::query()->findOrFail($id);
        $this->authorize('view', $plan);

        $batches = $this->batches->batchQuery(['plan_id' => $plan->id])->limit(10)->get();
        $this->batches->attachCounts($batches);

        return view('admin.subscription-plans.show', [
            'plan' => $plan,
            'summary' => $this->batches->countsForPlan($plan->id),
            'batches' => $batches,
            'redemptions' => $this->plans->redemptionsQuery($plan)->limit(10)->get(),
            'subscriptions' => $this->plans->subscriptionHistoryQuery($plan)->limit(10)->get(),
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

        return redirect()->route('admin.subscription-plans')->with('success', __('Plan :plan was created.', ['plan' => $plan->name]));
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

        return redirect()->route('admin.subscription-plans')->with('success', __('Plan :updated was updated. Existing subscriptions are unchanged.', ['updated' => $updated->name]));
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

        $reason = null;
        if (! $active) {
            $data = $request->validate([
                'revoke_unused_codes' => ['sometimes', 'boolean'],
                'reason' => ['required_if_accepted:revoke_unused_codes', 'nullable', 'string', 'min:3', 'max:1000'],
            ]);
            $reason = $request->boolean('revoke_unused_codes') ? $data['reason'] : null;
        }

        $this->plans->setActive($request->user(), $plan, $active, $reason);

        return back()->with('success', $active ? __('Plan :name activated.', ['name' => $plan->name]) : __('Plan :name deactivated.', ['name' => $plan->name]));
    }

    /** @return array<string, mixed> */
    private function formData(?SubscriptionPlan $plan): array
    {
        return [
            'plan' => $plan,
            'accountTypes' => SubscriptionAccountType::values(),
            'durationUnits' => SubscriptionDurationUnit::values(),
            'services' => array_map(fn (CoachService $s) => $s->value, CoachService::cases()),
        ];
    }
}
