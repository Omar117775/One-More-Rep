@extends('layouts.dashboard')

@section('title', 'Receipts')

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
    @endphp

    @if ($errors->any())
        <div class="alert alert-error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Receipts</div>
            <form action="{{ route('admin.receipts') }}" method="GET" style="display: flex; gap: 8px;">
                <input type="number" name="year" value="{{ $filters['year'] ?? '' }}" placeholder="Year" style="{{ $fieldStyle }} width: 100px;">
                <button type="submit" class="btn-outline">Filter</button>
            </form>
        </div>
        <table>
            <thead>
                <tr><th>Number</th><th>Issued (UTC)</th><th>Customer</th><th>Plan</th><th>Total</th><th>State</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($receipts as $receipt)
                    <tr>
                        <td><strong>{{ $receipt->number }}</strong></td>
                        <td>{{ $receipt->issued_at->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ $receipt->customer_name }}</td>
                        <td>{{ $receipt->plan_name }}</td>
                        <td>{{ \App\Support\Money::format($receipt->total_minor, $receipt->currency) }}</td>
                        <td><span class="badge {{ $receipt->void ? 'badge-inactive' : 'badge-active' }}">{{ $receipt->void ? 'Void' : 'Valid' }}</span></td>
                        <td><a href="{{ route('admin.receipts.show', $receipt->id) }}" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px;">View</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No receipts yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $receipts->links() }}
        </div>
    </div>
@endsection
