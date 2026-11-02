<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Resources\ActivationCodeResource;
use App\Models\ActivationCode;
use App\Services\Payments\ActivationCodeService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lists codes by prefix and state only; the plaintext is shown once at issue/reissue. */
class ActivationCodeController extends Controller
{
    public function __construct(private readonly ActivationCodeService $codes) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ActivationCode::class);

        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'redeemed', 'revoked', 'expired'])],
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->codes->adminQuery($filters)->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return ActivationCodeResource::collection($page)->response();
    }

    public function revoke(ReasonRequest $request, int $code): JsonResponse
    {
        $model = ActivationCode::query()->findOrFail($code);
        $this->authorize('revoke', $model);

        return (new ActivationCodeResource($this->codes->revoke($request->user(), $model, $request->validated()['reason'])))->response();
    }

    public function reissue(ReasonRequest $request, int $code): JsonResponse
    {
        $model = ActivationCode::query()->findOrFail($code);
        $this->authorize('reissue', $model);

        [$replacement, $plain] = $this->codes->reissue($request->user(), $model, $request->validated()['reason']);

        return response()->json(['data' => [
            ...(new ActivationCodeResource($replacement))->resolve($request),
            'code' => $plain,
        ]], 201, ['Cache-Control' => 'no-store']);
    }
}
