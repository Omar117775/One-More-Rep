    <!-- Assign a program -->
    <x-card :title="__('Assign a program')">
        <div class="panel-body">
            @if($availablePrograms->isEmpty())
                <p class="muted">{!! __('You have no active programs. :link first.', ['link' => '<a class="text-gold" href="'.e(route('coach.programs.create')).'">'.e(__('Create one')).'</a>']) !!}</p>
            @else
                <form action="{{ route('coach.assignments.store') }}" method="POST" class="form-grid">
                    @csrf
                    <input type="hidden" name="trainee_id" value="{{ $trainee->id }}">
                    {{-- E2E 2026-12-03: errors were shown only in the banner; components put them under the field. --}}
                    <x-form.select name="program_id" id="assign_program" :label="__('Program')" :options="$availablePrograms->pluck('name', 'id')->all()" required />
                    <x-form.input name="starts_on" id="starts_on" type="date" :label="__('Starts on')" :value="now()->toDateString()" required />
                    <x-form.input name="ends_on" id="ends_on" type="date" :label="__('Ends on (optional)')" />
                    <div><button type="submit" class="btn-gold" @disabled(! $coachCanManage)>{{ __('Assign') }}</button></div>
                </form>
            @endif
        </div>
    </x-card>

    <!-- Schedule -->
    @php
        $statusBadge = ['completed' => 'badge-active', 'missed' => 'badge-danger', 'canceled' => 'badge-inactive', 'scheduled' => 'badge-gold', 'rest_day' => 'badge-gold'];
        $activeAssignments = $trainee->workoutAssignments->filter(fn ($a) => $a->status->value === 'active');
    @endphp
    <x-card :title="__('Schedule')">
        <x-slot:actions>
            <form action="{{ route('coach.trainees.show', $trainee->id) }}" method="GET" class="row-actions">
                <input type="date" name="from" value="{{ $agendaFrom }}" class="form-field w-auto" aria-label="{{ __('From') }}">
                <input type="date" name="to" value="{{ $agendaTo }}" class="form-field w-auto" aria-label="{{ __('To') }}">
                <button type="submit" class="btn-outline btn-small">{{ __('Show') }}</button>
            </form>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>{{ __('Date') }}</th><th>{{ __('Program') }}</th><th>{{ __('Day') }}</th><th>{{ __('Status') }}</th><th></th></tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse(substr((string) $entry->getRawOriginal('scheduled_date'), 0, 10))->translatedFormat('D, M j, Y') }}</td>
                        <td>{{ $entry->assignment?->program?->name ?? '—' }}</td>
                        <td>{{ $entry->day?->name ?? __('Rest day') }}</td>
                        <td><span class="badge {{ $statusBadge[$entry->status->value] ?? 'badge-gold' }}">{{ Label::of($entry->status->value) }}</span></td>
                        <td>
                            @if(in_array($entry->status->value, ['scheduled', 'rest_day'], true))
                                <form action="{{ route('coach.trainees.schedule.cancel', [$trainee->id, $entry->id]) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn-danger btn-small" @disabled(! $coachCanManage)>{{ __('Cancel') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No schedule entries in this range.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <div class="panel-body">
            <div class="table-title mb-sm">{{ __('Generate schedule') }}</div>
            @if($activeAssignments->isEmpty())
                <p class="muted">{{ __('Assign a program first; schedules are generated from an active assignment.') }}</p>
            @else
                <form action="{{ route('coach.trainees.schedule.generate', $trainee->id) }}" method="POST" class="form-grid">
                    @csrf
                    <x-form.select name="assignment_id" id="assignment_id" :label="__('Assignment')" :options="$activeAssignments->mapWithKeys(fn ($a) => [$a->id => $a->program->name ?? __('Program')])->all()" required />
                    <x-form.input name="from" id="gen_from" type="date" :label="__('From')" :value="$agendaFrom" required />
                    <x-form.input name="to" id="gen_to" type="date" :label="__('To')" :value="$agendaTo" required />
                    <div><button type="submit" class="btn-gold" @disabled(! $coachCanManage)>{{ __('Generate') }}</button></div>
                </form>
                <p class="muted mt-compact">{{ __('Up to 92 days ahead. Existing entries are never duplicated.') }}</p>
            @endif
        </div>
    </x-card>

    <!-- Personal records -->
    <x-card :title="__('Personal Records')">
        <x-table>
            <thead>
                <tr><th>{{ __('Exercise') }}</th><th>{{ __('Record') }}</th><th>{{ __('Value') }}</th><th>{{ __('Achieved') }}</th></tr>
            </thead>
            <tbody>
                @forelse($personalRecords as $record)
                    <tr>
                        <td><strong>{{ $record->exercise?->name }}</strong></td>
                        <td>{{ Label::of($record->record_type->value) }}</td>
                        <td>{{ $record->value }}{{ $record->reps ? ' × '.$record->reps : '' }}</td>
                        <td>{{ $record->achieved_at?->translatedFormat('M j, Y') }}</td>
                    </tr>
                @empty
                    <x-table-empty :cols="4">{{ __('No personal records yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>

    <!-- Recent sessions -->
    <x-card :title="__('Recent Workout Sessions')">
        <x-table>
            <thead>
                <tr><th>{{ __('Started') }}</th><th>{{ __('Program') }}</th><th>{{ __('Status') }}</th></tr>
            </thead>
            <tbody>
                @forelse($trainee->workoutSessions as $session)
                    <tr>
                        <td>{{ $session->started_at?->toDayDateTimeString() }}</td>
                        <td>{{ $session->assignment?->program?->name ?? '—' }}</td>
                        <td><span class="badge {{ $session->completed_at ? 'badge-active' : 'badge-gold' }}">{{ $session->completed_at ? __('Completed') : __('In progress') }}</span></td>
                    </tr>
                @empty
                    <x-table-empty :cols="3">{{ __('No sessions logged on your programs yet.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
    </x-card>
