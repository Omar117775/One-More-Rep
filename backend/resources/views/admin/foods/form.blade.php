@extends('layouts.dashboard')

@section('title', $food ? 'Edit Food' : 'New Food')

@section('content')
    @php
        $isRecipe = $food ? $food->kind->value === 'recipe' : old('kind') === 'recipe';
        $v = fn (string $key, $default = null) => old($key, $food?->{$key} ?? $default);
    @endphp

    <x-card>
        <div class="table-header">
            <div class="table-title">{{ $food ? 'Edit '.$food->name_en : 'New food' }}</div>
            <a href="{{ $food ? route('admin.foods.show', $food->id) : route('admin.foods') }}" class="btn-outline btn-compact">Back</a>
        </div>
        <div class="p-lg">
            <x-form-errors />
            <p class="fs-secondary text-muted">Values are per 100 g. Every food needs a source and a source note (label or dataset citation). Nothing here is estimated by AI.</p>
            <form class="flex flex-col gap-sm maxw-lg" action="{{ $food ? route('admin.foods.update', $food->id) : route('admin.foods.store') }}" method="POST">
                @csrf
                @if ($food)
                    @method('PUT')
                @endif
                <input aria-label="Name (English)" class="field" type="text" name="name_en" value="{{ $v('name_en') }}" required minlength="2" maxlength="200" placeholder="Name (English)">
                <input aria-label="Name (Arabic, optional)" class="field" type="text" name="name_ar" value="{{ $v('name_ar') }}" maxlength="200" placeholder="Name (Arabic, optional)" dir="auto">
                @if ($food)
                    <p class="fs-secondary">Kind: <strong>{{ ucfirst($food->kind->value) }}</strong> (fixed)</p>
                @else
                    <select aria-label="Kind" class="field" name="kind" required>
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind }}" {{ old('kind', 'ingredient') === $kind ? 'selected' : '' }}>{{ ucfirst($kind) }}</option>
                        @endforeach
                    </select>
                @endif
                <input aria-label="Category" class="field" type="text" name="category" value="{{ $v('category') }}" required minlength="2" maxlength="80" placeholder="Category">
                <input aria-label="Brand (optional)" class="field" type="text" name="brand" value="{{ $v('brand') }}" maxlength="120" placeholder="Brand (optional)">
                <input aria-label="Barcode (8 to 14 digits, optional)" class="field" type="text" name="barcode" value="{{ $v('barcode') }}" inputmode="numeric" pattern="[0-9]{8,14}" placeholder="Barcode (8 to 14 digits, optional)">

                @if ($isRecipe)
                    <p class="fs-secondary text-muted">Recipe values are computed from the ingredients and cannot be typed.</p>
                @else
                    <div class="flex flex-wrap gap-sm">
                        @foreach (['kcal' => 'kcal', 'protein_g' => 'Protein g', 'carbs_g' => 'Carbs g', 'fat_g' => 'Fat g', 'fiber_g' => 'Fiber g (optional)', 'sodium_mg' => 'Sodium mg (optional)'] as $field => $label)
                            <input class="field w-md" type="number" step="0.01" min="0" name="{{ $field }}" value="{{ $v($field) }}" placeholder="{{ $label }}" {{ in_array($field, ['fiber_g', 'sodium_mg'], true) ? '' : 'required' }}>
                        @endforeach
                    </div>
                    @php($qualityValue = old('data_quality', $food?->data_quality?->value ?? 'measured'))
                    <select aria-label="Data quality" class="field" name="data_quality" required>
                        @foreach ($food?->data_quality?->value === 'calculated' ? ['measured', 'estimate', 'calculated'] : ['measured', 'estimate'] as $quality)
                            <option value="{{ $quality }}" {{ $qualityValue === $quality ? 'selected' : '' }}>{{ ucfirst($quality) }}</option>
                        @endforeach
                    </select>
                    @php($sourceValue = old('source', $food?->source?->value ?? 'admin'))
                    <select aria-label="Source" class="field" name="source" required>
                        @foreach (['admin' => 'Admin entry (label / citation)', 'owner_dataset' => 'Owner dataset', 'usda_fdc' => 'USDA FoodData Central'] as $value => $label)
                            <option value="{{ $value }}" {{ $sourceValue === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    <input aria-label="Source reference (FDC id, required for USDA)" class="field" type="text" name="source_ref" value="{{ $v('source_ref') }}" maxlength="64" placeholder="Source reference (FDC id, required for USDA)">
                @endif
                <input aria-label="Source license (optional)" class="field" type="text" name="source_license" value="{{ $v('source_license') }}" maxlength="120" placeholder="Source license (optional)">
                <textarea aria-label="Source note: where these numbers come from" class="field" name="source_note" rows="2" maxlength="500" {{ $isRecipe ? '' : 'required' }} placeholder="Source note: where these numbers come from">{{ $v('source_note') }}</textarea>

                @if (! $food && ! $isRecipe)
                    <p class="fs-secondary text-muted">To create a recipe choose kind Recipe, then add its ingredients below.</p>
                @endif
                @if (! $food)
                    <fieldset class="flex flex-col gap-sm">
                        <legend class="fs-label text-muted">Recipe ingredients (recipe kind only: food id and grams)</legend>
                        @for ($i = 0; $i < 5; $i++)
                            <div class="flex gap-sm">
                                <input aria-label="Food id" class="field w-md" type="number" min="1" name="ingredients[{{ $i }}][food_id]" value="{{ old("ingredients.$i.food_id") }}" placeholder="Food id">
                                <input aria-label="Grams" class="field w-md" type="number" step="0.01" min="0" name="ingredients[{{ $i }}][grams]" value="{{ old("ingredients.$i.grams") }}" placeholder="Grams">
                            </div>
                        @endfor
                    </fieldset>
                @endif

                <input type="hidden" name="is_active" value="0">
                <label class="fs-secondary flex gap-compact items-center">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $food?->is_active ?? true) ? 'checked' : '' }}>
                    Active (searchable by users)
                </label>
                <button type="submit" class="btn-gold">{{ $food ? 'Save changes' : 'Create food' }}</button>
            </form>
        </div>
    </x-card>
@endsection
