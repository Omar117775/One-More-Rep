@extends('account.layout')
@section('title', 'Delete your account')
@section('content')
    <div class="card">
        <h1>Delete your account</h1>
        <p class="muted">You can delete your One More Rep account and personal data at any time.</p>
        <h2>In the app</h2>
        <p>Open the app, go to <strong>Profile</strong>, then <strong>Delete account</strong>, and confirm with your password.</p>
        <h2>What is deleted</h2>
        <ul>
            <li>Your name, email address and profile (date of birth, sex, height, weight), and your ability to sign in.</li>
            <li>Workout and cardio logs, personal records, body measurements, schedule and achievements.</li>
            <li>Food logs, your nutrition plans, and your own workout programs and custom exercises.</li>
            <li>Your AI assistant conversations and plan requests.</li>
        </ul>
        <h2>What is kept</h2>
        <ul>
            <li>Payment, receipt, subscription and activation-code records, which we must keep for accounting and fraud prevention. They are no longer linked to your name or email.</li>
            <li>Security audit records and the history of coaching relationships, without your personal details.</li>
            <li>Programs and plans written by a coach, which other trainees may depend on.</li>
        </ul>
        <p class="muted">An account with an active coaching relationship or a payment awaiting review cannot be deleted automatically. Contact support and we will help.</p>
    </div>

    <div class="card">
        <h2>Delete from this page</h2>
        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif
        <form action="{{ route('account.delete.destroy') }}" method="POST">
            @csrf
            <label for="email">Email address</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="email">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
            <label class="check" for="confirm">
                <input type="checkbox" id="confirm" name="confirm" value="1" required>
                <span>I understand that this permanently deletes my account and personal data and cannot be undone.</span>
            </label>
            <button type="submit" class="btn-danger btn-lg btn-block">Permanently delete my account</button>
        </form>
    </div>
@endsection
