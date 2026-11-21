{{-- Design tokens for the web dashboards and standalone pages (auth, errors, account).
     This is the ONLY block where hex colors may appear; everything else uses var(--...).
     Independent identity: light content area, deep navy sidebar, indigo primary, teal accent.
     Not related to the dark gold mobile theme. Values documented in docs/ui/BACKEND_DASHBOARD_REDESIGN_REPORT.md. --}}
<style id="design-tokens" nonce="{{ $cspNonce ?? '' }}">
    :root {
        color-scheme: light;

        /* Surfaces */
        --color-page: #F3F5F9;
        --color-surface: #FFFFFF;
        --color-surface-subtle: #F8FAFC;
        --color-surface-sunken: #EEF1F6;
        --color-border: #E2E8F0;
        --color-border-strong: #CBD5E1;
        --color-border-input: #7B8798; /* 3.5:1 on white: non-text contrast for field boundaries */

        /* Text */
        --color-text: #0F172A;
        --color-text-secondary: #334155;
        --color-text-muted: #55627A; /* 5.9:1 on white, 5.3:1 on page */
        --color-text-inverse: #FFFFFF;

        /* Primary (indigo) */
        --color-primary: #4338CA;
        --color-primary-hover: #3730A3;
        --color-primary-active: #312E81;
        --color-primary-tint: #EEF2FF;
        --color-primary-line: #C7D2FE;
        --color-primary-text: #3730A3;

        /* Accent (teal), used sparingly for brand marks */
        --color-accent: #0D9488;
        --color-accent-light: #2DD4BF;

        /* Semantic: solid, tint, line, text */
        --color-success: #15803D;
        --color-success-tint: #DCFCE7;
        --color-success-line: #86EFAC;
        --color-success-text: #166534;
        --color-warning: #B45309;
        --color-warning-tint: #FEF3C7;
        --color-warning-line: #FCD34D;
        --color-warning-text: #92400E;
        --color-danger: #B91C1C;
        --color-danger-hover: #991B1B;
        --color-danger-tint: #FEE2E2;
        --color-danger-line: #FCA5A5;
        --color-danger-text: #991B1B;
        --color-info: #1D4ED8;
        --color-info-tint: #DBEAFE;
        --color-info-line: #93C5FD;
        --color-info-text: #1E40AF;
        --color-neutral-tint: #E8ECF3;
        --color-neutral-text: #334155;

        /* Navigation (deep navy) */
        --color-nav: #101735;
        --color-nav-raised: #1A2347;
        --color-nav-line: #263261;
        --color-nav-text: #B4BEDB; /* 8.6:1 on nav */
        --color-nav-text-strong: #FFFFFF;
        --color-nav-muted: #8C98BD; /* 5.6:1 on nav */
        --color-nav-active: #2A3578;
        --color-overlay: rgba(15, 23, 42, 0.55);

        /* Utility colors used by components */
        --color-row-hover: #F5F7FF;
        --color-row-stripe: #FAFBFD;
        --color-skeleton: #E8ECF3;
        --color-print-paper: #FFFFFF;
        --color-print-ink: #000000;

        /* Elevation */
        --shadow-xs: 0 1px 2px rgba(15, 23, 42, 0.06);
        --shadow-sm: 0 1px 3px rgba(15, 23, 42, 0.08), 0 1px 2px rgba(15, 23, 42, 0.04);
        --shadow-md: 0 4px 12px rgba(15, 23, 42, 0.08), 0 2px 4px rgba(15, 23, 42, 0.04);
        --shadow-lg: 0 12px 32px rgba(15, 23, 42, 0.14);
        --shadow-focus: 0 0 0 3px rgba(67, 56, 202, 0.22);

        /* Typography */
        --font-sans: 'Inter', 'Noto Sans Arabic', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        --font-mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        --text-xs: 12px;
        --text-sm: 13px;
        --text-base: 14px;
        --text-md: 15px;
        --text-lg: 16px;
        --text-xl: 18px;
        --text-2xl: 20px;
        --text-3xl: 24px;
        --text-4xl: 30px;
        --weight-regular: 400;
        --weight-medium: 500;
        --weight-semibold: 600;
        --weight-bold: 700;
        --leading-tight: 1.25;
        --leading-normal: 1.5;
        --tracking-label: 0.04em;

        /* Spacing (4/8 scale) */
        --space-0: 0;
        --space-1: 4px;
        --space-2: 8px;
        --space-3: 12px;
        --space-4: 16px;
        --space-5: 20px;
        --space-6: 24px;
        --space-8: 32px;
        --space-10: 40px;
        --space-12: 48px;
        --control-height: 40px;
        --control-height-sm: 32px;
        --touch-target: 44px;

        /* Radius */
        --radius-sm: 6px;
        --radius-md: 8px;
        --radius-lg: 12px;
        --radius-xl: 16px;
        --radius-pill: 999px;

        /* Layering */
        --z-sticky: 80;
        --z-sidebar: 100;
        --z-overlay: 90;
        --z-skip: 200;

        /* Motion */
        --duration-fast: 120ms;
        --duration-base: 200ms;
        --ease-standard: cubic-bezier(0.2, 0, 0, 1);

        /* Layout */
        --sidebar-width: 268px;
        --topbar-height: 64px;
        --content-max: 1480px;
        --focus-ring: 2px solid var(--color-primary);
    }
</style>
