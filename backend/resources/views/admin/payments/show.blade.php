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
                        <a href="{{ route('admin.payments.evidence', $payment->id) }}" class="btn-outline btn-xs">Download evidence</a>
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
        </x-table>
    </x-card>

    @if ($payment->status === \App\Enums\Enums\PaymentStatus::SUBMITTED)
        <x-card title="Approve" class="mb-lg">
            <div class="p-lg">
                <p class="text-muted fs-secondary mb-md">
                    Approve only after verifying the transfer in the Vodafone Cash / bank records. A WhatsApp message or the payer's screenshot alone is not proof of payment.
                    @if ($payment->account_type === \App\Enums\Enums\SubscriptionAccountType::TRAINEE)
                        Approval issues a receipt and an activation code for the trainee.
                    @else
                        Approval issues a receipt and starts the coach subscription.
                    @endif
                </p>
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.payments.approve', $payment->id) }}" method="POST">
                    @csrf
                    @if ($payment->final_minor > 0)
                        <input class="field" type="text" name="amount" inputmode="decimal" required placeholder="Amount received (e.g. 650.00)">
                    @endif
                    <button type="submit" class="btn-gold btn-compact">Approve</button>
                </form>
            </div>
        </x-card>

        <x-card title="Reject">
            <div class="p-lg">
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.payments.reject', $payment->id) }}" method="POST">
                    @csrf
                    <input class="field minw-md" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason (required)">
                    <button type="submit" class="btn-outline">Reject</button>
                </form>
            </div>
        </x-card>
    @endif
@endsection
