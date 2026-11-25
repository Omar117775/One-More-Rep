@extends('layouts.standalone')

@section('title', __('Forgot Password'))
@section('subtitle', __('Enter your email to receive a password link'))

@push('head')
    <meta name="referrer" content="no-referrer">
@endpush

@section('content')
    <form action="{{ route('password.email') }}" method="POST">
        @csrf
        <div class="form-group">
            <label class="form-label" for="email">{{ __('Email Address') }}</label>
            <input class="form-field" type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email" placeholder="name@onemorerep.fit">
        </div>

        <button type="submit" class="btn-primary btn-lg btn-block">{{ __('Send Reset Link') }}</button>
    </form>

    <p class="auth-links"><a href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
@endsection
