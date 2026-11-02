<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\ActivationCode;
use App\Services\Payments\ActivationCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Lists codes by prefix and status only. A replacement code is flashed once and never stored in plaintext. */
class AdminActivationCodeController extends Controller
{
    public function __construct(private readonly ActivationCodeService $codes) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ActivationCode::class);

        $filters = $request->validate(['status' => ['nullable', Rule::in(['active', 'redeemed', 'revoked', 'expired'])]]);

        return view('admin.activation-codes.index', $this->listing($filters));
    }

    /** @param array<string, mixed> $filters */
    private function listing(array $filters, ?string $activationCode = null): array
    {
        return [
            'codes' => $this->codes->adminQuery(array_filter($filters))->paginate(20)->withQueryString(),
            'filters' => $filters,
            'activationCode' => $activationCode,
        ];
    }

    public function revoke(ReasonRequest $request, int $id): RedirectResponse
    {
        $code = ActivationCode::query()->findOrFail($id);
        $this->authorize('revoke', $code);

        $this->codes->revoke($request->user(), $code, $request->validated()['reason']);

        return redirect()->route('admin.activation-codes')->with('success', 'Activation code revoked.');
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
}
