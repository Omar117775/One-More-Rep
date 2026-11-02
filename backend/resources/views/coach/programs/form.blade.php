@extends('layouts.dashboard')

@section('title', $program ? 'Edit Program' : 'New Program')

@section('content')
    @include('coach.partials.errors')

    @unless($coachCanManage)
        <div class="alert alert-warning">Saving is disabled while your coach subscription is expired.</div>
    @endunless

    <div style="margin-bottom: 20px;">
        <a href="{{ $program ? route('coach.programs.show', $program->id) : route('coach.programs') }}" class="btn-outline btn-small">← Back</a>
    </div>

    <form action="{{ $program ? route('coach.programs.update', $program->id) : route('coach.programs.store') }}" method="POST" id="program-form">
        @csrf
        @if($program)
            @method('PUT')
        @endif

        <div class="table-card">
            <div class="table-header"><div class="table-title">Program details</div></div>
            <div class="panel-body stack">
                <div>
                    <label class="form-label" for="name">Name</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $program?->name) }}" class="form-field" required minlength="2" maxlength="120">
                </div>
                <div>
                    <label class="form-label" for="description">Description</label>
                    <textarea id="description" name="description" rows="3" maxlength="5000" class="form-field">{{ old('description', $program?->description) }}</textarea>
                </div>
                <label class="muted">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $program?->is_active ?? true))> Active (can be assigned)
                </label>
            </div>
        </div>

        @if($daysLocked)
            <div class="alert alert-warning">
                This program has assignment history, so its training days can no longer be replaced. Only the name, description and status can change.
                Create a new program to change the days.
            </div>
        @else
            <div class="table-card">
                <div class="table-header">
                    <div class="table-title">Training days</div>
                    <button type="button" class="btn-outline btn-small" id="add-day">Add day</button>
                </div>
                <div class="panel-body">
                    <p class="muted" style="margin-bottom: 14px;">Each day maps to a weekday (1 = Monday ... 7 = Sunday). Pick exercises from the shared catalog; the targets shown depend on the exercise type.</p>
                    <div id="days"></div>
                </div>
            </div>
        @endif

        <button type="submit" class="btn-gold" @disabled(! $coachCanManage)>{{ $program ? 'Save changes' : 'Create program' }}</button>
    </form>

    @unless($daysLocked)
        @php
            $builderData = ['catalog' => $catalog, 'categories' => $categories, 'cardioTypes' => $cardioTypes, 'days' => $initialDays];
        @endphp
        <script type="application/json" id="builder-data">@json($builderData)</script>
        <script>
            (function () {
                const data = JSON.parse(document.getElementById('builder-data').textContent);
                const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                const metricFields = {
                    weight_reps: ['target_reps_min', 'target_reps_max', 'target_weight_kg'],
                    bodyweight_reps: ['target_reps_min', 'target_reps_max'],
                    duration: ['target_duration_seconds'],
                    distance_duration: ['target_duration_seconds', 'target_distance_km'],
                };
                const labels = {
                    target_sets: 'Sets', target_reps_min: 'Reps min', target_reps_max: 'Reps max', target_weight_kg: 'Weight (kg)',
                    target_duration_seconds: 'Duration (s)', target_distance_km: 'Distance (km)', rest_seconds: 'Rest (s)',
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
                    hint.textContent = exercise ? 'Type: ' + exercise.metric_type.replace('_', ' ') : 'Choose an exercise';
                }

                function fillOptions(row, selectedId) {
                    const select = row.querySelector('[data-f=exercise_id]');
                    const category = row.querySelector('[data-role=category]').value;
                    const query = row.querySelector('[data-role=search]').value.trim().toLowerCase();
                    const current = selectedId !== undefined ? String(selectedId) : select.value;
                    select.textContent = '';
                    select.appendChild(option('', 'Select exercise...', false));
                    data.catalog
                        .filter((e) => String(e.id) === current
                            || ((!category || e.categories.includes(category)) && (!query || e.name.toLowerCase().includes(query))))
                        .slice(0, 300)
                        .forEach((e) => select.appendChild(option(e.id, e.name, String(e.id) === current)));
                    applyMetric(row);
                }

                function exerciseRow(values) {
                    const categorySelect = el('select', { class: 'form-field', 'data-role': 'category' },
                        [option('', 'All categories', true)].concat(data.categories.map((c) => option(c.slug, c.name, false))));
                    const search = el('input', { type: 'search', class: 'form-field', placeholder: 'Search exercises', 'data-role': 'search' });
                    const picker = el('select', { class: 'form-field', 'data-f': 'exercise_id', required: 'required' });
                    const grid = el('div', { class: 'form-grid' });
                    grid.appendChild(field('Sets', input('target_sets', 'number', values.target_sets === undefined ? 3 : values.target_sets, { min: 1, max: 20, required: 'required' })));
                    ['target_reps_min', 'target_reps_max', 'target_weight_kg', 'target_duration_seconds', 'target_distance_km'].forEach((f) => {
                        const wrap = field(labels[f], input(f, 'number', values[f], { min: 0, step: f.endsWith('_kg') ? '0.01' : '1' }));
                        wrap.dataset.metric = f;
                        grid.appendChild(wrap);
                    });
                    grid.appendChild(field('Rest (s)', input('rest_seconds', 'number', values.rest_seconds, { min: 0, max: 3600 })));

                    const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: 'Remove' });
                    const row = el('div', { class: 'builder-item', 'data-kind': 'exercise' }, [
                        el('div', { class: 'form-grid' }, [field('Category', categorySelect), field('Search', search), field('Exercise', picker)]),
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
                        data.cardioTypes.map((t) => option(t, t.replace('_', ' '), t === values.activity_type)));
                    const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: 'Remove' });
                    const row = el('div', { class: 'builder-item', 'data-kind': 'cardio' }, [
                        el('div', { class: 'form-grid' }, [
                            field('Cardio activity', types),
                            field('Duration (s)', input('target_duration_seconds', 'number', values.target_duration_seconds, { min: 1 })),
                            field('Distance (km)', input('target_distance_km', 'number', values.target_distance_km, { min: 0, step: '0.01' })),
                            field('Notes', input('notes', 'text', values.notes, { maxlength: 1000 })),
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
                    const addExercise = el('button', { type: 'button', class: 'btn-outline btn-small', text: 'Add exercise' });
                    const addCardio = el('button', { type: 'button', class: 'btn-outline btn-small', text: 'Add cardio' });
                    const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: 'Remove day' });
                    const block = el('div', { class: 'builder-day', 'data-kind': 'day' }, [
                        el('div', { class: 'form-grid' }, [field('Weekday', dayNumber), field('Day name', input('name', 'text', values.name, { required: 'required', minlength: 2, maxlength: 100 }))]),
                        el('div', { class: 'builder-title', text: 'Exercises', style: 'margin-top: 14px;' }),
                        exercises,
                        el('div', { class: 'builder-title', text: 'Planned cardio' }),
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
