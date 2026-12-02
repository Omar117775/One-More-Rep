@extends('layouts.dashboard')

@section('title', __('Global System Analytics'))

@section('content')
    <!-- Global Analytics KPIs -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Total Registered Users') }}</div>
            <div class="kpi-value">{{ $totalUsers }}</div>
            <div class="kpi-sub">{{ __(':traineeCount Trainees / :coachCount Coaches', ['traineeCount' => $traineeCount, 'coachCount' => $coachCount]) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Active Coaching Links') }}</div>
            <div class="kpi-value">{{ $activeRelationships }}</div>
            <div class="kpi-sub">{{ __('Verified coach-trainee pairs') }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('System Protocols') }}</div>
            <div class="kpi-value">{{ $totalPrograms }}</div>
            <div class="kpi-sub">{{ __(':totalExercises Catalog exercises', ['totalExercises' => $totalExercises]) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Logged Workouts') }}</div>
            <div class="kpi-value">{{ $totalSessionsLogged }}</div>
            <div class="kpi-sub">{{ __('Total database session rows') }}</div>
        </div>
    </div>

    <!-- Recent Users Table -->
    <x-card :title="__('Recent User Registrations')">
        <x-slot:actions>
            <a href="{{ route('admin.users') }}" class="btn-outline">{{ __('Open Directory') }}</a>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('User') }}</th>
                    <th>{{ __('Email') }}</th>
                    <th>{{ __('Role(s)') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Joined') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentUsers as $user)
                    <tr>
                        <td><strong>{{ $user->name }}</strong></td>
                        <td><bdi>{{ $user->email }}</bdi></td>
                        <td>
                            @foreach($user->roles as $role)
                                <span class="badge badge-gold">{{ \App\Support\Localization\Label::of($role->name) }}</span>
                            @endforeach
                        </td>
                        <td>
                            <span class="badge {{ $user->is_active ? 'badge-active' : 'badge-danger' }}">
                                {{ $user->is_active ? __('Active') : __('Disabled') }}
                            </span>
                        </td>
                        <td>{{ $user->created_at ? $user->created_at->diffForHumans() : __('N/A') }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No users registered yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <!-- Recent Audit Logs Table -->
    <x-card :title="__('Security & System Audit Log')">
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('Timestamp') }}</th>
                    <th>{{ __('Actor') }}</th>
                    <th>{{ __('Action') }}</th>
                    <th>{{ __('Target Entity') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentAuditLogs as $log)
                    <tr>
                        <td>{{ $log->created_at ? $log->created_at->translatedFormat('M d, H:i:s') : __('N/A') }}</td>
                        <td>{{ $log->actor?->name ?? __('System') }}</td>
                        <td><span class="badge badge-gold">{{ \App\Support\Localization\Label::action($log->action) }}</span></td>
                        <td>{{ \App\Support\Localization\Label::entity($log->entity_type) }} <bdi>#{{ $log->entity_id ?? '—' }}</bdi></td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">{{ __('Audit log is clean.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
