@extends('account.layout')
@section('title', __('Account deleted'))
@section('content')
    <div class="card">
        <div class="alert alert-success" role="status">{{ __('Your account deletion is complete.') }}</div>
        <h1>{{ __('Account deleted') }}</h1>
        <p>{{ __('Your account has been de-identified and your personal data has been deleted. You have been signed out on all devices.') }}</p>
        <p class="muted">{{ __('Records we are required to keep, such as payments and issued receipts, are no longer linked to your profile; issued receipts keep the name and email printed on them. You are welcome to create a new account at any time.') }}</p>
    </div>
@endsection
