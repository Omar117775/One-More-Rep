@extends('layouts.dashboard')

@section('title', 'Payment #'.$payment->id)

@section('content')
    @php
        $money = fn (?int $minor) => $minor === null ? '—' : \App\Support\Money::format($minor, $payment->currency);
    @endphp

    @include('admin.partials.one-time-code')

    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">Payment #{{ $payment->id }} — {{ ucfirst($payment->status->value) }}</div>
            <a href="{{ route('admin.payments') }}" class="btn-outline">Back to queue</a>
        </div>
        <x-table>
            <tbody>
                <tr><th>User</th><td>{{ $payment->user?->name }} ({{ $payment->user?->email }}) — {{ ucfirst($payment->account_type->value) }}</td></tr>
                <tr><th>Plan</th><td>{{ $payment->plan_name }} ({{ $payment->duration_value }} {{ $payment->duration_unit }})</td></tr>
                @if ($payment->service)
                    <tr><th>Service / coach</th><td>{{ ucfirst($payment->service->value) }} coaching — {{ $payment->coachDisplayName() ?? '—' }} (relationship #{{ $payment->relationship_id }})</td></tr>
                @endif
                <tr><th>Price</th><td>{{ $money($payment->price_minor) }}</td></tr>
                <tr><th>Discount</th><td>{{ $payment->discount_id ? '− '.$money($payment->discount_minor) : 'None' }}</td></tr>
                @if ($payment->voucher_code)
                    <tr><th>Voucher</th><td><code>{{ $payment->voucher_code }}</code> ({{ rtrim(rtrim(number_format($payment->voucher_percent_bp / 100, 2, '.', ''), '0'), '.') }}%) — − {{ $money($payment->discount_minor) }}</td></tr>
                @endif
                @if ($payment->gateway)
                    <tr><th>Gateway</th><td>{{ ucfirst($payment->gateway) }} — reference {{ $payment->reference }}, order {{ $payment->gateway_order_id ?? '—' }}, transaction {{ $payment->gateway_transaction_id ?? '—' }}@if ($payment->failure_reason) — {{ $payment->failure_reason }}@endif</td></tr>
                @endif
                <tr><th>Amount due</th><td><strong>{{ $money($payment->final_minor) }}</strong></td></tr>
                <tr><th>Method</th><td>{{ $payment->method ? ucwords(str_replace('_', ' ', $payment->method->value)) : 'Not required (nothing to pay)' }}</td></tr>
                <tr><th>Payer account</th><td>{{ $payment->payer_identifier ?? '—' }}</td></tr>
                <tr><th>Transaction reference</th><td>{{ $payment->transaction_reference ?? '—' }}</td></tr>
                <tr><th>Amount reported by payer</th><td>{{ $money($payment->reported_amount_minor) }}</td></tr>
                <tr><th>Transaction date</th><td>{{ $payment->transaction_date?->toDateString() ?? '—' }}</td></tr>
                <tr><th>Evidence</th><td>
                    @if ($payment->hasEvidence())
                        <a href="{{ route('admin.payments.evidence', $payment->id) }}" class="btn-outline btn-xs">Download evidence</a>
                    @else
                        None uploaded
                    @endif
                </td></tr>
                <tr><th>Submitted</th><td>{{ $payment->submitted_at?->utc()->format('Y-m-d H:i') ?? '-' }}{{ $payment->submitted_at ? ' UTC' : '' }}</td></tr>
                @if ($payment->reviewed_at)
                    <tr><th>Reviewed</th><td>{{ $payment->reviewed_at->utc()->format('Y-m-d H:i') }} UTC by {{ $payment->reviewer?->name }}</td></tr>
                @endif
                @if ($payment->rejection_reason)
                    <tr><th>Rejection reason</th><td>{{ $payment->rejection_reason }}</td></tr>
                @endif
                @if ($payment->receipt)
                    <tr><th>Receipt</th><td><a href="{{ route('admin.receipts.show', $payment->receipt->id) }}">{{ $payment->receipt->number }}</a></td></tr>
                @endif
            </tbody>
        </x-table>
    </x-card>

    @if ($payment->refunds->isNotEmpty() || $payment->refund_status !== 'none')
        <x-card title="Refunds and voids" class="mb-lg">
            <x-table>
                <thead><tr><th>#</th><th>Kind</th><th>Amount</th><th>Status</th><th>Reason</th><th>Requested</th><th>Confirmed</th><th></th></tr></thead>
                <tbody>
                    @foreach ($payment->refunds as $refund)
                        <tr>
                            <td>{{ $refund->id }}</td>
                            <td>{{ ucfirst($refund->kind) }}</td>
                            <td>{{ $money($refund->amount_minor) }}</td>
                            <td>{{ ucfirst($refund->status) }}@if ($refund->failure_reason) ({{ $refund->failure_reason }})@endif</td>
                            <td>{{ $refund->reason }}</td>
                            <td>{{ $refund->created_at?->utc()->format('Y-m-d H:i') }} UTC</td>
                            <td>{{ $refund->confirmed_at?->utc()->format('Y-m-d H:i') ?? '—' }}</td>
                            <td>
                                @if (in_array($refund->status, ['requested', 'pending'], true) && $refund->updated_at->lt(now()->subMinutes((int) config('paymob.refund_resolve_grace_minutes', 15))))
                                    <form class="flex gap-sm" action="{{ route('admin.payments.refunds.resolve', [$payment->id, $refund->id]) }}" method="POST" data-confirm="Close this stuck refund as failed? Check the Paymob dashboard first: if Paymob did refund it, nothing is changed here.">
                                        @csrf
                                        <input aria-label="Resolution reason (required)" class="field" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Resolution reason">
                                        <button type="submit" class="btn-outline btn-xs">Resolve as failed</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
            <p class="text-muted fs-secondary p-lg">Refunded so far: <strong>{{ $money($payment->refunded_minor) }}</strong> ({{ $payment->refund_status }}). The receipt is unchanged.</p>
        </x-card>
    @endif

    @if ($payment->gateway && $payment->status === \App\Enums\Enums\PaymentStatus::PAID && $payment->final_minor > $payment->refunded_minor)
        <x-card title="Refund or void" class="mb-lg">
            <div class="p-lg">
                <p class="text-muted fs-secondary mb-md">
                    The refund is sent to Paymob and stays pending until Paymob confirms it. A confirmed full refund cancels the subscription or service this payment bought; a partial refund keeps access. Receipts are never changed.
                </p>
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.payments.refunds.store', $payment->id) }}" method="POST" data-confirm="Send this refund to Paymob? This cannot be undone.">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <select aria-label="Kind" class="field" name="kind">
                        <option value="refund">Refund</option>
                        <option value="void">Void (whole payment)</option>
                    </select>
                    <input aria-label="Amount to refund (e.g. 150.00)" class="field" type="text" name="amount" inputmode="decimal" placeholder="Amount to refund (e.g. 150.00)">
                    <input aria-label="Reason (required)" class="field minw-md" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason (required)">
                    <button type="submit" class="btn-outline">Send refund</button>
                </form>
            </div>
        </x-card>
    @endif

    @if ($payment->status === \App\Enums\Enums\PaymentStatus::SUBMITTED)
        <x-card title="Approve" class="mb-lg">
            <div class="p-lg">
                <p class="text-muted fs-secondary mb-md">
                    Approve only after verifying the transfer in the Vodafone Cash / bank records. A message or the payer's screenshot alone is not proof of payment.
                    @if ($payment->service)
                        Approval issues a receipt and an activation code. Redeeming it starts the coaching service for that coach only; approval is refused if the coach relationship has ended or an open-ended grant exists for the service.
                    @elseif ($payment->account_type === \App\Enums\Enums\SubscriptionAccountType::TRAINEE)
                        Approval issues a receipt and an activation code for the trainee.
                    @else
                        Approval issues a receipt and starts the coach subscription.
                    @endif
                </p>
                @if ($payment->conflictsWithApprovedId)
                    <p class="text-muted fs-secondary mb-md" role="alert"><strong>Reference conflict: conflicts with approved payment #{{ $payment->conflictsWithApprovedId }}.</strong> Approval is refused until that payment is rejected, voided or refunded; re-examine the earlier approval.</p>
                @elseif ($payment->referenceConflict)
                    <p class="text-muted fs-secondary mb-md" role="alert"><strong>Reference conflict - verify payer.</strong> Another live payment uses the same transaction reference. Match the payer against verified contact data before approving.</p>
                @endif
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.payments.approve', $payment->id) }}" method="POST">
                    @csrf
                    @if ($payment->referenceConflict)
                        <label class="flex gap-sm"><input type="checkbox" name="confirm_conflict" value="1" required> I verified the payer</label>
                        <input aria-label="Conflict resolution reason (required)" class="field minw-md" type="text" name="conflict_reason" required minlength="3" maxlength="1000" placeholder="Conflict resolution reason (required)">
                    @endif
                    @if ($payment->final_minor > 0)
                        <input aria-label="Amount received (e.g. 650.00)" class="field" type="text" name="amount" inputmode="decimal" required placeholder="Amount received (e.g. 650.00)">
                    @endif
                    <button type="submit" class="btn-gold btn-compact">Approve</button>
                </form>
            </div>
        </x-card>

        <x-card title="Reject">
            <div class="p-lg">
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.payments.reject', $payment->id) }}" method="POST">
                    @csrf
                    <input aria-label="Reason (required)" class="field minw-md" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason (required)">
                    <button type="submit" class="btn-outline">Reject</button>
                </form>
            </div>
        </x-card>
    @endif
@endsection
