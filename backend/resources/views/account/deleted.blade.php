@extends('account.layout')
@section('title', 'Account deleted')
@section('content')
    <div class="card">
        <div class="alert alert-success" role="status">Your account deletion is complete.</div>
        <h1>Account deleted</h1>
        <p>Your account has been de-identified and your personal data has been deleted. You have been signed out on all devices.</p>
        <p class="muted">Records we are required to keep, such as payments, are no longer linked to your name or email. You are welcome to create a new account at any time.</p>
    </div>
@endsection
