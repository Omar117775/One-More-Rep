<!DOCTYPE html>
@php
    $isRtl = in_array(app()->getLocale(), ['ar'], true);
    $authUser = Auth::user();
    $isAdminPortal = $authUser->isSuperAdmin();
    $roleName = $authUser->roles->pluck('name')->first();
    $initial = mb_strtoupper(mb_substr(trim((string) $authUser->name), 0, 1)) ?: '?';

    // Navigation. Routes and active patterns are unchanged; grouping and icons are presentation only.
    if ($isAdminPortal) {
        $navGroups = [
            ['label' => __('Overview'), 'items' => [
                ['admin.dashboard', 'admin.dashboard', 'chart', __('Global Analytics')],
                ['admin.audit', 'admin.audit*', 'file', __('Audit Log')],
            ]],
            ['label' => __('People'), 'items' => [
                ['admin.users', 'admin.users*', 'users', __('Users Directory')],
                ['admin.relationships', 'admin.relationships*', 'link', __('Coach Assignments')],
                ['admin.coach-prices', 'admin.coach-prices*', 'tag', __('Coach Prices')],
            ]],
            ['label' => __('Training'), 'items' => [
                ['admin.exercises', 'admin.exercises*', 'book', __('Exercise Library')],
                ['admin.exercise-requests', 'admin.exercise-requests*', 'dumbbell', __('Exercise Requests')],
            ]],
            ['label' => __('Nutrition'), 'items' => [
                ['admin.nutrition', 'admin.nutrition*', 'leaf', __('Nutrition Plans')],
                ['admin.foods', 'admin.foods*', 'database', __('Food Database')],
                ['admin.food-aliases', 'admin.food-aliases*', 'tag', __('Food Aliases')],
                ['admin.knowledge', 'admin.knowledge*', 'book', __('Knowledge Base')],
            ]],
            ['label' => __('Billing'), 'items' => [
                ['admin.subscription-plans', 'admin.subscription-plans*', 'card', __('Subscription Plans')],
                ['admin.payments', 'admin.payments*', 'coin', __('Payments')],
                ['admin.vouchers', 'admin.vouchers*', 'percent', __('Vouchers')],
                ['admin.discounts', 'admin.discounts*', 'percent', __('Legacy Discounts')],
                ['admin.receipts', 'admin.receipts*', 'file', __('Receipts')],
            ]],
            ['label' => __('Activation'), 'items' => [
                ['admin.activation-codes', 'admin.activation-codes*', 'key', __('Activation Codes')],
                ['admin.activation-batches', 'admin.activation-batches*', 'package', __('Code Batches')],
                ['admin.activation-requests', 'admin.activation-requests*', 'inbox', __('Activation Requests')],
            ]],
        ];
    } else {
        $navGroups = [
            ['label' => __('Coaching'), 'items' => [
                ['coach.dashboard', 'coach.dashboard', 'home', __('Coach Overview')],
                ['coach.trainees', 'coach.trainees*', 'users', __('Trainees Assigned')],
                ['coach.programs', 'coach.programs*', 'clipboard', __('Workout Programs')],
                ['coach.exercises', 'coach.exercises*', 'dumbbell', __('Exercise Catalog')],
            ]],
            ['label' => __('Account'), 'items' => [
                ['coach.subscription', 'coach.subscription*', 'key', __('Subscription')],
            ]],
        ];
    }
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', __('Dashboard')) — ONE MORE REP</title>
    @include('partials.ui-shared')
    <style id="dashboard-components" nonce="{{ $cspNonce ?? '' }}">
        body { display: flex; min-height: 100vh; }
        .icon { width: 20px; height: 20px; flex: none; }

        /* ---------- Sidebar ---------- */
        .sidebar {
            width: var(--sidebar-width);
            background: var(--color-nav);
            color: var(--color-nav-text);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            bottom: 0;
            inset-inline-start: 0;
            z-index: var(--z-sidebar);
            overflow-y: auto;
            overscroll-behavior: contain;
            transition: transform var(--duration-base) var(--ease-standard);
        }

        .brand-header {
            display: flex;
            align-items: center;
            gap: var(--space-3);
            padding: var(--space-5) var(--space-5) var(--space-4);
            min-height: var(--topbar-height);
        }
        .brand-title { font-size: var(--text-md); font-weight: var(--weight-bold); letter-spacing: 0.08em; color: var(--color-nav-text-strong); line-height: 1.2; }
        .brand-subtitle { font-size: var(--text-xs); color: var(--color-nav-muted); font-weight: var(--weight-medium); margin-top: 2px; }

        .nav-scroll { flex: 1; padding: var(--space-2) var(--space-3) var(--space-6); }
        .nav-menu { list-style: none; display: flex; flex-direction: column; gap: 2px; }
        .nav-group-label {
            margin-top: var(--space-4);
            padding: var(--space-2) var(--space-3);
            font-size: var(--text-xs);
            font-weight: var(--weight-semibold);
            letter-spacing: var(--tracking-label);
            text-transform: uppercase;
            color: var(--color-nav-muted);
        }
        .nav-group-label:first-child { margin-top: 0; }
        .nav-item a {
            position: relative;
            display: flex;
            align-items: center;
            gap: var(--space-3);
            padding: var(--space-2) var(--space-3);
            min-height: var(--touch-target);
            border-radius: var(--radius-md);
            color: var(--color-nav-text);
            text-decoration: none;
            font-size: var(--text-base);
            font-weight: var(--weight-medium);
            transition: color var(--duration-fast) var(--ease-standard), background-color var(--duration-fast) var(--ease-standard);
        }
        .nav-item a:hover { color: var(--color-nav-text-strong); background: var(--color-nav-raised); }
        .nav-item.active a { color: var(--color-nav-text-strong); background: var(--color-nav-active); font-weight: var(--weight-semibold); }
        .nav-item.active a::before {
            content: '';
            position: absolute;
            inset-inline-start: calc(-1 * var(--space-3));
            top: 10px;
            bottom: 10px;
            width: 3px;
            border-radius: var(--radius-pill);
            background: var(--color-accent-light);
        }
        .sidebar a:focus-visible { outline-color: var(--color-nav-text-strong); }
        .nav-backdrop { display: none; }

        /* ---------- Main ---------- */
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
            gap: var(--space-4);
            padding-inline: var(--space-8);
            position: sticky;
            top: 0;
            z-index: var(--z-sticky);
        }
        .nav-toggle { display: none; }
        .page-title {
            flex: 1;
            min-width: 0;
            font-size: var(--text-2xl);
            font-weight: var(--weight-bold);
            letter-spacing: -0.01em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .portal-badge {
            flex: none;
            padding: 2px var(--space-3);
            border-radius: var(--radius-pill);
            background: var(--color-primary-tint);
            color: var(--color-primary-text);
            border: 1px solid var(--color-primary-line);
            font-size: var(--text-xs);
            font-weight: var(--weight-semibold);
            white-space: nowrap;
        }
        .user-panel { flex: none; display: flex; align-items: center; gap: var(--space-3); min-width: 0; }
        .user-avatar {
            width: 36px;
            height: 36px;
            flex: none;
            display: grid;
            place-items: center;
            border-radius: var(--radius-pill);
            background: var(--color-nav);
            color: var(--color-nav-text-strong);
            font-weight: var(--weight-bold);
            font-size: var(--text-base);
        }
        .user-info { display: flex; flex-direction: column; min-width: 0; max-width: 220px; line-height: 1.25; }
        .user-name { font-size: var(--text-sm); font-weight: var(--weight-semibold); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .user-role { font-size: var(--text-xs); color: var(--color-text-muted); text-transform: capitalize; }
        .btn-logout { gap: var(--space-2); }
        .btn-logout .icon { width: 16px; height: 16px; }
        .visually-hidden {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip-path: inset(50%);
            white-space: nowrap;
        }

        .content-body { padding: var(--space-8); flex: 1; min-width: 0; width: 100%; max-width: var(--content-max); margin-inline: auto; }

        /* ---------- Page header ---------- */
        .page-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: var(--space-4);
            margin-bottom: var(--space-6);
        }
        .page-header-title { font-size: var(--text-3xl); font-weight: var(--weight-bold); letter-spacing: -0.01em; }
        .page-header-subtitle { font-size: var(--text-base); color: var(--color-text-muted); margin-top: var(--space-1); }

        /* ---------- Stat tiles ---------- */
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: var(--space-4); margin-bottom: var(--space-6); }
        .kpi-card {
            background: var(--color-surface);
            border: 1px solid var(--color-border);
            border-radius: var(--radius-lg);
            padding: var(--space-5) var(--space-6);
            box-shadow: var(--shadow-sm);
            border-block-start: 3px solid var(--color-primary);
            min-width: 0;
        }
        .kpi-card:nth-child(4n+2) { border-block-start-color: var(--color-accent); }
        .kpi-card:nth-child(4n+3) { border-block-start-color: var(--color-info); }
        .kpi-card:nth-child(4n+4) { border-block-start-color: var(--color-warning); }
        .kpi-label { font-size: var(--text-sm); font-weight: var(--weight-semibold); color: var(--color-text-muted); margin-bottom: var(--space-2); }
        .kpi-value { font-size: var(--text-4xl); font-weight: var(--weight-bold); line-height: 1.1; letter-spacing: -0.02em; font-variant-numeric: tabular-nums; }
        .kpi-sub { font-size: var(--text-sm); color: var(--color-text-muted); margin-top: var(--space-2); }

        /* ---------- Cards (class name table-card kept from existing markup) ---------- */
        .table-card {
            background: var(--color-surface);
            border: 1px solid var(--color-border);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-sm);
            margin-bottom: var(--space-6);
            min-width: 0;
        }
        .table-card > :first-child { border-start-start-radius: inherit; border-start-end-radius: inherit; }
        .table-card > :last-child { border-end-start-radius: inherit; border-end-end-radius: inherit; }
        .table-header {
            padding: var(--space-4) var(--space-6);
            border-bottom: 1px solid var(--color-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: var(--space-3) var(--space-4);
        }
        .table-title { font-size: var(--text-lg); font-weight: var(--weight-semibold); min-width: 0; }
        .panel-body { padding: var(--space-6); }

        /* ---------- Tables ---------- */
        .table-scroll {
            overflow-x: auto;
            max-width: 100%;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: thin;
            scrollbar-color: var(--color-border-strong) var(--color-surface-sunken);
            /* Edge shadows appear only while there is more content to scroll to */
            background:
                linear-gradient(to right, var(--color-surface) 30%, transparent) 0 0 / 40px 100% no-repeat local,
                linear-gradient(to left, var(--color-surface) 30%, transparent) 100% 0 / 40px 100% no-repeat local,
                linear-gradient(to right, var(--color-border-strong), transparent) 0 0 / 14px 100% no-repeat scroll,
                linear-gradient(to left, var(--color-border-strong), transparent) 100% 0 / 14px 100% no-repeat scroll;
        }
        /* Columns keep their natural width (cells are capped at 360px and wrap inside); the card scrolls horizontally when they do not fit */
        .table-scroll > table { width: max-content; min-width: 100%; }
        table { width: 100%; border-collapse: collapse; text-align: start; }
        th {
            background: var(--color-surface-subtle);
            padding: var(--space-3) var(--space-4);
            font-size: var(--text-xs);
            text-transform: uppercase;
            letter-spacing: var(--tracking-label);
            color: var(--color-text-muted);
            font-weight: var(--weight-semibold);
            border-bottom: 1px solid var(--color-border);
            text-align: start;
            white-space: nowrap;
        }
        td {
            padding: var(--space-3) var(--space-4);
            font-size: var(--text-base);
            border-bottom: 1px solid var(--color-border);
            vertical-align: middle;
            font-variant-numeric: tabular-nums;
            overflow-wrap: break-word;
            max-width: 360px; /* long names and emails wrap inside the cell instead of widening the table */
        }
        th:first-child, td:first-child { padding-inline-start: var(--space-6); }
        th:last-child, td:last-child { padding-inline-end: var(--space-6); }
        tbody tr:nth-child(even) td { background: var(--color-row-stripe); }
        tbody tr:hover td { background: var(--color-row-hover); }
        tbody tr:last-child td { border-bottom: 0; }
        td a { font-weight: var(--weight-medium); }
        td .badge + .badge { margin-inline-start: var(--space-1); }
        tbody th { width: 28%; min-width: 150px; white-space: normal; }
        .num, td.num, th.num { text-align: end; }

        /* ---------- Filter bar ---------- */
        .filter-bar { display: flex; gap: var(--space-2); flex-wrap: wrap; align-items: center; min-width: 0; }
        .filter-bar > .field, .filter-bar > select, .filter-bar > input { flex: 1 1 160px; min-width: 0; }
        /* Inline form rows: fields share the row and keep room for their placeholder text */
        /* Row layouts only: in a column flex the 200px basis would become the field HEIGHT. */
        .flex:not(.flex-col) > .field:not(.w-sm):not(.w-md), .row-actions > .field:not(.w-sm):not(.w-md) { flex: 1 1 200px; min-width: 0; }

        /* ---------- Layout helpers used by views ---------- */
        .muted { color: var(--color-text-muted); font-size: var(--text-sm); }
        .stack { display: flex; flex-direction: column; gap: var(--space-3); }
        .row-actions { display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: var(--space-3); align-items: end; }
        details > summary { cursor: pointer; width: fit-content; }
        details[open] > summary { margin-bottom: var(--space-2); }
        .builder-day, .builder-item {
            background: var(--color-surface-subtle);
            border: 1px solid var(--color-border);
            border-radius: var(--radius-lg);
            padding: var(--space-4);
            margin-bottom: var(--space-4);
        }
        .builder-item { background: var(--color-surface); padding: var(--space-3); margin-bottom: var(--space-3); border-radius: var(--radius-md); }
        .food-picker { margin-bottom: var(--space-3); }
        .food-results { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-bottom: var(--space-3); }
        .builder-title { font-size: var(--text-base); font-weight: var(--weight-semibold); color: var(--color-primary-text); margin-bottom: var(--space-3); }

        .empty-state { text-align: center; color: var(--color-text-muted); padding: var(--space-10) var(--space-6); font-size: var(--text-base); }
        .empty-state-title { color: var(--color-text); font-weight: var(--weight-semibold); margin-bottom: var(--space-1); font-size: var(--text-lg); }
        .empty-state-body { font-size: var(--text-base); }
        .empty-state-action { margin-top: var(--space-4); }

        /* Error / unavailable state inside a page */
        .error-state { text-align: center; padding: var(--space-10) var(--space-6); color: var(--color-danger-text); background: var(--color-danger-tint); border: 1px solid var(--color-danger-line); border-radius: var(--radius-lg); }

        /* ---------- Pagination (resources/views/pagination/dashboard.blade.php) ---------- */
        .pagination { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: var(--space-3); }
        .pagination-summary { font-size: var(--text-sm); color: var(--color-text-muted); }
        .pagination-list { list-style: none; display: flex; flex-wrap: wrap; gap: var(--space-1); }
        .pagination-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            min-height: 36px;
            padding: var(--space-1) var(--space-3);
            border: 1px solid var(--color-border);
            border-radius: var(--radius-md);
            background: var(--color-surface);
            color: var(--color-text-secondary);
            font-size: var(--text-sm);
            font-weight: var(--weight-medium);
            text-decoration: none;
        }
        a.pagination-link:hover { background: var(--color-surface-sunken); color: var(--color-text); }
        .pagination-current { background: var(--color-primary); color: var(--color-text-inverse); border-color: var(--color-primary); font-weight: var(--weight-semibold); }
        .pagination-disabled { color: var(--color-text-muted); opacity: 0.6; }

        /* ---------- Utilities (token based; replace inline style attributes) ---------- */
        .flex { display: flex; }
        .inline { display: inline; }
        .flex-wrap { flex-wrap: wrap; }
        .flex-col { flex-direction: column; }
        .flex-1 { flex: 1; }
        .items-center { align-items: center; }
        .gap-xs { gap: var(--space-1); }
        .gap-compact { gap: var(--space-2); }
        .gap-sm { gap: var(--space-3); }
        .gap-md { gap: var(--space-4); }
        .mb-hairline { margin-bottom: var(--space-1); }
        .mb-xs { margin-bottom: var(--space-1); }
        .mb-compact { margin-bottom: var(--space-2); }
        .mb-sm { margin-bottom: var(--space-3); }
        .mb-md { margin-bottom: var(--space-4); }
        .mb-lg { margin-bottom: var(--space-6); }
        .mt-xs { margin-top: var(--space-1); }
        .mt-compact { margin-top: var(--space-2); }
        .mt-lg { margin-top: var(--space-6); }
        .m-inset { margin: var(--space-4) var(--space-6) 0; }
        .p-md { padding: var(--space-4); }
        .p-lg { padding: var(--space-6); }
        .p-xl { padding: var(--space-8); }
        .p-row { padding: var(--space-4) var(--space-6); }
        .px-lg { padding-inline: var(--space-6); }
        .pb-sm { padding-bottom: var(--space-3); }
        .text-center { text-align: center; }
        .text-end { text-align: end; }
        .text-muted { color: var(--color-text-muted); }
        .text-gold { color: var(--color-primary); font-weight: var(--weight-medium); }
        .text-primary { color: var(--color-text); text-decoration: none; }
        a.text-primary:hover { color: var(--color-primary); text-decoration: underline; }
        .fs-small { font-size: var(--text-xs); }
        .fs-label { font-size: var(--text-sm); }
        .fs-secondary { font-size: var(--text-sm); }
        .fs-body { font-size: var(--text-base); }
        .fs-heading-large { font-size: var(--text-3xl); }
        .fw-bold { font-weight: var(--weight-bold); }
        .code-display { font-size: var(--text-xl); letter-spacing: 0.06em; user-select: all; }
        .w-auto { width: auto; }
        .w-sm { width: 100px; }
        .w-md { width: 130px; max-width: 100%; }
        .minw-sm { min-width: min(240px, 100%); }
        .minw-md { min-width: min(320px, 100%); }
        .maxw-sm { max-width: 320px; }
        .maxw-md { max-width: 420px; }
        .maxw-lg { max-width: 520px; }
        .exercise-thumb { width: 100%; max-width: 240px; height: auto; border-radius: var(--radius-lg); border: 1px solid var(--color-border); }
        .pre-wrap { white-space: pre-wrap; }
        .truncate { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 100%; }

        /* ---------- Responsive ---------- */
        @media (max-width: 1024px) {
            .sidebar { transform: translateX(-100%); box-shadow: none; width: min(var(--sidebar-width), 86vw); }
            [dir="rtl"] .sidebar { transform: translateX(100%); }
            body.nav-open .sidebar { transform: none; box-shadow: var(--shadow-lg); }
            .nav-backdrop { position: fixed; inset: 0; z-index: var(--z-overlay); background: var(--color-overlay); }
            body.nav-open .nav-backdrop { display: block; }
            body.nav-open { overflow: hidden; }
            .main-wrapper { margin-inline-start: 0; }
            .nav-toggle { display: inline-flex; flex: none; }
            .topbar { padding-inline: var(--space-4); gap: var(--space-3); }
            .portal-badge { display: none; }
        }
        @media (max-width: 640px) {
            .content-body { padding: var(--space-4); }
            .page-title { font-size: var(--text-lg); white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; line-height: 1.2; }
            .page-header-title { font-size: var(--text-2xl); }
            .user-info { display: none; }
            .btn-logout .btn-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
            .btn-logout { padding-inline: var(--space-3); }
            .table-header, .p-row, .panel-body { padding-inline: var(--space-4); }
            .p-lg { padding: var(--space-4); }
            .kpi-grid { grid-template-columns: 1fr 1fr; gap: var(--space-3); }
            .kpi-card { padding: var(--space-4); }
            .kpi-value { font-size: var(--text-3xl); }
            .filter-bar { width: 100%; }
            .filter-bar > .field, .filter-bar > select, .filter-bar > input { flex-basis: 100%; }
            .table-header > form, .table-header > .row-actions { width: 100%; }
            .m-inset { margin-inline: var(--space-4); }
        }
        @media (max-width: 420px) {
            .kpi-grid { grid-template-columns: 1fr; }
        }

        @media print {
            .sidebar, .topbar, .no-print, .skip-link, .nav-backdrop { display: none !important; }
            body { background: var(--color-print-paper) !important; color: var(--color-print-ink) !important; display: block; }
            .main-wrapper { margin: 0 !important; }
            .table-card { border: 0 !important; background: var(--color-print-paper) !important; box-shadow: none !important; }
            td, th, .table-title { color: var(--color-print-ink) !important; background: transparent !important; }
        }
    </style>
