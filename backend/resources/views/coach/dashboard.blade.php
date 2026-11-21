@extends('layouts.dashboard')

@section('title', 'Coach Suite Overview')

@section('content')
    <!-- KPI Metrics -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Assigned Trainees</div>
            <div class="kpi-value">{{ $traineeCount }}</div>
            <div class="kpi-sub">Direct coaching roster</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Workout Programs</div>
            <div class="kpi-value">{{ $programCount }}</div>
            <div class="kpi-sub">Designed protocols</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Active Assignments</div>
            <div class="kpi-value">{{ $activeAssignmentsCount }}</div>
            <div class="kpi-sub">In-progress trainee programs</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Exercise Library</div>
            <div class="kpi-value">{{ $exerciseCount }}</div>
            <div class="kpi-sub">Public & custom movements</div>
        </div>
    </div>

    <!-- Trainees Section -->
    <x-card title="Assigned Trainees Roster">
        <x-slot:actions>
            <a href="{{ route('coach.trainees') }}" class="btn-outline">View All Trainees</a>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>Trainee Name</th>
                    <th>Relationship</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($trainees as $rel)
                    <tr>
                        <td><strong>{{ $rel->trainee->name }}</strong></td>
                        <td><span class="badge badge-gold">{{ $rel->relationship_type?->value }}</span></td>
                        <td><span class="badge badge-active">{{ $rel->status?->value }}</span></td>
                        <td>
                            @if($rel->services->isNotEmpty())
                                <a href="{{ route('coach.trainees.show', $rel->trainee->id) }}" class="btn-outline btn-xs">Review Profile</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">No trainees currently assigned.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <!-- Active Programs Section -->
    <x-card title="Your Workout Programs">
        <x-slot:actions>
            <a href="{{ route('coach.programs') }}" class="btn-outline">Manage Programs</a>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>Program Name</th>
                    <th>Description</th>
                    <th>Days</th>
                    <th>Total Exercises</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($programs as $prog)
                    <tr>
                        <td><strong>{{ $prog->name }}</strong></td>
                        <td class="maxw-sm fs-label text-muted">{{ $prog->description }}</td>
                        <td><span class="badge badge-gold">{{ $prog->days->count() }} Days</span></td>
                        <td>{{ $prog->days->sum('exercises_count') }} Movements</td>
                        <td>
                            <span class="badge {{ $prog->is_active ? 'badge-active' : 'badge-inactive' }}">
                                {{ $prog->is_active ? 'Active' : 'Archived' }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">No programs created yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
