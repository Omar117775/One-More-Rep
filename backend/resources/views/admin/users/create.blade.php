@extends('layouts.dashboard')

@section('title', __('Create Account'))

@section('content')
    <x-card :title="__('New Coach or Trainee Account')">
        <x-slot:actions>
            <a href="{{ route('admin.users') }}" class="btn-outline btn-compact">{{ __('Back to Users') }}</a>
        
        </x-slot:actions>
        <div class="p-lg">
            <x-form-errors />
            <p class="text-muted fs-secondary mb-md">
                {{ __('The user will receive an email with a link to set their own password.') }}
            </p>
            <form class="flex flex-col gap-sm maxw-md" action="{{ route('admin.users.store') }}" method="POST">
                @csrf
                <input aria-label="{{ __('Full name') }}" class="field" type="text" name="name" value="{{ old('name') }}" required minlength="2" maxlength="120" placeholder="{{ __('Full name') }}">
                <input aria-label="{{ __('Email address') }}" class="field" type="email" name="email" autocomplete="off" value="{{ old('email') }}" required maxlength="255" placeholder="{{ __('Email address') }}">
                <input aria-label="{{ __('Confirm email address') }}" class="field" type="email" name="email_confirmation" value="" autocomplete="off" required maxlength="255" placeholder="{{ __('Confirm email address') }}">
                <select aria-label="{{ __('Role') }}" class="field" name="role" required>
                    <option value="trainee" {{ old('role') === 'trainee' ? 'selected' : '' }}>{{ __('Trainee') }}</option>
                    <option value="coach" {{ old('role') === 'coach' ? 'selected' : '' }}>{{ __('Coach') }}</option>
                </select>
                <select aria-label="{{ __('Locale') }}" class="field" name="locale">
                    <option value="en" {{ old('locale') === 'en' ? 'selected' : '' }}>{{ __('English') }}</option>
                    <option value="ar" {{ old('locale') === 'ar' ? 'selected' : '' }}>{{ __('Arabic') }}</option>
                </select>
                <button type="submit" class="btn-gold btn-compact">{{ __('Create Account') }}</button>
            </form>
        </div>
    </x-card>
@endsection
