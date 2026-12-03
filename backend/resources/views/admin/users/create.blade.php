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
            <form class="form-stack maxw-md" action="{{ route('admin.users.store') }}" method="POST">
                @csrf
                <x-form.input name="name" :label="__('Full name')" required minlength="2" maxlength="120" autocomplete="off" />
                <x-form.input name="email" type="email" :label="__('Email address')" required maxlength="255" autocomplete="off" />
                <x-form.input name="email_confirmation" type="email" :label="__('Confirm email address')" :old="false" required maxlength="255" autocomplete="off" />
                <div class="form-row">
                    <x-form.select name="role" :label="__('Role')" :options="['trainee' => __('Trainee'), 'coach' => __('Coach')]" required />
                    <x-form.select name="locale" :label="__('Locale')" :options="['en' => __('English'), 'ar' => __('Arabic')]" />
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-gold btn-compact">{{ __('Create Account') }}</button>
                </div>
            </form>
        </div>
    </x-card>
@endsection
