<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('code') — ONE MORE REP</title>
    {{-- Minimal standalone error page; token values mirror layouts/dashboard.blade.php. --}}
    <style id="design-tokens" nonce="{{ $cspNonce ?? '' }}">
        :root {
            --color-background: #080808;
            --color-white: #F3F0E8;
            --color-muted: #929292;
            --color-gold: #C6A15B;
        }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: var(--color-background); color: var(--color-white); font-family: 'Manrope', system-ui, sans-serif; text-align: center; }
        main { padding: 2rem; }
        h1 { margin: 0; font-size: 4rem; color: var(--color-gold); }
        p { color: var(--color-muted); }
        a { color: var(--color-gold); }
    </style>
</head>
<body>
    <main>
        <h1>@yield('code')</h1>
        <p>@yield('message')</p>
        <a href="{{ url('/') }}">Back to home</a>
    </main>
</body>
</html>
