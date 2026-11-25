@extends('account.layout')
@section('title', __('Payment'))
@section('content')
    <div class="card">
        <div class="alert alert-success" role="status">{{ __('Payment received.') }}</div>
        <h1>{{ __('Payment received — return to the app') }}</h1>
        <p>{{ __('Your payment is being confirmed. Your subscription activates as soon as the payment is verified, usually within a minute. You can close this page and return to the app to see the result.') }}</p>
        <p class="muted">{{ __('This page never activates anything by itself and does not show the payment status.') }}</p>
    </div>
@endsection
