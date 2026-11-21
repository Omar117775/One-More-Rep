@extends('layouts.dashboard')

@section('title', 'User Details')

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
                    <a href="{{ route('admin.users.activation', $user->id) }}" class="btn-outline btn-compact">Activation</a>
                @endif
                <a href="{{ route('admin.users') }}" class="btn-outline btn-compact">Back to Users</a>
            </div>
        </div>
        <div class="p-lg flex flex-col gap-sm fs-body">
            <div><span class="text-muted">ID:</span> #{{ $user->id }}</div>
            <div><span class="text-muted">Email:</span> {{ $user->email }}</div>
            <div>
                <span class="text-muted">Roles:</span>
                @foreach ($user->roles as $role)
                    <span class="badge badge-gold">{{ $role->name }}</span>
                @endforeach
            </div>
            <div>
                <span class="text-muted">Status:</span>
                <span class="badge {{ $user->is_active ? 'badge-active' : 'badge-danger' }}">{{ $user->is_active ? 'Active' : 'Disabled' }}</span>
                <span class="badge {{ $user->email_verified_at ? 'badge-active' : 'badge-inactive' }}">{{ $user->email_verified_at ? 'Email verified' : 'Email unverified' }}</span>
            </div>
            <div><span class="text-muted">Joined:</span> {{ $user->created_at?->format('Y-m-d') ?? 'N/A' }}</div>
            @if ($user->isTrainee())
                <div>
                    <span class="text-muted">Current coach:</span>
                    @if ($currentCoach?->coach)
                        <a class="text-gold" href="{{ route('admin.users.show', $currentCoach->coach_id) }}">{{ $currentCoach->coach->name }}</a>
                    @else
                        None
                    @endif
                </div>
            @endif
            @if ($user->isCoach())
                <div>
                    <span class="text-muted">Current trainees:</span>
                    @forelse ($currentTrainees as $rel)
                        @if ($rel->trainee)
                            <a class="text-gold" href="{{ route('admin.users.show', $rel->trainee_id) }}">{{ $rel->trainee->name }}</a>{{ ! $loop->last ? ',' : '' }}
                        @endif
                    @empty
                        None
                    @endforelse
                </div>
            @endif
            @if ($user->id !== Auth::id() && ! $user->isSuperAdmin())
                <form class="mt-compact" action="{{ route('admin.users.toggle', $user->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-outline btn-xs {{ $user->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                        {{ $user->is_active ? 'Disable Account' : 'Enable Account' }}
                    </button>
                </form>
                @if ($user->account_deleted_at === null)
                    <details class="mt-compact">
                        <summary class="btn-outline btn-xs btn-outline-danger">Delete Account</summary>
                        <form class="mt-compact" action="{{ route('admin.users.delete', $user->id) }}" method="POST">
                            @csrf
                            <p class="text-muted">Permanently de-identifies this account and erases its personal data. Payments and audit records are kept. Active relationships and pending payments must be resolved first.</p>
                            <label for="delete-reason">Reason (required)</label>
                            <textarea id="delete-reason" name="reason" required minlength="3" maxlength="1000" rows="2"></textarea>
                            <label for="delete-confirm">
                                <input type="checkbox" id="delete-confirm" name="confirm" value="1" required>
                                I confirm this account must be deleted. This cannot be undone.
                            </label>
                            <button type="submit" class="btn-outline btn-xs btn-outline-danger">Delete Account Permanently</button>
                        </form>
                    </details>
                @endif
            @endif
        </div>
    </x-card>

    <x-card title="Relationship history" class="mb-lg">
        <x-table>
            <thead>
                <tr><th>Trainee</th><th>Coach</th><th>Status</th><th>Started</th><th>Ended</th></tr>
            </thead>
            <tbody>
                @forelse ($history as $rel)
                    <tr>
                        <td>{{ $rel->relationLoaded('trainee') ? $rel->trainee?->name : $user->name }}</td>
                        <td>{{ $rel->relationLoaded('coach') ? $rel->coach?->name : $user->name }}</td>
                        <td><span class="badge {{ $rel->status->value === 'active' ? 'badge-active' : 'badge-inactive' }}">{{ ucfirst($rel->status->value) }}</span></td>
                        <td>{{ $rel->started_at?->format('Y-m-d') ?? '-' }}</td>
                        <td>{{ $rel->ended_at?->format('Y-m-d') ?? '-' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">No relationships.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    @if ($subscriptionAmbiguous)
        <x-alert type="error" class="mb-lg">Ambiguous account: this user holds a role combination that cannot hold a subscription (coach + trainee, or super admin with coach or trainee). Subscription access is denied everywhere, and subscriptions cannot be granted or purchased until the extra role is removed.</x-alert>
    @endif

    @if ($subscriptionAccountType)
        <x-card class="mb-lg">
            <div class="table-header"><div class="table-title">Subscription ({{ ucfirst($subscriptionAccountType->value) }} account)</div></div>
            <x-form-errors class="m-inset" />
            <x-table>
                <thead>
                    <tr><th>Plan (snapshot)</th><th>Duration</th><th>Price</th><th>Period (UTC)</th><th>Status</th><th>Source</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @forelse ($subscriptionHistory as $sub)
                        @php $effective = $sub->effectiveStatus()->value; @endphp
                        <tr>
                            <td><strong>{{ $sub->plan_name }}</strong>@if ($sub->grant_reason)<div class="text-muted fs-label">Reason: {{ $sub->grant_reason }}</div>@endif</td>
                            <td>{{ $sub->duration_value }} {{ $sub->duration_unit->value }}</td>
                            <td>{{ \App\Support\Money::format($sub->price_minor, $sub->currency) }}</td>
                            <td>{{ $sub->starts_at->utc()->format('Y-m-d H:i') }} to {{ $sub->ends_at->utc()->format('Y-m-d H:i') }}</td>
                            <td>
                                <span class="badge {{ $effective === 'active' ? 'badge-active' : ($effective === 'canceled' ? 'badge-danger' : 'badge-inactive') }}">{{ ucfirst($effective) }}</span>
                                @if ($sub->cancel_reason)<div class="text-muted fs-label">Reason: {{ $sub->cancel_reason }}</div>@endif
                            </td>
                            <td>{{ str_replace('_', ' ', $sub->source->value) }}</td>
                            <td>
                                @if (in_array($effective, ['active', 'scheduled'], true))
                                    <form class="flex gap-xs" action="{{ route('admin.subscriptions.cancel', $sub->id) }}" method="POST">
                                        @csrf
                                        <input aria-label="Cancel reason" class="field" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Cancel reason">
                                        <button type="submit" class="btn-outline btn-xs btn-outline-danger">Cancel</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <x-table-empty :cols="7">No subscriptions.</x-table-empty>
                    @endforelse
                </tbody>
            </x-table>
            <div class="p-row">
                @if ($grantablePlans->isEmpty())
                    <p class="text-muted fs-secondary">No active {{ $subscriptionAccountType->value }} plans exist. <a class="text-gold" href="{{ route('admin.subscription-plans.create') }}">Create one</a> to grant a subscription.</p>
                @else
                    <form class="flex gap-compact flex-wrap" action="{{ route('admin.users.subscriptions.grant', $user->id) }}" method="POST">
                        @csrf
                        <select aria-label="Plan" class="field" name="plan_id" required>
                            <option value="">Select plan</option>
                            @foreach ($grantablePlans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ $plan->duration_value }} {{ $plan->duration_unit->value }}, {{ \App\Support\Money::format($plan->price_minor, $plan->currency) }})</option>
                            @endforeach
                        </select>
                        <input aria-label="Reason for grant" class="field minw-sm" type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason for grant">
                        <button type="submit" class="btn-gold btn-compact">Grant subscription</button>
                    </form>
                    <p class="text-muted fs-label mt-compact">A grant starts now, or after the user's latest active or scheduled subscription ends. It is audited.</p>
                @endif
            </div>
        </x-card>
    @endif

    <x-card title="Recent audit events about this user">
        <x-table>
            <thead>
                <tr><th>When</th><th>Actor</th><th>Action</th><th>Details</th></tr>
            </thead>
            <tbody>
                @forelse ($auditEvents as $log)
                    <tr>
                        <td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td>{{ $log->actor?->name ?? 'System' }}</td>
                        <td><span class="badge badge-gold">{{ $log->action }}</span></td>
                        <td>@include('admin.partials.audit-metadata', ['metadata' => $log->metadata])</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">No audit events.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
