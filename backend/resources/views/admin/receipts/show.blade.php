@extends('layouts.dashboard')

@section('title', 'Receipt '.$receipt->number)

@section('content')
    <x-form-errors />

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">Receipt {{ $receipt->number }} @if ($receipt->void) — VOID @endif</div>
            <div class="no-print flex gap-compact">
                <a href="{{ route('admin.receipts') }}" class="btn-outline">Back</a>
                <button type="button" class="btn-gold btn-compact" data-action="print">Print</button>
            </div>
        </div>
        <x-table>
            <tbody>
                <tr><th>Issued</th><td>{{ $receipt->issued_at->utc()->format('Y-m-d H:i') }} UTC</td></tr>
                <tr><th>Customer</th><td>{{ $receipt->customer_name }} ({{ $receipt->customer_email }})</td></tr>
                <tr><th>Plan</th><td>{{ $receipt->plan_name }} ({{ $receipt->duration_value }} {{ $receipt->duration_unit }})</td></tr>
                @if ($receipt->payment?->service)
                    <tr><th>Service / coach</th><td>{{ ucfirst($receipt->payment->service->value) }} coaching — {{ $receipt->payment->coachDisplayName() ?? '—' }}</td></tr>
                @endif
                <tr><th>Payment method</th><td>{{ $receipt->method ? ucwords(str_replace('_', ' ', $receipt->method)) : 'Not required' }}</td></tr>
            </tbody>
        </x-table>
        <x-table>
            <thead><tr><th>Description</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
                @foreach ($receipt->lines as $line)
                    <tr>
                        <td>{{ $line->description }}</td>
                        <td class="text-end">{{ \App\Support\Money::format($line->amount_minor, $receipt->currency) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td><strong>Total</strong></td>
                    <td class="text-end"><strong>{{ \App\Support\Money::format($receipt->total_minor, $receipt->currency) }}</strong></td>
                </tr>
            </tbody>
        </x-table>
        @if ($receipt->void)
            <div class="p-row">
                <strong>Voided</strong> {{ $receipt->void->voided_at->utc()->format('Y-m-d H:i') }} UTC by {{ $receipt->void->voider?->name }}.
                Reason: {{ $receipt->void->reason }}.
                <div class="text-muted fs-label mt-xs">The original receipt is preserved unchanged. Any subscription or activation code is not affected automatically.</div>
            </div>
        @endif
    </x-card>

    @unless ($receipt->void)
        <x-card title="Void receipt" class="no-print">
            <div class="p-lg">
                <form class="flex gap-sm flex-wrap" action="{{ route('admin.receipts.void', $receipt->id) }}" method="POST">
                    @csrf
                    <input aria-label="Reason (required)" class="field minw-md" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason (required)">
                    <button type="submit" class="btn-outline">Void</button>
                </form>
            </div>
        </x-card>
    @endunless
@endsection