</head>
<body>
    <a class="skip-link" href="#main-content">{{ __('Skip to main content') }}</a>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar" aria-label="{{ __('Sidebar') }}">
        <div class="brand-header">
            <div class="brand-mark" aria-hidden="true">1R</div>
            <div>
                <div class="brand-title">ONE MORE REP</div>
                <div class="brand-subtitle">{{ $isAdminPortal ? __('Super Admin Console') : __('Coach Suite') }}</div>
            </div>
        </div>

        <nav class="nav-scroll" aria-label="{{ __('Main navigation') }}">
            <ul class="nav-menu">
                @foreach($navGroups as $group)
                    <li class="nav-group-label" role="presentation">{{ $group['label'] }}</li>
                    @foreach($group['items'] as [$routeName, $pattern, $icon, $label])
                        @php $active = request()->routeIs($pattern); @endphp
                        <li class="nav-item {{ $active ? 'active' : '' }}">
                            <a href="{{ route($routeName) }}" @if($active) aria-current="page" @endif><x-icon :name="$icon" /> <span>{{ $label }}</span></a>
                        </li>
                    @endforeach
                @endforeach
            </ul>
        </nav>
    </aside>
    <div class="nav-backdrop" id="nav-backdrop" aria-hidden="true"></div>

    <!-- Main Content -->
    <div class="main-wrapper">
        <header class="topbar">
            <button type="button" class="btn-outline btn-small nav-toggle" id="nav-toggle" aria-controls="sidebar" aria-expanded="false" aria-label="{{ __('Open navigation') }}">
                <x-icon name="menu" />
            </button>
            <h1 class="page-title" title="@yield('title', __('Overview'))">@yield('title', __('Overview'))</h1>
            <span class="portal-badge">
                {{ $isAdminPortal ? __('Global Administration') : __('Coach Portal') }}
            </span>
            @include('partials.locale-switcher')
            <div class="user-panel">
                <span class="user-avatar" aria-hidden="true">{{ $initial }}</span>
                <div class="user-info" title="{{ $authUser->name }}">
                    <span class="user-name">{{ $authUser->name }}</span>
                    <span class="user-role">{{ Label::lower($roleName) }}</span>
                </div>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-outline btn-small btn-logout" title="{{ __('Sign Out') }}"><x-icon name="logout" /><span class="btn-label">{{ __('Sign Out') }}</span></button>
                </form>
            </div>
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
                    {{ __('Your coach subscription has expired. You can still view your trainees, programs and history, but creating or changing programs, assignments and schedules is disabled until you renew.') }}
                    <a href="{{ route('coach.subscription') }}">{{ __('Renew your subscription') }}</a>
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
        (function () {
            var toggle = document.getElementById('nav-toggle');
            var backdrop = document.getElementById('nav-backdrop');
            var sidebar = document.getElementById('sidebar');
            if (!toggle || !backdrop || !sidebar) { return; }
            function setOpen(open) {
                document.body.classList.toggle('nav-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? {{ Js::from(__('Close navigation')) }} : {{ Js::from(__('Open navigation')) }});
                if (open) {
                    var first = sidebar.querySelector('a');
                    if (first) { first.focus(); }
                } else {
                    toggle.focus();
                }
            }
            toggle.addEventListener('click', function () { setOpen(!document.body.classList.contains('nav-open')); });
            backdrop.addEventListener('click', function () { setOpen(false); });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && document.body.classList.contains('nav-open')) { setOpen(false); }
            });
        })();
    </script>
</body>
</html>
