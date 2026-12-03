@extends('layouts.dashboard')

@section('title', __('User Details'))

@section('content')
    @php
        $currentCoach = $asTrainee->first(fn ($r) => $r->status->value === 'active' && $r->ended_at === null);
        $currentTrainees = $asCoach->filter(fn ($r) => $r->status->value === 'active' && $r->ended_at === null);
        $history = $asTrainee->concat($asCoach)->sortByDesc('id');
    @endphp

    <x-card class="mb-lg">
        <div class="table-header">
            <div class="table-title">{{ $user->name }}</div>
            <div class="flex gap-sm">
                @if ($user->isTrainee())
                    <a href="{{ route('admin.users.activation', $user->id) }}" class="btn-outline btn-compact">{{ __('Activation') }}</a>
                @endif
                <a href="{{ route('admin.users') }}" class="btn-outline btn-compact">{{ __('Back to Users') }}</a>
            </div>
        </div>
        <div class="p-lg flex flex-col gap-sm fs-body">
            <div><span class="text-muted">{{ __('ID:') }}</span> #{{ $user->id }}</div>
            <div><span class="text-muted">{{ __('Email:') }}</span> <bdi><bdi>{{ $user->email }}</bdi></bdi></div>
            <div>
                <span class="text-muted">{{ __('Roles:') }}</span>
                @foreach ($user->roles as $role)
                    <span class="badge badge-gold">{{ \App\Support\Localization\Label::of($role->name) }}</span>
                @endforeach
            </div>
            <div>
                <span class="text-muted">{{ __('Status:') }}</span>
                <span class="badge {{ $user->is_active ? 'badge-active' : 'badge-danger' }}">{{ $user->is_active ? __('Active') : __('Disabled') }}</span>
                <span class="badge {{ $user->email_verified_at ? 'badge-active' : 'badge-inactive' }}">{{ $user->email_verified_at ? __('Email verified') : __('Email unverified') }}</span>
            </div>
            <div><span class="text-muted">{{ __('Joined:') }}</span> {{ $user->created_at?->format('Y-m-d') ?? __('N/A') }}</div>
            @if ($user->isTrainee())
                <div>
                    <span class="text-muted">{{ __('Current coach:') }}</span>
                    @if ($currentCoach?->coach)
                        <a class="text-gold" href="{{ route('admin.users.show', $currentCoach->coach_id) }}">{{ $currentCoach->coach->name }}</a>
                    @else
                        {{ __('None') }}
                    @endif
                </div>
            @endif
            @if ($user->isCoach())
                <div>
                    <span class="text-muted">{{ __('Current trainees:') }}</span>
                    @forelse ($currentTrainees as $rel)
                        @if ($rel->trainee)
                            <a class="text-gold" href="{{ route('admin.users.show', $rel->trainee_id) }}">{{ $rel->trainee->name }}</a>{{ ! $loop->last ? ',' : '' }}
                        @endif
                    @empty
                        {{ __('None') }}
                    @endforelse
                </div>
            @endif
            @if ($user->account_deleted_at !== null)
                <p class="text-muted fs-label mt-compact">{{ __('Account deleted') }}</p>
            @elseif ($user->id !== Auth::id() && ! $user->isSuperAdmin())
                <form class="mt-compact" action="{{ route('admin.users.toggle', $user->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-outline btn-xs {{ $user->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                        {{ $user->is_active ? __('Disable Account') : __('Enable Account') }}
                    </button>
                </form>
                @if ($user->account_deleted_at === null)
                    {{-- E2E 2026-12-03: a blank reason closed the panel and was reported in the subscription card below. --}}
                    <details class="mt-compact" {{ $errors->getBag('deleteAccount')->any() ? 'open' : '' }}>
                        <summary class="btn-outline btn-xs btn-outline-danger">{{ __('Delete Account') }}</summary>
                        <form class="mt-compact" action="{{ route('admin.users.delete', $user->id) }}" method="POST">
                            @csrf
                            <p class="text-muted">{{ __('Permanently de-identifies this account and erases its personal data. Payments and audit records are kept. Active relationships and pending payments must be resolved first.') }}</p>
                            <label for="delete-reason">{{ __('Reason (required)') }}</label>
                            <textarea id="delete-reason" name="reason" required minlength="3" maxlength="1000" rows="2" {!! $errors->getBag('deleteAccount')->has('reason') ? 'class="is-invalid" aria-invalid="true" aria-describedby="delete-reason-error"' : '' !!}>{{ $errors->getBag('deleteAccount')->any() ? old('reason') : '' }}</textarea>
                            <x-form.error name="reason" id="delete-reason-error" bag="deleteAccount" />
                            <label for="delete-confirm">
                                <input type="checkbox" id="delete-confirm" name="confirm" value="1" required {!! $errors->getBag('deleteAccount')->has('confirm') ? 'aria-invalid="true" aria-describedby="delete-confirm-error"' : '' !!}>
                                {{ __('I confirm this account must be deleted. This cannot be undone.') }}
                            </label>
                            <x-form.error name="confirm" id="delete-confirm-error" bag="deleteAccount" />
                            <button type="submit" class="btn-outline btn-xs btn-outline-danger">{{ __('Delete Account Permanently') }}</button>
                        </form>
                    </details>
                @endif
            @endif
        </div>
    </x-card>

    <x-card :title="__('Relationship history')" class="mb-lg">
        <x-table>
            <thead>
                <tr><th>{{ __('Trainee') }}</th><th>{{ __('Coach') }}</th><th>{{ __('Status') }}</th><th>{{ __('Started') }}</th><th>{{ __('End date') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($history as $rel)
                    <tr>
                        <td>{{ $rel->relationLoaded('trainee') ? $rel->trainee?->name : $user->name }}</td>
                        <td>{{ $rel->relationLoaded('coach') ? $rel->coach?->name : $user->name }}</td>
                        <td><span class="badge {{ $rel->status->value === 'active' ? 'badge-active' : 'badge-inactive' }}">{{ Label::of($rel->status->value) }}</span></td>
                        <td>{{ $rel->started_at?->format('Y-m-d') ?? '-' }}</td>
                        <td>{{ $rel->ended_at?->format('Y-m-d') ?? '-' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No relationships.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    @if ($subscriptionAmbiguous)
        <x-alert type="error" class="mb-lg">{{ __('Ambiguous account: this user holds a role combination that cannot hold a subscription (coach + trainee, or super admin with coach or trainee). Subscription access is denied everywhere, and subscriptions cannot be granted or purchased until the extra role is removed.') }}</x-alert>
    @endif

    @if ($subscriptionAccountType)
        <x-card class="mb-lg">
            <div class="table-header"><div class="table-title">{{ __('Subscription (:type account)', ['type' => Label::lower($subscriptionAccountType->value)]) }}</div></div>
            <x-form-errors class="m-inset" />
            <x-table>
                <thead>
                    <tr><th>{{ __('Plan (snapshot)') }}</th><th>{{ __('Duration') }}</th><th>{{ __('Price') }}</th><th>{{ __('Period (UTC)') }}</th><th>{{ __('Status') }}</th><th>{{ __('Source') }}</th><th>{{ __('Action') }}</th></tr>
                </thead>
                <tbody>
                    @forelse ($subscriptionHistory as $sub)
                        @php $effective = $sub->effectiveStatus()->value; @endphp
                        <tr>
                            <td><strong>{{ $sub->plan_name }}</strong>@if ($sub->grant_reason)<div class="text-muted fs-label">{{ __('Reason: :grant_reason', ['grant_reason' => $sub->grant_reason]) }}</div>@endif</td>
                            <td>{{ $sub->duration_value }} {{ Label::lower($sub->duration_unit->value) }}</td>
                            <td>{{ \App\Support\Money::display($sub->price_minor, $sub->currency) }}</td>
                            <td>{{ __(':utc to :utc2', ['utc' => $sub->starts_at->utc()->format('Y-m-d H:i'), 'utc2' => $sub->ends_at->utc()->format('Y-m-d H:i')]) }}</td>
                            <td>
                                <span class="badge {{ $effective === 'active' ? 'badge-active' : ($effective === 'canceled' ? 'badge-danger' : 'badge-inactive') }}">{{ Label::of($effective) }}</span>
                                @if ($sub->cancel_reason)<div class="text-muted fs-label">{{ __('Reason: :cancel_reason', ['cancel_reason' => $sub->cancel_reason]) }}</div>@endif
                            </td>
                            <td>{{ Label::of($sub->source->value) }}</td>
                            <td>
                                @if (in_array($effective, ['active', 'scheduled'], true))
                                    <form class="flex gap-xs" action="{{ route('admin.subscriptions.cancel', $sub->id) }}" method="POST">
                                        @csrf
                                        <input aria-label="{{ __('Cancel reason') }}" class="field" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="{{ __('Cancel reason') }}">
                                        <button type="submit" class="btn-outline btn-xs btn-outline-danger">{{ __('Cancel') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <x-table-empty :cols="7">{{ __('No subscriptions.') }}</x-table-empty>
                    @endforelse
                </tbody>
            </x-table>
            <div class="p-row">
                @if ($user->account_deleted_at !== null)
                    <p class="text-muted fs-secondary">{{ __('A deleted account cannot receive a subscription.') }}</p>
                @elseif ($grantablePlans->isEmpty())
                    <p class="text-muted fs-secondary">{!! __('No active :type plans exist. :link to grant a subscription.', ['type' => e(Label::lower($subscriptionAccountType->value)), 'link' => '<a class="text-gold" href="'.e(route('admin.subscription-plans.create')).'">'.e(__('Create one')).'</a>']) !!}</p>
                @else
                    <form class="flex gap-compact flex-wrap" action="{{ route('admin.users.subscriptions.grant', $user->id) }}" method="POST">
                        @csrf
                        <select aria-label="{{ __('Plan') }}" class="field" name="plan_id" required>
                            <option value="">{{ __('Select plan') }}</option>
                            @foreach ($grantablePlans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ $plan->duration_value }} {{ Label::lower($plan->duration_unit->value) }}, {{ \App\Support\Money::display($plan->price_minor, $plan->currency) }})</option>
                            @endforeach
                        </select>
                        <input aria-label="{{ __('Reason for grant') }}" class="field minw-sm" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="{{ __('Reason for grant') }}">
                        <button type="submit" class="btn-gold btn-compact">{{ __('Grant subscription') }}</button>
                    </form>
                    <p class="text-muted fs-label mt-compact">{{ __('A grant starts now, or after the user\'s latest active or scheduled subscription ends. It is audited.') }}</p>
                @endif
            </div>
        </x-card>
    @endif

    <x-card :title="__('Recent audit events about this user')">
        <x-table>
            <thead>
                <tr><th>{{ __('When') }}</th><th>{{ __('Actor') }}</th><th>{{ __('Action') }}</th><th>{{ __('Details') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($auditEvents as $log)
                    <tr>
                        <td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td>{{ $log->actor?->name ?? __('System') }}</td>
                        <td><span class="badge badge-gold">{{ Label::action($log->action) }}</span></td>
                        <td>@include('admin.partials.audit-metadata', ['metadata' => $log->metadata])</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">{{ __('No audit events.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
