# Dashboard theme tokens ⇄ mobile design tokens

Status: 2026-12-03. The source of truth is `mobile/lib/design/tokens.dart` and `tokens_effects.dart`. The dashboard side only reads them.

## What exists

| Layer | File | Used by | Prefix |
|---|---|---|---|
| Mobile tokens (source) | `mobile/lib/design/tokens.dart`, `tokens_effects.dart` | Flutter app | `AppColors`, `AppSpacing`, … |
| **Mirror of the mobile tokens** | `backend/resources/css/app.css` (`:root`, 106 properties) | Nothing yet: reference and opt-in source | `--omr-*` |
| Dashboard tokens (live) | `backend/resources/views/partials/design-tokens.blade.php` | Every Blade page (inline `<style nonce>`, CSP-safe) | `--color-*`, `--space-*`, `--radius-*`, `--text-*` |

`app.css` isn't loaded by the dashboards. No Vite build runs in the Docker image, and the dashboards inline their CSS with a CSP nonce. So the mirror is **additive and changes nothing visually**, as the "no broad redesign" rule requires. The dashboard keeps its own light identity (indigo primary, navy sidebar), on purpose and as documented in `design-tokens.blade.php`.

`backend/tests/Feature/MobileTokenMirrorTest.php` keeps the mirror honest. It parses `tokens.dart` and fails when a color, spacing, radius, font size, breakpoint or duration has no matching `--omr-*` property, or when the values differ. It skips where `mobile/` isn't checked out.

## Naming rules

Dart `ClassName.memberName` maps to `--omr-<group>-<member-in-kebab-case>`. Aliases stay aliases (`var(...)`), so renaming the base color once updates every alias.

| Dart | CSS | Example |
|---|---|---|
| `AppColors.x` | `--omr-color-x` | `AppColors.metallicGold` → `--omr-color-metallic-gold: #C6A45C`; `AppColors.gold` → `var(--omr-color-metallic-gold)` |
| `AppColorsLight.x` | `--omr-light-color-x` | `--omr-light-color-accent: #6F5A2B` |
| `Color(0xAARRGGBB)` with alpha ≠ FF | `#RRGGBBAA` | `AppColors.barrier` → `#090A0CF0` |
| `AppSpacing.x` | `--omr-space-x` (px) | `--omr-space-md: 16px`, `--omr-space-touch-target: 48px` |
| `AppRadii.x` | `--omr-radius-x` | `--omr-radius-lg: 10px` |
| `AppFontSizes.x` | `--omr-text-x` | `--omr-text-body: 14px` |
| `AppFontWeights.x` | `--omr-weight-x` | `--omr-weight-heavy: 800` |
| `AppFonts.display/body` | `--omr-font-display/body` | Barlow Condensed / Manrope with system fallbacks (the web doesn't download the fonts) |
| `AppDurations.x` | `--omr-duration-x` (ms) | `--omr-duration-fast: 220ms` |
| `AppIconSizes`, `AppNav`, `AppBreakpoints` | `--omr-icon-*`, `--omr-nav-*`, `--omr-breakpoint-*` | `--omr-nav-bar-height: 64px` |
| `AppGradients.*`, `AppShadows.*` | `--omr-gradient-*`, `--omr-shadow-*` | `--omr-gradient-gold`, `--omr-shadow-gold-glow` |

## Where the two systems already agree

| Concept | Mobile | Dashboard |
|---|---|---|
| Base spacing step | `AppSpacing.md = 16` | `--space-4: 16px` |
| Medium radius | `AppRadii.md = 8` | `--radius-md: 8px` |
| Body text | `AppFontSizes.body = 14` | `--text-base: 14px` |
| Brand accent | Metallic gold `#C6A45C` | indigo `#4338CA` (different on purpose) |

## Adopting mobile tokens in the dashboard later (not done)

1. Copy the needed `--omr-*` lines into `partials/design-tokens.blade.php`. That is the only place where hex values are allowed (`DashboardDesignTokenTest`).
2. Point dashboard tokens at them one by one (for example `--color-primary: var(--omr-color-gold)`), then check contrast. Gold on white is about 2.4:1 and fails WCAG AA for text, so a dark dashboard theme would be needed.
3. A switch like this is a visual redesign and needs an explicit owner decision.
