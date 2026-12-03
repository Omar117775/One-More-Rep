@extends('layouts.dashboard')

@section('title', $plan ? __('Edit Nutrition Plan') : __('New Nutrition Plan'))

@section('content')
    @include('coach.partials.errors')

    @unless($coachCanManage)
        <x-alert type="warning">{{ __('Saving is disabled while your coach subscription is expired.') }}</x-alert>
    @endunless

    <div class="mb-md">
        <a href="{{ route('coach.trainees.show', $trainee->id) }}" class="btn-outline btn-small"><span class="dir-arrow" aria-hidden="true">←</span> {{ __('Back') }}</a>
    </div>

    <form action="{{ $plan ? route('coach.nutrition.update', [$trainee->id, $plan->id]) : route('coach.nutrition.store', $trainee->id) }}" method="POST" id="nutrition-form">
        @csrf
        @if($plan)
            @method('PUT')
        @endif

        <x-card :title="__('Plan for :name', ['name' => $trainee->name])">
            <div class="panel-body form-stack">
                <x-form.input name="title" id="title" :label="__('Title')" :value="$plan?->title" required minlength="2" maxlength="120" />
                <x-form.textarea name="notes" id="notes" :label="__('Notes')" :value="$plan?->notes" rows="3" maxlength="5000" />
                <div class="form-row">
                    <x-form.input name="starts_on" id="starts_on" type="date" :label="__('Starts on (optional)')" :value="$plan?->starts_on?->toDateString()" />
                    <x-form.input name="ends_on" id="ends_on" type="date" :label="__('Ends on (optional)')" :value="$plan?->ends_on?->toDateString()" />
                </div>
                <x-form.checkbox name="is_active" unchecked="0" :checked="$plan?->is_active ?? true" :label="__('Active')" />
            </div>
        </x-card>

        <x-card :title="__('Days, meals and foods')">
            <x-slot:actions>
                <button type="button" class="btn-outline btn-small" id="add-day">{{ __('Add day') }}</button>
            </x-slot:actions>
            <div class="panel-body">
                <p class="muted mb-md">{{ __('Use one "Every day" block, or separate blocks for specific weekdays, never both. Calories and macros are for the quantity entered. Saving replaces the days; replaced rows are kept as history.') }}</p>
                <div id="days"></div>
            </div>
        </x-card>

        <button type="submit" class="btn-gold" @disabled(! $coachCanManage)>{{ $plan ? __('Save changes') : __('Create plan') }}</button>
    </form>

    @php
        // E2E 2026-12-03: "days.0.meals" errors reached only the banner; the builder shows them inside the day / meal.
        $pathErrors = collect($errors->getMessages())->filter(fn ($m, $k) => preg_match('/^days\.\d+\.meals(\.\d+\.items)?$/', $k))->map(fn ($m) => $m[0])->all();
        $builderData = ['units' => $units, 'unitLabels' => collect($units)->mapWithKeys(fn ($u) => [$u => Label::lower($u)])->all(), 'days' => $initialDays, 'pathErrors' => (object) $pathErrors];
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
                'Remove food' => __('Remove food'),
                'Food' => __('Food'),
                'Quantity' => __('Quantity'),
                'Unit' => __('Unit'),
                'kcal' => __('kcal'),
                'Protein (g)' => __('Protein (g)'),
                'Carbs (g)' => __('Carbs (g)'),
                'Fat (g)' => __('Fat (g)'),
                'Add food' => __('Add food'),
                'Remove meal' => __('Remove meal'),
                'Meal name' => __('Meal name'),
                'Time (optional)' => __('Time (optional)'),
                'Notes' => __('Notes'),
                'Foods' => __('Foods'),
                'Every day' => __('Every day'),
                'Add meal' => __('Add meal'),
                'Remove day' => __('Remove day'),
                'Day' => __('Day'),
                'Meals' => __('Meals'),
            ]) }};
            const data = JSON.parse(document.getElementById('builder-data').textContent);
            const weekdays = [T['Monday'], T['Tuesday'], T['Wednesday'], T['Thursday'], T['Friday'], T['Saturday'], T['Sunday']];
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

            function errorFor(path) {
                const message = data.pathErrors ? data.pathErrors[path] : undefined;
                return message === undefined ? [] : [el('p', { class: 'form-error', id: 'f-' + path.replaceAll('.', '-') + '-error', text: message })];
            }

            function itemRow(values) {
                const unit = el('select', { class: 'form-field', 'data-f': 'unit', required: 'required' },
                    data.units.map((u) => option(u, (data.unitLabels && data.unitLabels[u]) || u, u === (values.unit || 'g'))));
                const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: T['Remove food'] });
                const row = el('div', { class: 'builder-item', 'data-kind': 'item' }, [
                    el('div', { class: 'form-grid' }, [
                        field(T['Food'], input('food_name', 'text', values.food_name, { required: 'required', maxlength: 150 })),
                        field(T['Quantity'], input('quantity', 'number', values.quantity, { required: 'required', min: 0, max: 99999, step: '0.01' })),
                        field(T['Unit'], unit),
                        field(T['kcal'], input('kcal', 'number', values.kcal, { required: 'required', min: 0, max: 99999, step: '0.01' })),
                        field(T['Protein (g)'], input('protein_g', 'number', values.protein_g, { min: 0, max: 9999, step: '0.01' })),
                        field(T['Carbs (g)'], input('carbs_g', 'number', values.carbs_g, { min: 0, max: 9999, step: '0.01' })),
                        field(T['Fat (g)'], input('fat_g', 'number', values.fat_g, { min: 0, max: 9999, step: '0.01' })),
                    ]),
                    el('div', { class: 'mt-compact' }, [remove]),
                ]);
                remove.addEventListener('click', () => row.remove());
                return row;
            }

            function mealRow(values, path) {
                const items = el('div', { 'data-role': 'items' });
                const addItem = el('button', { type: 'button', class: 'btn-outline btn-small', text: T['Add food'] });
                const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: T['Remove meal'] });
                const row = el('div', { class: 'builder-item', 'data-kind': 'meal' }, [
                    el('div', { class: 'form-grid' }, [
                        field(T['Meal name'], input('name', 'text', values.name, { required: 'required', maxlength: 100 })),
                        field(T['Time (optional)'], input('meal_time', 'time', values.meal_time)),
                        field(T['Notes'], input('notes', 'text', values.notes, { maxlength: 1000 })),
                    ]),
                    el('div', { class: 'builder-title mt-compact', text: T['Foods'] }),
                    items,
                    ...(path ? errorFor(path + '.items') : []),
                    el('div', { class: 'row-actions' }, [addItem, remove]),
                ]);
                (values.items || []).forEach((i) => items.appendChild(itemRow(i)));
                addItem.addEventListener('click', () => items.appendChild(itemRow({})));
                remove.addEventListener('click', () => row.remove());
                return row;
            }

            function dayBlock(values, index) {
                const dow = el('select', { class: 'form-field', 'data-f': 'day_of_week' },
                    [option('', T['Every day'], values.day_of_week === null || values.day_of_week === undefined || values.day_of_week === '')]
                        .concat(weekdays.map((w, i) => option(i + 1, (i + 1) + ' - ' + w, Number(values.day_of_week) === i + 1))));
                const meals = el('div', { 'data-role': 'meals' });
                const addMeal = el('button', { type: 'button', class: 'btn-outline btn-small', text: T['Add meal'] });
                const remove = el('button', { type: 'button', class: 'btn-danger btn-small', text: T['Remove day'] });
                const block = el('div', { class: 'builder-day', 'data-kind': 'day' }, [
                    el('div', { class: 'form-grid' }, [field(T['Day'], dow)]),
                    el('div', { class: 'builder-title mt-lg', text: T['Meals'] }),
                    meals,
                    ...(index !== undefined ? errorFor('days.' + index + '.meals') : []),
                    el('div', { class: 'row-actions' }, [addMeal, remove]),
                ]);
                (values.meals || []).forEach((m, j) => meals.appendChild(mealRow(m, index !== undefined ? 'days.' + index + '.meals.' + j : null)));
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

            (data.days || []).forEach((d, i) => daysEl.appendChild(dayBlock(d, i)));
            document.getElementById('add-day').addEventListener('click', () => daysEl.appendChild(dayBlock({ day_of_week: null, meals: [] })));
            document.getElementById('nutrition-form').addEventListener('submit', reindex);
        })();
    </script>
@endsection
