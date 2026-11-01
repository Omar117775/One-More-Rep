@extends('layouts.dashboard')

@section('title', $exercise ? 'Edit Exercise' : 'New Exercise')

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
        $selectedMuscle = old('muscle_group', $exercise?->muscle_group);
        $selectedMetric = old('metric_type', $exercise?->metric_type?->value ?? 'weight_reps');
        $selectedEquipment = old('equipment', $exercise?->equipment);
        $isPublic = (bool) old('is_public', $exercise?->is_public ?? true);
    @endphp

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">{{ $exercise ? 'Edit '.$exercise->name : 'New library exercise' }}</div>
            <a href="{{ route('admin.exercises') }}" class="btn-outline" style="padding: 8px 14px;">Back to library</a>
        </div>
        <div style="padding: 24px;">
            @if ($errors->any())
                <div class="alert alert-error">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            <form action="{{ $exercise ? route('admin.exercises.update', $exercise->id) : route('admin.exercises.store') }}" method="POST" style="display: flex; flex-direction: column; gap: 12px; max-width: 420px;">
                @csrf
                @if ($exercise)
                    @method('PUT')
                @endif
                <input type="text" name="name" value="{{ old('name', $exercise?->name) }}" required minlength="2" maxlength="120" placeholder="Exercise name" style="{{ $fieldStyle }}">
                <select name="muscle_group" required style="{{ $fieldStyle }}">
                    @foreach ($muscleGroups as $group)
                        <option value="{{ $group }}" {{ $selectedMuscle === $group ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $group)) }}</option>
                    @endforeach
                </select>
                <select name="equipment" style="{{ $fieldStyle }}">
                    <option value="">No equipment specified</option>
                    @foreach ($equipment as $item)
                        <option value="{{ $item }}" {{ $selectedEquipment === $item ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $item)) }}</option>
                    @endforeach
                </select>
                <select name="metric_type" required style="{{ $fieldStyle }}">
                    @foreach ($metricTypes as $type)
                        <option value="{{ $type }}" {{ $selectedMetric === $type ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                    @endforeach
                </select>
                <textarea name="instructions" rows="4" maxlength="5000" placeholder="Instructions" style="{{ $fieldStyle }}">{{ old('instructions', $exercise?->instructions) }}</textarea>
                @if ($exercise)
                    <input type="hidden" name="is_public" value="0">
                    <label style="font-size: 13px; display: flex; gap: 8px; align-items: center;">
                        <input type="checkbox" name="is_public" value="1" {{ $isPublic ? 'checked' : '' }}>
                        Published (visible to coaches and trainees)
                    </label>
                    <p style="color: var(--neutral-gray); font-size: 12.5px;">Exercises used in programs or sessions cannot be deleted. Unpublish to retire one.</p>
                @else
                    <p style="color: var(--neutral-gray); font-size: 12.5px;">New exercises are published immediately.</p>
                @endif
                <button type="submit" class="btn-gold" style="padding: 8px 14px;">{{ $exercise ? 'Save changes' : 'Create exercise' }}</button>
            </form>
        </div>
    </div>
@endsection
