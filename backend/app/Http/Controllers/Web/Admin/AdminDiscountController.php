<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\StoreDiscountRequest;
use App\Models\Discount;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\DiscountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminDiscountController extends Controller
{
    public function __construct(private readonly DiscountService $discounts) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Discount::class);

        $filters = $request->validate(['status' => ['nullable', Rule::in(['available', 'consumed', 'revoked'])]]);

        return view('admin.discounts.index', [
            'discounts' => $this->discounts->adminQuery(array_filter($filters))->paginate(20)->withQueryString(),
            'filters' => $filters,
            'trainees' => User::query()->whereHas('roles', fn ($q) => $q->where('name', 'trainee'))->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name', 'email']),
            'plans' => SubscriptionPlan::query()->where('account_type', 'trainee')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreDiscountRequest $request): RedirectResponse
    {
        $this->authorize('create', Discount::class);

        $this->discounts->create($request->user(), $request->discountData());

        return redirect()->route('admin.discounts')->with('success', __('Discount created.'));
    }

    public function revoke(ReasonRequest $request, int $id): RedirectResponse
    {
        $discount = Discount::query()->findOrFail($id);
        $this->authorize('revoke', $discount);

        $this->discounts->revoke($request->user(), $discount, $request->validated()['reason']);

        return redirect()->route('admin.discounts')->with('success', __('Discount revoked.'));
    }
}
