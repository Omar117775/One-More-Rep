@extends('layouts.dashboard')

@section('title', 'Activation Codes')

@section('content')
    @php
        $badge = ['active' => 'badge-active', 'redeemed' => 'badge-gold', 'revoked' => 'badge-inactive', 'expired' => 'badge-inactive'];
    @endphp

    @include('admin.partials.one-time-code')

    <x-form-errors />

    <x-card title="Issue an activation code" class="mb-lg">
        <div class="p-lg">
            <p class="text-muted fs-secondary mb-md">
                One code, bound to one trainee, single use. It activates the account and delivers every item below. Prices of service items are the coach-specific prices at this moment. The code is shown once.
            </p>
            <form class="flex flex-col gap-sm" action="{{ route('admin.activation-codes.store') }}" method="POST">
                @csrf
                <div class="flex gap-sm flex-wrap">
                    <select aria-label="User" class="field" name="user_id" required>
                        <option value="">Select trainee</option>
                        @foreach ($trainees as $trainee)
                            <option value="{{ $trainee->id }}" {{ (string) old('user_id', $prefillUser) === (string) $trainee->id ? 'selected' : '' }}>{{ $trainee->name }} ({{ $trainee->email }})</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="activation_request_id" value="{{ old('activation_request_id', $prefillRequest) }}">
                    <input aria-label="Expires in days" class="field" type="number" name="expires_in_days" value="{{ old('expires_in_days', 14) }}" min="1" max="90" required title="Valid for (days, 1-90)">
                    <input aria-label="Note (why / how verified)" class="field" type="text" name="note" value="{{ old('note') }}" required minlength="3" maxlength="500" placeholder="Note (why / how verified)">
                </div>
                <div class="flex gap-sm flex-wrap">
                    <input type="hidden" name="items[0][type]" value="platform">
                    <select class="field" name="items[0][plan_id]">
                        <option value="">No platform subscription</option>
                        @foreach ($platformPlans as $plan)
                            <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                        @endforeach
                    </select>
                </div>
                @foreach ([1, 2, 3] as $n)
                    <div class="flex gap-sm flex-wrap">
                        <input type="hidden" name="items[{{ $n }}][type]" value="service">
                        <select class="field" name="items[{{ $n }}][relationship_id]">
                            <option value="">No coach service</option>
                            @foreach ($relationships as $rel)
                                <option value="{{ $rel->id }}">{{ $rel->trainee?->name }} with {{ $rel->coach?->name }} (#{{ $rel->id }})</option>
                            @endforeach
                        </select>
                        <select class="field" name="items[{{ $n }}][plan_id]">
                            <option value="">Service plan</option>
                            @foreach ($servicePlans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ $plan->service->value }})</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div><button type="submit" class="btn-gold btn-compact">Issue code</button></div>
            </form>
        </div>
    </x-card>

    <x-card title="Activation codes">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.activation-codes')" class="gap-compact">
                <select aria-label="Status" class="field" name="status">
                    <option value="">All</option>
                    @foreach (['unused', 'redeemed', 'revoked', 'expired'] as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <select aria-label="Plan" class="field" name="plan_id">
                    <option value="">All plans</option>
                    @foreach ($filterPlans as $plan)
                        <option value="{{ $plan->id }}" {{ (string) ($filters['plan_id'] ?? '') === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }}</option>
                    @endforeach
                </select>
                <input aria-label="Batch #" class="field" type="number" name="batch_id" value="{{ $filters['batch_id'] ?? '' }}" min="1" placeholder="Batch #">
                <input aria-label="Prefix" class="field" type="text" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="8" placeholder="Prefix">
                <button type="submit" class="btn-outline">Filter</button>
            </x-filter-bar>
            @if (! empty($filters['plan_id']) || ! empty($filters['batch_id']))
                <form action="{{ route('admin.activation-codes.export') }}" method="POST">
                    @csrf
                    @if (! empty($filters['plan_id']))<input type="hidden" name="plan_id" value="{{ $filters['plan_id'] }}">@endif
                    @if (! empty($filters['batch_id']))<input type="hidden" name="batch_id" value="{{ $filters['batch_id'] }}">@endif
                    <button type="submit" class="btn-gold btn-compact">Export unused (CSV)</button>
                </form>
            @endif
        
        </x-slot:actions>
        <p class="px-lg pb-sm text-muted fs-secondary">
            Payment and admin-issued codes are shown once when issued. Plan codes (batches) can be viewed again while unused. Only the first characters (prefix) identify a code here.
        </p>
        <x-table>
            <thead>
                <tr><th></th><th>#</th><th>Prefix</th><th>Trainee</th><th>Plan</th><th>Service / coach</th><th>Expires (UTC)</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($codes as $code)
                    @php($status = $code->status())
                    @php($isBatch = ($code->source?->value ?? 'payment') === 'batch')
                    <tr>
                        <td>
                            @if ($isBatch && $status === 'active')
                                <input type="checkbox" name="ids[]" value="{{ $code->id }}" form="bulk-revoke-form" aria-label="Select code {{ $code->id }}">
                            @endif
                        </td>
                        <td>{{ $code->id }}</td>
                        <td class="mono">OMR-{{ $code->prefix }}…</td>
                        <td>{{ $code->user?->name }}</td>
                        <td>{{ $code->items->isNotEmpty() ? $code->items->pluck('plan_name')->implode(', ') : $code->plan?->name }}</td>
                        <td>{{ $isBatch ? 'Plan code'.($code->batch_id ? ' (batch #'.$code->batch_id.')' : '') : ($code->items->isNotEmpty() ? 'Admin-issued' : ($code->payment?->service ? ucfirst($code->payment->service->value).' — '.($code->payment->coachDisplayName() ?? '—') : 'Platform')) }}</td>
                        <td>{{ $code->expires_at?->utc()->format('Y-m-d H:i') ?? 'Never' }}</td>
                        <td><span class="badge {{ $badge[$status] }}">{{ $status === 'active' ? 'Unused' : ucfirst($status) }}</span></td>
                        <td>
                            @if ($isBatch && $code->code_encrypted !== null && $status === 'active')
                                <form class="mb-xs" action="{{ route('admin.activation-codes.reveal', $code->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-xs">View code</button>
                                </form>
                            @endif
                            @if ($status !== 'redeemed' && $code->replaced_by_id === null && ($code->source?->value ?? 'payment') === 'payment')
                                <form class="flex gap-xs mb-xs" action="{{ route('admin.activation-codes.reissue', $code->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="Reason" class="field field-compact" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason">
                                    <button type="submit" class="btn-outline btn-xs">Reissue</button>
                                </form>
                            @endif
                            @if ($status === 'active')
                                <form class="flex gap-xs" action="{{ route('admin.activation-codes.revoke', $code->id) }}" method="POST">
                                    @csrf
                                    <input aria-label="Reason" class="field field-compact" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason">
                                    <button type="submit" class="btn-outline btn-xs">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="9">No activation codes yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <form id="bulk-revoke-form" class="flex gap-sm flex-wrap p-lg" action="{{ route('admin.activation-codes.bulk-revoke') }}" method="POST">
            @csrf
            <input aria-label="Reason to revoke the selected plan codes" class="field flex-1 minw-md" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason to revoke the selected plan codes">
            <button type="submit" class="btn-outline btn-compact">Revoke selected</button>
        </form>
        <x-pager :paginator="$codes" />
    </x-card>
@endsection
