<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="@yield('robots', 'noindex')">
    <title>@yield('title') — ONE MORE REP</title>
    @include('partials.ui-shared')
    @include('partials.ui-standalone')
</head>
<body>
    <a class="skip-link" href="#main-content">{{ __('Skip to main content') }}</a>
    <div class="locale-switch-floating">@include('partials.locale-switcher')</div>
    <main class="public-page" id="main-content">
        <div class="public-brand"><span class="brand-mark" aria-hidden="true">1R</span> ONE MORE REP</div>
        @yield('content')
    </main>
</body>
</html>
