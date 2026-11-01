@extends('layouts.dashboard')

@section('title', 'Create Account')

@section('content')
    <div class="table-card">
        <div class="table-header">
            <div class="table-title">New Coach or Trainee Account</div>
            <a href="{{ route('admin.users') }}" class="btn-outline" style="padding: 8px 14px;">Back to Users</a>
        </div>
        <div style="padding: 24px;">
            @if ($errors->any())
                <div class="alert alert-error">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            <p style="color: var(--neutral-gray); font-size: 13px; margin-bottom: 16px;">
                The user will receive an email with a link to set their own password.
            </p>
            <form action="{{ route('admin.users.store') }}" method="POST" style="display: flex; flex-direction: column; gap: 12px; max-width: 420px;">
                @csrf
                <input type="text" name="name" value="{{ old('name') }}" required minlength="2" maxlength="120" placeholder="Full name" style="padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;">
                <input type="email" name="email" autocomplete="off" value="{{ old('email') }}" required maxlength="255" placeholder="Email address" style="padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;">
                <input type="email" name="email_confirmation" value="" autocomplete="off" required maxlength="255" placeholder="Confirm email address" style="padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;">
                <select name="role" required style="padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;">
                    <option value="trainee" {{ old('role') === 'trainee' ? 'selected' : '' }}>Trainee</option>
                    <option value="coach" {{ old('role') === 'coach' ? 'selected' : '' }}>Coach</option>
                </select>
                <select name="locale" style="padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;">
                    <option value="en" {{ old('locale') === 'en' ? 'selected' : '' }}>English</option>
                    <option value="ar" {{ old('locale') === 'ar' ? 'selected' : '' }}>Arabic</option>
                </select>
                <button type="submit" class="btn-gold" style="padding: 8px 14px;">Create Account</button>
            </form>
        </div>
    </div>
@endsection
