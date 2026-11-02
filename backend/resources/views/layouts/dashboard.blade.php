<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard') — ONE MORE REP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    {{-- Design tokens. Names and values mirror mobile/docs/design/DESIGN_TOKENS.md.
         This is the only block where hex colors may appear; everything else uses var(--...). --}}
    <style id="design-tokens" nonce="{{ $cspNonce ?? '' }}">
        :root {
            /* Color: backgrounds and surfaces */
            --color-background: #080808;
            --color-background-ambient: #14120E;
            --color-surface: #111111;
            --color-surface-light: #191919;
            --color-border: #262420;
            --color-barrier: #F0080808;
            --color-transparent: #00000000;
            /* Color: type */
            --color-white: #F3F0E8;
            --color-muted: #929292;
            --color-on-accent: #080808;
            /* Color: accent */
            --color-gold: #C6A15B;
            --color-gold-light: #DFC07A;
            --color-gold-dim: #7E6430;
            --color-bronze: #A27C40;
            /* Color: semantic */
            --color-success: #2ECC71;
            --color-danger: #E74C3C;
            --color-warning: #E5A93C;

            /* Web-only additions (not in the Flutter spec; see WEB_DASHBOARD_DESIGN_AUDIT.md) */
            --color-border-input: #666666; /* 3.3:1 on surface: non-text contrast for field boundaries */
            --color-danger-text: #F0705F; /* 5.1:1 on the danger tint; #E74C3C is 4.3:1 there */
            --color-gold-tint: rgba(198, 161, 91, 0.12);
            --color-gold-line: rgba(198, 161, 91, 0.45);
            --color-success-tint: rgba(46, 204, 113, 0.15);
            --color-success-line: rgba(46, 204, 113, 0.4);
            --color-danger-tint: rgba(231, 76, 60, 0.15);
            --color-danger-line: rgba(231, 76, 60, 0.4);
            --color-hover-tint: rgba(255, 255, 255, 0.03);
            --color-row-line: rgba(255, 255, 255, 0.06);
            --color-print-paper: #FFFFFF;
            --color-print-ink: #000000;
            --shadow-card: 0 4px 18px rgba(0, 0, 0, 0.4);
            --shadow-brand: 0 4px 14px rgba(198, 161, 91, 0.25);

            /* Typography (Manrope) */
            --font-size-micro: 9px;
            --font-size-caption: 10px;
            --font-size-small: 11px;
            --font-size-label: 12px;
            --font-size-secondary: 13px;
            --font-size-body: 14px;
            --font-size-body-large: 15px;
            --font-size-subtitle: 16px;
            --font-size-title: 17px;
            --font-size-title-large: 18px;
            --font-size-heading: 20px;
            --font-size-heading-large: 22px;
            --font-size-headline: 24px;
            --font-size-display: 29px;
            --font-weight-medium: 500;
            --font-weight-semibold: 600;
            --font-weight-bold: 700;
            --font-weight-heavy: 800;
            --tracking-caption: 1.2px;
            --tracking-display: 2px;

            /* Spacing */
            --space-hairline: 2px;
            --space-xxs: 4px;
            --space-xs: 6px;
            --space-compact: 8px;
            --space-sm: 10px;
            --space-md: 16px;
            --space-lg: 24px;
            --space-xl: 32px;
            --touch-target: 48px;

            /* Radii */
            --radius-xs: 6px;
            --radius-sm: 12px;
            --radius-md: 16px;
            --radius-lg: 24px;
            --radius-pill: 999px;

            /* Motion */
            --duration-fast: 220ms;
            --duration-medium: 320ms;
            --ease-out-cubic: cubic-bezier(0.215, 0.61, 0.355, 1);

            /* Web layout */
            --sidebar-width: 260px;
            --topbar-height: 70px;
            --focus-ring: 2px solid var(--color-gold-light);
        }
    </style>
    <style id="dashboard-components" nonce="{{ $cspNonce ?? '' }}">
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Manrope', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--color-background);
            color: var(--color-white);
            display: flex;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Focus: visible for keyboard users on every interactive element */
        a:focus-visible, button:focus-visible, input:focus-visible, select:focus-visible,
        textarea:focus-visible, summary:focus-visible, [tabindex]:focus-visible {
            outline: var(--focus-ring);
            outline-offset: 2px;
        }

        .skip-link {
            position: absolute;
            inset-inline-start: var(--space-md);
            top: -100px;
            z-index: 200;
            background: var(--color-gold);
            color: var(--color-on-accent);
            padding: var(--space-compact) var(--space-md);
            border-radius: var(--radius-xs);
            font-weight: var(--font-weight-bold);
            text-decoration: none;
        }
        .skip-link:focus { top: var(--space-md); }

        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width);
            background: var(--color-surface);
            border-inline-end: 1px solid var(--color-border);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            bottom: 0;
            inset-inline-start: 0;
            z-index: 100;
            overflow-y: auto;
        }

        .brand-header {
            padding: var(--space-lg);
            display: flex;
            align-items: center;
            gap: var(--space-md);
            border-bottom: 1px solid var(--color-border);
        }

        .spartan-icon {
            width: 38px;
            height: 38px;
            background: linear-gradient(135deg, var(--color-gold), var(--color-bronze));
            border-radius: var(--radius-xs);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: var(--font-weight-heavy);
            color: var(--color-on-accent);
            font-size: var(--font-size-title-large);
            box-shadow: var(--shadow-brand);
        }

        .brand-title {
            font-size: var(--font-size-subtitle);
            font-weight: var(--font-weight-heavy);
            letter-spacing: var(--tracking-display);
            color: var(--color-white);
        }

        .brand-subtitle {
            font-size: var(--font-size-caption);
            text-transform: uppercase;
            letter-spacing: var(--tracking-caption);
            color: var(--color-gold);
            font-weight: var(--font-weight-semibold);
        }

        .nav-menu {
            list-style: none;
            padding: var(--space-lg) var(--space-md);
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: var(--space-xs);
        }

        .nav-item a {
            display: flex;
            align-items: center;
            gap: var(--space-md);
            padding: var(--space-md);
            min-height: var(--touch-target);
            border-radius: var(--radius-xs);
            color: var(--color-muted);
            text-decoration: none;
            font-size: var(--font-size-body);
            font-weight: var(--font-weight-semibold);
            border: 1px solid var(--color-transparent);
            transition: color var(--duration-fast) var(--ease-out-cubic), background var(--duration-fast) var(--ease-out-cubic);
        }

        .nav-item a:hover {
            color: var(--color-white);
            background: var(--color-surface-light);
        }

        .nav-item.active a {
            color: var(--color-gold-light);
            background: var(--color-gold-tint);
            border-color: var(--color-border);
        }

        .user-panel {
            padding: var(--space-md) var(--space-lg);
            background: var(--color-surface-light);
            border-top: 1px solid var(--color-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .user-info { display: flex; flex-direction: column; }

        .user-name {
            font-size: var(--font-size-secondary);
            font-weight: var(--font-weight-bold);
            color: var(--color-white);
        }

        .user-role {
            font-size: var(--font-size-small);
            color: var(--color-gold);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-logout {
            background: none;
            border: none;
            color: var(--color-muted);
            cursor: pointer;
            font-size: var(--font-size-label);
            font-weight: var(--font-weight-semibold);
            padding: var(--space-xs) var(--space-sm);
            border-radius: var(--radius-xs);
            transition: color var(--duration-fast), background var(--duration-fast);
        }

        .btn-logout:hover {
            color: var(--color-danger-text);
            background: var(--color-danger-tint);
        }

        /* Main content */
        .main-wrapper {
            margin-inline-start: var(--sidebar-width);
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        .topbar {
            height: var(--topbar-height);
            background: var(--color-surface);
            border-bottom: 1px solid var(--color-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 var(--space-xl);
            position: sticky;
            top: 0;
            z-index: 90;
        }

        .page-title {
            font-size: var(--font-size-heading);
            font-weight: var(--font-weight-heavy);
            letter-spacing: 0.5px;
            color: var(--color-white);
        }

        .portal-badge {
            font-size: var(--font-size-small);
            font-weight: var(--font-weight-bold);
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: var(--space-xxs) var(--space-sm);
            border-radius: var(--radius-pill);
            background: var(--color-gold-tint);
            color: var(--color-gold);
            border: 1px solid var(--color-border);
        }

        .content-body { padding: var(--space-xl); flex: 1; min-width: 0; }

        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: var(--space-md);
            margin-bottom: var(--space-lg);
        }
        .page-header-title { font-size: var(--font-size-title-large); font-weight: var(--font-weight-bold); color: var(--color-white); }
        .page-header-subtitle { font-size: var(--font-size-secondary); color: var(--color-muted); margin-top: var(--space-xxs); }

        /* KPI cards */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: var(--space-lg);
            margin-bottom: var(--space-xl);
        }

        .kpi-card {
            background: var(--color-surface);
            border: 1px solid var(--color-border);
            border-radius: var(--radius-sm);
            padding: var(--space-lg);
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-card);
            transition: transform var(--duration-fast) var(--ease-out-cubic), border-color var(--duration-fast);
        }

        .kpi-card:hover { transform: translateY(-2px); border-color: var(--color-gold-line); }

        .kpi-label {
            font-size: var(--font-size-label);
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--color-muted);
            font-weight: var(--font-weight-semibold);
            margin-bottom: var(--space-compact);
        }

        .kpi-value { font-size: var(--font-size-display); font-weight: var(--font-weight-heavy); color: var(--color-gold); }
        .kpi-sub { font-size: var(--font-size-small); color: var(--color-muted); margin-top: var(--space-xs); }

        /* Card (class name table-card kept from existing markup) */
        .table-card {
            background: var(--color-surface);
            border: 1px solid var(--color-border);
            border-radius: var(--radius-sm);
            overflow: hidden;
            box-shadow: var(--shadow-card);
            margin-bottom: var(--space-xl);
        }

        .table-header {
            padding: var(--space-lg);
            border-bottom: 1px solid var(--color-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: var(--space-md);
        }

        .table-title { font-size: var(--font-size-subtitle); font-weight: var(--font-weight-bold); color: var(--color-white); }

        .table-scroll { overflow-x: auto; }

        table { width: 100%; border-collapse: collapse; text-align: start; }

        th {
            background: var(--color-surface-light);
            padding: var(--space-md) var(--space-lg);
            font-size: var(--font-size-small);
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: var(--color-muted);
            font-weight: var(--font-weight-bold);
            border-bottom: 1px solid var(--color-border);
            text-align: start;
        }

        td {
            padding: var(--space-md) var(--space-lg);
            font-size: var(--font-size-body);
            border-bottom: 1px solid var(--color-row-line);
            color: var(--color-white);
        }

        tr:hover td { background: var(--color-hover-tint); }

        /* Badges */
        .badge {
            display: inline-block;
            padding: var(--space-xxs) var(--space-compact);
            border-radius: var(--radius-xs);
            font-size: var(--font-size-small);
            font-weight: var(--font-weight-bold);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-active, .badge-success {
            background: var(--color-success-tint);
            color: var(--color-success);
            border: 1px solid var(--color-success-line);
        }

        .badge-inactive, .badge-danger {
            background: var(--color-danger-tint);
            color: var(--color-danger-text);
            border: 1px solid var(--color-danger-line);
        }

        .badge-gold {
            background: var(--color-gold-tint);
            color: var(--color-gold);
            border: 1px solid var(--color-border);
        }

        /* Alerts */
        .alert {
            padding: var(--space-md) var(--space-lg);
            border-radius: var(--radius-xs);
            margin-bottom: var(--space-lg);
            font-size: var(--font-size-body);
            font-weight: var(--font-weight-semibold);
        }

        .alert-success { background: var(--color-success-tint); color: var(--color-success); border: 1px solid var(--color-success-line); }
        .alert-error { background: var(--color-danger-tint); color: var(--color-danger-text); border: 1px solid var(--color-danger-line); }
        .alert-warning { background: var(--color-surface-light); color: var(--color-gold); border: 1px solid var(--color-gold-line); }

        /* Buttons */
        .btn-gold {
            background: linear-gradient(135deg, var(--color-gold), var(--color-bronze));
            color: var(--color-on-accent);
            padding: var(--space-compact) var(--space-lg);
            border-radius: var(--radius-xs);
            font-size: var(--font-size-secondary);
            font-weight: var(--font-weight-bold);
            text-decoration: none;
            border: none;
            cursor: pointer;
            display: inline-block;
            transition: opacity var(--duration-fast);
        }
        .btn-gold:hover { opacity: 0.9; }

        .btn-outline {
            background: transparent;
            color: var(--color-gold);
            border: 1px solid var(--color-gold-dim);
            padding: var(--space-compact) var(--space-md);
            border-radius: var(--radius-xs);
            font-size: var(--font-size-secondary);
            font-weight: var(--font-weight-semibold);
            text-decoration: none;
            cursor: pointer;
            display: inline-block;
            transition: background var(--duration-fast), border-color var(--duration-fast);
        }
        .btn-outline:hover { background: var(--color-gold-tint); border-color: var(--color-gold); }

        .btn-danger {
            background: transparent;
            color: var(--color-danger);
            border: 1px solid var(--color-danger);
            padding: var(--space-compact) var(--space-md);
            border-radius: var(--radius-xs);
            font-size: var(--font-size-secondary);
            font-weight: var(--font-weight-semibold);
            cursor: pointer;
        }
        .btn-outline.btn-outline-danger { color: var(--color-danger); border-color: var(--color-danger); }
        .btn-outline.btn-outline-success { color: var(--color-success); border-color: var(--color-success); }

        /* Forms */
        .panel-body { padding: var(--space-lg); }
        .muted { color: var(--color-muted); font-size: var(--font-size-label); }
        .stack { display: flex; flex-direction: column; gap: var(--space-sm); }
        .row-actions { display: flex; flex-wrap: wrap; gap: var(--space-compact); align-items: center; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-sm); align-items: end; }
        .form-label { display: block; font-size: var(--font-size-small); font-weight: var(--font-weight-bold); text-transform: uppercase; letter-spacing: 0.6px; color: var(--color-muted); margin-bottom: var(--space-xxs); }
        .form-field, .field {
            padding: var(--space-compact) var(--space-md);
            background: var(--color-background);
            border: 1px solid var(--color-border-input);
            border-radius: var(--radius-xs);
            color: var(--color-white);
            font-family: inherit;
            font-size: var(--font-size-secondary);
        }
        .field-compact { padding: var(--space-xxs) var(--space-compact); }
        .form-field { width: 100%; }
        .form-field:focus, .field:focus { border-color: var(--color-gold-light); }
        .form-field[hidden], .field-wrap[hidden] { display: none; }
        .filter-bar { display: flex; gap: var(--space-sm); flex-wrap: wrap; align-items: center; }

        .builder-day, .builder-item {
            background: var(--color-surface-light);
            border: 1px solid var(--color-border);
            border-radius: var(--radius-sm);
            padding: var(--space-md);
            margin-bottom: var(--space-md);
        }
        .builder-item { background: var(--color-surface); padding: var(--space-sm); margin-bottom: var(--space-sm); }
        .builder-title { font-size: var(--font-size-body); font-weight: var(--font-weight-bold); color: var(--color-gold); margin-bottom: var(--space-sm); }

        /* Empty state */
        .empty-state { text-align: center; color: var(--color-muted); padding: var(--space-xl) var(--space-lg); font-size: var(--font-size-body); }
        .empty-state-title { color: var(--color-white); font-weight: var(--font-weight-bold); margin-bottom: var(--space-xs); }
        .empty-state-body { font-size: var(--font-size-secondary); }
        .empty-state-action { margin-top: var(--space-md); }

        /* Pagination (resources/views/pagination/dashboard.blade.php) */
        .pagination { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: var(--space-md); }
        .pagination-summary { font-size: var(--font-size-secondary); color: var(--color-muted); }
        .pagination-list { list-style: none; display: flex; flex-wrap: wrap; gap: var(--space-xxs); }
        .pagination-link { display: inline-block; min-width: 36px; padding: var(--space-compact) var(--space-sm); text-align: center; border: 1px solid var(--color-border); border-radius: var(--radius-xs); color: var(--color-white); font-size: var(--font-size-secondary); text-decoration: none; }
        a.pagination-link:hover { background: var(--color-surface-light); }
        .pagination-current { background: var(--color-gold-tint); color: var(--color-gold-light); border-color: var(--color-gold-dim); font-weight: var(--font-weight-bold); }
        .pagination-disabled { color: var(--color-muted); opacity: 0.6; }

        /* Utilities (token based; replace inline style attributes) */
        .flex { display: flex; }
        .inline { display: inline; }
        .flex-wrap { flex-wrap: wrap; }
        .flex-col { flex-direction: column; }
        .flex-1 { flex: 1; }
        .items-center { align-items: center; }
        .gap-xs { gap: var(--space-xs); }
        .gap-compact { gap: var(--space-compact); }
        .gap-sm { gap: var(--space-sm); }
        .gap-md { gap: var(--space-md); }
        .mb-hairline { margin-bottom: var(--space-hairline); }
        .mb-xs { margin-bottom: var(--space-xs); }
        .mb-compact { margin-bottom: var(--space-compact); }
        .mb-sm { margin-bottom: var(--space-sm); }
        .mb-md { margin-bottom: var(--space-md); }
        .mb-lg { margin-bottom: var(--space-lg); }
        .mt-xs { margin-top: var(--space-xs); }
        .mt-compact { margin-top: var(--space-compact); }
        .mt-lg { margin-top: var(--space-lg); }
        .m-inset { margin: var(--space-md) var(--space-lg) 0; }
        .p-md { padding: var(--space-md); }
        .p-lg { padding: var(--space-lg); }
        .p-xl { padding: var(--space-xl); }
        .p-row { padding: var(--space-md) var(--space-lg); }
        .px-lg { padding-inline: var(--space-lg); }
        .pb-sm { padding-bottom: var(--space-sm); }
        .text-center { text-align: center; }
        .text-end { text-align: end; }
        .text-muted { color: var(--color-muted); }
        .text-gold { color: var(--color-gold); }
        .text-primary { color: var(--color-white); }
        .fs-small { font-size: var(--font-size-small); }
        .fs-label { font-size: var(--font-size-label); }
        .fs-secondary { font-size: var(--font-size-secondary); }
        .fs-body { font-size: var(--font-size-body); }
        .fs-heading-large { font-size: var(--font-size-heading-large); }
        .fw-bold { font-weight: var(--font-weight-bold); }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .code-display { font-size: var(--font-size-title-large); letter-spacing: 1px; user-select: all; }
        .w-auto { width: auto; }
        .w-sm { width: 100px; }
        .w-md { width: 130px; }
        .minw-sm { min-width: 240px; }
        .minw-md { min-width: 320px; }
        .maxw-sm { max-width: 320px; }
        .maxw-md { max-width: 420px; }
        .maxw-lg { max-width: 520px; }
        .btn-compact { padding: var(--space-compact) var(--space-md); }
        .btn-small { padding: var(--space-xxs) var(--space-sm); font-size: var(--font-size-label); }
        .btn-xs { padding: var(--space-xxs) var(--space-sm); font-size: var(--font-size-label); }
        button:disabled, .btn-disabled { opacity: 0.4; cursor: not-allowed; pointer-events: none; }

        /* Reduced motion: no transforms, near-zero transition and animation durations */
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
            .kpi-card:hover { transform: none; }
        }

        @media print {
            .sidebar, .topbar, .no-print, .skip-link { display: none !important; }
            body { background: var(--color-print-paper) !important; color: var(--color-print-ink) !important; }
            .main-wrapper { margin: 0 !important; }
            .table-card { border: 0 !important; background: var(--color-print-paper) !important; box-shadow: none !important; }
            td, th, .table-title { color: var(--color-print-ink) !important; background: transparent !important; }
        }
    </style>
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="brand-header">
            <div class="spartan-icon" aria-hidden="true">Ω</div>
            <div>
                <div class="brand-title">ONE MORE REP</div>
                <div class="brand-subtitle">
                    @if(Auth::user()->isSuperAdmin())
                        SUPER ADMIN CONSOLE
                    @else
                        COACH SUITE
                    @endif
                </div>
            </div>
        </div>

        <nav aria-label="Main navigation"><ul class="nav-menu">
            @if(Auth::user()->isSuperAdmin())
                <li class="nav-item {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <a href="{{ route('admin.dashboard') }}"><span aria-hidden="true">📊</span> Global Analytics</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.users*') ? 'active' : '' }}">
                    <a href="{{ route('admin.users') }}"><span aria-hidden="true">👥</span> Users Directory</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.relationships*') ? 'active' : '' }}">
                    <a href="{{ route('admin.relationships') }}"><span aria-hidden="true">🤝</span> Coach Assignments</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.exercises*') ? 'active' : '' }}">
                    <a href="{{ route('admin.exercises') }}"><span aria-hidden="true">📚</span> Exercise Library</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.exercise-requests*') ? 'active' : '' }}">
                    <a href="{{ route('admin.exercise-requests') }}"><span aria-hidden="true">💪</span> Exercise Requests</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.audit*') ? 'active' : '' }}">
                    <a href="{{ route('admin.audit') }}"><span aria-hidden="true">🧾</span> Audit Log</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.subscription-plans*') ? 'active' : '' }}">
                    <a href="{{ route('admin.subscription-plans') }}"><span aria-hidden="true">💳</span> Subscription Plans</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.payments*') ? 'active' : '' }}">
                    <a href="{{ route('admin.payments') }}"><span aria-hidden="true">💰</span> Payments</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.discounts*') ? 'active' : '' }}">
                    <a href="{{ route('admin.discounts') }}"><span aria-hidden="true">🏷️</span> Discounts</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.receipts*') ? 'active' : '' }}">
                    <a href="{{ route('admin.receipts') }}"><span aria-hidden="true">🧾</span> Receipts</a>
                </li>
                <li class="nav-item {{ request()->routeIs('admin.activation-codes*') ? 'active' : '' }}">
                    <a href="{{ route('admin.activation-codes') }}"><span aria-hidden="true">🎟️</span> Activation Codes</a>
                </li>
            @elseif(Auth::user()->isCoach())
                <li class="nav-item {{ request()->routeIs('coach.dashboard') ? 'active' : '' }}">
                    <a href="{{ route('coach.dashboard') }}"><span aria-hidden="true">⚔️</span> Coach Overview</a>
                </li>
                <li class="nav-item {{ request()->routeIs('coach.trainees*') ? 'active' : '' }}">
                    <a href="{{ route('coach.trainees') }}"><span aria-hidden="true">🏋️</span> Trainees Assigned</a>
                </li>
                <li class="nav-item {{ request()->routeIs('coach.programs*') ? 'active' : '' }}">
                    <a href="{{ route('coach.programs') }}"><span aria-hidden="true">📋</span> Workout Programs</a>
                </li>
                <li class="nav-item {{ request()->routeIs('coach.exercises*') ? 'active' : '' }}">
                    <a href="{{ route('coach.exercises') }}"><span aria-hidden="true">💪</span> Exercise Catalog</a>
                </li>
            @endif
        </ul></nav>

        <div class="user-panel">
            <div class="user-info">
                <span class="user-name">{{ Auth::user()->name }}</span>
                <span class="user-role">{{ Auth::user()->roles->pluck('name')->first() }}</span>
            </div>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="btn-logout" title="Sign Out">Sign Out</button>
            </form>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="main-wrapper">
        <header class="topbar">
            <h1 class="page-title">@yield('title', 'Overview')</h1>
            <span class="portal-badge">
                {{ Auth::user()->isSuperAdmin() ? 'Global Administration' : 'Coach Portal' }}
            </span>
        </header>

        <main class="content-body" id="main-content">
            @if(session('success'))
                <x-alert type="success">{{ session('success') }}</x-alert>
            @endif
            @if(session('error'))
                <x-alert type="error">{{ session('error') }}</x-alert>
            @endif

            @if(isset($coachCanManage) && $coachCanManage === false)
                <x-alert type="warning">
                    Your coach subscription has expired. You can still view your trainees, programs and history, but creating or changing programs, assignments and schedules is disabled until you renew.
                </x-alert>
            @endif

            @yield('content')
        </main>
    </div>
    <script nonce="{{ $cspNonce ?? '' }}">
        document.addEventListener('submit', function (event) {
            var message = event.target && event.target.getAttribute && event.target.getAttribute('data-confirm');
            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
        document.addEventListener('click', function (event) {
            var el = event.target.closest ? event.target.closest('[data-action="print"]') : null;
            if (el) {
                window.print();
            }
        });
    </script>
</body>
</html>
