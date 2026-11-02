# Web Dashboard Design Audit and M8 Foundation (coach + super admin)

Scope: Blade views under `resources/views/{layouts,admin,coach}`. Canonical token
spec: `mobile/docs/design/DESIGN_TOKENS.md` (names and values mirrored as CSS
custom properties). Auth pages (`resources/views/auth/*`) were audited but not
changed. No feature screen was redesigned; only values, classes and markup
structure changed.

## 1. Audit (state before M8)

### Current CSS
- `layouts/dashboard.blade.php`: one 430-line inline `<style>` block, the only
  stylesheet the dashboards load. 16 custom properties with ad hoc names
  (`--deep-black`, `--metallic-gold`, `--neutral-gray`, `--card-surface` ...),
  most values hardcoded again inside rules (rgba tints, `#10B981`, `#EF4444`).
- `resources/css/app.css` + `resources/js/app.js`: Tailwind v4 / Vite entry used
  only by `welcome.blade.php`. The dashboards do not load it (pipeline left as is;
  no npm packages added).
- `auth/{login,forgot-password,reset-password}.blade.php`: each carries its own
  copy of `:root` and CSS (3 duplicates of the token block). Not migrated.

### Inline styles and hardcoded values (admin + coach views)
| Metric | Count (before) |
|---|---|
| `style="..."` attributes | 257 across 27 files (layout: 0) |
| Spacing declarations (padding/margin/gap) in inline styles | 164 |
| `font-size: Npx` in inline styles | 56 |
| Lines with hex or rgba colors | 26 (17 are the copy-pasted `$fieldStyle` string, `#0d0d0d` + `rgba(255,255,255,.15)`) |
| `<style>` blocks in feature views | 1 (`admin/receipts/show` print rules with `#fff`/`#000`) |

Worst files: `admin/users/show.blade.php` (33 attributes, first at line 12),
`admin/discounts/index.blade.php` (19), `coach/exercises/index.blade.php` (17),
`admin/relationships/index.blade.php` and `admin/exercise-requests/index.blade.php`
(15 each). Most repeated: `style="{{ $fieldStyle }}"` (48), `padding: 8px 14px` (20),
empty-row cell style (19+4).

Token drift in the layout versus the Flutter spec: danger `#EF4444` (spec
`#E74C3C`), success `#10B981` (`#2ECC71`), bronze `#9B763B` (`#A27C40`, changed in
M8 for contrast), borders as gold at 18% alpha (spec `#262420`), card surface
`#141414` and hover `#1C1C1C` (spec `#111111` / `#191919`), no spacing, radius,
font-size, weight or motion tokens. Radii 6/8/10/12 and 16 distinct font sizes
(including 13.5, 12.5, 11.5) did not map to the spec scale.

### Duplicated markup patterns (admin + coach)
| Pattern | Occurrences | Notes |
|---|---|---|
| Card (`table-card` + `table-header` + `table-title`) | 46 | header markup repeated in each |
| `<table>` with no scroll wrapper | 32 | wide tables overflow the page on narrow viewports |
| Validation error alert (`@if($errors->any())` + foreach) | 16 | identical block |
| Pagination `{{ $x->links() }}` wrapper | 11 | default Tailwind pagination view, but the dashboards do not load Tailwind, so the output was effectively unstyled |
| Empty table row (`No X found.`) | 29 | 19 distinct inline style strings |
| GET filter forms in card headers | ~12 | same `display:flex; gap` wrapper |
| Buttons | `btn-gold`, `btn-outline`, `btn-danger`, `btn-small` | per-view padding overrides via inline style |

### Missing empty and error states
- Every list view except `admin/payments/show` and `admin/receipts/show` (detail
  pages) already has an `@empty` row, but they were bare centered text with no
  title or next action.
- No page-level error state exists (a failed query shows the framework 500 page).
  Only validation errors and flash alerts are surfaced. Gap, not changed.
- No loading states (server-rendered, acceptable).

### Focus visibility and keyboard access
- No `:focus-visible` rule for links or buttons; `.form-field:focus` used
  `outline: none` and relied on a border color change (gold on dark, 7.8:1, but
  inline-styled filter fields had no focus style at all).
- No skip link; sidebar links were not wrapped in a `<nav>`; emoji icons were not
  hidden from assistive tech; `<main>` had no id.
