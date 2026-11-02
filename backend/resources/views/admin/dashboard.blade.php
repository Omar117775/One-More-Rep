@extends('layouts.dashboard')

@section('title', 'Global System Analytics')

@section('content')
    <!-- Global Analytics KPIs -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Total Registered Users</div>
            <div class="kpi-value">{{ $totalUsers }}</div>
            <div class="kpi-sub">{{ $traineeCount }} Trainees / {{ $coachCount }} Coaches</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Active Coaching Links</div>
            <div class="kpi-value">{{ $activeRelationships }}</div>
            <div class="kpi-sub">Verified coach-trainee pairs</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">System Protocols</div>
            <div class="kpi-value">{{ $totalPrograms }}</div>
            <div class="kpi-sub">{{ $totalExercises }} Catalog exercises</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Logged Workouts</div>
            <div class="kpi-value">{{ $totalSessionsLogged }}</div>
            <div class="kpi-sub">Total database session rows</div>
        </div>
    </div>

    <!-- Recent Users Table -->
    <x-card title="Recent User Registrations">
        <x-slot:actions>
            <a href="{{ route('admin.users') }}" class="btn-outline">Open Directory</a>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>User</th>
                    <th>Email</th>
                    <th>Role(s)</th>
                    <th>Status</th>
                    <th>Joined</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentUsers as $user)
                    <tr>
                        <td><strong>{{ $user->name }}</strong></td>
                        <td>{{ $user->email }}</td>
                        <td>
                            @foreach($user->roles as $role)
                                <span class="badge badge-gold">{{ $role->name }}</span>
                            @endforeach
                        </td>
                        <td>
                            <span class="badge {{ $user->is_active ? 'badge-active' : 'badge-danger' }}">
                                {{ $user->is_active ? 'Active' : 'Disabled' }}
                            </span>
                        </td>
                        <td>{{ $user->created_at ? $user->created_at->diffForHumans() : 'N/A' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">No users registered yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <!-- Recent Audit Logs Table -->
    <x-card title="Security & System Audit Log">
        <x-table>
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Actor</th>
                    <th>Action</th>
                    <th>Target Entity</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentAuditLogs as $log)
                    <tr>
                        <td>{{ $log->created_at ? $log->created_at->format('M d, H:i:s') : 'N/A' }}</td>
                        <td>{{ $log->actor?->name ?? 'System' }}</td>
                        <td><span class="badge badge-gold">{{ $log->action }}</span></td>
                        <td>{{ class_basename($log->entity_type ?? 'Entity') }} #{{ $log->entity_id ?? '—' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">Audit log is clean.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
