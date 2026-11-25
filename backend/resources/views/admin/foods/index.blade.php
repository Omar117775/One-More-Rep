@extends('layouts.dashboard')

@section('title', __('Food Database'))

@section('content')
    <x-card :title="__('Food database')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.foods')" class="gap-compact">
                <input aria-label="{{ __('Search name or alias...') }}" class="field" type="text" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="{{ __('Search name or alias...') }}">
                <select aria-label="{{ __('Kind') }}" class="field" name="kind">
                    <option value="">{{ __('All kinds') }}</option>
                    @foreach ($kinds as $kind)
                        <option value="{{ $kind }}" {{ ($filters['kind'] ?? '') === $kind ? 'selected' : '' }}>{{ Label::of($kind) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Review') }}" class="field" name="review">
                    <option value="">{{ __('Reviewed and unreviewed') }}</option>
                    <option value="reviewed" {{ ($filters['review'] ?? '') === 'reviewed' ? 'selected' : '' }}>{{ __('Reviewed') }}</option>
                    <option value="unreviewed" {{ ($filters['review'] ?? '') === 'unreviewed' ? 'selected' : '' }}>{{ __('Unreviewed') }}</option>
                </select>
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
                <a href="{{ route('admin.foods.create') }}" class="btn-gold btn-compact">{{ __('New food') }}</a>
            </x-filter-bar>
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>{{ __('Name') }}</th><th>{{ __('Kind') }}</th><th>{{ __('kcal / 100 g') }}</th><th>{{ __('P / C / F') }}</th><th>{{ __('Quality') }}</th><th>{{ __('Source') }}</th><th>{{ __('Status') }}</th><th>{{ __('Action') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($foods as $food)
                    <tr>
                        <td><strong>{{ $food->name_en }}</strong>@if ($food->name_ar) <span class="text-muted">{{ $food->name_ar }}</span>@endif</td>
                        <td>{{ Label::of($food->kind->value) }}</td>
                        <td>{{ $food->kcal }}</td>
                        <td>{{ $food->protein_g }} / {{ $food->carbs_g }} / {{ $food->fat_g }}</td>
                        <td><span class="badge badge-gold">{{ Label::of($food->data_quality->value) }}</span></td>
                        <td>{{ Label::lower($food->source->value) }}{{ $food->source_ref ? ' #'.$food->source_ref : '' }}</td>
                        <td>
                            <span class="badge {{ $food->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $food->is_active ? __('Active') : __('Inactive') }}</span>
                            <span class="badge {{ $food->reviewed_at ? 'badge-active' : 'badge-gold' }}">{{ $food->reviewed_at ? __('Reviewed') : __('Unreviewed') }}</span>
                        </td>
                        <td><a href="{{ route('admin.foods.show', $food->id) }}" class="btn-outline btn-xs">{{ __('Open') }}</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">{!! __('No foods found. Import the USDA dataset with :command or add one.', ['command' => '<code>php artisan foods:import-usda</code>']) !!}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$foods" />
    </x-card>
@endsection