- Touch/click targets: nav links about 40px high, buttons 26-34px (spec 48dp is a
  mobile target; web buttons left at compact sizes, see gaps).

### Contrast (WCAG 2.1 relative luminance)
Text on `#111111` surface unless noted. Computed with the standard formula.

| Pair | Ratio | Result |
|---|---|---|
| white `#F3F0E8` on `#111111` / `#191919` / `#080808` | 16.58 / 15.44 / 17.59 | pass |
| muted `#929292` on `#111111` / `#191919` | 6.07 / 5.65 | pass |
| gold `#C6A15B` on `#111111` / `#191919` | 7.78 / 7.24 | pass |
| goldLight `#DFC07A` on `#111111` | 10.75 | pass |
| goldLight on gold tint (active nav) | 8.99 | pass |
| onAccent `#080808` on gold / bronze `#A27C40` | 8.25 / 5.24 | pass |
| success `#2ECC71` on `#111111` | 8.98 | pass |
| danger `#E74C3C` on `#111111` / `#191919` | 4.94 / 4.60 | pass |
| warning `#E5A93C` on `#111111` | 9.06 | pass (unused in web yet) |
| goldDim `#7E6430` on `#111111` | 3.37 | fails as text; spec says glow/border only. Used only as the outline-button border (3.37 passes the 3:1 non-text rule) |
| **Before:** old bronze `#9B763B` on `#141414` | 4.43 | fail (fixed by the spec value `#A27C40`, 4.94) |
| **Before:** danger `#EF4444` text on its 15% tint badge | 4.21 | fail |
| **Before:** input border `rgba(255,255,255,.15)` on `#0D0D0D` | 1.49 | fail non-text 3:1 |
| spec border `#262420` on `#111111` | 1.22 | decorative only, not valid as a field boundary |
| danger `#E74C3C` text on its 15% tint | 4.26 | **fail** (alerts, badges, logout hover) |

### prefers-reduced-motion coverage
None. Motion present: `.kpi-card:hover` translateY(-2px) and 0.2s transitions on
nav, buttons, badges. No keyframe animations or JS animation exist.

### RTL / Arabic readiness
- `<html lang="en">` hardcoded, no `dir`.
- Physical properties: `left: 0` and `margin-left` on the sidebar/main layout,
  `border-right` on the sidebar, `text-align: left` on tables, `text-align: right`
  inline (3). The Manrope web font request has no Arabic subset.
- Strings in views are English literals (no `__()` usage); translation is out of
  scope for M8.

## 2. What changed

1. **Token block** (`<style id="design-tokens">`, the only place hex is allowed):
   names are the Flutter token names in kebab-case (`--color-background`,
   `--color-surface`, `--color-surface-light`, `--color-border`, `--color-white`,
   `--color-muted`, `--color-gold`, `--color-gold-light`, `--color-gold-dim`,
   `--color-bronze`, `--color-success`, `--color-danger`, `--color-warning`,
   `--color-on-accent`, `--font-size-*` micro..display, `--font-weight-*`,
   `--space-*` hairline..xl and `--touch-target`, `--radius-*`,
   `--duration-*`, `--ease-out-cubic`). Values equal `DESIGN_TOKENS.md`.
2. **Component CSS** (`<style id="dashboard-components">`) uses only `var(--...)`
   (no hex, no rgba literals). Old values mapped to the nearest spec token
   (6/8 px radius to `xs`, 10/12 to `sm`; 13.5 px to body 14; 12.5 to label 12;
   gap/margin 12 to `sm` 10, 14/20 to `md` 16, 30 to `xl` 32).
3. **Inline styles removed**: 257 to 0 in admin and coach views, replaced by
   token utility classes (`mb-lg`, `p-row`, `text-muted`, `gap-sm`, `field`,
   `btn-compact`, ...) and component classes.
4. **Blade components** (`resources/views/components`): `alert`, `form-errors`,
   `card` (title + `actions` slot), `table` (adds the horizontal scroll wrapper),
   `table-empty`, `empty-state`, `page-header`, `filter-bar`, `pager`, `button`
   (gold/outline/danger, compact/small/xs). Applied across admin and coach views
   wherever the markup was identical (all 46 cards, 32 tables, 16 error blocks,
   29 empty rows, 11 pagers, GET filter forms, flash/warning alerts).
   `page-header` and `empty-state` and `button` are available but not yet applied
   (no identical markup existed; applying them is a feature-screen decision).
