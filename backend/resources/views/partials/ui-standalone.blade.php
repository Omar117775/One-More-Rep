{{-- Styles for standalone pages: sign-in, password reset, error pages and the public account page. --}}
<style id="ui-standalone" nonce="{{ $cspNonce ?? '' }}">
    .auth-wrap {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: var(--space-6) var(--space-4);
        background: linear-gradient(160deg, var(--color-nav) 0%, var(--color-nav-active) 100%);
    }
    .auth-card {
        width: 100%;
        max-width: 420px;
        background: var(--color-surface);
        border-radius: var(--radius-xl);
        padding: var(--space-10) var(--space-8);
        box-shadow: var(--shadow-lg);
    }
    .auth-brand { display: flex; flex-direction: column; align-items: center; gap: var(--space-2); margin-bottom: var(--space-6); text-align: center; }
    .auth-brand .brand-mark { width: 48px; height: 48px; font-size: var(--text-xl); border-radius: var(--radius-lg); }
    .auth-title { font-size: var(--text-2xl); font-weight: var(--weight-bold); letter-spacing: 0.06em; }
    .auth-subtitle { font-size: var(--text-base); color: var(--color-text-muted); }
    .auth-subtitle:empty { display: none; }
    .auth-card form .form-field { min-height: 44px; }
    .auth-card .btn-block { margin-top: var(--space-2); }
    .auth-links { margin-top: var(--space-5); text-align: center; font-size: var(--text-sm); }
    .auth-card .alert ul { padding-inline-start: var(--space-4); }

    /* Error pages */
    .error-code { font-size: 72px; line-height: 1; font-weight: var(--weight-bold); letter-spacing: -0.03em; color: var(--color-primary); margin-bottom: var(--space-2); }
    .error-card { text-align: center; }
    .error-card .auth-subtitle { margin-bottom: var(--space-6); }

    /* Public account page */
    .public-page { max-width: 680px; margin-inline: auto; padding: var(--space-8) var(--space-4); }
    .public-brand { display: inline-flex; align-items: center; gap: var(--space-3); margin-bottom: var(--space-6); font-weight: var(--weight-bold); letter-spacing: 0.08em; }
    .card { background: var(--color-surface); border: 1px solid var(--color-border); border-radius: var(--radius-lg); padding: var(--space-6); box-shadow: var(--shadow-sm); margin-bottom: var(--space-5); }
    .card h1 { font-size: var(--text-3xl); margin-bottom: var(--space-2); }
    .card h2 { margin: var(--space-5) 0 var(--space-2); font-size: var(--text-lg); color: var(--color-primary-text); }
    .card p { margin-bottom: var(--space-2); }
    .card ul { padding-inline-start: var(--space-5); margin: var(--space-2) 0; }
    .card li { margin-bottom: var(--space-1); }
    .card label { display: block; margin: var(--space-4) 0 var(--space-1); font-weight: var(--weight-semibold); font-size: var(--text-sm); color: var(--color-text-secondary); }
    .card input[type="email"], .card input[type="password"] { width: 100%; min-height: 44px; }
    .card .check { display: flex; gap: var(--space-2); align-items: flex-start; margin: var(--space-4) 0; font-weight: var(--weight-regular); }
    .muted { color: var(--color-text-muted); }

    @media (max-width: 480px) {
        .auth-card { padding: var(--space-8) var(--space-5); }
    }
</style>
