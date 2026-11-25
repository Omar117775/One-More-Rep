@extends('layouts.standalone')

@section('title', trim($__env->yieldContent('code')))
@section('card-class', 'error-card')
@section('subtitle', '')
@section('no-flash', '1')

@section('content')
    <div class="error-code">@yield('code')</div>
    <p class="auth-subtitle">@yield('message')</p>
    <a class="btn-primary btn-lg btn-block" href="{{ url('/') }}">{{ __('Back to home') }}</a>
@endsection
