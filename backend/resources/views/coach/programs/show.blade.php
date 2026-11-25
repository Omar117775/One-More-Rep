@extends('layouts.dashboard')

@section('title', __('Program: :name', ['name' => $program->name]))

@section('content')
    @include('coach.partials.errors')

    <div class="row-actions mb-md">
        <a href="{{ route('coach.programs') }}" class="btn-outline btn-small"><span class="dir-arrow" aria-hidden="true">←</span> {{ __('Back to Programs') }}</a>
        @if($coachCanManage)
            <a href="{{ route('coach.programs.edit', $program->id) }}" class="btn-outline btn-small">{{ __('Edit') }}</a>
        @endif
        <form action="{{ route('coach.programs.toggle-active', $program->id) }}" method="POST">
            @csrf
            <button type="submit" class="btn-outline btn-small" @disabled(! $coachCanManage)>
                {{ $program->is_active ? __('Mark inactive') : __('Activate') }}
            </button>
        </form>
        <form action="{{ route('coach.programs.destroy', $program->id) }}" method="POST"
              data-confirm="{{ __('Delete this program? Programs with assignment history cannot be deleted.') }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-danger btn-small" @disabled(! $coachCanManage)>{{ __('Delete') }}</button>
        </form>
    </div>

    <x-card>
        <div class="table-header">
            <div class="table-title">{{ $program->name }}</div>
            <span class="badge {{ $program->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $program->is_active ? __('Active') : __('Inactive') }}</span>
        </div>
        <div class="panel-body">
            <p class="muted">{{ $program->description ?: __('No description.') }}</p>
        </div>
    </x-card>

    @foreach($program->days as $day)
        <x-card>
            <div class="table-header">
                <div class="table-title">{{ ['', __('Monday'), __('Tuesday'), __('Wednesday'), __('Thursday'), __('Friday'), __('Saturday'), __('Sunday')][$day->day_number] ?? __('Day :number', ['number' => $day->day_number]) }} — {{ $day->name }}</div>
            </div>
            <x-table>
                <thead>
                    <tr><th>{{ __('Exercise') }}</th><th>{{ __('Sets') }}</th><th>{{ __('Reps') }}</th><th>{{ __('Weight (kg)') }}</th><th>{{ __('Duration (s)') }}</th><th>{{ __('Distance (km)') }}</th><th>{{ __('Rest (s)') }}</th></tr>
                </thead>
                <tbody>
                    @foreach($day->exercises as $item)
                        <tr>
                            <td><strong>{{ $item->exercise?->name }}</strong></td>
                            <td>{{ $item->target_sets }}</td>
                            <td>{{ $item->target_reps_min !== null ? $item->target_reps_min.'–'.$item->target_reps_max : '—' }}</td>
                            <td>{{ $item->target_weight_kg ?? '—' }}</td>
                            <td>{{ $item->target_duration_seconds ?? '—' }}</td>
                            <td>{{ $item->target_distance_km ?? '—' }}</td>
                            <td>{{ $item->rest_seconds ?? '—' }}</td>
                        </tr>
                    @endforeach
                    @foreach($day->cardioItems as $cardio)
                        <tr>
                            <td><span class="badge badge-gold">{{ __('Cardio') }}</span> {{ Label::of($cardio->activity_type->value) }}</td>
                            <td>—</td><td>—</td><td>—</td>
                            <td>{{ $cardio->target_duration_seconds ?? '—' }}</td>
                            <td>{{ $cardio->target_distance_km ?? '—' }}</td>
                            <td class="muted">{{ $cardio->notes }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
        </x-card>
    @endforeach

    <x-card :title="__('Assign to a trainee')">
        <div class="panel-body">
            @if(! $program->is_active)
                <p class="muted">{{ __('Inactive programs cannot be assigned.') }}</p>
            @elseif($trainees->isEmpty())
                <p class="muted">{{ __('You have no active trainees to assign this program to.') }}</p>
            @else
                <form action="{{ route('coach.assignments.store') }}" method="POST" class="form-grid">
                    @csrf
                    <input type="hidden" name="program_id" value="{{ $program->id }}">
                    <div>
                        <label class="form-label" for="trainee_id">{{ __('Trainee') }}</label>
                        <select id="trainee_id" name="trainee_id" class="form-field" required>
                            @foreach($trainees as $trainee)
                                <option value="{{ $trainee->id }}" @selected((int) old('trainee_id') === $trainee->id)>{{ $trainee->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="starts_on">{{ __('Starts on') }}</label>
                        <input id="starts_on" type="date" name="starts_on" value="{{ old('starts_on', now()->toDateString()) }}" class="form-field" required>
                    </div>
                    <div>
                        <label class="form-label" for="ends_on">{{ __('Ends on (optional)') }}</label>
                        <input id="ends_on" type="date" name="ends_on" value="{{ old('ends_on') }}" class="form-field">
                    </div>
                    <div>
                        <button type="submit" class="btn-gold" @disabled(! $coachCanManage)>{{ __('Assign') }}</button>
                    </div>
                </form>
            @endif
        </div>
    </x-card>

    <x-card :title="__('Assignments')">
        <x-table>
            <thead>
                <tr><th>{{ __('Trainee') }}</th><th>{{ __('Starts') }}</th><th>{{ __('Ends') }}</th><th>{{ __('Status') }}</th><th></th></tr>
            </thead>
            <tbody>
                @forelse($program->assignments as $assignment)
                    <tr>
                        <td>{{ $assignment->trainee?->name }}</td>
                        <td>{{ $assignment->starts_on?->translatedFormat('M j, Y') }}</td>
                        <td>{{ $assignment->ends_on?->translatedFormat('M j, Y') ?? '—' }}</td>
                        <td><span class="badge {{ $assignment->status->value === 'active' ? 'badge-active' : 'badge-inactive' }}">{{ Label::of($assignment->status->value) }}</span></td>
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
                    <x-table-empty :cols="5">{{ __('Not assigned yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
@endsection
