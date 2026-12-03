{{-- Shared UI primitives for every web page (dashboard layout, auth, errors, account).
     Tokens come from partials/design-tokens. No hex colors here, no physical left/right properties. --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
@include('partials.design-tokens')
<style id="ui-shared" nonce="{{ $cspNonce ?? '' }}">
    *, *::before, *::after { box-sizing: border-box; }
    * { margin: 0; padding: 0; }

    html { -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }

    body {
        font-family: var(--font-sans);
        font-size: var(--text-base);
        line-height: var(--leading-normal);
        background-color: var(--color-page);
        color: var(--color-text);
        -webkit-font-smoothing: antialiased;
        overflow-wrap: break-word;
    }

    a { color: var(--color-primary); text-decoration-thickness: 1px; text-underline-offset: 2px; }
    a:hover { color: var(--color-primary-hover); }
    h1, h2, h3, h4 { line-height: var(--leading-tight); font-weight: var(--weight-semibold); color: var(--color-text); }
    img, svg { max-width: 100%; }
    code, pre, .mono { font-family: var(--font-mono); }
    [hidden] { display: none !important; }

    /* Arabic: system Arabic-capable fonts first (no downloads); joined letters must not be letter-spaced */
    html:lang(ar) body, html:lang(ar) button, html:lang(ar) input, html:lang(ar) select, html:lang(ar) textarea {
        font-family: "Segoe UI", "Noto Sans Arabic", "Noto Naskh Arabic", Tahoma, sans-serif;
    }
    html:lang(ar) * { letter-spacing: 0 !important; }
    bdi, .ltr-text { unicode-bidi: isolate; }
    .ltr-text { direction: ltr; display: inline-block; }

    /* Directional glyphs (arrows) mirror in right-to-left layouts */
    .dir-arrow { display: inline-block; }
    [dir="rtl"] .dir-arrow { transform: scaleX(-1); }

    /* Language switcher */
    .locale-switch { display: inline-flex; align-items: center; gap: 2px; padding: 2px; border: 1px solid var(--color-border); border-radius: var(--radius-md); background: var(--color-surface); flex: none; }
    .locale-switch-btn { appearance: none; border: 0; background: transparent; color: var(--color-text-secondary); font: inherit; font-size: var(--text-sm); font-weight: var(--weight-medium); padding: var(--space-1) var(--space-3); border-radius: var(--radius-sm); cursor: pointer; min-height: 28px; }
    .locale-switch-btn:hover { color: var(--color-text); background: var(--color-surface-subtle); }
    .locale-switch-btn.is-active { background: var(--color-primary); color: var(--color-text-inverse); }
    .locale-switch-floating { position: fixed; top: var(--space-4); inset-inline-end: var(--space-4); z-index: var(--z-sticky); }

    /* Focus: visible for keyboard users on every interactive element */
    a:focus-visible, button:focus-visible, input:focus-visible, select:focus-visible,
    textarea:focus-visible, summary:focus-visible, [tabindex]:focus-visible {
        outline: var(--focus-ring);
        outline-offset: 2px;
    }

    .skip-link {
        position: absolute;
        inset-inline-start: var(--space-4);
        top: -100px;
        z-index: var(--z-skip);
        background: var(--color-primary);
        color: var(--color-text-inverse);
        padding: var(--space-2) var(--space-4);
        border-radius: var(--radius-md);
        font-weight: var(--weight-semibold);
        text-decoration: none;
    }
    .skip-link:focus { top: var(--space-4); color: var(--color-text-inverse); }

    /* Buttons: .btn-gold is the legacy class name for the primary button */
    .btn, .btn-gold, .btn-primary, .btn-secondary, .btn-outline, .btn-ghost, .btn-danger {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--space-2);
        min-height: var(--control-height);
        padding: var(--space-2) var(--space-4);
        border: 1px solid transparent;
        border-radius: var(--radius-md);
        font-family: inherit;
        font-size: var(--text-base);
        font-weight: var(--weight-semibold);
        line-height: 1.2;
        text-align: center;
        text-decoration: none;
        cursor: pointer;
        white-space: normal;
        transition: background-color var(--duration-fast) var(--ease-standard), border-color var(--duration-fast) var(--ease-standard),
            color var(--duration-fast) var(--ease-standard), box-shadow var(--duration-fast) var(--ease-standard);
    }
    .btn-gold, .btn-primary {
        background: var(--color-primary);
        color: var(--color-text-inverse);
        box-shadow: var(--shadow-xs);
    }
    .btn-gold:hover, .btn-primary:hover { background: var(--color-primary-hover); color: var(--color-text-inverse); }
    .btn-gold:active, .btn-primary:active { background: var(--color-primary-active); }

    .btn-secondary {
        background: var(--color-neutral-tint);
        color: var(--color-text);
    }
    .btn-secondary:hover { background: var(--color-border-strong); color: var(--color-text); }

    .btn-outline {
        background: var(--color-surface);
        color: var(--color-text-secondary);
        border-color: var(--color-border-strong);
    }
    .btn-outline:hover { background: var(--color-surface-subtle); border-color: var(--color-border-input); color: var(--color-text); }
    .btn-outline.btn-outline-danger { color: var(--color-danger-text); border-color: var(--color-danger-line); }
    .btn-outline.btn-outline-danger:hover { background: var(--color-danger-tint); border-color: var(--color-danger); }
    .btn-outline.btn-outline-success { color: var(--color-success-text); border-color: var(--color-success-line); }
    .btn-outline.btn-outline-success:hover { background: var(--color-success-tint); border-color: var(--color-success); }

    .btn-ghost { background: transparent; color: var(--color-text-secondary); }
    .btn-ghost:hover { background: var(--color-surface-sunken); color: var(--color-text); }

    .btn-danger { background: var(--color-danger); color: var(--color-text-inverse); box-shadow: var(--shadow-xs); }
    .btn-danger:hover { background: var(--color-danger-hover); }

    /* Small destructive buttons (repeated rows) use the quiet tinted style; full-size ones stay solid */
    .btn-danger.btn-compact, .btn-danger.btn-small, .btn-danger.btn-xs { background: var(--color-danger-tint); color: var(--color-danger-text); border-color: var(--color-danger-line); box-shadow: none; }
    .btn-danger.btn-compact:hover, .btn-danger.btn-small:hover, .btn-danger.btn-xs:hover { background: var(--color-danger-line); color: var(--color-danger-text); }
    .btn-compact { min-height: 36px; padding: var(--space-1) var(--space-3); font-size: var(--text-sm); }
    .btn-small { min-height: var(--control-height-sm); padding: var(--space-1) var(--space-3); font-size: var(--text-sm); }
    .btn-xs { min-height: 28px; padding: 2px var(--space-2); font-size: var(--text-xs); border-radius: var(--radius-sm); }
    .btn-lg { min-height: 48px; padding: var(--space-3) var(--space-6); font-size: var(--text-md); }
    .btn-block { width: 100%; }
    @media (pointer: coarse) { .btn-xs, .btn-small, .btn-compact { min-height: var(--touch-target); } }

    summary.btn-outline, summary.btn-gold, summary.btn-danger { list-style: none; }
    summary.btn-outline::-webkit-details-marker { display: none; }

    button:disabled, .btn-disabled, button[aria-disabled="true"] { opacity: 0.45; cursor: not-allowed; pointer-events: none; box-shadow: none; }

    /* Loading state: add .is-loading (and aria-busy) to a button */
    .is-loading { position: relative; color: transparent !important; pointer-events: none; }
    .is-loading::after {
        content: '';
        position: absolute;
        inset-inline-start: calc(50% - 8px);
        top: calc(50% - 8px);
        width: 16px;
        height: 16px;
        border: 2px solid var(--color-text-inverse);
        border-inline-end-color: transparent;
        border-radius: var(--radius-pill);
        animation: omr-spin 700ms linear infinite;
    }
    .btn-outline.is-loading::after, .btn-secondary.is-loading::after, .btn-ghost.is-loading::after {
        border-color: var(--color-text-secondary);
        border-inline-end-color: transparent;
    }
    @keyframes omr-spin { to { transform: rotate(360deg); } }

    /* Form controls */
    .form-label {
        display: block;
        margin-bottom: var(--space-1);
        font-size: var(--text-sm);
        font-weight: var(--weight-semibold);
        color: var(--color-text-secondary);
    }
    .form-group { margin-bottom: var(--space-4); }
    .form-hint { margin-top: var(--space-1); font-size: var(--text-xs); color: var(--color-text-muted); }
    .form-error { margin-top: var(--space-1); font-size: var(--text-xs); font-weight: var(--weight-medium); color: var(--color-danger-text); }

    .form-field, .field, input[type="text"], input[type="email"], input[type="password"], input[type="number"],
    input[type="search"], input[type="url"], input[type="tel"], input[type="date"], input[type="time"], select, textarea {
        font-family: inherit;
        font-size: var(--text-base);
        color: var(--color-text);
        background: var(--color-surface);
        border: 1px solid var(--color-border-input);
        border-radius: var(--radius-md);
        padding: var(--space-2) var(--space-3);
        min-height: var(--control-height);
        max-width: 100%;
        transition: border-color var(--duration-fast) var(--ease-standard), box-shadow var(--duration-fast) var(--ease-standard);
    }
    .form-field { width: 100%; }
    textarea, textarea.form-field { min-height: 88px; resize: vertical; line-height: var(--leading-normal); }
    .field-compact { min-height: var(--control-height-sm); padding: var(--space-1) var(--space-2); font-size: var(--text-sm); }
    ::placeholder { color: var(--color-text-muted); opacity: 1; }
    .form-field:hover, .field:hover, select:hover, textarea:hover { border-color: var(--color-text-muted); }
    .form-field:focus, .field:focus, input:focus, select:focus, textarea:focus {
        border-color: var(--color-primary);
        box-shadow: var(--shadow-focus);
        outline: none;
    }
    input:focus-visible, select:focus-visible, textarea:focus-visible { outline: none; }
    input:disabled, select:disabled, textarea:disabled { background: var(--color-surface-sunken); color: var(--color-text-muted); cursor: not-allowed; }
    input[aria-invalid="true"], .is-invalid { border-color: var(--color-danger); }
    input[type="checkbox"], input[type="radio"] {
        width: 16px;
        height: 16px;
        min-height: 0;
        padding: 0;
        accent-color: var(--color-primary);
        vertical-align: middle;
        margin-inline-end: var(--space-1);
        box-shadow: none;
    }
    input[type="file"] { max-width: 100%; font-size: var(--text-sm); }
    input[type="file"]::file-selector-button {
        margin-inline-end: var(--space-3);
        padding: var(--space-1) var(--space-3);
        border: 1px solid var(--color-border-strong);
        border-radius: var(--radius-sm);
        background: var(--color-surface-subtle);
        color: var(--color-text-secondary);
        font-family: inherit;
        font-weight: var(--weight-semibold);
        cursor: pointer;
    }
    .form-field[hidden], .field-wrap[hidden] { display: none; }

    /* Form components (components/form/*): stacked fields, required marker, checkboxes. Logical properties only. */
    .form-stack { display: flex; flex-direction: column; gap: var(--space-4); }
    .form-stack > .form-group, .form-stack .form-row > .form-group { margin-bottom: 0; }
    .form-row { display: flex; flex-wrap: wrap; gap: var(--space-3); }
    .form-row > .form-group { flex: 1 1 160px; min-width: 0; }
    .form-required { margin-inline-start: var(--space-1); color: var(--color-danger-text); }
    .form-check { display: flex; align-items: center; gap: var(--space-2); min-height: var(--touch-target); }
    .form-check input[type="checkbox"], .form-check input[type="radio"] { margin-inline-end: 0; flex: none; }
    .form-check label { font-size: var(--text-sm); color: var(--color-text); cursor: pointer; }
    .form-fieldset { border: 1px solid var(--color-border); border-radius: var(--radius-md); padding: var(--space-3) var(--space-4); }
    .form-fieldset > legend { padding-inline: var(--space-1); margin-bottom: 0; }
    .form-fieldset.is-invalid { border-color: var(--color-danger); }
    .form-check-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); column-gap: var(--space-3); }
    .form-actions { display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center; padding-top: var(--space-2); }
    textarea.is-invalid, select.is-invalid { border-color: var(--color-danger); }

    /* Alerts */
    .alert {
        display: block;
        padding: var(--space-3) var(--space-4);
        border-radius: var(--radius-md);
        border: 1px solid var(--color-border);
        border-inline-start-width: 4px;
        margin-bottom: var(--space-4);
        font-size: var(--text-base);
        font-weight: var(--weight-medium);
    }
    .alert a { color: inherit; font-weight: var(--weight-semibold); }
    .alert-success { background: var(--color-success-tint); color: var(--color-success-text); border-color: var(--color-success-line); border-inline-start-color: var(--color-success); }
    .alert-error { background: var(--color-danger-tint); color: var(--color-danger-text); border-color: var(--color-danger-line); border-inline-start-color: var(--color-danger); }
    .alert-warning { background: var(--color-warning-tint); color: var(--color-warning-text); border-color: var(--color-warning-line); border-inline-start-color: var(--color-warning); }
    .alert-info { background: var(--color-info-tint); color: var(--color-info-text); border-color: var(--color-info-line); border-inline-start-color: var(--color-info); }

    /* Badges / status chips. badge-gold is the legacy class name for the brand (indigo) chip */
    .badge {
        display: inline-flex;
        align-items: center;
        gap: var(--space-1);
        padding: 2px var(--space-2);
        border-radius: var(--radius-pill);
        border: 1px solid var(--color-border);
        background: var(--color-neutral-tint);
        color: var(--color-neutral-text);
        font-size: var(--text-xs);
        font-weight: var(--weight-semibold);
        line-height: 1.5;
        white-space: nowrap;
        max-width: 100%;
    }
    .badge-active, .badge-success { background: var(--color-success-tint); color: var(--color-success-text); border-color: var(--color-success-line); }
    .badge-inactive, .badge-danger { background: var(--color-danger-tint); color: var(--color-danger-text); border-color: var(--color-danger-line); }
    .badge-warning { background: var(--color-warning-tint); color: var(--color-warning-text); border-color: var(--color-warning-line); }
    .badge-info { background: var(--color-info-tint); color: var(--color-info-text); border-color: var(--color-info-line); }
    .badge-gold, .badge-brand { background: var(--color-primary-tint); color: var(--color-primary-text); border-color: var(--color-primary-line); }
    .badge-neutral { background: var(--color-neutral-tint); color: var(--color-neutral-text); }

    /* Brand mark (sidebar and standalone pages) */
    .brand-mark {
        width: 36px;
        height: 36px;
        flex: none;
        display: grid;
        place-items: center;
        border-radius: var(--radius-md);
        background: linear-gradient(135deg, var(--color-primary), var(--color-accent));
        color: var(--color-text-inverse);
        font-weight: var(--weight-bold);
        font-size: var(--text-md);
        letter-spacing: 0.02em;
    }

    /* Loading skeleton block */
    .skeleton { display: block; min-height: var(--space-4); border-radius: var(--radius-sm); background: var(--color-skeleton); animation: omr-pulse 1.4s ease-in-out infinite; }
    @keyframes omr-pulse { 50% { opacity: 0.55; } }

    /* Reduced motion: near-zero transition and animation durations */
    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after {
            animation-duration: 0.01ms !important;
            animation-iteration-count: 1 !important;
            transition-duration: 0.01ms !important;
            scroll-behavior: auto !important;
        }
    }
</style>
