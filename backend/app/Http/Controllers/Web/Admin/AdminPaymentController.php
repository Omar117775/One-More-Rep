<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApprovePaymentRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\RefundPaymentRequest;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\PaymentService;
use App\Services\Payments\RefundService;
use App\Support\Localization\Label;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Payment queue for super admins. The one-time activation code is flashed, never stored. */
class AdminPaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Payment::class);

        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'service' => ['nullable', Rule::enum(CoachService::class)],
            'unredeemable' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $page = ($request->boolean('unredeemable') ? $this->payments->unredeemableServiceQuery() : $this->payments->adminQuery(array_filter($filters)))->paginate(20)->withQueryString();
        $this->payments->markReferenceConflicts($page->items());

        return view('admin.payments.index', [
            'payments' => $page,
            'filters' => $filters,
            'statuses' => PaymentStatus::values(),
            'methods' => PaymentMethod::values(),
            'services' => array_map(fn (CoachService $s) => $s->value, CoachService::cases()),
        ]);
    }

    public function show(int $id): View
    {
        $payment = Payment::query()->with(['user:id,name,email', 'receipt', 'reviewer:id,name', 'relationship.coach.coachProfile', 'refunds'])->findOrFail($id);
        $this->authorize('view', $payment);
        $this->payments->markReferenceConflicts([$payment]);

        return view('admin.payments.show', ['payment' => $payment]);
    }

    /**
     * The one-time activation code is rendered straight from this POST response with no-store
     * headers. It is never put in the session (flash) or in a redirect, so it is not persisted.
     */
    public function approve(ApprovePaymentRequest $request, int $id): RedirectResponse|Response
    {
        $this->authorize('review', Payment::query()->findOrFail($id));

        try {
            $result = $this->payments->approve($request->user(), $id, $request->validated()['amount'] ?? null, $request->boolean('confirm_conflict'), $request->validated()['conflict_reason'] ?? null, $request->validated()['confirmed_payer_contact'] ?? null);
        } catch (ConflictHttpException $e) {
            return redirect()->route('admin.payments.show', $id)->with('error', $e->getMessage());
        }

        $message = "Payment approved. Receipt {$result['receipt']->number} issued.";

        if ($result['activation_code_plain'] === null) {
            return redirect()->route('admin.payments.show', $id)->with('success', $message);
        }

        session()->now('success', $message);

        return response()
            ->view('admin.payments.show', [
                'payment' => Payment::query()->with(['user:id,name,email', 'receipt', 'reviewer:id,name', 'relationship.coach.coachProfile', 'refunds'])->findOrFail($id),
                'activationCode' => $result['activation_code_plain'],
            ])
            ->withHeaders(['Cache-Control' => 'no-store, max-age=0', 'Pragma' => 'no-cache']);
    }

    public function reject(ReasonRequest $request, int $id): RedirectResponse
    {
        $this->authorize('review', Payment::query()->findOrFail($id));

        try {
            $this->payments->reject($request->user(), $id, $request->validated()['reason']);
        } catch (ConflictHttpException $e) {
            return redirect()->route('admin.payments.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.payments.show', $id)->with('success', __('Payment rejected.'));
    }

    /** Refund or void a paid online payment (reason required; the refund is only final once the provider confirms it). */
    public function refund(RefundPaymentRequest $request, RefundService $refunds, int $id): RedirectResponse
    {
        $payment = Payment::query()->findOrFail($id);
        $this->authorize('refund', $payment);

        $data = $request->validated();
        $kind = $data['kind'] ?? PaymentRefund::KIND_REFUND;
        $amount = $kind === PaymentRefund::KIND_VOID ? null : Money::parseMajor((string) $data['amount']);

        if ($kind === PaymentRefund::KIND_REFUND && ($amount === null || $amount <= 0)) {
            return redirect()->route('admin.payments.show', $id)->withInput()->withErrors(['amount' => __('Enter a refund amount greater than zero.')]);
        }

        try {
            $refund = $refunds->request($request->user(), $payment, $kind, $amount, $data['reason'], $data['idempotency_key'] ?? null);
        } catch (ApiException $e) {
            // An amount problem of a refund belongs under the amount field (a void has no amount) (E2E 2026-12-03); anything else is about the payment as a whole.
            if ($kind === PaymentRefund::KIND_REFUND && in_array($e->errorCode, ['refund_amount_invalid', 'refund_amount_exceeds_remaining'], true)) {
                return redirect()->route('admin.payments.show', $id)->withInput()->withErrors(['amount' => $e->getMessage()]);
            }

            return redirect()->route('admin.payments.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.payments.show', $id)->with('success', $refund->status === PaymentRefund::PENDING
            ? __(':kind requested. It is final only after the provider confirms it.', ['kind' => Label::of($kind)])
            : __(':kind recorded.', ['kind' => Label::of($kind)]));
    }

    /** Close a refund stuck requested/pending (after the grace period) as failed; the reason is required and audited. */
    public function resolveRefund(ReasonRequest $request, RefundService $refunds, int $id, int $refund): RedirectResponse
    {
        $payment = Payment::query()->findOrFail($id);
        $this->authorize('refund', $payment);

        try {
            $refunds->resolveStuck($request->user(), $payment, $refund, $request->validated()['reason']);
        } catch (ApiException $e) {
            return redirect()->route('admin.payments.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.payments.show', $id)->with('success', __('The stuck refund was closed as failed.'));
    }

    public function evidence(Request $request, int $id): StreamedResponse
    {
        $payment = Payment::query()->findOrFail($id);
        $this->authorize('viewEvidence', $payment);

        $this->auditLogger->log($request->user(), AuditAction::PAYMENT_EVIDENCE_VIEWED->value, $payment, [
            'payment_id' => $payment->id,
        ]);

        return $this->payments->evidenceResponse($payment);
    }
}
