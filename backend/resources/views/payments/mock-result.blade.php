@extends('account.layout')
@section('title', __('Test payment'))
@section('content')
    <div class="card">
        <div class="alert alert-warning" role="status">{{ __('TEST MODE — no real money, no card needed') }}</div>
        <div class="alert {{ $ok ? 'alert-success' : 'alert-error' }}" role="status">{{ $message }}</div>
        <p class="muted">{{ __('You can close this page and return to the app or the dashboard.') }}</p>
    </div>
@endsection
