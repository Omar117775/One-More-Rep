@extends('layouts.dashboard')

@section('title', $exercise ? __('Edit Exercise') : __('New Exercise'))

@section('content')
    @php
        $selectedMuscle = old('muscle_group', $exercise?->muscle_group);
        $selectedMetric = old('metric_type', $exercise?->metric_type?->value ?? 'weight_reps');
        $selectedEquipment = old('equipment', $exercise?->equipment);
        $selectedDifficulty = old('difficulty', $exercise?->difficulty?->value);
        $selectedPrimary = (array) old('primary_muscles', $exercise?->primary_muscles ?? []);
        $selectedSecondary = (array) old('secondary_muscles', $exercise?->secondary_muscles ?? []);
        $mistakes = old('common_mistakes', $exercise?->common_mistakes ?? []);
        $mistakes = is_array($mistakes) ? implode(PHP_EOL, $mistakes) : $mistakes;
        $safety = old('safety_notes', $exercise?->safety_notes ?? []);
        $safety = is_array($safety) ? implode(PHP_EOL, $safety) : $safety;
        $isPublic = (bool) old('is_public', $exercise?->is_public ?? true);
    @endphp

    <x-card>
        <div class="table-header">
            <div class="table-title">{{ $exercise ? __('Edit :name', ['name' => $exercise->name]) : __('New library exercise') }}</div>
            <a href="{{ route('admin.exercises') }}" class="btn-outline btn-compact">{{ __('Back to library') }}</a>
        </div>
        <div class="p-lg">
            <x-form-errors />
            <form class="flex flex-col gap-sm maxw-lg" action="{{ $exercise ? route('admin.exercises.update', $exercise->id) : route('admin.exercises.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                @if ($exercise)
                    @method('PUT')
                @endif
                <input aria-label="{{ __('Exercise name') }}" class="field" type="text" name="name" value="{{ old('name', $exercise?->name) }}" required minlength="2" maxlength="120" placeholder="{{ __('Exercise name') }}">
                <select aria-label="{{ __('Muscle group') }}" class="field" name="muscle_group" required>
                    @foreach ($muscleGroups as $group)
                        <option value="{{ $group }}" {{ $selectedMuscle === $group ? 'selected' : '' }}>{{ Label::of($group) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Equipment') }}" class="field" name="equipment">
                    <option value="">{{ __('No equipment specified') }}</option>
                    @foreach ($equipment as $item)
                        <option value="{{ $item }}" {{ $selectedEquipment === $item ? 'selected' : '' }}>{{ Label::of($item) }}</option>
                    @endforeach
                </select>
                <select aria-label="{{ __('Metric type') }}" class="field" name="metric_type" required>
                    @foreach ($metricTypes as $type)
                        <option value="{{ $type }}" {{ $selectedMetric === $type ? 'selected' : '' }}>{{ Label::of($type) }}</option>
                    @endforeach
                </select>
                <textarea aria-label="{{ __('Instructions') }}" class="field" name="instructions" rows="4" maxlength="5000" placeholder="{{ __('Instructions') }}">{{ old('instructions', $exercise?->instructions) }}</textarea>
                <textarea aria-label="{{ __('Description') }}" class="field" name="description" rows="3" maxlength="5000" placeholder="{{ __('Description') }}">{{ old('description', $exercise?->description) }}</textarea>
                <select aria-label="{{ __('Difficulty') }}" class="field" name="difficulty">
                    <option value="">{{ __('Difficulty not set') }}</option>
                    @foreach ($difficulties as $level)
                        <option value="{{ $level }}" {{ $selectedDifficulty === $level ? 'selected' : '' }}>{{ Label::of($level) }}</option>
                    @endforeach
                </select>
                <fieldset class="flex flex-wrap gap-sm">
                    <legend class="fs-label text-muted">{{ __('Primary muscles') }}</legend>
                    <input type="hidden" name="primary_muscles[]" value="">
                    @foreach ($muscles as $muscle)
                        <label class="fs-secondary flex gap-compact items-center">
                            <input type="checkbox" name="primary_muscles[]" value="{{ $muscle }}" {{ in_array($muscle, $selectedPrimary, true) ? 'checked' : '' }}>
                            {{ Label::of($muscle) }}
                        </label>
                    @endforeach
                </fieldset>
                <fieldset class="flex flex-wrap gap-sm">
                    <legend class="fs-label text-muted">{{ __('Secondary muscles') }}</legend>
                    <input type="hidden" name="secondary_muscles[]" value="">
                    @foreach ($muscles as $muscle)
                        <label class="fs-secondary flex gap-compact items-center">
                            <input type="checkbox" name="secondary_muscles[]" value="{{ $muscle }}" {{ in_array($muscle, $selectedSecondary, true) ? 'checked' : '' }}>
                            {{ Label::of($muscle) }}
                        </label>
                    @endforeach
                </fieldset>
                <textarea aria-label="{{ __('Common mistakes (one per line)') }}" class="field" name="common_mistakes" rows="4" placeholder="{{ __('Common mistakes (one per line)') }}">{{ $mistakes }}</textarea>
                <textarea aria-label="{{ __('Safety notes (one per line)') }}" class="field" name="safety_notes" rows="4" placeholder="{{ __('Safety notes (one per line)') }}">{{ $safety }}</textarea>
                <input aria-label="{{ __('Video URL (https only)') }}" class="field" type="url" name="video_url" value="{{ old('video_url', $exercise?->video_url) }}" maxlength="255" placeholder="{{ __('Video URL (https only)') }}">
                @if ($exercise?->image_path)
                    <img class="exercise-thumb" src="{{ $exercise->imageUrl() }}" alt="{{ $exercise->name }}">
                @endif
                @if (\App\Support\Uploads::enabled())
                    <label class="fs-label text-muted" for="exercise-image">{{ __('Image (JPEG, PNG or WebP, max 2 MB; licensed or commissioned only)') }}</label>
                    <input class="field" id="exercise-image" type="file" name="image" accept="image/jpeg,image/png,image/webp">
                @else
                    <p class="fs-secondary text-muted" role="status">{{ __('Image uploads are temporarily disabled on this server.') }}</p>
                @endif
                <input aria-label="{{ __('Image credit / licence') }}" class="field" type="text" name="image_credit" value="{{ old('image_credit', $exercise?->image_credit) }}" maxlength="255" placeholder="{{ __('Image credit / licence') }}">
                @if ($exercise)
                    <input type="hidden" name="is_public" value="0">
                    <label class="fs-secondary flex gap-compact items-center">
                        <input type="checkbox" name="is_public" value="1" {{ $isPublic ? 'checked' : '' }}>
                        {{ __('Published (visible to coaches and trainees)') }}
                    </label>
                    <p class="text-muted fs-label">{{ __('Exercises used in programs or sessions cannot be deleted. Unpublish to retire one.') }}</p>
                @else
                    <p class="text-muted fs-label">{{ __('New exercises are published immediately.') }}</p>
                @endif
                <button type="submit" class="btn-gold btn-compact">{{ $exercise ? __('Save changes') : __('Create exercise') }}</button>
            </form>
            @if ($exercise)
                <div class="flex flex-col gap-sm maxw-lg">
                    <p class="fs-secondary">
                        {{ __('Content status:') }}
                        <span class="badge {{ $exercise->content_status?->value === 'reviewed' ? 'badge-active' : 'badge-gold' }}">{{ Label::of($exercise->content_status?->value ?? 'draft') }}</span>
                        @if ($exercise->content_reviewed_at)
                            {{ __('reviewed by :name on :content_reviewed_at', ['name' => $exercise->contentReviewer?->name ?? __('an admin'), 'content_reviewed_at' => $exercise->content_reviewed_at->format('Y-m-d H:i')]) }}
                        @endif
                    </p>
                    <form action="{{ route('admin.exercises.review', $exercise->id) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn-outline btn-compact">{{ __('Mark content as reviewed') }}</button>
                    </form>
                    <p class="text-muted fs-label">{{ __('Imported or AI-drafted text stays Draft until an admin reviews it.') }}</p>
                </div>
            @endif
        </div>
    </x-card>
@endsection
