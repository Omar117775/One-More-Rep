{{-- Public result page of the emailed verification link. Both languages on one page; each block sets its own lang/dir.
     Tokens come from partials/design-tokens; logical (inline-start) alignment only. --}}
@php
    $ok = in_array($state, ['verified', 'already'], true);
@endphp
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>ONE MORE REP</title>
    @include('partials.ui-shared')
    @include('partials.ui-standalone')
    <style nonce="{{ $cspNonce ?? '' }}">
        .verify-block { text-align: start; padding-block: var(--space-4); }
        .verify-block + .verify-block { border-top: 1px solid var(--color-border); }
        .verify-title { font-size: var(--text-xl); margin-bottom: var(--space-2); color: {{ $ok ? 'var(--color-primary-text)' : 'var(--color-text)' }}; }
        .verify-hint { margin-top: var(--space-2); font-size: var(--text-sm); color: var(--color-text-muted); }
    </style>
</head>
<body>
    <div class="auth-wrap">
        <main class="auth-card" id="main-content">
            <div class="auth-brand">
                <div class="brand-mark" aria-hidden="true">1R</div>
                <h1 class="auth-title">ONE MORE REP</h1>
            </div>

            @foreach (['en', 'ar'] as $lang)
                <section class="verify-block" lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}" role="{{ $loop->first ? 'status' : 'presentation' }}">
                    @if ($state === 'verified')
                        <h2 class="verify-title">{{ __('Email verified', [], $lang) }}</h2>
                        <p>{{ __('Your email address is verified. You can go back to the One More Rep app.', [], $lang) }}</p>
                    @elseif ($state === 'already')
                        <h2 class="verify-title">{{ __('Email already verified', [], $lang) }}</h2>
                        <p>{{ __('This email address was already verified. You can go back to the One More Rep app.', [], $lang) }}</p>
                    @elseif ($state === 'expired')
                        <h2 class="verify-title">{{ __('This link has expired', [], $lang) }}</h2>
                        <p>{{ __('Open the One More Rep app and request a new verification code.', [], $lang) }}</p>
                    @else
                        <h2 class="verify-title">{{ __('This link is not valid', [], $lang) }}</h2>
                        <p>{{ __('Open the One More Rep app and request a new verification code.', [], $lang) }}</p>
                    @endif
                    <p class="verify-hint">{{ __('Open the One More Rep app', [], $lang) }}</p>
                </section>
            @endforeach
        </main>
    </div>
</body>
</html>
