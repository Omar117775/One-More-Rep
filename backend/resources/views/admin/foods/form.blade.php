@extends('layouts.dashboard')

@section('title', $food ? __('Edit Food') : __('New Food'))

@section('content')
    @php
        $isRecipe = $food ? $food->kind->value === 'recipe' : old('kind') === 'recipe';
        $v = fn (string $key, $default = null) => old($key, $food?->{$key} ?? $default);
    @endphp

    <x-card>
        <div class="table-header">
            <div class="table-title">{{ $food ? __('Edit :name', ['name' => $food->name_en]) : __('New food') }}</div>
            <a href="{{ $food ? route('admin.foods.show', $food->id) : route('admin.foods') }}" class="btn-outline btn-compact">{{ __('Back') }}</a>
        </div>
        <div class="p-lg">
            <x-form-errors />
            <p class="fs-secondary text-muted mb-md">{{ __('Values are per 100 g. Every food needs a source and a source note (label or dataset citation). Nothing here is estimated by AI.') }}</p>
            <form class="form-stack maxw-lg" action="{{ $food ? route('admin.foods.update', $food->id) : route('admin.foods.store') }}" method="POST">
                @csrf
                @if ($food)
                    @method('PUT')
                @endif
                <div class="form-row">
                    <x-form.input name="name_en" :label="__('Name (English)')" :value="$v('name_en')" :old="false" required minlength="2" maxlength="200" />
                    <x-form.input name="name_ar" :label="__('Name (Arabic, optional)')" :value="$v('name_ar')" :old="false" maxlength="200" dir="auto" />
                </div>
                @if ($food)
                    <p class="fs-secondary">{{ __('Kind:') }} <strong>{{ Label::of($food->kind->value) }}</strong> {{ __('(fixed)') }}</p>
                @else
                    <x-form.select name="kind" :label="__('Kind')" :options="collect($kinds)->mapWithKeys(fn ($kind) => [$kind => Label::of($kind)])->all()" selected="ingredient" required />
                @endif
                <x-form.input name="category" :label="__('Category')" :value="$v('category')" :old="false" required minlength="2" maxlength="80" />
                <div class="form-row">
                    <x-form.input name="brand" :label="__('Brand (optional)')" :value="$v('brand')" :old="false" maxlength="120" />
                    <x-form.input name="barcode" :label="__('Barcode (8 to 14 digits, optional)')" :value="$v('barcode')" :old="false" inputmode="numeric" pattern="[0-9]{8,14}" />
                </div>
                @if ($isRecipe)
                    <x-form.help>{{ __('Recipe values are computed from the ingredients and cannot be typed.') }}</x-form.help>
                @else
                    <div class="form-row">
                        @foreach (['kcal' => __('kcal'), 'protein_g' => __('Protein g'), 'carbs_g' => __('Carbs g'), 'fat_g' => __('Fat g'), 'fiber_g' => __('Fiber g (optional)'), 'sodium_mg' => __('Sodium mg (optional)')] as $field => $label)
                            <x-form.input :name="$field" type="number" :label="$label" :value="$v($field)" :old="false" step="0.01" min="0" :required="! in_array($field, ['fiber_g', 'sodium_mg'], true)" />
                        @endforeach
                    </div>
                    @php($qualities = $food?->data_quality?->value === 'calculated' ? ['measured', 'estimate', 'calculated'] : ['measured', 'estimate'])
                    <div class="form-row">
                        <x-form.select name="data_quality" :label="__('Data quality')" :options="collect($qualities)->mapWithKeys(fn ($quality) => [$quality => Label::of($quality)])->all()" :selected="$food?->data_quality?->value ?? 'measured'" required />
                        <x-form.select name="source" :label="__('Source')" :options="['admin' => __('Admin entry (label / citation)'), 'owner_dataset' => __('Owner dataset'), 'usda_fdc' => 'USDA FoodData Central']" :selected="$food?->source?->value ?? 'admin'" required />
                    </div>
                    <x-form.input name="source_ref" :label="__('Source reference (FDC id, required for USDA)')" :value="$v('source_ref')" :old="false" maxlength="64" />
                @endif
                <x-form.input name="source_license" :label="__('Source license (optional)')" :value="$v('source_license')" :old="false" maxlength="120" />
                <x-form.textarea name="source_note" :label="__('Source note: where these numbers come from')" :value="$v('source_note')" :old="false" rows="2" maxlength="500" :required="! $isRecipe" />
                @if (! $food && ! $isRecipe)
                    <x-form.help>{{ __('To create a recipe choose kind Recipe, then add its ingredients below.') }}</x-form.help>
                @endif
                @if (! $food)
                    <fieldset class="form-group form-fieldset">
                        <legend class="form-label">{{ __('Recipe ingredients (recipe kind only: food id and grams)') }}</legend>
                        @for ($i = 0; $i < 5; $i++)
                            <div class="form-row">
                                <x-form.input name="ingredients[{{ $i }}][food_id]" type="number" :label="__('Food id')" min="1" />
                                <x-form.input name="ingredients[{{ $i }}][grams]" type="number" :label="__('Grams')" step="0.01" min="0" />
                            </div>
                        @endfor
                    </fieldset>
                @endif
                <x-form.checkbox name="is_active" unchecked="0" :checked="$food?->is_active ?? true" :label="__('Active (searchable by users)')" />
                <div class="form-actions">
                    <button type="submit" class="btn-gold">{{ $food ? __('Save changes') : __('Create food') }}</button>
                </div>
            </form>
        </div>
    </x-card>
@endsection
