@extends('layouts.dashboard')

@section('title', 'Receipt '.$receipt->number)

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
    @endphp

    <style>
        @media print {
            .sidebar, .topbar, .no-print { display: none !important; }
            body { background: #fff !important; color: #000 !important; }
            .main-wrapper { margin: 0 !important; }
            .table-card { border: 0 !important; background: #fff !important; }
            td, th, .table-title { color: #000 !important; }
        }
    </style>

    @if ($errors->any())
        <div class="alert alert-error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="table-card" style="margin-bottom: 24px;">
        <div class="table-header">
            <div class="table-title">Receipt {{ $receipt->number }} @if ($receipt->void) — VOID @endif</div>
            <div class="no-print" style="display: flex; gap: 8px;">
                <a href="{{ route('admin.receipts') }}" class="btn-outline">Back</a>
                <button type="button" class="btn-gold" style="padding: 8px 14px;" onclick="window.print()">Print</button>
            </div>
        </div>
        <table>
            <tbody>
                <tr><th>Issued</th><td>{{ $receipt->issued_at->utc()->format('Y-m-d H:i') }} UTC</td></tr>
                <tr><th>Customer</th><td>{{ $receipt->customer_name }} ({{ $receipt->customer_email }})</td></tr>
                <tr><th>Plan</th><td>{{ $receipt->plan_name }} ({{ $receipt->duration_value }} {{ $receipt->duration_unit }})</td></tr>
                <tr><th>Payment method</th><td>{{ $receipt->method ? ucwords(str_replace('_', ' ', $receipt->method)) : 'Not required' }}</td></tr>
            </tbody>
        </table>
        <table>
            <thead><tr><th>Description</th><th style="text-align: right;">Amount</th></tr></thead>
            <tbody>
                @foreach ($receipt->lines as $line)
                    <tr>
                        <td>{{ $line->description }}</td>
                        <td style="text-align: right;">{{ \App\Support\Money::format($line->amount_minor, $receipt->currency) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td><strong>Total</strong></td>
                    <td style="text-align: right;"><strong>{{ \App\Support\Money::format($receipt->total_minor, $receipt->currency) }}</strong></td>
                </tr>
            </tbody>
        </table>
        @if ($receipt->void)
            <div style="padding: 16px 24px;">
                <strong>Voided</strong> {{ $receipt->void->voided_at->utc()->format('Y-m-d H:i') }} UTC by {{ $receipt->void->voider?->name }}.
                Reason: {{ $receipt->void->reason }}.
                <div style="color: var(--neutral-gray); font-size: 12px; margin-top: 6px;">The original receipt is preserved unchanged. Any subscription or activation code is not affected automatically.</div>
            </div>
        @endif
    </div>

    @unless ($receipt->void)
        <div class="table-card no-print">
            <div class="table-header"><div class="table-title">Void receipt</div></div>
            <div style="padding: 24px;">
                <form action="{{ route('admin.receipts.void', $receipt->id) }}" method="POST" style="display: flex; gap: 10px; flex-wrap: wrap;">
                    @csrf
                    <input type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason (required)" style="{{ $fieldStyle }} min-width: 320px;">
                    <button type="submit" class="btn-outline">Void</button>
                </form>
            </div>
        </div>
    @endunless
@endsection
