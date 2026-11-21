# Backend dashboard redesign report

Owner-approved full redesign of the Laravel Blade dashboards (Super Admin and Coach), the guest auth pages, error pages and the public account page.
Direction: an independent identity from the dark-gold mobile app. Light, high-contrast content area, deep navy sidebar, indigo primary, teal brand accent, slate neutrals.
No route, controller, validation, authorization, policy, audit, payment/subscription/activation rule or input `name` attribute was changed. Pre-redesign audit: `docs/ui/BACKEND_DASHBOARD_UI_AUDIT.md`.

## 1. Architecture

| File | Role |
|---|---|
| `resources/views/partials/design-tokens.blade.php` | The one `<style id="design-tokens">` block. Only place hex values exist. |
| `resources/views/partials/ui-shared.blade.php` | Fonts, reset, base typography, focus, skip link, buttons, form controls, alerts, badges, loading, reduced motion. Used by every page. |
| `resources/views/partials/ui-standalone.blade.php` | Auth card, error page, public account page styles. |
| `resources/views/layouts/dashboard.blade.php` | Shell (sidebar, top bar, drawer script) and dashboard-only CSS: page header, stat tiles, cards, tables, filter bar, pagination, builder blocks, utilities, responsive rules, print. |
| `resources/views/layouts/standalone.blade.php` | New shared layout for login, forgot and reset password and the error pages. |
| `resources/views/components/icon.blade.php` | New: 22 inline SVG stroke icons (replaces emoji in the navigation). |

Before: five independent copies of tokens and component CSS. After: one token block, one shared primitives block, one dashboard block, one standalone block. Class names used by the 36 admin and 12 coach views are kept (`btn-gold`, `btn-outline`, `badge-gold`, `table-card`, `kpi-card`, `field`, `form-field`, utilities), so no view needed a rewrite; the new identity is applied through CSS.

CSP: no change. Fonts are Inter and Noto Sans Arabic from `fonts.googleapis.com` / `fonts.gstatic.com`, both already allowed (offline or blocked fonts fall back to the system UI stack). Inline `<style>` and `<script>` carry the nonce; no inline `style=""` attributes remain (one was removed from `admin/knowledge/document`). No external JS and no CDN.

## 2. Design system

### Tokens (names are pinned by `DashboardDesignTokenTest`)

| Group | Tokens |
|---|---|
| Surfaces | `--color-page` (page), `--color-surface` (cards), `--color-surface-subtle`, `--color-surface-sunken`, `--color-border`, `--color-border-strong`, `--color-border-input` (3.5:1 on white) |
| Text | `--color-text` (slate 900), `--color-text-secondary`, `--color-text-muted` (5.9:1 on white), `--color-text-inverse` |
| Primary (indigo) | `--color-primary` (6.3:1 with white text), `-hover`, `-active`, `-tint`, `-line`, `-text` |
| Accent (teal) | `--color-accent`, `--color-accent-light`, used only for the brand mark, the active-nav marker and stat-tile variety |
| Semantic | `--color-success`, `--color-warning`, `--color-danger`, `--color-info`, each with `-tint`, `-line`, `-text` (text on tint is 6.4:1 or better) |
| Navigation | `--color-nav`, `-raised`, `-line`, `-text` (8.6:1), `-text-strong`, `-muted`, `-active`, `--color-overlay` |
| Typography | `--font-sans`, `--font-mono`, `--text-xs` 12, `sm` 13, `base` 14, `md` 15, `lg` 16, `xl` 18, `2xl` 20, `3xl` 24, `4xl` 30; weights 400 to 700; `--leading-tight`, `--leading-normal` |
| Spacing | `--space-1` 4, `2` 8, `3` 12, `4` 16, `5` 20, `6` 24, `8` 32, `10` 40, `12` 48; `--control-height` 40, `--control-height-sm` 32, `--touch-target` 44 |
| Radius | `--radius-sm` 6, `md` 8, `lg` 12, `xl` 16, `pill` |
| Elevation | `--shadow-xs`, `sm`, `md`, `lg`, `--shadow-focus` |
| Layering | `--z-sticky` 80, `--z-overlay` 90, `--z-sidebar` 100, `--z-skip` 200 |
| Motion | `--duration-fast` 120 ms, `--duration-base` 200 ms, `--ease-standard`; all transitions drop to 0.01 ms under `prefers-reduced-motion` |
| Layout | `--sidebar-width` 268, `--topbar-height` 64, `--content-max` 1480 |

