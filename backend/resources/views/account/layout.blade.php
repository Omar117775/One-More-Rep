<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>@yield('title') — ONE MORE REP</title>
    @include('partials.ui-shared')
    @include('partials.ui-standalone')
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <main class="public-page" id="main-content">
        <div class="public-brand"><span class="brand-mark" aria-hidden="true">1R</span> ONE MORE REP</div>
        @yield('content')
    </main>
</body>
</html>
