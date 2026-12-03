@extends('layouts.dashboard')

@section('title', __('Payments'))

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

    <x-card :title="__('Payments')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.payments')" class="gap-compact">
                <select aria-label="{{ __('Status') }}" class="field" name="status">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ Label::of($s) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Method') }}" class="field" name="method">
                    <option value="">{{ __('All methods') }}</option>
                    @foreach ($methods as $m)
                        <option value="{{ $m }}" {{ ($filters['method'] ?? '') === $m ? 'selected' : '' }}>{{ Label::words($m) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Service') }}" class="field" name="service">
                    <option value="">{{ __('All services') }}</option>
                    @foreach ($services as $svc)
                        <option value="{{ $svc }}" {{ ($filters['service'] ?? '') === $svc ? 'selected' : '' }}>{{ __(':svc coaching', ['svc' => Label::of($svc)]) }}</option>
                    @endforeach
                </select>
                <label class="fs-secondary"><input type="checkbox" name="unredeemable" value="1" {{ request()->boolean('unredeemable') ? 'checked' : '' }}> {{ __('Unredeemable service codes') }}</label>
                <input aria-label="{{ __('From') }}" class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
                <input aria-label="{{ __('To') }}" class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>#</th><th>{{ __('Submitted at') }}</th><th>{{ __('User') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Service / coach') }}</th><th>{{ __('Method') }}</th><th>{{ __('Due') }}</th><th>{{ __('Status') }}</th><th>{{ __('Receipt') }}</th><th>{{ __('Action') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>{{ $payment->id }}</td>
                        <td>{{ $payment->submitted_at?->utc()->format('Y-m-d H:i') ?? '-' }}{{ $payment->submitted_at ? ' UTC' : '' }}</td>
                        <td>{{ $payment->user?->name }} <span class="badge badge-gold">{{ Label::of($payment->account_type->value) }}</span></td>
                        <td>{{ $payment->plan_name }}</td>
                        <td>{{ $payment->service ? Label::of($payment->service->value).' — '.($payment->coachDisplayName() ?? '—') : __('Platform') }}</td>
                        <td>{{ $payment->method ? Label::words($payment->method->value) : __('Not required') }}</td>
                        <td>{{ \App\Support\Money::display($payment->final_minor, $payment->currency) }}</td>
                        <td><span class="badge {{ $badge[$payment->status->value] ?? 'badge-gold' }}">{{ Label::of($payment->status->value) }}</span>@if ($payment->gateway === 'mock') <span class="badge badge-gold">{{ __('Test payment') }}</span>@endif @if ($payment->referenceConflict) <span class="badge badge-inactive">{{ __('Reference conflict - verify payer') }}</span>@endif</td>
                        <td>{{ $payment->receipt?->number ?? '—' }}</td>
                        <td><a href="{{ route('admin.payments.show', $payment->id) }}" class="btn-outline btn-xs">{{ __('Review') }}</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="10">{{ __('No payments match.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$payments" />
    </x-card>
@endsection
