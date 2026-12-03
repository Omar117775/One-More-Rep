@extends('layouts.dashboard')

@section('title', __('New knowledge source'))

@section('content')
    <x-card>
        <div class="table-header">
            <div class="table-title">{{ __('New knowledge source') }}</div>
            <a href="{{ route('admin.knowledge') }}" class="btn-outline btn-compact">{{ __('Back') }}</a>
        </div>
        <div class="p-lg">
            <x-form-errors />
            <p class="fs-secondary text-muted">{{ __('Only add works you have the right to use. State the license and why we may use the work; the source stays a draft until you approve it.') }}</p>
            <form class="form-stack maxw-lg" action="{{ route('admin.knowledge.store') }}" method="POST">
                @csrf
                <x-form.input name="title" :label="__('Title')" required minlength="2" maxlength="255" dir="auto" />
                <div class="form-row">
                    <x-form.input name="publisher" :label="__('Publisher')" required minlength="2" maxlength="255" dir="auto" />
                    <x-form.input name="authors" :label="__('Authors (optional)')" maxlength="500" dir="auto" />
                </div>
                <x-form.input name="url" type="url" :label="__('URL (optional)')" maxlength="500" />
                <x-form.input name="license" :label="__('License, e.g. CC BY 4.0 or Public domain (US Government work)')" required minlength="2" maxlength="255" dir="auto" />
                <x-form.textarea name="rights_note" :label="__('Rights note: why we may use this work (required)')" required minlength="10" maxlength="1000" rows="3" dir="auto" />
                <x-form.select name="language" :label="__('Language')" :options="['en' => __('English'), 'ar' => __('Arabic')]" selected="en" required />
                <div class="form-actions">
                    <button type="submit" class="btn-gold btn-compact">{{ __('Create draft') }}</button>
                </div>
            </form>
        </div>
    </x-card>
@endsection
