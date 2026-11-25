<?php

namespace App\Http\Controllers\Web\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkRevokeActivationCodesRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\StoreAdminActivationCodeRequest;
use App\Models\ActivationCode;
use App\Models\CoachTraineeRelationship;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\ActivationCodeBatchService;
use App\Services\Payments\ActivationCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lists codes by prefix and status. A one-time code is rendered once from the POST response and never stored in
 * plaintext; an UNUSED plan code can be viewed again (reveal, audited) or exported to CSV.
 */
class AdminActivationCodeController extends Controller
{
    public function __construct(
        private readonly ActivationCodeService $codes,
        private readonly ActivationCodeBatchService $batches,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ActivationCode::class);

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['unused', 'active', 'redeemed', 'revoked', 'expired'])],
            'source' => ['nullable', Rule::in(['payment', 'admin_issue', 'batch'])],
            'plan_id' => ['nullable', 'integer', 'min:1'],
            'batch_id' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:8'],
        ]);

        return view('admin.activation-codes.index', $this->listing($filters) + [
            'prefillUser' => $request->integer('user_id') ?: null,
            'prefillRequest' => $request->integer('activation_request_id') ?: null,
        ]);
    }

    /** @param array<string, mixed> $filters */
    private function listing(array $filters, ?string $activationCode = null): array
    {
        return [
            'codes' => $this->codes->adminQuery(array_filter($filters))->paginate(20)->withQueryString(),
            'filters' => $filters,
            'activationCode' => $activationCode,
            'prefillUser' => null,
            'prefillRequest' => null,
            'trainees' => User::query()->whereHas('roles', fn ($q) => $q->where('name', 'trainee'))->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name', 'email']),
            'filterPlans' => SubscriptionPlan::query()->where('account_type', 'trainee')->whereNull('service')->orderBy('name')->get(['id', 'name']),
            'platformPlans' => SubscriptionPlan::query()->where('account_type', 'trainee')->whereNull('service')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'servicePlans' => SubscriptionPlan::query()->where('account_type', 'trainee')->whereNotNull('service')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'service']),
            'relationships' => CoachTraineeRelationship::query()->active()->with(['coach:id,name', 'trainee:id,name'])->orderByDesc('id')->limit(500)->get(),
        ];
    }

    /** The plaintext is rendered from this POST response only (no session, no redirect). */
    public function store(Request $request): Response
    {
        $this->authorize('create', ActivationCode::class);

        // Blank item rows of the form are dropped before validation.
        $request->merge(['items' => array_values(array_filter((array) $request->input('items', []), fn ($row) => is_array($row) && ! empty($row['plan_id'])))]);
        $data = $request->validate((new StoreAdminActivationCodeRequest)->rules());

        [$code, $plain] = $this->codes->issueForAdmin($request->user(), User::query()->findOrFail($data['user_id']), $data);

        session()->now('success', "Activation code issued (prefix {$code->prefix}).");

        return response()
            ->view('admin.activation-codes.index', $this->listing([], $plain) + ['prefillUser' => null, 'prefillRequest' => null])
            ->withHeaders(['Cache-Control' => 'no-store, max-age=0', 'Pragma' => 'no-cache']);
    }

    public function revoke(ReasonRequest $request, int $id): RedirectResponse
    {
        $code = ActivationCode::query()->findOrFail($id);
        $this->authorize('revoke', $code);

        $this->codes->revoke($request->user(), $code, $request->validated()['reason']);

        return redirect()->route('admin.activation-codes')->with('success', __('Activation code revoked.'));
    }

    /** The replacement plaintext is rendered from this POST response only (no session, no redirect). */
    public function reissue(ReasonRequest $request, int $id): Response
    {
        $code = ActivationCode::query()->findOrFail($id);
        $this->authorize('reissue', $code);

        [$replacement, $plain] = $this->codes->reissue($request->user(), $code, $request->validated()['reason']);

        session()->now('success', "Replacement code issued (prefix {$replacement->prefix}).");

        return response()
            ->view('admin.activation-codes.index', $this->listing([], $plain))
            ->withHeaders(['Cache-Control' => 'no-store, max-age=0', 'Pragma' => 'no-cache']);
    }

    /** The plaintext of ONE unused plan code, rendered from this POST response only (no session, no redirect). */
    public function reveal(Request $request, int $id): Response|RedirectResponse
    {
        $code = ActivationCode::query()->with('plan:id,name')->findOrFail($id);
        $this->authorize('reveal', $code);

        try {
            $plain = $this->batches->reveal($request->user(), $code);
        } catch (ApiException $e) {
            return redirect()->route('admin.activation-codes')->with('error', $e->getMessage());
        }

        return response()
            ->view('admin.activation-codes.reveal', ['code' => $code, 'plain' => $plain])
            ->withHeaders(['Cache-Control' => 'no-store, max-age=0', 'Pragma' => 'no-cache']);
    }

    /** CSV of the unused codes of a plan or a batch (audited, rate limited, streamed). */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', ActivationCode::class);

        $filters = $request->validate([
            'plan_id' => ['nullable', 'integer', 'min:1', 'exists:subscription_plans,id'],
            'batch_id' => ['nullable', 'integer', 'min:1', 'exists:activation_code_batches,id'],
        ]);

        return $this->batches->exportCsv($request->user(), array_filter($filters));
    }

    public function bulkRevoke(BulkRevokeActivationCodesRequest $request): RedirectResponse
    {
        $this->authorize('bulkRevoke', ActivationCode::class);

        $count = $this->batches->bulkRevoke($request->user(), $request->codeIds(), $request->batchId(), $request->validated()['reason']);

        return redirect()->route('admin.activation-codes')->with('success', __('Revoked :count activation code(s).', ['count' => $count]));
    }
}
