# One More Rep: Design System (P3a)

Identity: premium, powerful, athletic, Spartan. Obsidian black, metallic gold,
metallic silver, controlled graphite, strong contrast. Dark-first; the light
theme is intentionally minimal.

Source of truth in code: `lib/design/`. Feature code uses tokens and shared
components only. `test/design/token_guard_test.dart` fails on raw
`Color(0x...)` / `Colors.*` outside `lib/design` and on Material `Icons.*`
anywhere in `lib/`. `test/design/contrast_test.dart` checks WCAG AA.

| File | Contents |
|---|---|
| `tokens.dart` | `AppColors`, `AppColorsLight`, `AppSpacing`, `AppRadii`, `AppDurations`, `AppBreakpoints`, `AppFonts`, `AppFontSizes`, `AppFontWeights`, `AppText` (re-exports `tokens_effects.dart`) |
| `tokens_effects.dart` | `AppGradients`, `AppShadows`, `AppIconSizes`, `AppNav` |
| `app_icons.dart` | `AppIcons` semantic icon map (Phosphor) |
| `app_theme.dart` | `buildAppTheme()` (dark), `buildLightAppTheme()` |
| `motion/app_motion.dart` | durations/curves; `AppMotion.resolve` honors reduced motion |
| `brand/spartan_emblem.dart`, `brand/animated_spartan_mark.dart` | code-drawn emblem |

## Color: Obsidian Gold (owner decision 2026-11-05)
Seven brand colors, exact values, defined once in `tokens.dart`:

| Token | Hex | Use |
|---|---|---|
| `obsidianBlack` | `#090A0C` | main background |
| `metallicGold` | `#C6A45C` | primary actions and highlights |
| `platinumSilver` | `#D5D7DA` | main text and icons |
| `graphite` | `#25272B` | secondary surfaces (raised rows, chips, inputs, metal) |
| `antiqueGold` | `#8B713C` | secondary gold details (hairlines, glows) |
| `mutedGray` | `#85898F` | secondary text |
| `deepSurface` | `#141619` | cards and elevated surfaces |

Names used across the app stay stable as aliases: `background` =
`obsidianBlack`, `surface` = `deepSurface`, `surfaceLight` = `graphite`,
`gold`/`metallicGold`, `goldDim` = `antiqueGold`, `white` = `silver` =
`platinumSilver`, `muted` = `mutedGray`, `onAccent` = `obsidianBlack`,
`bronze`/`metallicBronze` = gold.

### The 80 / 15 / 5 rule
About **80%** of any screen is black and graphite (`background`, `surface`,
`surfaceLight`), **15%** is platinum silver (text, icons, outlines, active
controls), and only **5%** is gold. Gold is strategic:
- primary CTAs (`OmrButton` primary, FAB, theme `FilledButton`);
- the active navigation indicator and the tab indicator;
- key highlights and PR / achievement accents (record values, earned badges,
  the rest-timer "done" highlight, onboarding progress current step and one
  accent per illustration).

Everything else uses silver (`silver`, `silverMid`, `silverDim`) or graphite:
selected labels, tab and nav labels, switches, sliders, checkboxes, progress
bars, chips, section bars, price and status text, inline icons, text buttons.
Do not introduce new gold usage outside that list.

### Surfaces
| Token | Value | Use |
|---|---|---|
| `background` | `#090A0C` | page |
| `backgroundAmbient` | `#14120E` | top of ember gradients (splash, hero) |
| `surface` | `#141619` | cards, nav, inputs |
| `surfaceLight` | `#25272B` | graphite: raised rows, dialogs, sheets |
| `surfaceHigh` | `#2D3035` | selected/pressed, snackbars |
| `surfaceMetal` / `surfaceMetalHigh` | `#1B1D21` / `#2B2D32` | metal gradient ends |
| `border` / `borderStrong` | `#2E3136` / `#454850` | hairlines, dialog/sheet edges |
| `barrier` | `#F0090A0C` | scrim |

### Gold (derived)
`gold` `#C6A45C`, `goldLight` `#DCC083` (gradient highlight), `goldDim`
`#8B713C`. Ink on gold fills: `onAccent`. `AppColorsLight.accent` `#6F5A2B`
is the gold-family text on the light variant.

### Silver (type and edges)
`silverHigh` `#F1F2F4`, `silver` `#D5D7DA` (primary text/icons), `silverMid`
`#A9ADB3`, `silverDim` `#6B6F76`. Secondary text: `muted` `#85898F`.

### Semantic (all >= 4.5:1 on every dark surface, verified in tests)
`success` `#5FBF8A`, `warning` `#D9A94C`, `danger` `#E97F74`, `info`
`#6BA6D6` (slightly desaturated to sit beside gold and silver). Use
`onAccent` as ink on filled semantic backgrounds.

### Gradients (`AppGradients`, named and limited)
`gold` (primary fills, active nav indicator, PR values), `silver` (wordmark /
metallic type, section bars, prices), `metal` (card and tile surfaces),
`ember` (splash/hero wash).

## Typography
Display and headings: **Barlow Condensed** (SemiBold/Bold/ExtraBold, SIL OFL,
`assets/fonts/barlowcondensed/`). Body: **Manrope**. Arabic falls back to the
platform Arabic face (neither bundled family covers Arabic).

