# One More Rep: Canonical Design Token Spec

Brand: premium Spartan. Deep black and charcoal backgrounds, metallic silver
surfaces and type, gold used sparingly for achievements and emphasis, high
contrast. Source of truth in code: `lib/design/tokens.dart`. Feature code uses
tokens only; `test/design/token_guard_test.dart` enforces colors.

Status column: **exists** = implemented today, **changed** = value adjusted in
M8, **proposed** = not in code, needs owner sign-off.

## Color

### Backgrounds and surfaces (charcoal)
| Role | Token | Value | Status |
|---|---|---|---|
| Page background | `AppColors.background` (= `deepBlack`) | `#080808` | exists |
| Ambient gradient top | `backgroundAmbient` | `#14120E` | exists |
| Card / nav surface | `surface` (= `secondaryBlack`) | `#111111` | exists |
| Raised surface | `surfaceLight` (= `darkGraphite`) | `#191919` | exists |
| Hairline / track | `border` | `#262420` | exists |
| Scrim | `barrier` | `#F0080808` | exists |
| Transparent | `transparent` | `#00000000` | added M8 |
| Metallic surface (gradient start/end) | `surfaceMetal`, `surfaceMetalHigh` | `#2A2D31` / `#3A3E44` | proposed |

### Type
| Role | Token | Value | Contrast on `#111111` | Status |
|---|---|---|---|---|
| Primary text | `white` (= `warmWhite`) | `#F3F0E8` | 16.58 | exists |
| Secondary text | `muted` (= `neutralGray`) | `#929292` | 6.07 | exists |
| Silver primary text | `silver` | `#E8EAED` | 15.7 | proposed |
| Silver secondary | `silverDim` | `#8E939A` | 6.1 | proposed |
| Ink on accent fills | `onAccent` | `#080808` | 8.25 on gold | exists |

The brand brief asks for silver type and surfaces. The current palette is
warm white with gold. If approved, `silver*` replaces `white`/`muted` values
(token names stay, so no screen changes), and `warmWhite`/`neutralGray` become
deprecated aliases.

### Accent (gold, controlled)
| Role | Token | Value | Contrast on `#080808` | Status |
|---|---|---|---|---|
| Primary accent, filled actions | `gold` (= `metallicGold`) | `#C6A15B` | 8.25 | exists |
| Highlight / focus / selected text | `goldLight` | `#DFC07A` | 11.40 | exists |
| Glow only, never text | `goldDim` | `#7E6430` | 3.58 | exists |
| Secondary accent (cardio, subscription) | `bronze` (= `metallicBronze`) | `#A27C40` | 5.24 | changed (was `#9B763B`) |

Gold usage rule: filled primary actions, achievements, personal records, active
navigation and focus. Not for body text blocks, decorative borders on every
card, or error/success meaning.

### Semantic
| Role | Token | Value | Contrast on `#111111` |
|---|---|---|---|
| Success | `success` | `#2ECC71` | 8.9 |
| Danger | `danger` | `#E74C3C` | 4.94 |
| Warning | `warning` | `#E5A93C` | 9.0 |
| Ink on danger | `ColorScheme.onError` = `onAccent` | `#080808` | 5.24 |

### Light variant (opt-in, unused)
`AppColorsLight`: background `#FAF7F0`, surface `#F1ECE1`, surfaceLight
`#E6E0D1`, border `#D9D2C0`, text `#1B1917`, muted `#675F55` (changed from
`#6E675C`). Gold and goldLight fail contrast on these surfaces; a light
accent token is needed before the light theme ships.

## Typography (Manrope)

Sizes (`AppFontSizes`, added M8): micro 9, caption 10, small 11, label 12,
secondary 13, body 14, bodyLarge 15, subtitle 16, title 17, titleLarge 18,
heading 20, headingLarge 22, headline 24, display 29.

Weights (`AppFontWeights`): medium 500, semibold 600, bold 700, heavy 800.

Styles (`AppText`): display (29/800, 2.0 tracking, wordmark), headline (24/800),
title (17/700), body (14/500), secondary (13/500, muted), caption (11/600,
1.2 tracking, muted, uppercase labels), microLabel (9/600, 1.1 tracking).

Rules: body copy never below `small` (11); `micro`/`caption` only for
uppercase labels with letter spacing; respect system text scale (do not clamp).

## Spacing (`AppSpacing`)

hairline 2 (added), xxs 4 (added), xs 6, sm 10, md 16, lg 24, xl 32,
compact 8 (added, chip/badge padding), touchTarget 48 (changed from 44).
Directional padding only: `EdgeInsetsDirectional`, `AlignmentDirectional`,
`PositionedDirectional`.

## Radii (`AppRadii`)

xs 6 (added), sm 12, md 16, lg 24, pill 999.

## Elevation (proposed, none exist)

Dark UI: elevation is expressed by surface tone and border, not shadow.

| Token | Spec |
|---|---|
| `AppElevation.flat` | `surface`, 1px `border`, no shadow (cards today) |
| `AppElevation.raised` | `surfaceLight`, 1px `border` |
| `AppElevation.floating` | `surfaceLight`, 1.2px gold at 28% alpha, shadow `deepBlack` 45% blur 24 offset (0,8) (the shell dock; extract from `app_shell.dart`) |
| `AppElevation.glow` | gold at 8% alpha, blur 16 (achievement emphasis only) |

## Motion (`AppDurations`, `AppMotion`)

| Token | Value | Use |
|---|---|---|
| `fast` | 220 ms | taps, chips, dots |
| `medium` | 320 ms | scroll, count-up, icon settle |
| `emphasis`/`page` | 340 ms | page transition |
| `statReveal` | 650 ms | stat tile reveal (added) |
| `slow` | 560 ms | ring sweep |
| `chartReveal` | 800 ms | chart draw-in (added) |
| `companionPulse` / `companionCycle` | 900 / 1200 ms | companion loops (added) |
| `breathe` / `shimmer` | 2600 / 3400 ms | halo, skeleton pulse |
| `entrance` | 1700 ms | splash entrance |
| `ambientLoop` | 14000 ms | splash embers (added) |

Curves: `easeOut`, `easeOutCubic` (default), `easeInCubic`, `easeInOut`,
`settle` (easeOutBack, nav icons only), `page`, `countUp`.

Reduced motion (mandatory): every animation consults
`AppMotion.reduced(context)` or `AppMotion.resolve(context, duration)`
(`MediaQuery.disableAnimations`). Under reduced motion: no slide/scale,
durations are zero, loops stop, page transitions are fades, scroll jumps.
Indeterminate progress indicators are exempt (activity signal).

## Component states

| State | Component | Notes |
|---|---|---|
| Loading | `OmrLoading`, `OmrSkeleton`, `OmrSkeletonList` | skeleton for lists and cards; spinner for short blocking actions |
| Empty | `OmrEmptyPanel` | icon, title, subtitle, optional action |
| Error | `OmrErrorPanel` | message plus retry; never show raw server text |
| Success | `OmrSuccessPanel` | `success` color; gold reserved for achievements |

## Accessibility baseline

- Text contrast at least 4.5:1 (large text 3:1); non-text UI boundaries 3:1.
- Touch targets at least 48x48 dp.
- Arabic RTL and English LTR through directional APIs.
- Focus ring: `goldLight` 1.5px (input theme).

## Icons and brand assets (proposed, assets required)

3D-inspired icon set, launcher icon and splash artwork are not defined here;
see open decisions in `FLUTTER_DESIGN_AUDIT.md`.
