@extends('layouts.dashboard')

@section('title', 'Exercise Library')

@section('content')
    <x-card title="Exercise library">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.exercises')" class="gap-compact">
                <input aria-label="Search name..." class="field" type="text" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="80" placeholder="Search name...">
                <select aria-label="Muscle group" class="field" name="muscle_group">
                    <option value="">All muscle groups</option>
                    @foreach ($muscleGroups as $group)
                        <option value="{{ $group }}" {{ ($filters['muscle_group'] ?? '') === $group ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $group)) }}</option>
                    @endforeach
                </select>
                <select aria-label="Category" class="field" name="category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->slug }}" {{ ($filters['category'] ?? '') === $category->slug ? 'selected' : '' }}>{{ $category->name }}</option>
                    @endforeach
                </select>
                <select aria-label="Visibility" class="field" name="visibility">
                    <option value="">Public and unpublished</option>
                    <option value="public" {{ ($filters['visibility'] ?? '') === 'public' ? 'selected' : '' }}>Public</option>
                    <option value="unpublished" {{ ($filters['visibility'] ?? '') === 'unpublished' ? 'selected' : '' }}>Unpublished</option>
                </select>
                <select aria-label="Content status" class="field" name="content_status">
                    <option value="">Any content status</option>
                    @foreach ($contentStatuses as $status)
                        <option value="{{ $status }}" {{ ($filters['content_status'] ?? '') === $status ? 'selected' : '' }}>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
                <label class="fs-secondary flex gap-compact items-center">
                    <input type="checkbox" name="missing_image" value="1" {{ request()->boolean('missing_image') ? 'checked' : '' }}>
                    Missing image
                </label>
                <button type="submit" class="btn-outline">Filter</button>
                <a href="{{ route('admin.exercises.create') }}" class="btn-gold btn-compact">New exercise</a>
                <a href="{{ route('admin.exercise-requests') }}" class="btn-outline btn-compact">Request queue</a>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr><th>Name</th><th>Muscle group</th><th>Categories</th><th>Equipment</th><th>Status</th><th>Content</th><th>Image</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($exercises as $exercise)
                    <tr>
                        <td><strong>{{ $exercise->name }}</strong></td>
                        <td><span class="badge badge-gold">{{ ucfirst(str_replace('_', ' ', $exercise->muscle_group)) }}</span></td>
                        <td>{{ $exercise->categories->pluck('name')->implode(', ') ?: '-' }}</td>
                        <td>{{ $exercise->equipment ? ucfirst(str_replace('_', ' ', $exercise->equipment)) : '-' }}</td>
                        <td><span class="badge {{ $exercise->is_public ? 'badge-active' : 'badge-inactive' }}">{{ $exercise->is_public ? 'Public' : 'Unpublished' }}</span></td>
                        <td><span class="badge {{ $exercise->content_status?->value === 'reviewed' ? 'badge-active' : 'badge-gold' }}">{{ ucfirst($exercise->content_status?->value ?? 'draft') }}</span></td>
                        <td>{{ $exercise->image_path ? 'Yes' : 'Missing' }}</td>
                        <td><a href="{{ route('admin.exercises.edit', $exercise->id) }}" class="btn-outline btn-xs">Edit</a></td>
                    </tr>
                @empty
                    <x-table-empty :cols="8">No exercises found.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$exercises" />
    </x-card>
@endsection
