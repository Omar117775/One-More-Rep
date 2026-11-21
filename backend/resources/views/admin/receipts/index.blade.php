@extends('layouts.dashboard')

@section('title', 'Receipts')

@section('content')
    <x-form-errors />

    <x-card title="Receipts">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.receipts')" class="gap-compact">
                <input aria-label="Year" class="field w-sm" type="number" name="year" value="{{ $filters['year'] ?? '' }}" placeholder="Year">
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>Number</th><th>Issued (UTC)</th><th>Customer</th><th>Plan</th><th>Service / coach</th><th>Total</th><th>State</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($receipts as $receipt)
                    <tr>
                        <td><strong>{{ $receipt->number }}</strong></td>
                        <td>{{ $receipt->issued_at->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ $receipt->customer_name }}</td>
                        <td>{{ $receipt->plan_name }}</td>
                        <td>{{ $receipt->payment?->service ? ucfirst($receipt->payment->service->value).' — '.($receipt->payment->coachDisplayName() ?? '—') : 'Platform' }}</td>
                        <td>{{ \App\Support\Money::format($receipt->total_minor, $receipt->currency) }}</td>
                        <td><span class="badge {{ $receipt->void ? 'badge-inactive' : 'badge-active' }}">{{ $receipt->void ? 'Void' : 'Valid' }}</span></td>
                        <td><a href="{{ route('admin.receipts.show', $receipt->id) }}" class="btn-outline btn-xs">View</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">No receipts yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$receipts" />
    </x-card>
@endsection
