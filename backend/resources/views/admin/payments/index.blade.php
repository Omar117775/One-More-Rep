@extends('layouts.dashboard')

@section('title', 'Payments')

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
        $badge = ['submitted' => 'badge-gold', 'approved' => 'badge-active', 'rejected' => 'badge-inactive'];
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
            <div class="table-title">Payments</div>
            <form action="{{ route('admin.payments') }}" method="GET" style="display: flex; gap: 8px; flex-wrap: wrap;">
                <select name="status" style="{{ $fieldStyle }}">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <select name="method" style="{{ $fieldStyle }}">
                    <option value="">All methods</option>
                    @foreach ($methods as $m)
                        <option value="{{ $m }}" {{ ($filters['method'] ?? '') === $m ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $m)) }}</option>
                    @endforeach
                </select>
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" style="{{ $fieldStyle }}">
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" style="{{ $fieldStyle }}">
                <button type="submit" class="btn-outline">Filter</button>
            </form>
        </div>
        <table>
            <thead>
                <tr><th>#</th><th>Submitted</th><th>User</th><th>Plan</th><th>Method</th><th>Due</th><th>Status</th><th>Receipt</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>{{ $payment->id }}</td>
                        <td>{{ $payment->submitted_at->utc()->format('Y-m-d H:i') }} UTC</td>
                        <td>{{ $payment->user?->name }} <span class="badge badge-gold">{{ ucfirst($payment->account_type->value) }}</span></td>
                        <td>{{ $payment->plan_name }}</td>
                        <td>{{ $payment->method ? ucwords(str_replace('_', ' ', $payment->method->value)) : 'Not required' }}</td>
                        <td>{{ \App\Support\Money::format($payment->final_minor, $payment->currency) }}</td>
                        <td><span class="badge {{ $badge[$payment->status->value] }}">{{ ucfirst($payment->status->value) }}</span></td>
                        <td>{{ $payment->receipt?->number ?? '—' }}</td>
                        <td><a href="{{ route('admin.payments.show', $payment->id) }}" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px;">Review</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No payments match.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $payments->links() }}
        </div>
    </div>
@endsection