### Components

| Component | Notes |
|---|---|
| Buttons | primary (`btn-primary`, legacy `btn-gold`), secondary, outline, ghost, danger; sizes lg, default 40 px, compact 36, small 32, xs 28 (44 px on coarse pointers); disabled, `.is-loading` spinner, `btn-block`. Small danger buttons use the quiet tinted style, full-size danger is solid. Also available through `<x-button variant size>`. |
| Fields | text, email, password, number, date, time, select, textarea, file, checkbox, radio (accent coloured); hover, focus ring (`--shadow-focus`), disabled, `aria-invalid` and `.is-invalid`; `.form-group`, `.form-label`, `.form-hint`, `.form-error`. 147 placeholder-only controls received an `aria-label`. |
| Tables | sentence-weight header row, hover, subtle zebra, tabular numerals, `.num` end alignment, cells wrap long values (360 px cap), horizontal scroll container with edge-shadow affordance, key/value tables (`tbody th`). |
| Cards and stat tiles | `.table-card` (`<x-card>`), `.kpi-card` with colour-keyed top rule, page header with actions (`<x-page-header>`). |
| Filter bar | wraps, fields full width under 640 px. |
| Pagination | pill links, current page filled with primary. |
| Badges | active/success, danger/inactive, warning, info, brand (`badge-gold` legacy name), neutral. |
| Alerts | success, error, warning, info with a logical-start accent bar (`role` kept). |
| Empty, error, loading | `.empty-state`, `.error-state`, `.skeleton`, `.is-loading`. |
| Confirmations | unchanged: `data-confirm` on forms (nonce'd listener) and `<details>` for account deletion. No native confirmation was removed. |
| Navigation | grouped sidebar (Overview, People, Training, Nutrition, Billing, Activation for admin; Coaching, Account for coach), active state with `aria-current="page"`, mobile drawer (hamburger, backdrop, Escape, focus moved into the drawer and back), user avatar, name and role, sign-out form (CSRF) in the top bar. |

## 3. Page by page

| Area | Status |
|---|---|
| `layouts/dashboard`, `components/*`, `pagination/dashboard` | Redesigned. `components/icon` and `partials/*`, `layouts/standalone` are new. |
| All 36 `admin/*` views | Redesigned through the shared CSS. Markup edits only: `aria-label` on 147 controls, `pre-wrap` class instead of an inline style (`knowledge/document`), wider bulk-revoke reason field (`activation-codes/index`). |
| All 12 `coach/*` views | Redesigned through the shared CSS (no markup edits). |
| `auth/login`, `forgot-password`, `reset-password` | Rewritten on `layouts/standalone`: same fields, `name`s, CSRF, referrer policy meta on the reset pages, errors and status flash; now RTL aware. |
| `errors/*` (403, 404, 419, 429, 500) | Restyled through `errors/layout` (now on `layouts/standalone`); `$errors` and session are not touched on error pages. |
| `account/*` | Restyled (`account/layout` on the shared partials; delete button is now `btn-danger`). |
| `welcome` | Unchanged: stock Laravel page, not part of the dashboards. |
| Admin overview and coach overview | Stat tiles. The controllers pass counts only (no series), so no charts were invented. |
| Reports and Settings pages | Do not exist; none added. |

## 4. Responsive results (after screenshots, `docs/ui/snapshots/after-png/<width>/`)

| Width | Result |
|---|---|
| 1920 | Content is centred at 1480 px max width; sidebar fixed. No page overflow. |
| 1366 | Sidebar plus content; tables fit; the deliberately extreme user row (130-character email, 90-character name) makes the users table scroll horizontally inside its card with a visible edge shadow, the page itself never overflows. |
| 768 | Sidebar becomes a drawer behind a hamburger; stat tiles in a 2 by 2 grid; tables scroll inside their cards. |
| 390 | One-column layout, top bar shows menu, title (two lines), avatar and a sign-out icon button; stat tiles stack; forms single column; tables scroll inside their cards; builders (program and nutrition) stack their fields. |

No horizontal page overflow, clipped control or overlapping element was observed in the representative set below at the four widths (visual inspection of the PNGs; there is no automated overflow assertion). Wide content scrolls inside its own card. Long names and emails wrap inside table cells or detail rows (`admin-users.show-longname`, `coach-trainees.show-longname`); the user list header and detail pages show the full value.

Representative pages inspected at each width: admin overview, users list, user detail and long-name detail, subscription plans (list and detail), activation codes, payments list and detail, receipts, relationships, audit log, foods, knowledge document, coach dashboard, trainee detail, program create and edit, nutrition edit, subscription, login, 403.

## 5. RTL results

`admin-users-rtl`, `admin-dashboard-rtl`, `coach-dashboard-rtl`, `coach-programs.edit-rtl`, `guest-login-rtl` at all widths: sidebar on the right, drawer opens from the right, hamburger on the right, tables and stat tiles right aligned, table column order reversed, scroll shadows symmetric, form labels and inputs right aligned. All spacing uses logical properties; `DashboardDesignTokenTest` fails on any physical `margin-left/right`, `padding-left/right` or `left:`/`right:` offsets.

## 6. Before and after (key pages)

| Page | Before (1366) | After (1366) | After (390) |
|---|---|---|---|
| Admin overview | `before-png/1366/admin-dashboard.png` | `after-png/1366/admin-dashboard.png` | `after-png/390/admin-dashboard.png` |
| Users list | `before-png/1366/admin-users.png` | `after-png/1366/admin-users.png` | `after-png/390/admin-users.png` |
| User detail | `before-png/1366/admin-users.show.png` | `after-png/1366/admin-users.show.png` | `after-png/390/admin-users.show.png` |
| Subscription plans | `before-png/1366/admin-subscription-plans.png` | `after-png/1366/admin-subscription-plans.png` | `after-png/390/admin-subscription-plans.png` |
| Activation codes | `before-png/1366/admin-activation-codes.png` | `after-png/1366/admin-activation-codes.png` | `after-png/390/admin-activation-codes.png` |
| Payments, receipts | `before-png/1366/admin-payments.png`, `admin-receipts.show.png` | same names under `after-png/1366/` | same names under `after-png/390/` |
| Relationships | `before-png/1366/admin-relationships.png` | `after-png/1366/admin-relationships.png` | `after-png/390/admin-relationships.png` |
| Audit log | `before-png/1366/admin-audit.png` | `after-png/1366/admin-audit.png` | `after-png/390/admin-audit.png` |
| Coach dashboard | `before-png/1366/coach-dashboard.png` | `after-png/1366/coach-dashboard.png` | `after-png/390/coach-dashboard.png` |
| Trainee detail | `before-png/1366/coach-trainees.show.png` | `after-png/1366/coach-trainees.show.png` | `after-png/390/coach-trainees.show.png` |
| Program create and edit | `before-png/1366/coach-programs.create.png`, `coach-programs.edit.png` | same names under `after-png/1366/` | same names under `after-png/390/` |
| Nutrition editor | `before-png/1366/coach-nutrition.edit.png` | `after-png/1366/coach-nutrition.edit.png` | `after-png/390/coach-nutrition.edit.png` |
| Login | `before-png/1366/guest-login.png` | `after-png/1366/guest-login.png` | `after-png/390/guest-login.png` |
| Mobile drawer open | n/a (none existed) | n/a | `after-png/390/admin-dashboard-drawer.png`, `coach-dashboard-drawer.png` |

All paths are relative to `docs/ui/snapshots/`. HTML for each page is next to the PNG folders (`before/`, `after/`).

## 7. Tests

| Check | Result |
|---|---|
| `php artisan test --compact` (full suite) | pass, 1820 of 1820 tests, 16977 assertions |
| `vendor/bin/pint --test` | pass |
| `vendor/bin/phpstan analyse --no-progress --memory-limit=1G` | pass, 0 errors |
| `vendor/bin/phpunit tests/Visual/DashboardSnapshotTest.php` with `SNAPSHOT_DIR` set | pass; writes 62 HTML files; skipped when `SNAPSHOT_DIR` is not set |

`tests/Feature/DashboardDesignTokenTest.php` changes: the assertion that pinned the mobile gold, bronze and red values (`--color-gold: #C6A15B;` and two more) was replaced by an assertion that the new token names exist and that no gold token remains (owner decision supersedes it). Kept unchanged: hex only inside the token block, no inline style attributes, accessibility foundations (skip link, `:focus-visible`, `main`, reduced motion), `dir="ltr"` and RTL switch, logical-property guard, pager without inline styles. Added: navigation drawer, `aria-current`, CSRF logout form; and a guard that login, forgot and reset password, account and 404 pages use the shared token block with no stray hex and no inline styles. No other test was loosened or removed; no view test needed a change.

## 8. Known limitations

- The 390 px screenshots are rendered in a 390 px iframe inside a 500 px canvas (headless Chrome minimum width). The grey strip to the right is the wrapper, not the page.
- The drawer-open screenshots apply the `nav-open` body class statically; the JavaScript toggle itself was verified by reading the markup and script, not by a browser automation test.
- Tables with many columns scroll horizontally inside their card at 768 and 390 px (with an edge-shadow affordance) instead of reflowing into stacked cards.
- Confirmations still use the browser `confirm()` dialog; no custom modal was added (the spec said to keep the existing behaviour).
- Inter and Noto Sans Arabic load from Google Fonts (already allowed by the CSP); without network access the system UI stack is used.
- Line endings: 15 view and test files that had CRLF line endings in the working tree were normalised to LF to match `.gitattributes` (`eol=lf`); this does not show in `git diff`.
- The `welcome` page and the mobile app are untouched.

## Independent verification (main session, 2026-11-16)

### Page-level overflow
`docs/ui/tools/overflow_check.py` loads every snapshot in headless Chrome and compares `scrollWidth` with `innerWidth`.

| Version | Width(s) | Checks | Overflowing pages |
|---|---|---|---|
| After | 1920 / 1366 / 768 | 186 page-widths | **0** |
| Before | 768 | 60 | 1 (`coach-trainees.show-longname`, 757 px > 750 px) |

Wide tables scroll inside their card by design; only page-level overflow counts as a defect. 390 px was inspected visually from the PNGs, because headless Chrome will not size a window below about 500 px.

### Mobile drawer JavaScript
A real-engine probe (headless Chrome, 390 px) clicked `#nav-toggle` and then pressed Escape. Observed:
- before the click: closed, `aria-expanded=false`;
- after the click: `body.nav-open`, `aria-expanded=true`;
- after Escape: closed, `aria-expanded=false`.

### Visual review
Before/after composites are in `docs/ui/compare/`:
- `admin-dashboard-1366.png`
- `admin-users-1366.png`
- `login-coach-rtl.png`
- `mobile-390.png`

### Defect found and fixed during review
- **D32 (Low, pre-existing):** the coach trainee page showed a bare "cm / kg" when height and weight are missing. It now shows "— cm / — kg" (`coach/trainees/show.blade.php`). Test: `CoachWebManagementTest::test_trainee_page_shows_dashes_for_missing_physical_stats`.

### Security review
`security-reviewer`: **PASS WITH NOTES (Low only)**. Confirmed:
- POST forms and `@csrf` counts match (72 / 72);
- auth field names, the reset token and `no-referrer` are kept; logout is POST with CSRF;
- there are no inline handlers or `style=` attributes, and every script and style is nonce'd;
- the only external origins are Google Fonts, which the CSP already allows;
- the only `{!! !!}` is the hard-coded icon map;
- error pages render no exception details.

Notes acted on:
- the snapshot directory is now created with mode 0755;
- schema-keyword stripping (AI) now runs only at schema level.

Left for the owner: whether to commit `docs/ui/snapshots/` (synthetic data only; it includes meaningless test-session CSRF tokens). Add it to `.gitignore` if it shouldn't be committed.

### Remaining limitations
- No live browser test with real admin or coach accounts: no Super Admin token exists and accounts are not created without approval.
- The dashboards are restyled but **not translated**: Arabic sets `dir=rtl` and mirrors the layout, but labels stay English, as before.
- The overviews have stat tiles but no charts, because no time-series data is passed by the controllers (none invented).
