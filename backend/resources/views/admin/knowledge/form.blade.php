@extends('layouts.dashboard')

@section('title', 'New knowledge source')

@section('content')
    <x-card>
        <div class="table-header">
            <div class="table-title">New knowledge source</div>
            <a href="{{ route('admin.knowledge') }}" class="btn-outline btn-compact">Back</a>
        </div>
        <div class="p-lg">
            <x-form-errors />
            <p class="fs-secondary text-muted">Only add works you have the right to use. State the license and why we may use the work; the source stays a draft until you approve it.</p>
            <form class="flex flex-col gap-sm maxw-lg" action="{{ route('admin.knowledge.store') }}" method="POST">
                @csrf
                <input aria-label="Title" class="field" type="text" name="title" value="{{ old('title') }}" required minlength="2" maxlength="255" placeholder="Title" dir="auto">
                <input aria-label="Publisher" class="field" type="text" name="publisher" value="{{ old('publisher') }}" required minlength="2" maxlength="255" placeholder="Publisher" dir="auto">
                <input aria-label="Authors (optional)" class="field" type="text" name="authors" value="{{ old('authors') }}" maxlength="500" placeholder="Authors (optional)" dir="auto">
                <input aria-label="URL (optional)" class="field" type="url" name="url" value="{{ old('url') }}" maxlength="500" placeholder="URL (optional)">
                <input aria-label="License, e.g. CC BY 4.0 or Public domain (US Government work)" class="field" type="text" name="license" value="{{ old('license') }}" required minlength="2" maxlength="255" placeholder="License, e.g. CC BY 4.0 or Public domain (US Government work)" dir="auto">
                <textarea aria-label="Rights note: why we may use this work (required)" class="field" name="rights_note" required minlength="10" maxlength="1000" rows="3" placeholder="Rights note: why we may use this work (required)" dir="auto">{{ old('rights_note') }}</textarea>
                <select aria-label="Language" class="field" name="language" required>
                    <option value="en" {{ old('language', 'en') === 'en' ? 'selected' : '' }}>English</option>
                    <option value="ar" {{ old('language') === 'ar' ? 'selected' : '' }}>Arabic</option>
                </select>
                <button type="submit" class="btn-gold btn-compact">Create draft</button>
            </form>
        </div>
    </x-card>
@endsection
