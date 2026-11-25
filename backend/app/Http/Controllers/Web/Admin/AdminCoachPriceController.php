<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\CoachPlanPrice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\CoachPlanPriceService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Coach-specific service plan prices (owner decision I). Append-only; a change keeps the old row as history. */
class AdminCoachPriceController extends Controller
{
    public function __construct(private readonly CoachPlanPriceService $prices) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', CoachPlanPrice::class);

        $filters = $request->validate(['coach_id' => ['nullable', 'integer', 'min:1']]);

        return view('admin.coach-prices.index', [
            'prices' => $this->prices->adminQuery(array_filter($filters))->paginate(20)->withQueryString(),
            'filters' => $filters,
            'plans' => SubscriptionPlan::query()->whereNotNull('service')->where('account_type', 'trainee')->orderBy('name')->get(['id', 'name', 'service', 'price_minor', 'currency']),
            'coaches' => User::query()->whereHas('roles', fn ($q) => $q->where('name', 'coach'))->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', CoachPlanPrice::class);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'min:1'],
            'coach_id' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'is_available' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $minor = Money::parseMajor($data['price']);

        if ($minor === null) {
            throw ValidationException::withMessages(['price' => __('Enter the price like 150.00.')]);
        }

        $this->prices->set(
            $request->user(),
            SubscriptionPlan::query()->findOrFail($data['plan_id']),
            User::query()->findOrFail($data['coach_id']),
            $minor,
            $request->boolean('is_available', true),
            $data['reason'] ?? null,
        );

        return redirect()->route('admin.coach-prices')->with('success', __('Coach price saved.'));
    }

    public function deactivate(Request $request, int $id): RedirectResponse
    {
        $price = CoachPlanPrice::query()->findOrFail($id);
        $this->authorize('deactivate', $price);

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;
        $this->prices->deactivate($request->user(), $price, $reason);

        return redirect()->route('admin.coach-prices')->with('success', __('Coach price removed; the plan price applies again.'));
    }
}