| Style | Font | Size / weight | Use |
|---|---|---|---|
| `AppText.display` | Barlow Cond. | 40 / 800, +1.6 | splash wordmark, hero |
| `AppText.headline` | Barlow Cond. | 30 / 800 | screen heroes |
| `AppText.title` | Barlow Cond. | 20 / 700 | card and section titles |
| `AppText.stat`, `statLarge` | Barlow Cond. | 32 / 48, 800, tabular figures | numbers, timers |
| `AppText.body` | Manrope | 14 / 500 | copy |
| `AppText.secondary` | Manrope | 13 / 500, muted | supporting copy |
| `AppText.caption`, `microLabel` | Manrope | 12 / 10, 600, tracked | labels |
| `AppText.button` | Barlow Cond. | 18 / 700, +1.2 | buttons |

`kTabularFigures` enables fixed-width digits.

## Spacing, radii, icon sizes
- 4-pt spacing: `hairline` 2, `xxs` 4, `xs`/`compact` 8, `sm` 12, `md` 16,
  `lg` 24, `xl` 32, `xxl` 48; `touchTarget` 48.
- Radii are tight: `xs` 4, `sm` 6, `md` 8 (cards, buttons, inputs), `lg` 10
  (dialogs, sheets), `pill` only for true pills.
- Icons: `AppIconSizes` xs 16, sm 20, md 24, lg 32, xl 48.

## Elevation
Depth comes from graphite layering and 1dp edges. `AppShadows.low` / `raised`
are for overlays only; `goldGlow` is the single permitted accent glow.

## Motion
`AppDurations` (instant 90, fast 220, medium 320, page 340, entrance 1700 ms),
curves in `AppMotion` (`easeOutCubic` default, `settle`). Always route through
`AppMotion.resolve(context, duration)` or check `AppMotion.reduced`; reduced
motion renders final states with no running animation.

## Icons (`AppIcons`)
Phosphor via bundled fonts. `AppIcons.home` is the Regular (inactive) glyph;
`AppIcons.homeActive` is Fill (Bold for simple glyphs such as add, close,
chevrons) for selected state. Only directional icons (`chevronForward/Back`,
`arrowForward/Back`, `send`, `logout`) set `matchTextDirection` and mirror in
RTL. Note: the `phosphor_flutter` Dart API cannot be imported on the current
SDK (its `IconData` subclass is rejected because `IconData` is final), so the
app uses only the package's fonts with literal codepoints; the test
`app_icons_test.dart` validates codepoints against the package source.

## Navigation (`AppNav`, `features/shell`)
Five destinations: Home, Workout, Nutrition, Spartan AI, Profile. Bottom bar
below `AppBreakpoints.shell` (600dp), side rail at or above it. Active: gold
indicator (top edge in the bar, start edge in the rail), filled icon, gold
label. Inactive: regular silver-gray icon. Tab state is kept (IndexedStack).

## Components (`lib/components`)
`OmrButton` (primary gold, secondary silver outline, ghost, destructive;
`PrimaryButton` wraps it), `OmrCard` (`metal: true` for gradient + silver
edge), `SectionHeader`, `AnimatedStatTile` / `OmrStatTile` (tabular numbers),
`OmrListRow`, `QuickActionTile`, `OmrMetaChip`, `OmrStatusChip`,
`OmrSegmentedControl`, `OmrProgressRing`, `OmrMetalText`, `OmrBottomSheet`
(`showOmrBottomSheet`), `OmrDialog` (`showOmrDialog`), states in
`states.dart` (`OmrLoading`, `OmrSkeleton*`, `OmrEmptyPanel`,
`OmrErrorPanel`, `OmrNetworkErrorPanel`, `OmrNetworkBanner`,
`OmrSuccessPanel`).

## Theme coverage (`app_theme.dart`)
Buttons (filled gold, outlined silver, text ghost, icon, FAB), inputs, cards,
chips, dialogs, bottom sheets, snackbars, tab bar, progress indicators,
switches, sliders, checkboxes, list tiles, app bar, navigation bar/rail,
date/time pickers, page transitions.

## Contrast notes
- Gold `#C6A45C` on `#090A0C` is about 8:1; ink (`onAccent`) on gold is
  above 4.5:1.
- `silver` and `silverMid` are AA on all four dark surfaces.
- Muted Gray `#85898F` is AA (>= 4.5:1) on `background` and `surface`
  (cards). On Graphite (`surfaceLight`) it is about 4.3:1 and on
  `surfaceHigh` about 3.8:1, so it only meets the 3:1 large-text / icon bar
  there: put body-size secondary text on `background`/`surface`, or use
  `silverMid` on Graphite and above.
- `antiqueGold` and `silverDim` are for non-text details (>= 3:1 on
  `background` and `surface`).
- Re-run `test/design/contrast_test.dart` after changing any color.

## Onboarding illustrations
`features/onboarding/onboarding_painters.dart` draws the seven onboarding
scenes as vectors with these tokens only (graphite forms, silver linework,
one gold accent per scene). `progress` drives the entrance; reduced motion
renders the final frame.
