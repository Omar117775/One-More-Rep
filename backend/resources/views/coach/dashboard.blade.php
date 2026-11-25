@extends('layouts.dashboard')

@section('title', __('Coach Suite Overview'))

@section('content')
    <!-- KPI Metrics -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Assigned Trainees') }}</div>
            <div class="kpi-value">{{ $traineeCount }}</div>
            <div class="kpi-sub">{{ __('Direct coaching roster') }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Workout Programs') }}</div>
            <div class="kpi-value">{{ $programCount }}</div>
            <div class="kpi-sub">{{ __('Designed protocols') }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Active Assignments') }}</div>
            <div class="kpi-value">{{ $activeAssignmentsCount }}</div>
            <div class="kpi-sub">{{ __('In-progress trainee programs') }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Exercise Library') }}</div>
            <div class="kpi-value">{{ $exerciseCount }}</div>
            <div class="kpi-sub">{{ __('Public & custom movements') }}</div>
        </div>
    </div>

    <!-- Trainees Section -->
    <x-card :title="__('Assigned Trainees Roster')">
        <x-slot:actions>
            <a href="{{ route('coach.trainees') }}" class="btn-outline">{{ __('View All Trainees') }}</a>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('Trainee Name') }}</th>
                    <th>{{ __('Relationship') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Action') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($trainees as $rel)
                    <tr>
                        <td><strong>{{ $rel->trainee->name }}</strong></td>
                        <td><span class="badge badge-gold">{{ Label::lower($rel->relationship_type?->value) }}</span></td>
                        <td><span class="badge badge-active">{{ Label::lower($rel->status?->value) }}</span></td>
                        <td>
                            @if($rel->services->isNotEmpty())
                                <a href="{{ route('coach.trainees.show', $rel->trainee->id) }}" class="btn-outline btn-xs">{{ __('Review Profile') }}</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">{{ __('No trainees currently assigned.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <!-- Active Programs Section -->
    <x-card :title="__('Your Workout Programs')">
        <x-slot:actions>
            <a href="{{ route('coach.programs') }}" class="btn-outline">{{ __('Manage Programs') }}</a>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('Program Name') }}</th>
                    <th>{{ __('Description') }}</th>
                    <th>{{ __('Days') }}</th>
                    <th>{{ __('Total Exercises') }}</th>
                    <th>{{ __('Status') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($programs as $prog)
                    <tr>
                        <td><strong>{{ $prog->name }}</strong></td>
                        <td class="maxw-sm fs-label text-muted">{{ $prog->description }}</td>
                        <td><span class="badge badge-gold">{{ __(':count Days', ['count' => $prog->days->count()]) }}</span></td>
                        <td>{{ __(':sum Movements', ['sum' => $prog->days->sum('exercises_count')]) }}</td>
                        <td>
                            <span class="badge {{ $prog->is_active ? 'badge-active' : 'badge-inactive' }}">
                                {{ $prog->is_active ? __('Active') : __('Archived') }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No programs created yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
