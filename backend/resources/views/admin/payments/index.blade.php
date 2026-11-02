@extends('layouts.dashboard')

@section('title', 'Payments')

@section('content')
    @php
        $badge = ['submitted' => 'badge-gold', 'approved' => 'badge-active', 'rejected' => 'badge-inactive'];
    @endphp

    <x-form-errors />

    <x-card title="Payments">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.payments')" class="gap-compact">
                <select class="field" name="status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <select class="field" name="method">
                    <option value="">All methods</option>
                    @foreach ($methods as $m)
                        <option value="{{ $m }}" {{ ($filters['method'] ?? '') === $m ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $m)) }}</option>
                    @endforeach
                </select>
                <input class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
                <input class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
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
                        <td><a href="{{ route('admin.payments.show', $payment->id) }}" class="btn-outline btn-xs">Review</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="9">No payments match.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$payments" />
    </x-card>
@endsection
