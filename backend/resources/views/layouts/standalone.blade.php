<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') — ONE MORE REP</title>
    @stack('head')
    @include('partials.ui-shared')
    @include('partials.ui-standalone')
</head>
<body>
    <a class="skip-link" href="#main-content">{{ __('Skip to main content') }}</a>
    <div class="locale-switch-floating">@include('partials.locale-switcher')</div>
    <div class="auth-wrap">
        <main class="auth-card @yield('card-class')" id="main-content">
            <div class="auth-brand">
                <div class="brand-mark" aria-hidden="true">1R</div>
                <h1 class="auth-title">ONE MORE REP</h1>
                <p class="auth-subtitle">@yield('subtitle')</p>
            </div>

            @unless (View::hasSection('no-flash'))
                @if (session('status'))
                    <x-alert type="success">{{ session('status') }}</x-alert>
                @endif

                @if (isset($errors) && $errors->any())
                    <x-alert type="error">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </x-alert>
                @endif
            @endunless

            @yield('content')
        </main>
    </div>
</body>
</html>
