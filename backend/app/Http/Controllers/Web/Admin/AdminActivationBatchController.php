<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateActivationBatchRequest;
use App\Models\ActivationCodeBatch;
use App\Models\SubscriptionPlan;
use App\Services\Payments\ActivationCodeBatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Plan-code batches: pick an active platform trainee plan from a dropdown, then quantity, expiry and note.
 * The generated codes are never rendered here; view/copy/export is per code or per batch on the codes page.
 */
class AdminActivationBatchController extends Controller
{
    public function __construct(private readonly ActivationCodeBatchService $batches) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ActivationCodeBatch::class);

        $filters = $request->validate(['plan_id' => ['nullable', 'integer', 'min:1']]);
        $page = $this->batches->batchQuery(array_filter($filters))->paginate(20)->withQueryString();
        $this->batches->attachCounts($page->getCollection());

        return view('admin.activation-batches.index', [
            'batches' => $page,
            'filters' => $filters,
            'plans' => $this->generatablePlans(),
        ]);
    }

    public function store(GenerateActivationBatchRequest $request): RedirectResponse
    {
        $this->authorize('create', ActivationCodeBatch::class);

        $data = $request->validated();
        $batch = $this->batches->generate(
            $request->user(),
            SubscriptionPlan::query()->findOrFail($data['plan_id']),
            (int) $data['quantity'],
            isset($data['expires_in_days']) ? (int) $data['expires_in_days'] : null,
            $data['note'] ?? null,
        );

        return redirect()->route('admin.activation-batches.show', $batch->id)
            ->with('success', __('Generated :quantity activation codes (batch #:id).', ['quantity' => $batch->quantity, 'id' => $batch->id]));
    }

    public function show(int $id): View
    {
        $batch = ActivationCodeBatch::query()->with(['plan:id,name', 'creator:id,name'])->findOrFail($id);
        $this->authorize('view', $batch);
        $this->batches->attachCounts([$batch]);

        return view('admin.activation-batches.show', ['batch' => $batch]);
    }

    /** The dropdown: active platform trainee plans only. */
    private function generatablePlans()
    {
        return SubscriptionPlan::query()
            ->where('account_type', 'trainee')->whereNull('service')->where('is_active', true)
            ->orderBy('name_normalized')->orderBy('id')
            ->get(['id', 'name', 'duration_unit', 'duration_value']);
    }
}
