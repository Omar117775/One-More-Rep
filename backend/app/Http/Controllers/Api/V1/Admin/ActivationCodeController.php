<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkRevokeActivationCodesRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\ReissueActivationCodeRequest;
use App\Http\Requests\Admin\StoreAdminActivationCodeRequest;
use App\Http\Resources\ActivationCodeResource;
use App\Models\ActivationCode;
use App\Models\User;
use App\Services\Payments\ActivationCodeBatchService;
use App\Services\Payments\ActivationCodeService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lists codes by prefix and state only. The plaintext is shown once at issue/reissue; an UNUSED plan code can be
 * viewed again through reveal() (decrypted, audited, rate limited) or exported to CSV.
 */
class ActivationCodeController extends Controller
{
    public function __construct(
        private readonly ActivationCodeService $codes,
        private readonly ActivationCodeBatchService $batches,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ActivationCode::class);

        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['unused', 'active', 'redeemed', 'revoked', 'expired'])],
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'source' => ['sometimes', Rule::in(['payment', 'admin_issue', 'batch'])],
            'plan_id' => ['sometimes', 'integer', 'min:1'],
            'batch_id' => ['sometimes', 'integer', 'min:1'],
            'q' => ['sometimes', 'string', 'max:8'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->codes->adminQuery($filters)->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return ActivationCodeResource::collection($page)->response();
    }

    /** Issue a user-bound, multi-item code. The plaintext is returned once and never stored. */
    public function store(StoreAdminActivationCodeRequest $request): JsonResponse
    {
        $this->authorize('create', ActivationCode::class);

        $data = $request->validated();
        $target = User::query()->findOrFail($data['user_id']);

        [$code, $plain] = $this->codes->issueForAdmin($request->user(), $target, $data);

        return response()->json(['data' => [
            ...(new ActivationCodeResource($code))->resolve($request),
            'code' => $plain,
        ]], 201, ['Cache-Control' => 'no-store']);
    }

    public function revoke(ReasonRequest $request, int $code): JsonResponse
    {
        $model = ActivationCode::query()->findOrFail($code);
        $this->authorize('revoke', $model);

        return (new ActivationCodeResource($this->codes->revoke($request->user(), $model, $request->validated()['reason'])))->response();
    }

    public function reissue(ReissueActivationCodeRequest $request, int $code): JsonResponse
    {
        $model = ActivationCode::query()->findOrFail($code);
        $this->authorize('reissue', $model);

        [$replacement, $plain] = $this->codes->reissue($request->user(), $model, $request->validated()['reason'], $request->validated()['override_reason'] ?? null);

        return response()->json(['data' => [
            ...(new ActivationCodeResource($replacement))->resolve($request),
            'code' => $plain,
        ]], 201, ['Cache-Control' => 'no-store']);
    }

    /** One unused plan code in plaintext. POST (not GET) so it is never cached or prefetched; always no-store. */
    public function reveal(Request $request, int $code): JsonResponse
    {
        $model = ActivationCode::query()->findOrFail($code);
        $this->authorize('reveal', $model);

        return response()->json(['data' => [
            'id' => $model->id,
            'code' => $this->batches->reveal($request->user(), $model),
        ]], 200, ['Cache-Control' => 'no-store, max-age=0', 'Pragma' => 'no-cache']);
    }

    /** CSV (streamed) of the unused codes of a plan or a batch. */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', ActivationCode::class);

        $filters = $request->validate([
            'plan_id' => ['sometimes', 'integer', 'min:1', 'exists:subscription_plans,id'],
            'batch_id' => ['sometimes', 'integer', 'min:1', 'exists:activation_code_batches,id'],
        ]);

        return $this->batches->exportCsv($request->user(), $filters);
    }

    /** Revoke unused plan codes by id list or by batch, with a reason. */
    public function bulkRevoke(BulkRevokeActivationCodesRequest $request): JsonResponse
    {
        $this->authorize('bulkRevoke', ActivationCode::class);

        $count = $this->batches->bulkRevoke($request->user(), $request->codeIds(), $request->batchId(), $request->validated()['reason']);

        return response()->json(['data' => ['revoked' => $count]]);
    }
}
