    <!-- Assign a program -->
    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Assign a program</div>
        </div>
        <div class="panel-body">
            @if($availablePrograms->isEmpty())
                <p class="muted">You have no active programs. <a href="{{ route('coach.programs.create') }}" style="color: var(--metallic-gold);">Create one</a> first.</p>
            @else
                <form action="{{ route('coach.assignments.store') }}" method="POST" class="form-grid">
                    @csrf
                    <input type="hidden" name="trainee_id" value="{{ $trainee->id }}">
                    <div>
                        <label class="form-label" for="assign_program">Program</label>
                        <select id="assign_program" name="program_id" class="form-field" required>
                            @foreach($availablePrograms as $program)
                                <option value="{{ $program->id }}" @selected((int) old('program_id') === $program->id)>{{ $program->name }}</option>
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
                    <div><button type="submit" class="btn-gold" @disabled(! $coachCanManage)>Assign</button></div>
                </form>
            @endif
        </div>
    </div>

    <!-- Schedule -->
    @php
        $statusBadge = ['completed' => 'badge-active', 'missed' => 'badge-danger', 'canceled' => 'badge-inactive', 'scheduled' => 'badge-gold', 'rest_day' => 'badge-gold'];
        $activeAssignments = $trainee->workoutAssignments->filter(fn ($a) => $a->status->value === 'active');
    @endphp
    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Schedule</div>
            <form action="{{ route('coach.trainees.show', $trainee->id) }}" method="GET" class="row-actions">
                <input type="date" name="from" value="{{ $agendaFrom }}" class="form-field" aria-label="From" style="width: auto;">
                <input type="date" name="to" value="{{ $agendaTo }}" class="form-field" aria-label="To" style="width: auto;">
                <button type="submit" class="btn-outline btn-small">Show</button>
            </form>
        </div>
        <table>
            <thead>
                <tr><th>Date</th><th>Program</th><th>Day</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse(substr((string) $entry->getRawOriginal('scheduled_date'), 0, 10))->format('D, M j, Y') }}</td>
                        <td>{{ $entry->assignment?->program?->name ?? '—' }}</td>
                        <td>{{ $entry->day?->name ?? 'Rest day' }}</td>
                        <td><span class="badge {{ $statusBadge[$entry->status->value] ?? 'badge-gold' }}">{{ ucfirst(str_replace('_', ' ', $entry->status->value)) }}</span></td>
                        <td>
                            @if(in_array($entry->status->value, ['scheduled', 'rest_day'], true))
                                <form action="{{ route('coach.trainees.schedule.cancel', [$trainee->id, $entry->id]) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn-danger btn-small" @disabled(! $coachCanManage)>Cancel</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted" style="text-align: center; padding: 24px;">No schedule entries in this range.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="panel-body">
            <div class="table-title" style="margin-bottom: 12px;">Generate schedule</div>
            @if($activeAssignments->isEmpty())
                <p class="muted">Assign a program first; schedules are generated from an active assignment.</p>
            @else
                <form action="{{ route('coach.trainees.schedule.generate', $trainee->id) }}" method="POST" class="form-grid">
                    @csrf
                    <div>
                        <label class="form-label" for="assignment_id">Assignment</label>
                        <select id="assignment_id" name="assignment_id" class="form-field" required>
                            @foreach($activeAssignments as $assignment)
                                <option value="{{ $assignment->id }}" @selected((int) old('assignment_id') === $assignment->id)>{{ $assignment->program->name ?? 'Program' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="gen_from">From</label>
                        <input id="gen_from" type="date" name="from" value="{{ old('from', $agendaFrom) }}" class="form-field" required>
                    </div>
                    <div>
                        <label class="form-label" for="gen_to">To</label>
                        <input id="gen_to" type="date" name="to" value="{{ old('to', $agendaTo) }}" class="form-field" required>
                    </div>
                    <div><button type="submit" class="btn-gold" @disabled(! $coachCanManage)>Generate</button></div>
                </form>
                <p class="muted" style="margin-top: 8px;">Up to 92 days ahead. Existing entries are never duplicated.</p>
            @endif
        </div>
    </div>

    <!-- Personal records -->
    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Personal Records</div>
        </div>
        <table>
            <thead>
                <tr><th>Exercise</th><th>Record</th><th>Value</th><th>Achieved</th></tr>
            </thead>
            <tbody>
                @forelse($personalRecords as $record)
                    <tr>
                        <td><strong>{{ $record->exercise?->name }}</strong></td>
                        <td>{{ ucfirst(str_replace('_', ' ', $record->record_type->value)) }}</td>
                        <td>{{ $record->value }}{{ $record->reps ? ' × '.$record->reps : '' }}</td>
                        <td>{{ $record->achieved_at?->toFormattedDateString() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted" style="text-align: center; padding: 24px;">No personal records yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Recent sessions -->
    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Recent Workout Sessions</div>
        </div>
        <table>
            <thead>
                <tr><th>Started</th><th>Program</th><th>Status</th></tr>
            </thead>
            <tbody>
                @forelse($trainee->workoutSessions as $session)
                    <tr>
                        <td>{{ $session->started_at?->toDayDateTimeString() }}</td>
                        <td>{{ $session->assignment?->program?->name ?? '—' }}</td>
                        <td><span class="badge {{ $session->completed_at ? 'badge-active' : 'badge-gold' }}">{{ $session->completed_at ? 'Completed' : 'In progress' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="muted" style="text-align: center; padding: 24px;">No sessions logged on your programs yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
