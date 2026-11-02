@extends('layouts.dashboard')

@section('title', 'Exercise Library')

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
    @endphp

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Exercise library</div>
            <form action="{{ route('admin.exercises') }}" method="GET" style="display: flex; gap: 8px; flex-wrap: wrap;">
                <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="80" placeholder="Search name..." style="{{ $fieldStyle }}">
                <select name="muscle_group" style="{{ $fieldStyle }}">
                    <option value="">All muscle groups</option>
                    @foreach ($muscleGroups as $group)
                        <option value="{{ $group }}" {{ ($filters['muscle_group'] ?? '') === $group ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $group)) }}</option>
                    @endforeach
                </select>
                <select name="category" style="{{ $fieldStyle }}">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->slug }}" {{ ($filters['category'] ?? '') === $category->slug ? 'selected' : '' }}>{{ $category->name }}</option>
                    @endforeach
                </select>
                <select name="visibility" style="{{ $fieldStyle }}">
                    <option value="">Public and unpublished</option>
                    <option value="public" {{ ($filters['visibility'] ?? '') === 'public' ? 'selected' : '' }}>Public</option>
                    <option value="unpublished" {{ ($filters['visibility'] ?? '') === 'unpublished' ? 'selected' : '' }}>Unpublished</option>
                </select>
                <button type="submit" class="btn-outline">Filter</button>
                <a href="{{ route('admin.exercises.create') }}" class="btn-gold" style="padding: 8px 14px;">New exercise</a>
                <a href="{{ route('admin.exercise-requests') }}" class="btn-outline" style="padding: 8px 14px;">Request queue</a>
            </form>
        </div>
        <table>
            <thead>
                <tr><th>Name</th><th>Muscle group</th><th>Categories</th><th>Equipment</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($exercises as $exercise)
                    <tr>
                        <td><strong>{{ $exercise->name }}</strong></td>
                        <td><span class="badge badge-gold">{{ ucfirst(str_replace('_', ' ', $exercise->muscle_group)) }}</span></td>
                        <td>{{ $exercise->categories->pluck('name')->implode(', ') ?: '-' }}</td>
                        <td>{{ $exercise->equipment ? ucfirst(str_replace('_', ' ', $exercise->equipment)) : '-' }}</td>
                        <td><span class="badge {{ $exercise->is_public ? 'badge-active' : 'badge-inactive' }}">{{ $exercise->is_public ? 'Public' : 'Unpublished' }}</span></td>
                        <td><a href="{{ route('admin.exercises.edit', $exercise->id) }}" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px;">Edit</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No exercises found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $exercises->links() }}
        </div>
    </div>
@endsection
