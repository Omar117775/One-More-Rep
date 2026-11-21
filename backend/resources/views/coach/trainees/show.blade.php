@extends('layouts.dashboard')

@section('title', 'Trainee Profile: ' . $trainee->name)

@section('content')
    @include('coach.partials.errors')
    <div class="mb-md">
        <a href="{{ route('coach.trainees') }}" class="btn-outline btn-xs">← Back to Trainees</a>
    </div>

    <!-- Trainee Summary Cards -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Physical Stats</div>
            <div class="kpi-value fs-heading-large">
                @if($trainee->traineeProfile)
                    {{-- D32: missing values show "—" instead of a bare "cm / kg". --}}
                    {{ $trainee->traineeProfile->height_cm !== null ? $trainee->traineeProfile->height_cm.' cm' : '— cm' }} /
                    {{ $trainee->traineeProfile->initial_weight_kg !== null ? $trainee->traineeProfile->initial_weight_kg.' kg' : '— kg' }}
                @else
                    N/A
                @endif
            </div>
            <div class="kpi-sub">Gender: {{ ucfirst($trainee->traineeProfile->sex ?? 'Unknown') }}</div>
        </div>
        @if($hasWorkout)
        <div class="kpi-card">
            <div class="kpi-label">Total Workouts</div>
            <div class="kpi-value">{{ $trainee->workoutSessions->count() }}</div>
            <div class="kpi-sub">Logged strength sessions</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Cardio Sessions</div>
            <div class="kpi-value">{{ $trainee->cardioSessions->count() }}</div>
            <div class="kpi-sub">Logged endurance sessions</div>
        </div>
        @endif
        <div class="kpi-card">
            <div class="kpi-label">Measurements</div>
            <div class="kpi-value">{{ $trainee->bodyMeasurements->count() }}</div>
            <div class="kpi-sub">Logged body weight/fat records</div>
        </div>
        @if($hasWorkout)
        <div class="kpi-card">
            <div class="kpi-label">Adherence (4 weeks)</div>
            <div class="kpi-value">{{ $adherence['percent'] !== null ? $adherence['percent'].'%' : 'N/A' }}</div>
            <div class="kpi-sub">
                {{ $adherence['completed'] }} completed · {{ $adherence['missed'] }} missed · {{ $adherence['scheduled'] }} scheduled
            </div>
        </div>
        @endif
    </div>

    @if($hasWorkout)
    <!-- Program Assignments -->
    <x-card title="Assigned Workout Programs">
        <x-table>
            <thead>
                <tr>
                    <th>Program</th>
                    <th>Starts On</th>
                    <th>Ends On</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($trainee->workoutAssignments as $assignment)
                    <tr>
                        <td><strong>{{ $assignment->program->name ?? 'Custom Program' }}</strong></td>
                        <td>{{ $assignment->starts_on ? $assignment->starts_on->toFormattedDateString() : 'N/A' }}</td>
                        <td>{{ $assignment->ends_on ? $assignment->ends_on->toFormattedDateString() : 'N/A' }}</td>
                        <td>
                            <span class="badge {{ $assignment->status->value === 'active' ? 'badge-active' : 'badge-inactive' }}">
                                {{ ucfirst($assignment->status->value) }}
                            </span>
                        </td>
                        <td>
                            @if($assignment->status->value === 'active')
                                <form action="{{ route('coach.assignments.end', $assignment->id) }}" method="POST"
                                      data-confirm="End this assignment? Future scheduled entries will be canceled.">
                                    @csrf
                                    <button type="submit" class="btn-danger btn-small" @disabled(! $coachCanManage)>End</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">No programs assigned yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    @include('coach.trainees.management')
    @endif

    @if($hasNutrition)
    @include('coach.nutrition.panel')
    @endif

    <!-- Recent Body Measurements -->
    <x-card title="Recent Body Measurements">
        <x-table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Weight (kg)</th>
                    <th>Body Fat %</th>
                    <th>Chest (cm)</th>
                    <th>Waist (cm)</th>
                    <th>Arms (cm)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($trainee->bodyMeasurements as $measurement)
                    <tr>
                        <td>{{ $measurement->measured_on ? $measurement->measured_on->toFormattedDateString() : 'N/A' }}</td>
                        <td><strong>{{ $measurement->weight_kg }}</strong></td>
                        <td>{{ $measurement->body_fat_percentage ? $measurement->body_fat_percentage . '%' : '—' }}</td>
                        <td>{{ $measurement->chest_cm ?? '—' }}</td>
                        <td>{{ $measurement->waist_cm ?? '—' }}</td>
                        <td>{{ $measurement->arm_cm ?? '—' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="6">No measurements recorded yet.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
