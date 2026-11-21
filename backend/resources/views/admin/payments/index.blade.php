@extends('layouts.dashboard')

@section('title', 'Payments')

@section('content')
    @php
        // Every PaymentStatus has a badge; the `?? 'badge-gold'` fallback below keeps the page rendering if a new
        // status is ever added (a missing key here crashed the list with fully_discounted payments, final QA 2026-11-20).
        $badge = [
            'submitted' => 'badge-gold', 'approved' => 'badge-active', 'rejected' => 'badge-inactive',
            'pending' => 'badge-gold', 'paid' => 'badge-active', 'fully_discounted' => 'badge-active',
            'failed' => 'badge-inactive', 'expired' => 'badge-inactive', 'canceled' => 'badge-inactive',
        ];
    @endphp

    <x-form-errors />

    <x-card title="Payments">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.payments')" class="gap-compact">
                <select aria-label="Status" class="field" name="status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <select aria-label="Method" class="field" name="method">
                    <option value="">All methods</option>
                    @foreach ($methods as $m)
                        <option value="{{ $m }}" {{ ($filters['method'] ?? '') === $m ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $m)) }}</option>
                    @endforeach
                </select>
                <select aria-label="Service" class="field" name="service">
                    <option value="">All services</option>
                    @foreach ($services as $svc)
                        <option value="{{ $svc }}" {{ ($filters['service'] ?? '') === $svc ? 'selected' : '' }}>{{ ucfirst($svc) }} coaching</option>
                    @endforeach
                </select>
                <label class="fs-secondary"><input type="checkbox" name="unredeemable" value="1" {{ request()->boolean('unredeemable') ? 'checked' : '' }}> Unredeemable service codes</label>
                <input aria-label="From" class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
                <input aria-label="To" class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>#</th><th>Submitted</th><th>User</th><th>Plan</th><th>Service / coach</th><th>Method</th><th>Due</th><th>Status</th><th>Receipt</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>{{ $payment->id }}</td>
                        <td>{{ $payment->submitted_at?->utc()->format('Y-m-d H:i') ?? '-' }}{{ $payment->submitted_at ? ' UTC' : '' }}</td>
                        <td>{{ $payment->user?->name }} <span class="badge badge-gold">{{ ucfirst($payment->account_type->value) }}</span></td>
                        <td>{{ $payment->plan_name }}</td>
                        <td>{{ $payment->service ? ucfirst($payment->service->value).' — '.($payment->coachDisplayName() ?? '—') : 'Platform' }}</td>
                        <td>{{ $payment->method ? ucwords(str_replace('_', ' ', $payment->method->value)) : 'Not required' }}</td>
                        <td>{{ \App\Support\Money::format($payment->final_minor, $payment->currency) }}</td>
                        <td><span class="badge {{ $badge[$payment->status->value] ?? 'badge-gold' }}">{{ ucfirst(str_replace('_', ' ', $payment->status->value)) }}</span>@if ($payment->referenceConflict) <span class="badge badge-inactive">Reference conflict - verify payer</span>@endif</td>
                        <td>{{ $payment->receipt?->number ?? '—' }}</td>
                        <td><a href="{{ route('admin.payments.show', $payment->id) }}" class="btn-outline btn-xs">Review</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="10">No payments match.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$payments" />
    </x-card>
@endsection
