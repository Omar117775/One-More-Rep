@extends('account.layout')
@section('title', __('Delete your account'))
@section('content')
    <div class="card">
        <h1>{{ __('Delete your account') }}</h1>
        <p class="muted">{{ __('You can delete your One More Rep account and personal data at any time.') }}</p>
        <h2>{{ __('In the app') }}</h2>
        <p>{!! __('Open the app, go to :profile, then :delete, and confirm with your password.', ['profile' => '<strong>'.e(__('Profile')).'</strong>', 'delete' => '<strong>'.e(__('Delete account')).'</strong>']) !!}</p>
        <h2>{{ __('What is deleted') }}</h2>
        <ul>
            <li>{{ __('Your name, email address and profile (date of birth, sex, height, weight), and your ability to sign in.') }}</li>
            <li>{{ __('Workout and cardio logs, personal records, body measurements, schedule and achievements.') }}</li>
            <li>{{ __('Food logs, your nutrition plans, and your own workout programs and custom exercises.') }}</li>
            <li>{{ __('Your AI assistant conversations and plan requests.') }}</li>
        </ul>
        <h2>{{ __('What is kept') }}</h2>
        <ul>
            <li>{{ __('Payment, receipt, subscription and activation-code records, which we must keep for accounting and fraud prevention. They are no longer linked to your profile, but issued receipts keep the name and email printed on them.') }}</li>
            <li>{{ __('Security audit records and the history of coaching relationships, without your personal details.') }}</li>
            <li>{{ __('Programs and plans written by a coach, which other trainees may depend on.') }}</li>
        </ul>
        <p class="muted">{{ __('An account with an active coaching relationship or a payment awaiting review cannot be deleted automatically. Contact support and we will help.') }}</p>
        <p class="muted"><a href="{{ route('legal.privacy') }}">{{ __('Privacy Policy') }}</a> · <a href="{{ route('legal.terms') }}">{{ __('Terms of Service') }}</a></p>
    </div>

    <div class="card">
        <h2>{{ __('Delete from this page') }}</h2>
        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif
        <form action="{{ route('account.delete.destroy') }}" method="POST">
            @csrf
            <label for="email">{{ __('Email address') }}</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="email">
            <label for="password">{{ __('Password') }}</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
            <label class="check" for="confirm">
                <input type="checkbox" id="confirm" name="confirm" value="1" required>
                <span>{{ __('I understand that this permanently deletes my account and personal data and cannot be undone.') }}</span>
            </label>
            <button type="submit" class="btn-danger btn-lg btn-block">{{ __('Permanently delete my account') }}</button>
        </form>
    </div>
@endsection
