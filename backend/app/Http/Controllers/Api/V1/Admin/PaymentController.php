<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApprovePaymentRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\RefundPaymentRequest;
use App\Http\Resources\ActivationCodeResource;
use App\Http\Resources\PaymentRefundResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ReceiptResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\PaymentService;
use App\Services\Payments\RefundService;
use App\Support\Money;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Super-admin payment queue and review. */
class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Payment::class);

        $filters = $request->validate([
            'status' => ['sometimes', Rule::enum(PaymentStatus::class)],
            'method' => ['sometimes', Rule::enum(PaymentMethod::class)],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'service' => ['sometimes', Rule::enum(CoachService::class)],
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->payments->adminQuery($filters)->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        $this->payments->markReferenceConflicts($page->items());

        return PaymentResource::collection($page)->response();
    }

    public function show(int $payment): JsonResponse
    {
        $model = Payment::query()->with(['receipt:id,payment_id,number', 'relationship.coach.coachProfile', 'refunds'])->findOrFail($payment);
        $this->authorize('view', $model);
        $this->payments->markReferenceConflicts([$model]);

        return (new PaymentResource($model))->response();
    }

    public function approve(ApprovePaymentRequest $request, int $payment): JsonResponse
    {
        $this->authorize('review', Payment::findOrFail($payment));

        $result = $this->payments->approve($request->user(), $payment, $request->validated()['amount'] ?? null, $request->boolean('confirm_conflict'), $request->validated()['conflict_reason'] ?? null, $request->validated()['confirmed_payer_contact'] ?? null);
        $result['payment']->load(['receipt:id,payment_id,number', 'relationship.coach.coachProfile']);

        $data = [
            'payment' => (new PaymentResource($result['payment']))->resolve($request),
            'receipt' => (new ReceiptResource($result['receipt']->load(['lines', 'payment.relationship.coach.coachProfile'])))->resolve($request),
            'subscription' => $result['subscription'] ? (new SubscriptionResource($result['subscription']))->resolve($request) : null,
            'activation_code' => null,
        ];

        if ($result['activation_code'] !== null) {
            // The plaintext exists only in this response; it is never stored or logged.
            $data['activation_code'] = [
                ...(new ActivationCodeResource($result['activation_code']))->resolve($request),
                'code' => $result['activation_code_plain'],
            ];
        }

        return response()->json(['data' => $data], 200, ['Cache-Control' => 'no-store']);
    }

    public function reject(ReasonRequest $request, int $payment): JsonResponse
    {
        $this->authorize('review', Payment::findOrFail($payment));

        $rejected = $this->payments->reject($request->user(), $payment, $request->validated()['reason']);

        $rejected->load(['receipt:id,payment_id,number', 'relationship.coach.coachProfile']);

        return (new PaymentResource($rejected))->response();
    }

    public function refunds(int $payment): JsonResponse
    {
        $model = Payment::query()->findOrFail($payment);
        $this->authorize('refund', $model);

        return PaymentRefundResource::collection($model->refunds()->get())->response();
    }

    /** Refund or void a paid online payment. 201 with the refund (pending until the provider confirms by callback). */
    public function refund(RefundPaymentRequest $request, RefundService $refunds, int $payment): JsonResponse
    {
        $model = Payment::query()->findOrFail($payment);
        $this->authorize('refund', $model);

        $data = $request->validated();
        $kind = $data['kind'] ?? PaymentRefund::KIND_REFUND;
        $amount = $kind === PaymentRefund::KIND_VOID ? null : Money::parseMajor((string) $data['amount']);

        if ($kind === PaymentRefund::KIND_REFUND && ($amount === null || $amount <= 0)) {
            throw ValidationException::withMessages(['amount' => __('Enter a refund amount greater than zero.')]);
        }

        $refund = $refunds->request($request->user(), $model, $kind, $amount, $data['reason'], $data['idempotency_key'] ?? null);

        return (new PaymentRefundResource($refund))->response()->setStatusCode(201);
    }

    /** Close a refund stuck requested/pending (grace period) as failed. Never marks anything succeeded. */
    public function resolveRefund(ReasonRequest $request, RefundService $refunds, int $payment, int $refund): JsonResponse
    {
        $model = Payment::query()->findOrFail($payment);
        $this->authorize('refund', $model);

        return (new PaymentRefundResource($refunds->resolveStuck($request->user(), $model, $refund, $request->validated()['reason'])))->response();
    }

    public function evidence(Request $request, int $payment): StreamedResponse
    {
        $model = Payment::query()->findOrFail($payment);
        $this->authorize('viewEvidence', $model);

        $this->auditLogger->log($request->user(), AuditAction::PAYMENT_EVIDENCE_VIEWED->value, $model, [
            'payment_id' => $model->id,
        ]);

        return $this->payments->evidenceResponse($model);
    }
}
