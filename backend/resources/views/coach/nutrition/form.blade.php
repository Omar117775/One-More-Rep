@extends('layouts.dashboard')

@section('title', $plan ? 'Edit Nutrition Plan' : 'New Nutrition Plan')

@section('content')
    @include('coach.partials.errors')

    @unless($coachCanManage)
        <x-alert type="warning">Saving is disabled while your coach subscription is expired.</x-alert>
    @endunless

    <div class="mb-md">
        <a href="{{ route('coach.trainees.show', $trainee->id) }}" class="btn-outline btn-small">← Back</a>
    </div>

    <form action="{{ $plan ? route('coach.nutrition.update', [$trainee->id, $plan->id]) : route('coach.nutrition.store', $trainee->id) }}" method="POST" id="nutrition-form">
        @csrf
        @if($plan)
            @method('PUT')
        @endif

        <x-card title="Plan for {{ $trainee->name }}">
            <div class="panel-body stack">
                <div>
                    <label class="form-label" for="title">Title</label>
                    <input id="title" type="text" name="title" value="{{ old('title', $plan?->title) }}" class="form-field" required minlength="2" maxlength="120">
                </div>
                <div>
                    <label class="form-label" for="notes">Notes</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="5000" class="form-field">{{ old('notes', $plan?->notes) }}</textarea>
                </div>
                <div class="form-grid">
                    <div>
                        <label class="form-label" for="starts_on">Starts on (optional)</label>
                        <input id="starts_on" type="date" name="starts_on" value="{{ old('starts_on', $plan?->starts_on?->toDateString()) }}" class="form-field">
                    </div>
                    <div>
                        <label class="form-label" for="ends_on">Ends on (optional)</label>
                        <input id="ends_on" type="date" name="ends_on" value="{{ old('ends_on', $plan?->ends_on?->toDateString()) }}" class="form-field">
                    </div>
                </div>
                <label class="muted">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $plan?->is_active ?? true))> Active
                </label>
            </div>
        </x-card>

        <x-card title="Days, meals and foods">
            <x-slot:actions>
                <button type="button" class="btn-outline btn-small" id="add-day">Add day</button>
            </x-slot:actions>
            <div class="panel-body">
                <p class="muted mb-md">Use one "Every day" block, or separate blocks for specific weekdays, never both. Calories and macros are for the quantity entered. Saving replaces the days; replaced rows are kept as history.</p>
                <div id="days"></div>
            </div>
        </x-card>

        <button type="submit" class="btn-gold" @disabled(! $coachCanManage)>{{ $plan ? 'Save changes' : 'Create plan' }}</button>
    </form>

    @php
        $builderData = ['units' => $units, 'days' => $initialDays];
    @endphp
    <script type="application/json" id="builder-data" nonce="{{ $cspNonce ?? '' }}">@json($builderData)</script>
    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            const data = JSON.parse(document.getElementById('builder-data').textContent);
            const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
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

            function itemRow(values) {
                const unit = el('select', { class: 'form-field', 'data-f': 'unit', required: 'required' },
                    data.units.map((u) => option(u, u, u === (values.unit || 'g'))));
                const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: 'Remove food' });
                const row = el('div', { class: 'builder-item', 'data-kind': 'item' }, [
                    el('div', { class: 'form-grid' }, [
                        field('Food', input('food_name', 'text', values.food_name, { required: 'required', maxlength: 150 })),
                        field('Quantity', input('quantity', 'number', values.quantity, { required: 'required', min: 0, max: 99999, step: '0.01' })),
                        field('Unit', unit),
                        field('kcal', input('kcal', 'number', values.kcal, { required: 'required', min: 0, max: 99999, step: '0.01' })),
                        field('Protein (g)', input('protein_g', 'number', values.protein_g, { min: 0, max: 9999, step: '0.01' })),
                        field('Carbs (g)', input('carbs_g', 'number', values.carbs_g, { min: 0, max: 9999, step: '0.01' })),
                        field('Fat (g)', input('fat_g', 'number', values.fat_g, { min: 0, max: 9999, step: '0.01' })),
                    ]),
                    el('div', { class: 'mt-compact' }, [remove]),
                ]);
                remove.addEventListener('click', () => row.remove());
                return row;
            }

            function mealRow(values) {
                const items = el('div', { 'data-role': 'items' });
                const addItem = el('button', { type: 'button', class: 'btn-outline btn-small', text: 'Add food' });
                const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: 'Remove meal' });
                const row = el('div', { class: 'builder-item', 'data-kind': 'meal' }, [
                    el('div', { class: 'form-grid' }, [
                        field('Meal name', input('name', 'text', values.name, { required: 'required', maxlength: 100 })),
                        field('Time (optional)', input('meal_time', 'time', values.meal_time)),
                        field('Notes', input('notes', 'text', values.notes, { maxlength: 1000 })),
                    ]),
                    el('div', { class: 'builder-title mt-compact', text: 'Foods' }),
                    items,
                    el('div', { class: 'row-actions' }, [addItem, remove]),
                ]);
                (values.items || []).forEach((i) => items.appendChild(itemRow(i)));
                addItem.addEventListener('click', () => items.appendChild(itemRow({})));
                remove.addEventListener('click', () => row.remove());
                return row;
            }

            function dayBlock(values) {
                const dow = el('select', { class: 'form-field', 'data-f': 'day_of_week' },
                    [option('', 'Every day', values.day_of_week === null || values.day_of_week === undefined || values.day_of_week === '')]
                        .concat(weekdays.map((w, i) => option(i + 1, (i + 1) + ' - ' + w, Number(values.day_of_week) === i + 1))));
                const meals = el('div', { 'data-role': 'meals' });
                const addMeal = el('button', { type: 'button', class: 'btn-outline btn-small', text: 'Add meal' });
                const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: 'Remove day' });
                const block = el('div', { class: 'builder-day', 'data-kind': 'day' }, [
                    el('div', { class: 'form-grid' }, [field('Day', dow)]),
                    el('div', { class: 'builder-title mt-lg', text: 'Meals' }),
                    meals,
                    el('div', { class: 'row-actions' }, [addMeal, remove]),
                ]);
                (values.meals || []).forEach((m) => meals.appendChild(mealRow(m)));
                addMeal.addEventListener('click', () => meals.appendChild(mealRow({})));
                remove.addEventListener('click', () => block.remove());
                return block;
            }

            // Final indexed names are assigned right before submit so add/remove never leaves gaps.
            function reindex() {
                daysEl.querySelectorAll('[data-kind=day]').forEach((day, i) => {
                    day.querySelectorAll(':scope > .form-grid [data-f]').forEach((f) => { f.name = 'days[' + i + '][' + f.dataset.f + ']'; });
                    day.querySelectorAll(':scope > [data-role=meals] > [data-kind=meal]').forEach((meal, j) => {
                        const base = 'days[' + i + '][meals][' + j + ']';
                        meal.querySelectorAll(':scope > .form-grid [data-f]').forEach((f) => { f.name = base + '[' + f.dataset.f + ']'; });
                        meal.querySelector(':scope > input[data-sort]')?.remove();
                        meal.appendChild(el('input', { type: 'hidden', 'data-sort': '1', name: base + '[sort_order]', value: j }));
                        meal.querySelectorAll(':scope > [data-role=items] > [data-kind=item]').forEach((item, k) => {
                            const itemBase = base + '[items][' + k + ']';
                            item.querySelectorAll('[data-f]').forEach((f) => { f.name = itemBase + '[' + f.dataset.f + ']'; });
                            item.querySelector(':scope > input[data-sort]')?.remove();
                            item.appendChild(el('input', { type: 'hidden', 'data-sort': '1', name: itemBase + '[sort_order]', value: k }));
                        });
                    });
                });
            }

            (data.days || []).forEach((d) => daysEl.appendChild(dayBlock(d)));
            document.getElementById('add-day').addEventListener('click', () => daysEl.appendChild(dayBlock({ day_of_week: null, meals: [] })));
            document.getElementById('nutrition-form').addEventListener('submit', reindex);
        })();
    </script>
@endsection
