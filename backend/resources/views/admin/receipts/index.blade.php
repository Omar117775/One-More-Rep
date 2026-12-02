@extends('layouts.dashboard')

@section('title', __('Receipts'))

@section('content')
    <x-form-errors />

    <x-card :title="__('Receipts')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.receipts')" class="gap-compact">
                <input aria-label="{{ __('Year') }}" class="field w-sm" type="number" name="year" value="{{ $filters['year'] ?? '' }}" placeholder="{{ __('Year') }}">
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>{{ __('Number') }}</th><th>{{ __('Issued (UTC)') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Service / coach') }}</th><th>{{ __('Total') }}</th><th>{{ __('State') }}</th><th>{{ __('Action') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($receipts as $receipt)
                    <tr>
                        <td><strong><bdi>{{ $receipt->number }}</bdi></strong></td>
                        <td>{{ $receipt->issued_at->utc()->format('Y-m-d H:i') }}</td>
                        <td>{{ $receipt->customer_name }}</td>
                        <td>{{ $receipt->plan_name }}</td>
                        <td>{{ $receipt->payment?->service ? Label::of($receipt->payment->service->value).' — '.($receipt->payment->coachDisplayName() ?? '—') : __('Platform') }}</td>
                        <td>{{ \App\Support\Money::display($receipt->total_minor, $receipt->currency) }}</td>
                        <td><span class="badge {{ $receipt->void ? 'badge-inactive' : 'badge-active' }}">{{ $receipt->void ? __('Void') : __('Valid') }}</span></td>
                        <td><a href="{{ route('admin.receipts.show', $receipt->id) }}" class="btn-outline btn-xs">{{ __('View') }}</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">{{ __('No receipts yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$receipts" />
    </x-card>
@endsection
