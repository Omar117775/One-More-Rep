<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShortReasonRequest;
use App\Models\ActivationRequest;
use App\Services\Activation\ActivationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Queue of activation requests. Issuing a code starts from the row (prefilled form on the codes page). */
class AdminActivationRequestController extends Controller
{
    public function __construct(private readonly ActivationService $activation) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ActivationRequest::class);

        $filters = $request->validate(['status' => ['nullable', Rule::in(['pending', 'fulfilled', 'canceled'])]]);

        return view('admin.activation-requests.index', [
            'requests' => ActivationRequest::query()
                ->with('user:id,name,email')
                ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderBy('created_at')
                ->orderBy('id')
                ->paginate(20)
                ->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function cancel(ShortReasonRequest $request, int $id): RedirectResponse
    {
        $model = ActivationRequest::query()->findOrFail($id);
        $this->authorize('cancel', $model);

        $this->activation->cancelRequest($request->user(), $model, $request->validated()['reason']);

        return redirect()->route('admin.activation-requests')->with('success', __('Activation request canceled.'));
    }
}
