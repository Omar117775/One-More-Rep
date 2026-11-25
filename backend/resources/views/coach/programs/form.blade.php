@extends('layouts.dashboard')

@section('title', $program ? __('Edit Program') : __('New Program'))

@section('content')
    @include('coach.partials.errors')

    @unless($coachCanManage)
        <x-alert type="warning">{{ __('Saving is disabled while your coach subscription is expired.') }}</x-alert>
    @endunless

    <div class="mb-md">
        <a href="{{ $program ? route('coach.programs.show', $program->id) : route('coach.programs') }}" class="btn-outline btn-small"><span class="dir-arrow" aria-hidden="true">←</span> {{ __('Back') }}</a>
    </div>

    <form action="{{ $program ? route('coach.programs.update', $program->id) : route('coach.programs.store') }}" method="POST" id="program-form">
        @csrf
        @if($program)
            @method('PUT')
        @endif

        <x-card :title="__('Program details')">
            <div class="panel-body stack">
                <div>
                    <label class="form-label" for="name">{{ __('Name') }}</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $program?->name) }}" class="form-field" required minlength="2" maxlength="120">
                </div>
                <div>
                    <label class="form-label" for="description">{{ __('Description') }}</label>
                    <textarea id="description" name="description" rows="3" maxlength="5000" class="form-field">{{ old('description', $program?->description) }}</textarea>
                </div>
                <label class="muted">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $program?->is_active ?? true))> {{ __('Active (can be assigned)') }}
                </label>
            </div>
        </x-card>

        @if($daysLocked)
            <x-alert type="warning">
                {{ __('This program has assignment history, so its training days can no longer be replaced. Only the name, description and status can change. Create a new program to change the days.') }}
            </x-alert>
        @else
            <x-card :title="__('Training days')">
        <x-slot:actions>
                    <button type="button" class="btn-outline btn-small" id="add-day">{{ __('Add day') }}</button>
                
        </x-slot:actions>
                <div class="panel-body">
                    <p class="muted mb-md">{{ __('Each day maps to a weekday (1 = Monday ... 7 = Sunday). Pick exercises from the shared catalog; the targets shown depend on the exercise type.') }}</p>
                    <div id="days"></div>
                </div>
            </x-card>
        @endif

        <button type="submit" class="btn-gold" @disabled(! $coachCanManage)>{{ $program ? __('Save changes') : __('Create program') }}</button>
    </form>

    @unless($daysLocked)
        @php
            $valueLabels = collect(\App\Enums\Enums\ExerciseMetricType::cases())->merge(\App\Enums\Enums\CardioActivityType::cases())->mapWithKeys(fn ($c) => [$c->value => Label::of($c->value)])->all();
            $builderData = ['catalog' => $catalog, 'categories' => $categories, 'cardioTypes' => $cardioTypes, 'days' => $initialDays];
        @endphp
        <script type="application/json" id="builder-data" nonce="{{ $cspNonce ?? '' }}">@json($builderData)</script>
        <script nonce="{{ $cspNonce ?? '' }}">
            (function () {
                const T = {{ Js::from([
                    'Monday' => __('Monday'),
                    'Tuesday' => __('Tuesday'),
                    'Wednesday' => __('Wednesday'),
                    'Thursday' => __('Thursday'),
                    'Friday' => __('Friday'),
                    'Saturday' => __('Saturday'),
                    'Sunday' => __('Sunday'),
                    'Sets' => __('Sets'),
                    'Reps min' => __('Reps min'),
                    'Reps max' => __('Reps max'),
                    'Weight (kg)' => __('Weight (kg)'),
                    'Duration (s)' => __('Duration (s)'),
                    'Distance (km)' => __('Distance (km)'),
                    'Rest (s)' => __('Rest (s)'),
                    'Choose an exercise' => __('Choose an exercise'),
                    'Select exercise...' => __('Select exercise...'),
                    'All categories' => __('All categories'),
                    'Search exercises' => __('Search exercises'),
                    'Remove' => __('Remove'),
                    'Add exercise' => __('Add exercise'),
                    'Add cardio' => __('Add cardio'),
                    'Remove day' => __('Remove day'),
                    'Category' => __('Category'),
                    'Search' => __('Search'),
                    'Exercise' => __('Exercise'),
                    'Cardio activity' => __('Cardio activity'),
                    'Notes' => __('Notes'),
                    'Weekday' => __('Weekday'),
                    'Day name' => __('Day name'),
                    'Exercises' => __('Exercises'),
                    'Planned cardio' => __('Planned cardio'),
                    'Type: :type' => __('Type: :type'),
                ]) }};
                const V = {{ Js::from($valueLabels) }};
                const vl = (v) => V[v] || String(v).replace('_', ' ');
                const data = JSON.parse(document.getElementById('builder-data').textContent);
                const weekdays = [T['Monday'], T['Tuesday'], T['Wednesday'], T['Thursday'], T['Friday'], T['Saturday'], T['Sunday']];
                const metricFields = {
                    weight_reps: ['target_reps_min', 'target_reps_max', 'target_weight_kg'],
                    bodyweight_reps: ['target_reps_min', 'target_reps_max'],
                    duration: ['target_duration_seconds'],
                    distance_duration: ['target_duration_seconds', 'target_distance_km'],
                };
                const labels = {
                    target_sets: T['Sets'], target_reps_min: T['Reps min'], target_reps_max: T['Reps max'], target_weight_kg: T['Weight (kg)'],
                    target_duration_seconds: T['Duration (s)'], target_distance_km: T['Distance (km)'], rest_seconds: T['Rest (s)'],
                };
                const daysEl = document.getElementById('days');

                function el(tag, attrs, children) {
                    const node = document.createElement(tag);
                    Object.entries(attrs || {}).forEach(([key, value]) => {
                        if (key === 'class') node.className = value;
                        else if (key === 'text') node.textContent = value;
                        else node.setAttribute(key, value);
                    });
                    (children || []).forEach((child) => node.appendChild(child));
                    return node;
                }

                function field(label, input) {
                    return el('div', { class: 'field-wrap' }, [el('label', { class: 'form-label', text: label }), input]);
                }

                function input(f, type, value, extra) {
                    const node = el('input', Object.assign({ type: type, class: 'form-field', 'data-f': f }, extra || {}));
                    if (value !== null && value !== undefined) node.value = value;
                    return node;
                }

                function option(value, text, selected) {
                    const node = el('option', { value: value, text: text });
                    if (selected) node.selected = true;
                    return node;
                }

                function catalogById(id) {
                    return data.catalog.find((e) => String(e.id) === String(id));
                }

                function applyMetric(row) {
                    const select = row.querySelector('[data-f=exercise_id]');
                    const exercise = catalogById(select.value);
                    const allowed = exercise ? metricFields[exercise.metric_type] || [] : [];
                    row.querySelectorAll('[data-metric]').forEach((wrap) => {
                        const visible = allowed.includes(wrap.dataset.metric);
                        wrap.hidden = !visible;
                        // Disabled inputs are not submitted, so hidden targets never reach the server.
                        wrap.querySelector('input').disabled = !visible;
                    });
                    const hint = row.querySelector('.metric-hint');
                    hint.textContent = exercise ? T['Type: :type'].replace(':type', vl(exercise.metric_type)) : T['Choose an exercise'];
                }

                function fillOptions(row, selectedId) {
                    const select = row.querySelector('[data-f=exercise_id]');
                    const category = row.querySelector('[data-role=category]').value;
                    const query = row.querySelector('[data-role=search]').value.trim().toLowerCase();
                    const current = selectedId !== undefined ? String(selectedId) : select.value;
                    select.textContent = '';
                    select.appendChild(option('', T['Select exercise...'], false));
                    data.catalog
                        .filter((e) => String(e.id) === current
                            || ((!category || e.categories.includes(category)) && (!query || e.name.toLowerCase().includes(query))))
                        .slice(0, 300)
                        .forEach((e) => select.appendChild(option(e.id, e.name, String(e.id) === current)));
                    applyMetric(row);
                }

                function exerciseRow(values) {
                    const categorySelect = el('select', { class: 'form-field', 'data-role': 'category' },
                        [option('', T['All categories'], true)].concat(data.categories.map((c) => option(c.slug, c.name, false))));
                    const search = el('input', { type: 'search', class: 'form-field', placeholder: T['Search exercises'], 'data-role': 'search' });
                    const picker = el('select', { class: 'form-field', 'data-f': 'exercise_id', required: 'required' });
                    const grid = el('div', { class: 'form-grid' });
                    grid.appendChild(field(T['Sets'], input('target_sets', 'number', values.target_sets === undefined ? 3 : values.target_sets, { min: 1, max: 20, required: 'required' })));
                    ['target_reps_min', 'target_reps_max', 'target_weight_kg', 'target_duration_seconds', 'target_distance_km'].forEach((f) => {
                        const wrap = field(labels[f], input(f, 'number', values[f], { min: 0, step: f.endsWith('_kg') ? '0.01' : '1' }));
                        wrap.dataset.metric = f;
                        grid.appendChild(wrap);
                    });
                    grid.appendChild(field(T['Rest (s)'], input('rest_seconds', 'number', values.rest_seconds, { min: 0, max: 3600 })));

                    const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: T['Remove'] });
                    const row = el('div', { class: 'builder-item', 'data-kind': 'exercise' }, [
                        el('div', { class: 'form-grid' }, [field(T['Category'], categorySelect), field(T['Search'], search), field(T['Exercise'], picker)]),
                        el('div', { class: 'muted metric-hint', style: 'margin: 8px 0;' }),
                        grid,
                        el('div', { style: 'margin-top: 8px;' }, [remove]),
                    ]);
                    remove.addEventListener('click', () => row.remove());
                    categorySelect.addEventListener('change', () => fillOptions(row));
                    search.addEventListener('input', () => fillOptions(row));
                    picker.addEventListener('change', () => applyMetric(row));
                    fillOptions(row, values.exercise_id === undefined || values.exercise_id === null ? '' : values.exercise_id);
                    return row;
                }

                function cardioRow(values) {
                    const types = el('select', { class: 'form-field', 'data-f': 'activity_type' },
                        data.cardioTypes.map((t) => option(t, vl(t), t === values.activity_type)));
                    const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: T['Remove'] });
                    const row = el('div', { class: 'builder-item', 'data-kind': 'cardio' }, [
                        el('div', { class: 'form-grid' }, [
                            field(T['Cardio activity'], types),
                            field(T['Duration (s)'], input('target_duration_seconds', 'number', values.target_duration_seconds, { min: 1 })),
                            field(T['Distance (km)'], input('target_distance_km', 'number', values.target_distance_km, { min: 0, step: '0.01' })),
                            field(T['Notes'], input('notes', 'text', values.notes, { maxlength: 1000 })),
                        ]),
                        el('div', { style: 'margin-top: 8px;' }, [remove]),
                    ]);
                    remove.addEventListener('click', () => row.remove());
                    return row;
                }

                function dayBlock(values) {
                    const dayNumber = el('select', { class: 'form-field', 'data-f': 'day_number' },
                        weekdays.map((w, i) => option(i + 1, (i + 1) + ' - ' + w, Number(values.day_number) === i + 1)));
                    const exercises = el('div', { 'data-role': 'exercises' });
                    const cardio = el('div', { 'data-role': 'cardio' });
                    const addExercise = el('button', { type: 'button', class: 'btn-outline btn-small', text: T['Add exercise'] });
                    const addCardio = el('button', { type: 'button', class: 'btn-outline btn-small', text: T['Add cardio'] });
                    const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: T['Remove day'] });
                    const block = el('div', { class: 'builder-day', 'data-kind': 'day' }, [
                        el('div', { class: 'form-grid' }, [field(T['Weekday'], dayNumber), field(T['Day name'], input('name', 'text', values.name, { required: 'required', minlength: 2, maxlength: 100 }))]),
                        el('div', { class: 'builder-title', text: T['Exercises'], style: 'margin-top: 14px;' }),
                        exercises,
                        el('div', { class: 'builder-title', text: T['Planned cardio'] }),
                        cardio,
                        el('div', { class: 'row-actions' }, [addExercise, addCardio, remove]),
                    ]);
                    (values.exercises || []).forEach((e) => exercises.appendChild(exerciseRow(e)));
                    (values.cardio_items || []).forEach((c) => cardio.appendChild(cardioRow(c)));
                    addExercise.addEventListener('click', () => exercises.appendChild(exerciseRow({})));
                    addCardio.addEventListener('click', () => cardio.appendChild(cardioRow({})));
                    remove.addEventListener('click', () => block.remove());
                    return block;
                }

                // Assign final indexed names right before submit so add/remove never leaves gaps.
                function reindex() {
                    daysEl.querySelectorAll('[data-kind=day]').forEach((day, i) => {
                        day.querySelectorAll(':scope > .form-grid [data-f]').forEach((f) => { f.name = 'days[' + i + '][' + f.dataset.f + ']'; });
                        day.querySelectorAll(':scope > [data-role=exercises] > [data-kind=exercise]').forEach((row, j) => {
                            row.querySelectorAll('[data-f]').forEach((f) => { f.name = 'days[' + i + '][exercises][' + j + '][' + f.dataset.f + ']'; });
                            row.querySelector('input[name$="[sort_order]"]')?.remove();
                            row.appendChild(el('input', { type: 'hidden', name: 'days[' + i + '][exercises][' + j + '][sort_order]', value: j }));
                        });
                        day.querySelectorAll(':scope > [data-role=cardio] > [data-kind=cardio]').forEach((row, k) => {
                            row.querySelectorAll('[data-f]').forEach((f) => { f.name = 'days[' + i + '][cardio_items][' + k + '][' + f.dataset.f + ']'; });
                            row.querySelector('input[name$="[sort_order]"]')?.remove();
                            row.appendChild(el('input', { type: 'hidden', name: 'days[' + i + '][cardio_items][' + k + '][sort_order]', value: k }));
                        });
                    });
                }

                (data.days || []).forEach((d) => daysEl.appendChild(dayBlock(d)));
                document.getElementById('add-day').addEventListener('click', () => daysEl.appendChild(dayBlock({ day_number: daysEl.children.length + 1, exercises: [], cardio_items: [] })));
                document.getElementById('program-form').addEventListener('submit', reindex);
            })();
        </script>
    @endunless
@endsection
