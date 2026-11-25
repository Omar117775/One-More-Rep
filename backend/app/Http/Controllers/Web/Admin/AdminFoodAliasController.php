<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\AliasStatus;
use App\Http\Controllers\Controller;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Services\Nutrition\Food\FoodService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Review queue of food aliases (super admin): approve single or bulk; reject = delete (audited). */
class AdminFoodAliasController extends Controller
{
    public function __construct(private readonly FoodService $foods) {}

    public function index(Request $request): View
    {
        $this->authorize('manage', Food::class);

        $filters = $request->validate(['status' => ['nullable', Rule::enum(AliasStatus::class)]]);
        $status = $filters['status'] ?? AliasStatus::PENDING->value;

        $aliases = FoodAlias::query()
            ->with('food')
            ->where('status', $status)
            ->whereIn('food_id', Food::query()->select('id'))
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.food-aliases.index', ['aliases' => $aliases, 'status' => $status]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $this->authorize('manage', Food::class);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ]);

        $count = $this->foods->approveAliases($request->user(), array_map('intval', $data['ids']));

        return back()->with('success', $count === 1 ? __('1 alias approved.') : __(':count aliases approved.', ['count' => $count]));
    }
}
