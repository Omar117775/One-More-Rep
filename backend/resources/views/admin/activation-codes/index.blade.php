@extends('layouts.dashboard')

@section('title', __('Activation Codes'))

@section('content')
    @php
        $badge = ['active' => 'badge-active', 'redeemed' => 'badge-gold', 'revoked' => 'badge-inactive', 'expired' => 'badge-inactive'];
    @endphp

    @include('admin.partials.one-time-code')

    <x-form-errors />

    <x-card :title="__('Issue an activation code')" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                {{ __('One code, bound to one trainee, single use. It activates the account and delivers every item below. Prices of service items are the coach-specific prices at this moment. The code is shown once.') }}
            </p>
            <form class="flex flex-col gap-sm" action="{{ route('admin.activation-codes.store') }}" method="POST">
                @csrf
                <div class="flex gap-sm flex-wrap">
                    <select aria-label="{{ __('User') }}" class="field" name="user_id" required>
                        <option value="">{{ __('Select trainee') }}</option>
                        @foreach ($trainees as $trainee)
                            <option value="{{ $trainee->id }}" {{ (string) old('user_id', $prefillUser) === (string) $trainee->id ? 'selected' : '' }}>{{ $trainee->name }} (<bdi><bdi>{{ $trainee->email }}</bdi></bdi>)</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="activation_request_id" value="{{ old('activation_request_id', $prefillRequest) }}">
                    <input aria-label="{{ __('Expires in days') }}" class="field" type="number" name="expires_in_days" value="{{ old('expires_in_days', 14) }}" min="1" max="90" required title="{{ __('Valid for (days, 1-90)') }}">
                    <input aria-label="{{ __('Note (why / how verified)') }}" class="field" type="text" name="note" value="{{ old('note') }}" required minlength="3" maxlength="500" placeholder="{{ __('Note (why / how verified)') }}">
                </div>
                <div class="flex gap-sm flex-wrap">
                    <input type="hidden" name="items[0][type]" value="platform">
                    <select class="field" name="items[0][plan_id]">
                        <option value="">{{ __('No platform subscription') }}</option>
                        @foreach ($platformPlans as $plan)
                            <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                        @endforeach
                    </select>
                </div>
                @foreach ([1, 2, 3] as $n)
                    <div class="flex gap-sm flex-wrap">
                        <input type="hidden" name="items[{{ $n }}][type]" value="service">
                        <select class="field" name="items[{{ $n }}][relationship_id]">
                            <option value="">{{ __('No coach service') }}</option>
                            @foreach ($relationships as $rel)
                                <option value="{{ $rel->id }}">{{ __(':name with :name2 (#:id)', ['name' => $rel->trainee?->name, 'name2' => $rel->coach?->name, 'id' => $rel->id]) }}</option>
                            @endforeach
                        </select>
                        <select class="field" name="items[{{ $n }}][plan_id]">
                            <option value="">{{ __('Service plan') }}</option>
                            @foreach ($servicePlans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ Label::lower($plan->service->value) }})</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div><button type="submit" class="btn-gold btn-compact">{{ __('Issue code') }}</button></div>
            </form>
        </div>
    </x-card>

    <x-card :title="__('Activation codes')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.activation-codes')" class="gap-compact">
                <select aria-label="{{ __('Status') }}" class="field" name="status">
                    <option value="">{{ __('All') }}</option>
                    @foreach (['unused', 'redeemed', 'revoked', 'expired'] as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ Label::of($s) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Plan') }}" class="field" name="plan_id">
                    <option value="">{{ __('All plans') }}</option>
                    @foreach ($filterPlans as $plan)
                        <option value="{{ $plan->id }}" {{ (string) ($filters['plan_id'] ?? '') === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }}</option>
                    @endforeach
                </select>
                <input aria-label="{{ __('Batch #') }}" class="field" type="number" name="batch_id" value="{{ $filters['batch_id'] ?? '' }}" min="1" placeholder="{{ __('Batch #') }}">
                <input aria-label="{{ __('Prefix') }}" class="field" type="text" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="8" placeholder="{{ __('Prefix') }}">
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
            </x-filter-bar>
            @if (! empty($filters['plan_id']) || ! empty($filters['batch_id']))
                <form action="{{ route('admin.activation-codes.export') }}" method="POST">
                    @csrf
                    @if (! empty($filters['plan_id']))<input type="hidden" name="plan_id" value="{{ $filters['plan_id'] }}">@endif
                    @if (! empty($filters['batch_id']))<input type="hidden" name="batch_id" value="{{ $filters['batch_id'] }}">@endif
                    <button type="submit" class="btn-gold btn-compact">{{ __('Export unused (CSV)') }}</button>
                </form>
            @endif
        
        </x-slot:actions>
        <p class="px-lg pb-sm text-muted fs-secondary">
            {{ __('Payment and admin-issued codes are shown once when issued. Plan codes (batches) can be viewed again while unused. Only the first characters (prefix) identify a code here.') }}
        </p>
        <x-table>
            <thead>
                <tr><th></th><th>#</th><th>{{ __('Prefix') }}</th><th>{{ __('Trainee') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Service / coach') }}</th><th>{{ __('Expires (UTC)') }}</th><th>{{ __('Status') }}</th><th>{{ __('Action') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($codes as $code)
                    @php($status = $code->status())
                    @php($isBatch = ($code->source?->value ?? 'payment') === 'batch')
                    <tr>
                        <td>
                            @if ($isBatch && $status === 'active')
                                <input type="checkbox" name="ids[]" value="{{ $code->id }}" form="bulk-revoke-form" aria-label="{{ __('Select code :id', ['id' => $code->id]) }}">
                            @endif
                        </td>
                        <td>{{ $code->id }}</td>
                        <td class="mono">{{ __('OMR-:prefix…', ['prefix' => $code->prefix]) }}</td>
                        <td>{{ $code->user?->name }}</td>
                        <td>{{ $code->items->isNotEmpty() ? $code->items->pluck('plan_name')->implode(', ') : $code->plan?->name }}</td>
                        <td>{{ $isBatch ? __('Plan code').($code->batch_id ? ' ('.__('batch #:id', ['id' => $code->batch_id]).')' : '') : ($code->items->isNotEmpty() ? __('Admin-issued') : ($code->payment?->service ? Label::of($code->payment->service->value).' — '.($code->payment->coachDisplayName() ?? '—') : __('Platform'))) }}</td>
                        <td>{{ $code->expires_at?->utc()->format('Y-m-d H:i') ?? __('Never') }}</td>
                        <td><span class="badge {{ $badge[$status] }}">{{ $status === 'active' ? __('Unused') : Label::of($status) }}</span></td>
                        <td>
                            @if ($isBatch && $code->code_encrypted !== null && $status === 'active')
                                <form class="mb-xs" action="{{ route('admin.activation-codes.reveal', $code->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-xs">{{ __('View code') }}</button>
                                </form>
                            @endif
                            @if ($status !== 'redeemed' && $code->replaced_by_id === null && ($code->source?->value ?? 'payment') === 'payment')
                                <form class="flex gap-xs mb-xs" action="{{ route('admin.activation-codes.reissue', $code->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="{{ __('Reason') }}" class="field field-compact" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="{{ __('Reason') }}">
                                    <button type="submit" class="btn-outline btn-xs">{{ __('Reissue') }}</button>
                                </form>
                            @endif
                            @if ($status === 'active')
                                <form class="flex gap-xs" action="{{ route('admin.activation-codes.revoke', $code->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="{{ __('Reason') }}" class="field field-compact" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="{{ __('Reason') }}">
                                    <button type="submit" class="btn-outline btn-xs">{{ __('Revoke') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="9">{{ __('No activation codes yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <form id="bulk-revoke-form" class="flex gap-sm flex-wrap p-lg" action="{{ route('admin.activation-codes.bulk-revoke') }}" method="POST">
            @csrf
            <input aria-label="{{ __('Reason to revoke the selected plan codes') }}" class="field flex-1 minw-md" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="{{ __('Reason to revoke the selected plan codes') }}">
            <button type="submit" class="btn-outline btn-compact">{{ __('Revoke selected') }}</button>
        </form>
        <x-pager :paginator="$codes" />
    </x-card>
@endsection
