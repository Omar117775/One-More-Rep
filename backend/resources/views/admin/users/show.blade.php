@extends('layouts.dashboard')

@section('title', 'User Details')

@section('content')
    @php
        $currentCoach = $asTrainee->first(fn ($r) => $r->status->value === 'active' && $r->ended_at === null);
        $currentTrainees = $asCoach->filter(fn ($r) => $r->status->value === 'active' && $r->ended_at === null);
        $history = $asTrainee->concat($asCoach)->sortByDesc('id');
    @endphp

    <div class="table-card" style="margin-bottom: 24px;">
        <div class="table-header">
            <div class="table-title">{{ $user->name }}</div>
            <a href="{{ route('admin.users') }}" class="btn-outline" style="padding: 8px 14px;">Back to Users</a>
        </div>
        <div style="padding: 24px; display: flex; flex-direction: column; gap: 10px; font-size: 13.5px;">
            <div><span style="color: var(--neutral-gray);">ID:</span> #{{ $user->id }}</div>
            <div><span style="color: var(--neutral-gray);">Email:</span> {{ $user->email }}</div>
            <div>
                <span style="color: var(--neutral-gray);">Roles:</span>
                @foreach ($user->roles as $role)
                    <span class="badge badge-gold">{{ $role->name }}</span>
                @endforeach
            </div>
            <div>
                <span style="color: var(--neutral-gray);">Status:</span>
                <span class="badge {{ $user->is_active ? 'badge-active' : 'badge-danger' }}">{{ $user->is_active ? 'Active' : 'Disabled' }}</span>
                <span class="badge {{ $user->email_verified_at ? 'badge-active' : 'badge-inactive' }}">{{ $user->email_verified_at ? 'Email verified' : 'Email unverified' }}</span>
            </div>
            <div><span style="color: var(--neutral-gray);">Joined:</span> {{ $user->created_at?->format('Y-m-d') ?? 'N/A' }}</div>
            @if ($user->isTrainee())
                <div>
                    <span style="color: var(--neutral-gray);">Current coach:</span>
                    @if ($currentCoach?->coach)
                        <a href="{{ route('admin.users.show', $currentCoach->coach_id) }}" style="color: var(--metallic-gold);">{{ $currentCoach->coach->name }}</a>
                    @else
                        None
                    @endif
                </div>
            @endif
            @if ($user->isCoach())
                <div>
                    <span style="color: var(--neutral-gray);">Current trainees:</span>
                    @forelse ($currentTrainees as $rel)
                        @if ($rel->trainee)
                            <a href="{{ route('admin.users.show', $rel->trainee_id) }}" style="color: var(--metallic-gold);">{{ $rel->trainee->name }}</a>{{ ! $loop->last ? ',' : '' }}
                        @endif
                    @empty
                        None
                    @endforelse
                </div>
            @endif
            @if ($user->id !== Auth::id() && ! $user->isSuperAdmin())
                <form action="{{ route('admin.users.toggle', $user->id) }}" method="POST" style="margin-top: 8px;">
                    @csrf
                    <button type="submit" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px; border-color: {{ $user->is_active ? 'var(--danger)' : 'var(--success)' }}; color: {{ $user->is_active ? 'var(--danger)' : 'var(--success)' }};">
                        {{ $user->is_active ? 'Disable Account' : 'Enable Account' }}
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="table-card" style="margin-bottom: 24px;">
        <div class="table-header"><div class="table-title">Relationship history</div></div>
        <table>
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
                    <tr><td colspan="5" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No relationships.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($subscriptionAmbiguous)
        <div class="alert alert-error" style="margin-bottom: 24px;">Ambiguous account: this user holds a role combination that cannot hold a subscription (coach + trainee, or super admin with coach or trainee). Subscription access is denied everywhere, and subscriptions cannot be granted or purchased until the extra role is removed.</div>
    @endif

    @if ($subscriptionAccountType)
        @php
            $subFieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
        @endphp
        <div class="table-card" style="margin-bottom: 24px;">
            <div class="table-header"><div class="table-title">Subscription ({{ ucfirst($subscriptionAccountType->value) }} account)</div></div>
            @if ($errors->any())
                <div class="alert alert-error" style="margin: 16px 24px 0;">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            <table>
                <thead>
                    <tr><th>Plan (snapshot)</th><th>Duration</th><th>Price</th><th>Period (UTC)</th><th>Status</th><th>Source</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @forelse ($subscriptionHistory as $sub)
                        @php $effective = $sub->effectiveStatus()->value; @endphp
                        <tr>
                            <td><strong>{{ $sub->plan_name }}</strong>@if ($sub->grant_reason)<div style="color: var(--neutral-gray); font-size: 12px;">Reason: {{ $sub->grant_reason }}</div>@endif</td>
                            <td>{{ $sub->duration_value }} {{ $sub->duration_unit->value }}</td>
                            <td>{{ \App\Support\Money::format($sub->price_minor, $sub->currency) }}</td>
                            <td>{{ $sub->starts_at->utc()->format('Y-m-d H:i') }} to {{ $sub->ends_at->utc()->format('Y-m-d H:i') }}</td>
                            <td>
                                <span class="badge {{ $effective === 'active' ? 'badge-active' : ($effective === 'canceled' ? 'badge-danger' : 'badge-inactive') }}">{{ ucfirst($effective) }}</span>
                                @if ($sub->cancel_reason)<div style="color: var(--neutral-gray); font-size: 12px;">Reason: {{ $sub->cancel_reason }}</div>@endif
                            </td>
                            <td>{{ str_replace('_', ' ', $sub->source->value) }}</td>
                            <td>
                                @if (in_array($effective, ['active', 'scheduled'], true))
                                    <form action="{{ route('admin.subscriptions.cancel', $sub->id) }}" method="POST" style="display: flex; gap: 6px;">
                                        @csrf
                                        <input type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Cancel reason" style="{{ $subFieldStyle }}">
                                        <button type="submit" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px; border-color: var(--danger); color: var(--danger);">Cancel</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No subscriptions.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div style="padding: 16px 24px;">
                @if ($grantablePlans->isEmpty())
                    <p style="color: var(--neutral-gray); font-size: 13px;">No active {{ $subscriptionAccountType->value }} plans exist. <a href="{{ route('admin.subscription-plans.create') }}" style="color: var(--metallic-gold);">Create one</a> to grant a subscription.</p>
                @else
                    <form action="{{ route('admin.users.subscriptions.grant', $user->id) }}" method="POST" style="display: flex; gap: 8px; flex-wrap: wrap;">
                        @csrf
                        <select name="plan_id" required style="{{ $subFieldStyle }}">
                            <option value="">Select plan</option>
                            @foreach ($grantablePlans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ $plan->duration_value }} {{ $plan->duration_unit->value }}, {{ \App\Support\Money::format($plan->price_minor, $plan->currency) }})</option>
                            @endforeach
                        </select>
                        <input type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason for grant" style="{{ $subFieldStyle }} min-width: 240px;">
                        <button type="submit" class="btn-gold" style="padding: 8px 14px;">Grant subscription</button>
                    </form>
                    <p style="color: var(--neutral-gray); font-size: 12px; margin-top: 8px;">A grant starts now, or after the user's latest active or scheduled subscription ends. It is audited.</p>
                @endif
            </div>
        </div>
    @endif

    <div class="table-card">
        <div class="table-header"><div class="table-title">Recent audit events about this user</div></div>
        <table>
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
                    <tr><td colspan="4" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No audit events.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