5. **Pagination**: `resources/views/pagination/dashboard.blade.php` replaces the
   unstyled Tailwind default for the dashboard pagers (via `x-pager`).
6. **Focus**: `:focus-visible` ring (`--focus-ring`, goldLight 2px) on all
   interactive elements; skip link; `<nav aria-label>`; `id="main-content"`;
   decorative emoji `aria-hidden`; alerts carry `role="alert"`/`status`.
   Nav links now `min-height: var(--touch-target)`.
7. **Reduced motion**: `@media (prefers-reduced-motion: reduce)` neutralizes
   transitions/animations and the KPI hover lift.
8. **RTL**: `dir` follows `app()->getLocale()` (`ar` gives `rtl`), `lang` follows
   the locale; layout uses `inset-inline-start`, `margin-inline-start`,
   `border-inline-end`, `padding-inline`, `text-align: start/end`.
9. **Print**: receipt print rules moved into the shared layout using
   `--color-print-*` tokens (no feature-view `<style>`).

### Contrast adjustments (minimal)
| Change | From | To | Result |
|---|---|---|---|
| Danger text on tinted backgrounds (alerts, badges, logout hover): web-only token `--color-danger-text` | `#E74C3C` (4.26) | `#F0705F` | 5.57 on `#111111` tint, 5.12 on `#191919` tint |
| Field boundary: web-only token `--color-border-input` | rgba white 15% (1.49) | `#666666` | 3.29 on `#111111`, 3.49 on `#080808` |
| Bronze | `#9B763B` | `#A27C40` (spec value) | 4.43 to 4.94 on surface |
| Danger / success semantic | `#EF4444` / `#10B981` | `#E74C3C` / `#2ECC71` (spec) | 4.94 / 8.98 |
| Card borders | gold at 18% alpha | `#262420` (spec), decorative | gold now reserved for emphasis |

Web-only additions not in the Flutter spec (propose adding to `DESIGN_TOKENS.md`
so both clients stay aligned): `--color-border-input`, `--color-danger-text`,
tint/line alpha variants of gold/success/danger, `--shadow-card`,
`--shadow-brand`, print colors, layout widths.

## 3. Tests
`tests/Feature/DashboardDesignTokenTest.php` renders 14 admin and 5 coach pages
and asserts no inline `style` attribute and no hex color outside
`<style id="design-tokens">` (allow-list constant `HEX_ALLOW_LIST`, empty), plus
reduced-motion, focus, skip link, canonical token values, `dir="rtl"` for `ar`,
no physical left/right properties, and pager rendering.

## 4. Remaining gaps (not done)
- Parameterised pages (user show, payment/receipt detail, program show/edit,
  trainee show) are not rendered by the guard test; their markup was converted
  but is covered only by existing feature tests plus the grep-clean source.
- Auth pages still duplicate the token block and CSS; migrate to a shared partial.
- Sidebar is fixed 260 px with no narrow-viewport behavior; tables now scroll
  horizontally but the shell is not responsive.
- Button/field heights are below 48 px (web density); decide separately.
- No page-level error state; empty states are still plain text rows (the
  `empty-state` component with title/action is ready but unused).
- User-facing strings are English literals; Arabic needs translation files, an
  Arabic font subset, and a locale-resolution middleware for the web guard
  (currently `app()->getLocale()` only).
- Nav emoji icons are placeholders pending the icon set.
- `aria-current="page"` on the active nav link not yet added.

## 5. Needs owner sign-off
1. **Silver adoption**: `silver`/`silverDim` tokens are "proposed" in the Flutter
   spec; the web keeps warm white / gray until approved (same names swap values).
2. **Logo / wordmark asset**: the sidebar uses a text "Omega" glyph in a gold tile.
3. **Favicon** (none is declared in the dashboard layout).
4. **Light mode**: not implemented; gold fails contrast on light surfaces, a
   light accent token is required first (as in the Flutter spec).
5. Visible look shifts from token alignment: gold-tinted card borders replaced
   by the neutral spec border; `th` background now surfaceLight; spacing/radius
   rounded to the token scale. Confirm acceptable before further polish.
6. Whether to promote the web-only tokens above into the canonical spec.
