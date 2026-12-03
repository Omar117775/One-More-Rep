@extends('layouts.dashboard')

@section('title', __('Receipt :number', ['number' => $receipt->number]))

@section('content')
    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">{{ __('Receipt :number', ['number' => $receipt->number]) }} @if ($receipt->void) {{ __('— VOID') }} @endif</div>
            <div class="no-print flex gap-compact">
                <a href="{{ route('admin.receipts') }}" class="btn-outline">{{ __('Back') }}</a>
                <button type="button" class="btn-gold btn-compact" data-action="print">{{ __('Print') }}</button>
            </div>
        </div>
        <x-table>
            <tbody>
                <tr><th>{{ __('Issued') }}</th><td>{{ __(':utc UTC', ['utc' => $receipt->issued_at->utc()->format('Y-m-d H:i')]) }}</td></tr>
                <tr><th>{{ __('Customer') }}</th><td>{{ $receipt->customer_name }} ({{ $receipt->customer_email }})</td></tr>
                <tr><th>{{ __('Plan') }}</th><td>{{ $receipt->plan_name }} ({{ $receipt->duration_value }} {{ Label::lower($receipt->duration_unit) }})</td></tr>
                @if ($receipt->payment?->service)
                    <tr><th>{{ __('Service / coach') }}</th><td>{{ __(':service coaching — :coachDisplayName', ['service' => Label::of($receipt->payment->service->value), 'coachDisplayName' => $receipt->payment->coachDisplayName() ?? '—']) }}</td></tr>
                @endif
                <tr><th>{{ __('Payment method') }}</th><td>@php($receiptMethod = $receipt->payment_method ?? $receipt->method){{ $receiptMethod ? Label::words($receiptMethod) : __('Not required') }}</td></tr>
            </tbody>
        </x-table>
        <x-table>
            <thead><tr><th>{{ __('Description') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @foreach ($receipt->lines as $line)
                    <tr>
                        <td>{{ $line->description }}</td>
                        <td class="text-end">{{ \App\Support\Money::display($line->amount_minor, $receipt->currency) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td><strong>{{ __('Total') }}</strong></td>
                    <td class="text-end"><strong>{{ \App\Support\Money::display($receipt->total_minor, $receipt->currency) }}</strong></td>
                </tr>
            </tbody>
        </x-table>
        @if ($receipt->void)
            <div class="p-row">
                <strong>{{ __('Voided') }}</strong> {{ __(':utc UTC by :name. Reason: :reason.', ['utc' => $receipt->void->voided_at->utc()->format('Y-m-d H:i'), 'name' => $receipt->void->voider?->name, 'reason' => $receipt->void->reason]) }}
                <div class="text-muted fs-label mt-xs">{{ __('The original receipt is preserved unchanged. Any subscription or activation code is not affected automatically.') }}</div>
            </div>
        @endif
    </x-card>

    @unless ($receipt->void)
        <x-card :title="__('Void receipt')" class="no-print">
            <div class="p-lg">
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.receipts.void', $receipt->id) }}" method="POST">
                    @csrf
                    <input aria-label="{{ __('Reason (required)') }}" class="field minw-md" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="{{ __('Reason (required)') }}">
                    <button type="submit" class="btn-outline">{{ __('Void') }}</button>
                </form>
            </div>
        </x-card>
    @endunless
@endsection
