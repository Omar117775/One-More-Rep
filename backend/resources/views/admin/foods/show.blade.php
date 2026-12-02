@extends('layouts.dashboard')

@section('title', $food->name_en)

@section('content')
    <x-form-errors />

    <x-card>
        <div class="table-header">
            <div class="table-title">{{ $food->name_en }} @if ($food->name_ar)<span class="text-muted" dir="auto">{{ $food->name_ar }}</span>@endif</div>
            <div class="flex gap-compact">
                <a href="{{ route('admin.foods') }}" class="btn-outline btn-compact">{{ __('Back') }}</a>
                <a href="{{ route('admin.foods.edit', $food->id) }}" class="btn-outline btn-compact">{{ __('Edit') }}</a>
                <form action="{{ route('admin.foods.review', $food->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-gold btn-compact">{{ $food->reviewed_at ? __('Re-review') : __('Mark reviewed') }}</button>
                </form>
                <form action="{{ route('admin.foods.destroy', $food->id) }}" method="POST" data-confirm="{{ __('Delete this food? Log entries keep their snapshots.') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-outline btn-compact">{{ __('Delete') }}</button>
                </form>
            </div>
        </div>
        <div class="p-lg">
            <p>
                <span class="badge badge-gold">{{ Label::of($food->kind->value) }}</span>
                <span class="badge badge-gold">{{ Label::of($food->data_quality->value) }}</span>
                <span class="badge {{ $food->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $food->is_active ? __('Active') : __('Inactive') }}</span>
                <span class="badge {{ $food->reviewed_at ? 'badge-active' : 'badge-gold' }}">{{ $food->reviewed_at ? __('Reviewed :date', ['date' => $food->reviewed_at->toDateString()]) : __('Unreviewed') }}</span>
            </p>
            <x-table>
                <thead><tr><th>{{ __('kcal') }}</th><th>{{ __('Protein g') }}</th><th>{{ __('Carbs g') }}</th><th>{{ __('Fat g') }}</th><th>{{ __('Fiber g') }}</th><th>{{ __('Sodium mg') }}</th></tr></thead>
                <tbody>
                    <tr>
                        <td>{{ $food->kcal }}</td><td>{{ $food->protein_g }}</td><td>{{ $food->carbs_g }}</td><td>{{ $food->fat_g }}</td>
                        <td>{{ $food->fiber_g ?? 'unknown' }}</td><td>{{ $food->sodium_mg ?? 'unknown' }}</td>
                    </tr>
                </tbody>
            </x-table>
            <p class="fs-secondary text-muted">{{ __('Per 100 g. Source: :source. :source_note', ['source' => Label::lower($food->source->value).($food->source_ref ? ' #'.$food->source_ref : '').($food->source_license ? ' ('.$food->source_license.')' : ''), 'source_note' => $food->source_note]) }}</p>
        </div>
    </x-card>

    @if ($food->kind->value === 'recipe')
        <x-card :title="__('Recipe ingredients (values computed by the Nutrition Engine)')">
            <div class="p-lg">
                <form class="flex flex-col gap-sm" action="{{ route('admin.foods.ingredients.update', $food->id) }}" method="POST">
                    @csrf
                    @method('PUT')
                    @php($rows = $food->ingredients->values())
                    @for ($i = 0; $i < max(5, $rows->count() + 2); $i++)
                        <div class="flex gap-sm">
                            <input aria-label="{{ __('Food id') }}" class="field w-md" type="number" min="1" name="ingredients[{{ $i }}][food_id]" value="{{ $rows[$i]->ingredient_id ?? '' }}" placeholder="{{ __('Food id') }}">
                            <input aria-label="{{ __('Grams') }}" class="field w-md" type="number" step="0.01" min="0" name="ingredients[{{ $i }}][grams]" value="{{ $rows[$i]->grams ?? '' }}" placeholder="{{ __('Grams') }}">
                            <span class="fs-secondary text-muted">{{ isset($rows[$i]) ? $rows[$i]->ingredient?->name_en : '' }}</span>
                        </div>
                    @endfor
                    <button type="submit" class="btn-gold btn-compact">{{ __('Save and recompute') }}</button>
                </form>
            </div>
        </x-card>
    @endif

    <x-card :title="__('Portions (only when sourced)')">
        <x-table>
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Grams') }}</th><th>{{ __('Default') }}</th><th>{{ __('Source') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($food->portions as $portion)
                    <tr>
                        <td>{{ $portion->name_en }}</td><td>{{ $portion->grams }}</td><td>{{ $portion->is_default ? __('Yes') : '' }}</td>
                        <td>{{ $portion->source }} {{ $portion->source_ref }} {{ $portion->source_note }}</td>
                        <td>
                            <form action="{{ route('admin.foods.portions.destroy', [$food->id, $portion->id]) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-outline btn-xs">{{ __('Remove') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No portions.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <div class="p-lg">
            <form class="flex flex-wrap gap-sm" action="{{ route('admin.foods.portions.store', $food->id) }}" method="POST">
                @csrf
                <input aria-label="{{ __('Name, e.g. 1 slice') }}" class="field" type="text" name="name_en" required maxlength="120" placeholder="{{ __('Name, e.g. 1 slice') }}">
                <input aria-label="{{ __('Arabic name') }}" class="field" type="text" name="name_ar" maxlength="120" placeholder="{{ __('Arabic name') }}" dir="auto">
                <input aria-label="{{ __('Grams') }}" class="field w-md" type="number" step="0.01" min="0.01" name="grams" required placeholder="{{ __('Grams') }}">
                <select aria-label="{{ __('Source') }}" class="field" name="source" required>
                    <option value="admin">{{ __('Admin entry') }}</option>
                    <option value="owner_dataset">{{ __('Owner dataset') }}</option>
                    <option value="usda_fdc">{{ __('USDA FoodData Central') }}</option>
                </select>
                <input aria-label="{{ __('Source note (required)') }}" class="field" type="text" name="source_note" required minlength="3" maxlength="500" placeholder="{{ __('Source note (required)') }}">
                <input type="hidden" name="is_default" value="0">
                <label class="fs-secondary flex gap-compact items-center"><input type="checkbox" name="is_default" value="1"> {{ __('Default') }}</label>
                <button type="submit" class="btn-gold btn-compact">{{ __('Add portion') }}</button>
            </form>
        </div>
    </x-card>

    <x-card :title="__('Aliases (search names)')">
        <x-table>
            <thead><tr><th>{{ __('Alias') }}</th><th>{{ __('Locale') }}</th><th>{{ __('Status') }}</th><th>{{ __('Source') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($food->aliases as $alias)
                    <tr>
                        <td dir="auto">{{ $alias->alias }}</td><td>{{ \App\Support\Localization\Label::locale($alias->locale->value) }}</td>
                        <td><span class="badge {{ match ($alias->status->value) { 'approved' => 'badge-active', 'rejected' => 'badge-danger', default => 'badge-gold' } }}">{{ Label::of($alias->status->value) }}</span></td>
                        <td class="fs-secondary"><span title="{{ $alias->source->value }}">{{ \App\Support\Localization\Label::of($alias->source) }}</span>@if ($alias->source_note) <span class="text-muted" dir="auto">{{ $alias->source_note }}</span>@endif</td>
                        <td>
                            @if ($alias->status->value !== 'approved')
                                <form action="{{ route('admin.foods.aliases.approve', [$food->id, $alias->id]) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn-gold btn-xs">{{ __('Approve') }}</button>
                                </form>
                            @endif
                            @if ($alias->status->value !== 'rejected')
                                <form action="{{ route('admin.foods.aliases.destroy', [$food->id, $alias->id]) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-outline btn-xs">{{ $alias->source->value === 'curated_list' ? __('Reject') : __('Remove') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="5">{{ __('No aliases.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <div class="p-lg">
            <form class="flex flex-wrap gap-sm" action="{{ route('admin.foods.aliases.store', $food->id) }}" method="POST">
                @csrf
                <input aria-label="{{ __('Alias') }}" class="field" type="text" name="alias" required maxlength="200" placeholder="{{ __('Alias') }}" dir="auto">
                <select aria-label="{{ __('Locale') }}" class="field" name="locale" required>
                    @foreach ($locales as $locale)
                        <option value="{{ $locale }}">{{ \App\Support\Localization\Label::locale($locale) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-gold btn-compact">{{ __('Add alias') }}</button>
            </form>
        </div>
    </x-card>
@endsection
