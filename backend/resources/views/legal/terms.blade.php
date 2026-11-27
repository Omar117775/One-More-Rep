@extends('account.layout')
@section('title', __('Terms of Service'))
@section('robots', 'index,follow')
@section('content')
    <div class="card">
        <h1>{{ __('Terms of Service') }}</h1>
        <p class="muted">{{ __('Last updated') }}: <time datetime="{{ $lastUpdated }}">{{ $lastUpdated }}</time></p>
        @include($body)
        <h2>{{ __('Contact') }}</h2>
        <p>
            @if ($supportEmail !== '')
                {{ __('Support email') }}: <a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a>
            @else
                {{ __('Support email') }}: {{ __('Available on the store listing.') }}
            @endif
        </p>
        <p class="muted">
            <a href="{{ route('legal.privacy') }}">{{ __('Privacy Policy') }}</a> ·
            <a href="{{ route('legal.terms') }}">{{ __('Terms of Service') }}</a> ·
            <a href="{{ route('account.delete') }}">{{ __('Delete your account') }}</a>
        </p>
    </div>
@endsection
