@extends('layouts.dashboard')

@section('title', __('Exercise Library'))

@section('content')
    <x-card :title="__('Exercise library')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.exercises')" class="gap-compact">
                <input aria-label="{{ __('Search name...') }}" class="field" type="text" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="80" placeholder="{{ __('Search name...') }}">
                <select aria-label="{{ __('Muscle group') }}" class="field" name="muscle_group">
                    <option value="">{{ __('All muscle groups') }}</option>
                    @foreach ($muscleGroups as $group)
                        <option value="{{ $group }}" {{ ($filters['muscle_group'] ?? '') === $group ? 'selected' : '' }}>{{ Label::muscle($group) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Category') }}" class="field" name="category">
                    <option value="">{{ __('All categories') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->slug }}" {{ ($filters['category'] ?? '') === $category->slug ? 'selected' : '' }}>{{ $category->name }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Visibility') }}" class="field" name="visibility">
                    <option value="">{{ __('Public and unpublished') }}</option>
                    <option value="public" {{ ($filters['visibility'] ?? '') === 'public' ? 'selected' : '' }}>{{ __('Public') }}</option>
                    <option value="unpublished" {{ ($filters['visibility'] ?? '') === 'unpublished' ? 'selected' : '' }}>{{ __('Unpublished') }}</option>
                </select>
                <select aria-label="{{ __('Content status') }}" class="field" name="content_status">
                    <option value="">{{ __('Any content status') }}</option>
                    @foreach ($contentStatuses as $status)
                        <option value="{{ $status }}" {{ ($filters['content_status'] ?? '') === $status ? 'selected' : '' }}>{{ Label::of($status) }}</option>
                    @endforeach
                </select>
                <label class="fs-secondary flex gap-compact items-center">
                    <input type="checkbox" name="missing_image" value="1" {{ request()->boolean('missing_image') ? 'checked' : '' }}>
                    {{ __('Missing image') }}
                </label>
                <button type="submit" class="btn-outline">{{ __('Filter') }}</button>
                <a href="{{ route('admin.exercises.create') }}" class="btn-gold btn-compact">{{ __('New exercise') }}</a>
                <a href="{{ route('admin.exercise-requests') }}" class="btn-outline btn-compact">{{ __('Request queue') }}</a>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>{{ __('Name') }}</th><th>{{ __('Muscle group') }}</th><th>{{ __('Categories') }}</th><th>{{ __('Equipment') }}</th><th>{{ __('Status') }}</th><th>{{ __('Content') }}</th><th>{{ __('Image') }}</th><th>{{ __('Action') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($exercises as $exercise)
                    <tr>
                        <td><strong>{{ $exercise->name }}</strong></td>
                        <td><span class="badge badge-gold">{{ Label::muscle($exercise->muscle_group) }}</span></td>
                        <td>{{ $exercise->categories->pluck('name')->implode(', ') ?: '-' }}</td>
                        <td>{{ $exercise->equipment ? Label::of($exercise->equipment) : '-' }}</td>
                        <td><span class="badge {{ $exercise->is_public ? 'badge-active' : 'badge-inactive' }}">{{ $exercise->is_public ? __('Public') : __('Unpublished') }}</span></td>
                        <td><span class="badge {{ $exercise->content_status?->value === 'reviewed' ? 'badge-active' : 'badge-gold' }}">{{ Label::of($exercise->content_status?->value ?? 'draft') }}</span></td>
                        <td>{{ $exercise->image_path ? __('Yes') : __('Missing') }}</td>
                        <td><a href="{{ route('admin.exercises.edit', $exercise->id) }}" class="btn-outline btn-xs">{{ __('Edit') }}</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">{{ __('No exercises found.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$exercises" />
    </x-card>
@endsection
