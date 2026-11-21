@extends('account.layout')
@section('title', 'Payment')
@section('content')
    <div class="card">
        <div class="alert alert-success" role="status">Payment received.</div>
        <h1>Payment received — return to the app</h1>
        <p>Your payment is being confirmed. Your subscription activates as soon as the payment is verified, usually within a minute. You can close this page and return to the app to see the result.</p>
        <p class="muted">This page never activates anything by itself and does not show the payment status.</p>
    </div>
@endsection
