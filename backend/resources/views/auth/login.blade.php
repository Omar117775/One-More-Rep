@extends('layouts.standalone')

@section('title', __('Sign In'))
@section('subtitle', __('Coach & Super Admin Console'))

@section('content')
    <form action="{{ route('login') }}" method="POST">
        @csrf
        <div class="form-group">
            <label class="form-label" for="email">{{ __('Email Address') }}</label>
            <input class="form-field" type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email" placeholder="name@onemorerep.fit">
        </div>

        <div class="form-group">
            <label class="form-label" for="password">{{ __('Password') }}</label>
            <input class="form-field" type="password" id="password" name="password" required autocomplete="current-password" placeholder="••••••••">
        </div>

        <button type="submit" class="btn-primary btn-lg btn-block">{{ __('Sign In to Console') }}</button>
    </form>

    <p class="auth-links"><a href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a></p>
@endsection
