@extends('layouts.dashboard')

@section('title', 'Create Account')

@section('content')
    <x-card title="New Coach or Trainee Account">
        <x-slot:actions>
            <a href="{{ route('admin.users') }}" class="btn-outline btn-compact">Back to Users</a>
        
        </x-slot:actions>
        <div class="p-lg">
            <x-form-errors />
            <p class="text-muted fs-secondary mb-md">
                The user will receive an email with a link to set their own password.
            </p>
            <form class="flex flex-col gap-sm maxw-md" action="{{ route('admin.users.store') }}" method="POST">
                @csrf
                <input aria-label="Full name" class="field" type="text" name="name" value="{{ old('name') }}" required minlength="2" maxlength="120" placeholder="Full name">
                <input aria-label="Email address" class="field" type="email" name="email" autocomplete="off" value="{{ old('email') }}" required maxlength="255" placeholder="Email address">
                <input aria-label="Confirm email address" class="field" type="email" name="email_confirmation" value="" autocomplete="off" required maxlength="255" placeholder="Confirm email address">
                <select aria-label="Role" class="field" name="role" required>
                    <option value="trainee" {{ old('role') === 'trainee' ? 'selected' : '' }}>Trainee</option>
                    <option value="coach" {{ old('role') === 'coach' ? 'selected' : '' }}>Coach</option>
                </select>
                <select aria-label="Locale" class="field" name="locale">
                    <option value="en" {{ old('locale') === 'en' ? 'selected' : '' }}>English</option>
                    <option value="ar" {{ old('locale') === 'ar' ? 'selected' : '' }}>Arabic</option>
                </select>
                <button type="submit" class="btn-gold btn-compact">Create Account</button>
            </form>
        </div>
    </x-card>
@endsection
