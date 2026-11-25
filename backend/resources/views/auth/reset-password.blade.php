@extends('layouts.standalone')

@section('title', __('Reset Password'))
@section('subtitle', __('Choose a password for your account'))

@push('head')
    <meta name="referrer" content="no-referrer">
@endpush

@section('content')
    <form action="{{ route('password.update') }}" method="POST">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="form-group">
            <label class="form-label" for="email">{{ __('Email Address') }}</label>
            <input class="form-field" type="email" id="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email" @if ($email !== '') readonly @endif placeholder="name@onemorerep.fit">
        </div>

        <div class="form-group">
            <label class="form-label" for="password">{{ __('New Password') }}</label>
            <input class="form-field" type="password" id="password" name="password" required autofocus autocomplete="new-password" placeholder="••••••••">
        </div>

        <div class="form-group">
            <label class="form-label" for="password_confirmation">{{ __('Confirm Password') }}</label>
            <input class="form-field" type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password" placeholder="••••••••">
        </div>

        <button type="submit" class="btn-primary btn-lg btn-block">{{ __('Set Password') }}</button>
    </form>

    <p class="auth-links"><a href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
@endsection
