<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApprovePaymentRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\Payment;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\PaymentService;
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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return view('admin.payments.index', [
            'payments' => $this->payments->adminQuery(array_filter($filters))->paginate(20)->withQueryString(),
            'filters' => $filters,
            'statuses' => PaymentStatus::values(),
            'methods' => PaymentMethod::values(),
        ]);
    }

    public function show(int $id): View
    {
        $payment = Payment::query()->with(['user:id,name,email', 'receipt', 'reviewer:id,name'])->findOrFail($id);
        $this->authorize('view', $payment);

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
            $result = $this->payments->approve($request->user(), $id, $request->validated()['amount'] ?? null);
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
                'payment' => Payment::query()->with(['user:id,name,email', 'receipt', 'reviewer:id,name'])->findOrFail($id),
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

        return redirect()->route('admin.payments.show', $id)->with('success', 'Payment rejected.');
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
