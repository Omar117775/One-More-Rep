@extends('layouts.dashboard')

@section('title', __('Payment #:id', ['id' => $payment->id]))

@section('content')
    @php
        $money = fn (?int $minor) => $minor === null ? '—' : \App\Support\Money::display($minor, $payment->currency);
    @endphp

    @include('admin.partials.one-time-code')

    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">{{ __('Payment #:id — :status', ['id' => $payment->id, 'status' => Label::of($payment->status->value)]) }}</div>
            <a href="{{ route('admin.payments') }}" class="btn-outline">{{ __('Back to queue') }}</a>
        </div>
        <x-table>
            <tbody>
                <tr><th>{{ __('User') }}</th><td>{{ $payment->user?->name }} (<bdi><bdi>{{ $payment->user?->email }}</bdi></bdi>) — {{ Label::of($payment->account_type->value) }}</td></tr>
                <tr><th>{{ __('Plan') }}</th><td>{{ $payment->plan_name }} ({{ $payment->duration_value }} {{ Label::lower($payment->duration_unit) }})</td></tr>
                @if ($payment->service)
                    <tr><th>{{ __('Service / coach') }}</th><td>{{ __(':service coaching — :coachDisplayName (relationship #:relationship_id)', ['service' => Label::of($payment->service->value), 'coachDisplayName' => $payment->coachDisplayName() ?? '—', 'relationship_id' => $payment->relationship_id]) }}</td></tr>
                @endif
                <tr><th>{{ __('Price') }}</th><td>{{ $money($payment->price_minor) }}</td></tr>
                {{-- E2E 2026-12-03: "Discount: none" sat above the voucher line. The legacy id-based discount row is shown only without a voucher. --}}
                @if ($payment->voucher_code)
                    <tr><th>{{ __('Voucher') }}</th><td><code>{{ $payment->voucher_code }}</code> ({{ rtrim(rtrim(number_format($payment->voucher_percent_bp / 100, 2, '.', ''), '0'), '.') }}%) — − {{ $money($payment->discount_minor) }}</td></tr>
                @else
                    <tr><th>{{ __('Discount') }}</th><td>{{ $payment->discount_id ? '− '.$money($payment->discount_minor) : __('None') }}</td></tr>
                @endif
                @if ($payment->gateway)
                    <tr><th>{{ __('Gateway') }}</th><td>@if ($payment->gateway === 'mock')<span class="badge badge-gold">{{ __('Test payment') }}</span> @endif{{ __(':gateway — reference :reference, order :gateway_order_id, transaction :gateway_transaction_id', ['gateway' => Label::of($payment->gateway), 'reference' => $payment->reference, 'gateway_order_id' => $payment->gateway_order_id ?? '—', 'gateway_transaction_id' => $payment->gateway_transaction_id ?? '—']) }}@if ($payment->failure_reason) — {{ $payment->failure_reason }}@endif</td></tr>
                @endif
                <tr><th>{{ __('Amount due') }}</th><td><strong>{{ $money($payment->final_minor) }}</strong></td></tr>
                <tr><th>{{ __('Method') }}</th><td>{{ $payment->method ? Label::words($payment->method->value) : __('Not required (nothing to pay)') }}</td></tr>
                <tr><th>{{ __('Payer account') }}</th><td>{{ $payment->payer_identifier ?? '—' }}</td></tr>
                <tr><th>{{ __('Transaction reference') }}</th><td>{{ $payment->transaction_reference ?? '—' }}</td></tr>
                <tr><th>{{ __('Amount reported by payer') }}</th><td>{{ $money($payment->reported_amount_minor) }}</td></tr>
                <tr><th>{{ __('Transaction date') }}</th><td>{{ $payment->transaction_date?->toDateString() ?? '—' }}</td></tr>
                <tr><th>{{ __('Evidence') }}</th><td>
                    @if ($payment->hasEvidence())
                        <a href="{{ route('admin.payments.evidence', $payment->id) }}" class="btn-outline btn-xs">{{ __('Download evidence') }}</a>
                    @else
                        {{ __('None uploaded') }}
                    @endif
                </td></tr>
                <tr><th>{{ __('Submitted at') }}</th><td>{{ $payment->submitted_at?->utc()->format('Y-m-d H:i') ?? '-' }}{{ $payment->submitted_at ? ' UTC' : '' }}</td></tr>
                @if ($payment->reviewed_at)
                    <tr><th>{{ __('Reviewed') }}</th><td>{{ __(':utc UTC by :name', ['utc' => $payment->reviewed_at->utc()->format('Y-m-d H:i'), 'name' => $payment->reviewer?->name]) }}</td></tr>
                @endif
                @if ($payment->rejection_reason)
                    <tr><th>{{ __('Rejection reason') }}</th><td>{{ $payment->rejection_reason }}</td></tr>
                @endif
                @if ($payment->receipt)
                    <tr><th>{{ __('Receipt') }}</th><td><a href="{{ route('admin.receipts.show', $payment->receipt->id) }}"><bdi>{{ $payment->receipt->number }}</bdi></a></td></tr>
                @endif
            </tbody>
        </x-table>
    </x-card>

    @if ($payment->refunds->isNotEmpty() || $payment->refund_status !== 'none')
        <x-card :title="__('Refunds and voids')" class="mb-lg">
            <x-table>
                <thead><tr><th>#</th><th>{{ __('Kind') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Requested') }}</th><th>{{ __('Confirmed') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($payment->refunds as $refund)
                        <tr>
                            <td>{{ $refund->id }}</td>
                            <td>{{ Label::of($refund->kind) }}</td>
                            <td>{{ $money($refund->amount_minor) }}</td>
                            <td>{{ Label::of($refund->status) }}@if ($refund->failure_reason) ({{ $refund->failure_reason }})@endif</td>
                            <td>{{ $refund->reason }}</td>
                            <td>{{ __(':utc UTC', ['utc' => $refund->created_at?->utc()->format('Y-m-d H:i')]) }}</td>
                            <td>{{ $refund->confirmed_at?->utc()->format('Y-m-d H:i') ?? '—' }}</td>
                            <td>
                                @if (in_array($refund->status, ['requested', 'pending'], true) && $refund->updated_at->lt(now()->subMinutes((int) config('payments.refund_resolve_grace_minutes', 15))))
                                    <form class="flex gap-sm" action="{{ route('admin.payments.refunds.resolve', [$payment->id, $refund->id]) }}" method="POST" data-confirm="{{ __('Close this stuck refund as failed? Check the provider records first: if the provider did refund it, nothing is changed here.') }}">
                                        @csrf
                                        <input aria-label="{{ __('Resolution reason (required)') }}" class="field" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="{{ __('Resolution reason') }}">
                                        <button type="submit" class="btn-outline btn-xs">{{ __('Resolve as failed') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
            <p class="text-muted fs-secondary p-lg">{{ __('Refunded so far:') }} <strong>{{ $money($payment->refunded_minor) }}</strong> {{ __('(:refund_status). The receipt is unchanged.', ['refund_status' => Label::lower($payment->refund_status)]) }}</p>
        </x-card>
    @endif

    @if ($payment->gateway && $payment->status === \App\Enums\Enums\PaymentStatus::PAID && $payment->final_minor > $payment->refunded_minor)
        <x-card :title="__('Refund or void')" class="mb-lg">
            <div class="p-lg">
                <p class="text-muted fs-secondary mb-md">
                    {{ __('The refund is sent to the provider and stays pending until the provider confirms it. A confirmed full refund cancels the subscription or service this payment bought; a partial refund keeps access. Receipts are never changed.') }}
                </p>
                <form class="form-stack maxw-lg" action="{{ route('admin.payments.refunds.store', $payment->id) }}" method="POST" data-confirm="{{ __('Send this refund to the provider? This cannot be undone.') }}">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <div class="form-row">
                        <x-form.select name="kind" id="f-refund-kind" :label="__('Kind')" :options="['refund' => __('Refund'), 'void' => __('Void (whole payment)')]" />
                        <x-form.input name="amount" id="f-refund-amount" :label="__('Amount to refund (e.g. 150.00)')" inputmode="decimal" />
                    </div>
                    <x-form.input name="reason" id="f-refund-reason" :label="__('Reason (required)')" required minlength="3" maxlength="1000" />
                    <div class="form-actions"><button type="submit" class="btn-outline">{{ __('Send refund') }}</button></div>
                </form>
            </div>
        </x-card>
    @endif

    @if ($payment->status === \App\Enums\Enums\PaymentStatus::SUBMITTED)
        <x-card :title="__('Approve')" class="mb-lg">
            <div class="p-lg">
                <p class="text-muted fs-secondary mb-md">
                    {{ __('Approve only after verifying the transfer in the Vodafone Cash / bank records. A message or the payer\'s screenshot alone is not proof of payment.') }}
                    @if ($payment->service)
                        {{ __('Approval issues a receipt and an activation code. Redeeming it starts the coaching service for that coach only; approval is refused if the coach relationship has ended or an open-ended grant exists for the service.') }}
                    @elseif ($payment->account_type === \App\Enums\Enums\SubscriptionAccountType::TRAINEE)
                        {{ __('Approval issues a receipt and an activation code for the trainee.') }}
                    @else
                        {{ __('Approval issues a receipt and starts the coach subscription.') }}
                    @endif
                </p>
                @if ($payment->conflictsWithApprovedId)
                    <p class="text-muted fs-secondary mb-md" role="alert"><strong>{{ __('Reference conflict: conflicts with approved payment #:conflictsWithApprovedId.', ['conflictsWithApprovedId' => $payment->conflictsWithApprovedId]) }}</strong> {{ __('Approval is refused until that payment is rejected, voided or refunded; re-examine the earlier approval.') }}</p>
                @elseif ($payment->referenceConflict)
                    <p class="text-muted fs-secondary mb-md" role="alert"><strong>{{ __('Reference conflict - verify payer.') }}</strong> {{ __('Another live payment uses the same transaction reference. Match the payer against verified contact data before approving.') }}</p>
                @endif
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.payments.approve', $payment->id) }}" method="POST">
                    @csrf
                    @if ($payment->referenceConflict)
                        <label class="flex gap-sm"><input type="checkbox" name="confirm_conflict" value="1" required> {{ __('I verified the payer') }}</label>
                        <input aria-label="{{ __('Conflict resolution reason (required)') }}" class="field minw-md" type="text" name="conflict_reason" required minlength="3" maxlength="1000" placeholder="{{ __('Conflict resolution reason (required)') }}">
                    @endif
                    @if ($payment->final_minor > 0)
                        <input aria-label="{{ __('Amount received (e.g. 650.00)') }}" class="field" type="text" name="amount" inputmode="decimal" required placeholder="{{ __('Amount received (e.g. 650.00)') }}">
                    @endif
                    <button type="submit" class="btn-gold btn-compact">{{ __('Approve') }}</button>
                </form>
            </div>
        </x-card>

        <x-card :title="__('Reject')">
            <div class="p-lg">
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.payments.reject', $payment->id) }}" method="POST">
                    @csrf
                    <input aria-label="{{ __('Reason (required)') }}" class="field minw-md" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="{{ __('Reason (required)') }}">
                    <button type="submit" class="btn-outline">{{ __('Reject') }}</button>
                </form>
            </div>
        </x-card>
    @endif
@endsection
