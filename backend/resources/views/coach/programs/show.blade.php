@extends('layouts.dashboard')

@section('title', 'Program: ' . $program->name)

@section('content')
    @include('coach.partials.errors')

    <div style="margin-bottom: 20px;" class="row-actions">
        <a href="{{ route('coach.programs') }}" class="btn-outline btn-small">← Back to Programs</a>
        @if($coachCanManage)
            <a href="{{ route('coach.programs.edit', $program->id) }}" class="btn-outline btn-small">Edit</a>
        @endif
        <form action="{{ route('coach.programs.toggle-active', $program->id) }}" method="POST">
            @csrf
            <button type="submit" class="btn-outline btn-small" @disabled(! $coachCanManage)>
                {{ $program->is_active ? 'Mark inactive' : 'Activate' }}
            </button>
        </form>
        <form action="{{ route('coach.programs.destroy', $program->id) }}" method="POST"
              onsubmit="return confirm('Delete this program? Programs with assignment history cannot be deleted.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-danger btn-small" @disabled(! $coachCanManage)>Delete</button>
        </form>
    </div>

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">{{ $program->name }}</div>
            <span class="badge {{ $program->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $program->is_active ? 'Active' : 'Inactive' }}</span>
        </div>
        <div class="panel-body">
            <p class="muted">{{ $program->description ?: 'No description.' }}</p>
        </div>
    </div>

    @foreach($program->days as $day)
        <div class="table-card">
            <div class="table-header">
                <div class="table-title">{{ ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$day->day_number] ?? 'Day '.$day->day_number }} — {{ $day->name }}</div>
            </div>
            <table>
                <thead>
                    <tr><th>Exercise</th><th>Sets</th><th>Reps</th><th>Weight (kg)</th><th>Duration (s)</th><th>Distance (km)</th><th>Rest (s)</th></tr>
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
                            <td><span class="badge badge-gold">Cardio</span> {{ ucfirst(str_replace('_', ' ', $cardio->activity_type->value)) }}</td>
                            <td>—</td><td>—</td><td>—</td>
                            <td>{{ $cardio->target_duration_seconds ?? '—' }}</td>
                            <td>{{ $cardio->target_distance_km ?? '—' }}</td>
                            <td class="muted">{{ $cardio->notes }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Assign to a trainee</div>
        </div>
        <div class="panel-body">
            @if(! $program->is_active)
                <p class="muted">Inactive programs cannot be assigned.</p>
            @elseif($trainees->isEmpty())
                <p class="muted">You have no active trainees to assign this program to.</p>
            @else
                <form action="{{ route('coach.assignments.store') }}" method="POST" class="form-grid">
                    @csrf
                    <input type="hidden" name="program_id" value="{{ $program->id }}">
                    <div>
                        <label class="form-label" for="trainee_id">Trainee</label>
                        <select id="trainee_id" name="trainee_id" class="form-field" required>
                            @foreach($trainees as $trainee)
                                <option value="{{ $trainee->id }}" @selected((int) old('trainee_id') === $trainee->id)>{{ $trainee->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="starts_on">Starts on</label>
                        <input id="starts_on" type="date" name="starts_on" value="{{ old('starts_on', now()->toDateString()) }}" class="form-field" required>
                    </div>
                    <div>
                        <label class="form-label" for="ends_on">Ends on (optional)</label>
                        <input id="ends_on" type="date" name="ends_on" value="{{ old('ends_on') }}" class="form-field">
                    </div>
                    <div>
                        <button type="submit" class="btn-gold" @disabled(! $coachCanManage)>Assign</button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Assignments</div>
        </div>
        <table>
            <thead>
                <tr><th>Trainee</th><th>Starts</th><th>Ends</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                @forelse($program->assignments as $assignment)
                    <tr>
                        <td>{{ $assignment->trainee?->name }}</td>
                        <td>{{ $assignment->starts_on?->toFormattedDateString() }}</td>
                        <td>{{ $assignment->ends_on?->toFormattedDateString() ?? '—' }}</td>
                        <td><span class="badge {{ $assignment->status->value === 'active' ? 'badge-active' : 'badge-inactive' }}">{{ ucfirst($assignment->status->value) }}</span></td>
                        <td>
                            @if($assignment->status->value === 'active')
                                <form action="{{ route('coach.assignments.end', $assignment->id) }}" method="POST"
                                      onsubmit="return confirm('End this assignment? Future scheduled entries will be canceled.');">
                                    @csrf
                                    <button type="submit" class="btn-danger btn-small" @disabled(! $coachCanManage)>End</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted" style="text-align: center; padding: 24px;">Not assigned yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
