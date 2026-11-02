@extends('layouts.dashboard')

@section('title', $exercise ? 'Edit Exercise' : 'New Exercise')

@section('content')
    @php
        $selectedMuscle = old('muscle_group', $exercise?->muscle_group);
        $selectedMetric = old('metric_type', $exercise?->metric_type?->value ?? 'weight_reps');
        $selectedEquipment = old('equipment', $exercise?->equipment);
        $isPublic = (bool) old('is_public', $exercise?->is_public ?? true);
    @endphp

    <x-card>
        <div class="table-header">
            <div class="table-title">{{ $exercise ? 'Edit '.$exercise->name : 'New library exercise' }}</div>
            <a href="{{ route('admin.exercises') }}" class="btn-outline btn-compact">Back to library</a>
        </div>
        <div class="p-lg">
            <x-form-errors />
            <form class="flex flex-col gap-sm maxw-md" action="{{ $exercise ? route('admin.exercises.update', $exercise->id) : route('admin.exercises.store') }}" method="POST">
                @csrf
                @if ($exercise)
                    @method('PUT')
                @endif
                <input class="field" type="text" name="name" value="{{ old('name', $exercise?->name) }}" required minlength="2" maxlength="120" placeholder="Exercise name">
                <select class="field" name="muscle_group" required>
                    @foreach ($muscleGroups as $group)
                        <option value="{{ $group }}" {{ $selectedMuscle === $group ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $group)) }}</option>
                    @endforeach
                </select>
                <select class="field" name="equipment">
                    <option value="">No equipment specified</option>
                    @foreach ($equipment as $item)
                        <option value="{{ $item }}" {{ $selectedEquipment === $item ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $item)) }}</option>
                    @endforeach
                </select>
                <select class="field" name="metric_type" required>
                    @foreach ($metricTypes as $type)
                        <option value="{{ $type }}" {{ $selectedMetric === $type ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                    @endforeach
                </select>
                <textarea class="field" name="instructions" rows="4" maxlength="5000" placeholder="Instructions">{{ old('instructions', $exercise?->instructions) }}</textarea>
                @if ($exercise)
                    <input type="hidden" name="is_public" value="0">
                    <label class="fs-secondary flex gap-compact items-center">
                        <input type="checkbox" name="is_public" value="1" {{ $isPublic ? 'checked' : '' }}>
                        Published (visible to coaches and trainees)
                    </label>
                    <p class="text-muted fs-label">Exercises used in programs or sessions cannot be deleted. Unpublish to retire one.</p>
                @else
                    <p class="text-muted fs-label">New exercises are published immediately.</p>
                @endif
                <button type="submit" class="btn-gold btn-compact">{{ $exercise ? 'Save changes' : 'Create exercise' }}</button>
            </form>
        </div>
    </x-card>
@endsection
