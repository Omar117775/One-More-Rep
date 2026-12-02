@extends('account.layout')
@section('title', __('Test payment'))
@section('content')
    <div class="card">
        <div class="alert alert-warning" role="status">{{ __('TEST MODE — no real money, no card needed') }}</div>
        @if (session('error'))
            <div class="alert alert-error" role="alert">{{ session('error') }}</div>
        @endif
        <h1>{{ __('Test payment') }}</h1>
        <p><strong>{{ $payment->plan_name }}</strong></p>
        @if ($payment->voucher_code !== null)
            <p>{{ __('Price') }}: {{ \App\Support\Money::display($payment->price_minor, $payment->currency) }}</p>
            <p>{{ __('Discount') }}: −{{ \App\Support\Money::display($payment->discount_minor, $payment->currency) }}</p>
        @endif
        <p>{{ __('Amount to pay') }}: <strong>{{ \App\Support\Money::display($payment->final_minor, $payment->currency) }}</strong></p>
        <div class="flex gap-sm flex-wrap">
            <form action="{{ $successUrl }}" method="POST">
                @csrf
                <button type="submit" class="btn-gold">{{ __('Simulate success') }}</button>
            </form>
            <form action="{{ $declineUrl }}" method="POST">
                @csrf
                <button type="submit" class="btn-outline">{{ __('Simulate decline') }}</button>
            </form>
        </div>
    </div>
@endsection
