@extends('layouts.dashboard')

@section('title', __('Trainee Profile: :name', ['name' => $trainee->name]))

@section('content')
    @include('coach.partials.errors')
    <div class="mb-md">
        <a href="{{ route('coach.trainees') }}" class="btn-outline btn-xs"><span class="dir-arrow" aria-hidden="true">←</span> {{ __('Back to Trainees') }}</a>
    </div>

    <!-- Trainee Summary Cards -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Physical Stats') }}</div>
            <div class="kpi-value fs-heading-large">
                @if($trainee->traineeProfile)
                    {{-- D32: missing values show "—" instead of a bare "cm / kg". --}}
                    {{ __(':value cm', ['value' => $trainee->traineeProfile->height_cm ?? '—']) }} /
                    {{ __(':value kg', ['value' => $trainee->traineeProfile->initial_weight_kg ?? '—']) }}
                @else
                    {{ __('N/A') }}
                @endif
            </div>
            <div class="kpi-sub">{{ __('Gender: :sex', ['sex' => Label::of($trainee->traineeProfile->sex ?? __('Unknown'))]) }}</div>
        </div>
        @if($hasWorkout)
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Total Workouts') }}</div>
            <div class="kpi-value">{{ $trainee->workoutSessions->count() }}</div>
            <div class="kpi-sub">{{ __('Logged strength sessions') }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Cardio Sessions') }}</div>
            <div class="kpi-value">{{ $trainee->cardioSessions->count() }}</div>
            <div class="kpi-sub">{{ __('Logged endurance sessions') }}</div>
        </div>
        @endif
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Measurements') }}</div>
            <div class="kpi-value">{{ $trainee->bodyMeasurements->count() }}</div>
            <div class="kpi-sub">{{ __('Logged body weight/fat records') }}</div>
        </div>
        @if($hasWorkout)
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Adherence (4 weeks)') }}</div>
            <div class="kpi-value">{{ $adherence['percent'] !== null ? $adherence['percent'].'%' : __('N/A') }}</div>
            <div class="kpi-sub">
                {{ __(':adherence completed · :adherence2 missed · :adherence3 scheduled', ['adherence' => $adherence['completed'], 'adherence2' => $adherence['missed'], 'adherence3' => $adherence['scheduled']]) }}
            </div>
        </div>
        @endif
    </div>

    @if($hasWorkout)
    <!-- Program Assignments -->
    <x-card :title="__('Assigned Workout Programs')">
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('Program') }}</th>
                    <th>{{ __('Starts On') }}</th>
                    <th>{{ __('Ends On') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($trainee->workoutAssignments as $assignment)
                    <tr>
                        <td><strong>{{ $assignment->program->name ?? __('Custom Program') }}</strong></td>
                        <td>{{ $assignment->starts_on ? $assignment->starts_on->translatedFormat('M j, Y') : __('N/A') }}</td>
                        <td>{{ $assignment->ends_on ? $assignment->ends_on->translatedFormat('M j, Y') : __('N/A') }}</td>
                        <td>
                            <span class="badge {{ $assignment->status->value === 'active' ? 'badge-active' : 'badge-inactive' }}">
                                {{ Label::of($assignment->status->value) }}
                            </span>
                        </td>
                        <td>
                            @if($assignment->status->value === 'active')
                                <form action="{{ route('coach.assignments.end', $assignment->id) }}" method="POST"
                                      data-confirm="{{ __('End this assignment? Future scheduled entries will be canceled.') }}">
                                    @csrf
                                    <button type="submit" class="btn-danger btn-small" @disabled(! $coachCanManage)>{{ __('End') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No programs assigned yet.') }}</x-table-empty>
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
    <x-card :title="__('Recent Body Measurements')">
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Weight (kg)') }}</th>
                    <th>{{ __('Body Fat %') }}</th>
                    <th>{{ __('Chest (cm)') }}</th>
                    <th>{{ __('Waist (cm)') }}</th>
                    <th>{{ __('Arms (cm)') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($trainee->bodyMeasurements as $measurement)
                    <tr>
                        <td>{{ $measurement->measured_on ? $measurement->measured_on->translatedFormat('M j, Y') : __('N/A') }}</td>
                        <td><strong>{{ $measurement->weight_kg }}</strong></td>
                        <td>{{ $measurement->body_fat_percentage ? $measurement->body_fat_percentage . '%' : '—' }}</td>
                        <td>{{ $measurement->chest_cm ?? '—' }}</td>
                        <td>{{ $measurement->waist_cm ?? '—' }}</td>
                        <td>{{ $measurement->arm_cm ?? '—' }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="6">{{ __('No measurements recorded yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
