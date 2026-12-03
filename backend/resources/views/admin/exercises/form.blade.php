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
        $mistakesAr = old('common_mistakes_ar', $exercise?->common_mistakes_ar ?? []);
        $mistakesAr = is_array($mistakesAr) ? implode(PHP_EOL, $mistakesAr) : $mistakesAr;
        $safetyAr = old('safety_notes_ar', $exercise?->safety_notes_ar ?? []);
        $safetyAr = is_array($safetyAr) ? implode(PHP_EOL, $safetyAr) : $safetyAr;
        $isPublic = (bool) old('is_public', $exercise?->is_public ?? true);
    @endphp

    <x-card>
        <div class="table-header">
            <div class="table-title">{{ $exercise ? __('Edit :name', ['name' => $exercise->name]) : __('New library exercise') }}</div>
            <a href="{{ route('admin.exercises') }}" class="btn-outline btn-compact">{{ __('Back to library') }}</a>
        </div>
        <div class="p-lg">
            <x-form-errors />
            <form class="form-stack maxw-lg" action="{{ $exercise ? route('admin.exercises.update', $exercise->id) : route('admin.exercises.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                @if ($exercise)
                    @method('PUT')
                @endif
                @php($labelled = fn (array $values) => collect($values)->mapWithKeys(fn ($v) => [$v => Label::of($v)])->all())
                @php($muscleLabelled = fn (array $values) => collect($values)->mapWithKeys(fn ($v) => [$v => Label::muscle($v)])->all())
                <x-form.input name="name" :label="__('Exercise name')" :value="$exercise?->name" required minlength="2" maxlength="120" />
                <div class="form-row">
                    <x-form.select name="muscle_group" :label="__('Muscle group')" :options="$muscleLabelled($muscleGroups)" :selected="$selectedMuscle" :old="false" required />
                    <x-form.select name="metric_type" :label="__('Metric type')" :options="$labelled($metricTypes)" :selected="$selectedMetric" :old="false" required />
                </div>
                <div class="form-row">
                    <x-form.select name="equipment" :label="__('Equipment')" :placeholder="__('No equipment specified')" :options="$labelled($equipment)" :selected="$selectedEquipment" :old="false" />
                    <x-form.select name="difficulty" :label="__('Difficulty')" :placeholder="__('Difficulty not set')" :options="$labelled($difficulties)" :selected="$selectedDifficulty" :old="false" />
                </div>
                <x-form.textarea name="instructions" :label="__('Instructions')" :value="$exercise?->instructions" rows="4" maxlength="5000" />
                <x-form.textarea name="description" :label="__('Description')" :value="$exercise?->description" rows="3" maxlength="5000" />
                <x-form.checkbox-group name="primary_muscles" :legend="__('Primary muscles')" :options="$labelled($muscles)" :selected="$selectedPrimary" empty />
                <x-form.checkbox-group name="secondary_muscles" :legend="__('Secondary muscles')" :options="$labelled($muscles)" :selected="$selectedSecondary" empty />
                <x-form.textarea name="common_mistakes" :label="__('Common mistakes (one per line)')" :value="$mistakes" :old="false" rows="4" />
                <x-form.textarea name="safety_notes" :label="__('Safety notes (one per line)')" :value="$safety" :old="false" rows="4" />
                <fieldset class="form-stack" dir="rtl" lang="ar">
                    <legend>{{ __('Arabic content') }}</legend>
                    <x-form.input name="name_ar" :label="__('Arabic name')" :value="$exercise?->name_ar" minlength="2" maxlength="200" />
                    <x-form.textarea name="instructions_ar" :label="__('Arabic instructions')" :value="$exercise?->instructions_ar" rows="4" maxlength="5000" />
                    <x-form.textarea name="description_ar" :label="__('Arabic description')" :value="$exercise?->description_ar" rows="3" maxlength="5000" />
                    <x-form.textarea name="common_mistakes_ar" :label="__('Arabic common mistakes (one per line)')" :value="$mistakesAr" :old="false" rows="3" />
                    <x-form.textarea name="safety_notes_ar" :label="__('Arabic safety notes (one per line)')" :value="$safetyAr" :old="false" rows="3" />
                    <x-form.help>{{ __('Arabic text has its own review status. Editing it returns it to Draft.') }}</x-form.help>
                </fieldset>
                <x-form.input name="video_url" type="url" :label="__('Video URL (https only)')" :value="$exercise?->video_url" maxlength="255" />
                @if ($exercise?->image_path)
                    <img class="exercise-thumb" src="{{ $exercise->imageUrl() }}" alt="{{ $exercise->name }}">
                @endif
                @if (\App\Support\Uploads::enabled())
                    <x-form.input name="image" id="exercise-image" type="file" :label="__('Image (JPEG, PNG or WebP, max 2 MB; licensed or commissioned only)')" :old="false" accept="image/jpeg,image/png,image/webp" />
                @else
                    <p class="fs-secondary text-muted" role="status">{{ __('Image uploads are temporarily disabled on this server.') }}</p>
                @endif
                <x-form.input name="image_credit" :label="__('Image credit / licence')" :value="$exercise?->image_credit" maxlength="255" />
                @if ($exercise)
                    <x-form.checkbox name="is_public" unchecked="0" :checked="$isPublic" :label="__('Published (visible to coaches and trainees)')"
                        :help="__('Exercises used in programs or sessions cannot be deleted. Unpublish to retire one.')" />
                @else
                    <x-form.help>{{ __('New exercises are published immediately.') }}</x-form.help>
                @endif
                <div class="form-actions">
                    <button type="submit" class="btn-gold btn-compact">{{ $exercise ? __('Save changes') : __('Create exercise') }}</button>
                </div>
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
                    <p class="fs-secondary">
                        {{ __('Arabic content status:') }}
                        <span class="badge {{ $exercise->content_ar_status === 'reviewed' ? 'badge-active' : 'badge-gold' }}">{{ $exercise->content_ar_status ? Label::of($exercise->content_ar_status) : __('None') }}</span>
                    </p>
                    @if ($exercise->content_ar_status === 'draft')
                        <form action="{{ route('admin.exercises.review-arabic', $exercise->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn-outline btn-compact">{{ __('Mark Arabic content as reviewed') }}</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </x-card>
@endsection
