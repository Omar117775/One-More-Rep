@extends('layouts.dashboard')

@section('title', 'Payment #'.$payment->id)

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
        $money = fn (?int $minor) => $minor === null ? '—' : \App\Support\Money::format($minor, $payment->currency);
    @endphp

    @include('admin.partials.one-time-code')

    @if ($errors->any())
        <div class="alert alert-error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="table-card" style="margin-bottom: 24px;">
        <div class="table-header">
            <div class="table-title">Payment #{{ $payment->id }} — {{ ucfirst($payment->status->value) }}</div>
            <a href="{{ route('admin.payments') }}" class="btn-outline">Back to queue</a>
        </div>
        <table>
            <tbody>
                <tr><th>User</th><td>{{ $payment->user?->name }} ({{ $payment->user?->email }}) — {{ ucfirst($payment->account_type->value) }}</td></tr>
                <tr><th>Plan</th><td>{{ $payment->plan_name }} ({{ $payment->duration_value }} {{ $payment->duration_unit }})</td></tr>
                <tr><th>Price</th><td>{{ $money($payment->price_minor) }}</td></tr>
                <tr><th>Discount</th><td>{{ $payment->discount_id ? '− '.$money($payment->discount_minor) : 'None' }}</td></tr>
                <tr><th>Amount due</th><td><strong>{{ $money($payment->final_minor) }}</strong></td></tr>
                <tr><th>Method</th><td>{{ $payment->method ? ucwords(str_replace('_', ' ', $payment->method->value)) : 'Not required (nothing to pay)' }}</td></tr>
                <tr><th>Payer account</th><td>{{ $payment->payer_identifier ?? '—' }}</td></tr>
                <tr><th>Transaction reference</th><td>{{ $payment->transaction_reference ?? '—' }}</td></tr>
                <tr><th>Amount reported by payer</th><td>{{ $money($payment->reported_amount_minor) }}</td></tr>
                <tr><th>Transaction date</th><td>{{ $payment->transaction_date?->toDateString() ?? '—' }}</td></tr>
                <tr><th>Evidence</th><td>
                    @if ($payment->hasEvidence())
                        <a href="{{ route('admin.payments.evidence', $payment->id) }}" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px;">Download evidence</a>
                    @else
                        None uploaded
                    @endif
                </td></tr>
                <tr><th>Submitted</th><td>{{ $payment->submitted_at->utc()->format('Y-m-d H:i') }} UTC</td></tr>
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
        </table>
    </div>

    @if ($payment->status === \App\Enums\Enums\PaymentStatus::SUBMITTED)
        <div class="table-card" style="margin-bottom: 24px;">
            <div class="table-header"><div class="table-title">Approve</div></div>
            <div style="padding: 24px;">
                <p style="color: var(--neutral-gray); font-size: 13px; margin-bottom: 16px;">
                    Approve only after verifying the transfer in the Vodafone Cash / bank records. A WhatsApp message or the payer's screenshot alone is not proof of payment.
                    @if ($payment->account_type === \App\Enums\Enums\SubscriptionAccountType::TRAINEE)
                        Approval issues a receipt and an activation code for the trainee.
                    @else
                        Approval issues a receipt and starts the coach subscription.
                    @endif
                </p>
                <form action="{{ route('admin.payments.approve', $payment->id) }}" method="POST" style="display: flex; gap: 10px; flex-wrap: wrap;">
                    @csrf
                    @if ($payment->final_minor > 0)
                        <input type="text" name="amount" inputmode="decimal" required placeholder="Amount received (e.g. 650.00)" style="{{ $fieldStyle }}">
                    @endif
                    <button type="submit" class="btn-gold" style="padding: 8px 14px;">Approve</button>
                </form>
            </div>
        </div>

        <div class="table-card">
            <div class="table-header"><div class="table-title">Reject</div></div>
            <div style="padding: 24px;">
                <form action="{{ route('admin.payments.reject', $payment->id) }}" method="POST" style="display: flex; gap: 10px; flex-wrap: wrap;">
                    @csrf
                    <input type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason (required)" style="{{ $fieldStyle }} min-width: 320px;">
                    <button type="submit" class="btn-outline">Reject</button>
                </form>
            </div>
        </div>
    @endif
@endsection
