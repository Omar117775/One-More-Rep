# Flutter Design Audit (M8)

Scope: `mobile/lib`. Audit date 2026-11-01. Counts marked "before" were taken
before the M8 consistency pass; "after" is the current tree. No feature screen
was redesigned; layouts, navigation and composition are unchanged.

## 1. Current tokens (`lib/design`)

| Group | Where | State |
|---|---|---|
| Colors | `tokens.dart` `AppColors`, `AppColorsLight` | Complete dark palette (black, graphite, gold, bronze, warm white, gray, success/danger/warning). Aliases duplicate each other (see section 4). Light palette has no gold/accent counterparts. |
| Typography | `AppText` (Manrope): display 29, headline 24, title 17, body 14, secondary 13, caption 11, microLabel 9 | Styles existed, but sizes and weights had no scale; features used 19 distinct raw sizes. Now `AppFontSizes` and `AppFontWeights` exist. |
| Spacing | `AppSpacing` xs6 sm10 md16 lg24 xl32, `touchTarget` | Was 44; now 48. Added `hairline` 2, `xxs` 4, `compact` 8. |
| Radii | `AppRadii` sm12 md16 lg24 pill | Added `xs` 6 for chart bars and companion. |
| Elevation | none | No elevation tokens. Cards use 0 elevation plus border; the shell dock uses ad-hoc `BoxShadow`s (10 `blurRadius` literals in features/components). |
| Motion | `AppDurations` (fast 220, medium 320, page 340, entrance 1700), `AppMotion` (slow 560, breathe 2600, shimmer 3400, curves), `AppPageTransitionsBuilder`, `PressableScale`, `CountUpNumber`, `ProgressRingBar` | Added `chartReveal`, `statReveal`, `companionCycle`, `companionPulse`, `ambientLoop`, and helpers `AppMotion.reduced(context)` and `AppMotion.resolve(context, d)`. |
| Breakpoints | `AppBreakpoints` shell 900, contentMax 720 | OK. |
| Theme | `app_theme.dart` | Dark theme complete; light theme is opt-in and unused (no `themeMode` wiring). |

## 2. Hardcoded values in `lib/features` and `lib/components`

| Category | Before | After | Notes |
|---|---|---|---|
| `Color(0x...)` | 1 (`spartan_companion.dart:223`) | 0 | `AppColors.transparent` added. |
| `Colors.*` | 8 (`white` x2, `black` x1, `transparent` x5) | 0 | Two were real bugs: white spinner/FAB ink on gold (2.3:1). Now `AppColors.onAccent`. |
| Raw `fontSize` | 69 in 29 files | 0 | Worst: `ai_trainer_screen.dart` 10 (lines 186-474), `nutrition_screen.dart` 8 (209-464), `achievements_screen.dart` 6 (174-449), `home_screen.dart` 4, `assignment_detail_screen.dart` 3. |
| Raw `FontWeight` | 5 | 0 | |
| Raw `EdgeInsets` numbers | 6 | 0 | `ai_trainer_screen.dart:212,456`, `achievements_screen.dart:434`, `splash_screen.dart:114`, `onboarding_screen.dart:128`, `session_history_screen.dart:342`. |
| Raw `SizedBox` gaps | 29 | 0 | Mostly 2/3/4 px label gaps. |
| Raw animation durations | 7 (+ mock timers) | 0 | Remaining `Duration(milliseconds: 1100)` in `ai_trainer_screen.dart:117` is a mock-response delay, not an animation. |
| `Radius.circular(n)` | 3 | 0 | |
| Not tokenized yet | n/a | icon `size:` 77, fixed `width/height:` 81, `withValues(alpha:)` 76, `blurRadius` 10 | Needs an owner decision on icon-size and opacity scales before bulk change. |

Mapped sizes (values changed by 0.5-1 px, listed for review): 8.5 -> 9,
9.5 -> 10, 10.5 -> 11, 11.5 -> 12, 12.5 -> 12, 19 -> 18, 25 -> 24 (sign-in
title). Raw 3px gaps became 4 (`AppSpacing.xxs`), 9px became 10.

## 3. Duplicated components

- `_MetaChip` is defined three times (`exercise_detail_screen.dart:131`, `programs_screen.dart:230`, `train_screen.dart:191`), plus `_Chip` (`home_screen.dart:640`), and shared `OmrStatusChip` and `IconPill` cover the same role.
- `_EntryCard` x2 (`cardio_screen.dart:91`, `progress_screen.dart:402`), `_DayCard` x2 (`program_detail_screen.dart:217`, `assignment_detail_screen.dart:45`), `_ExerciseRow` x2 (`program_detail_screen.dart:326`, `assignment_detail_screen.dart:137`).
- `_SectionLabel` (`settings_screen.dart:180`) duplicates `SectionHeader`.
- `_CategoryChip` (`achievements_screen.dart:426`) duplicates `ChoiceChip` filter rows in library, progress and nutrition.
- `_FieldError` (`profile_edit_screen.dart:394`) and inline error text in `sign_in_screen.dart:183` duplicate error presentation.
- Token aliases used interchangeably: `gold`/`metallicGold`, `white`/`warmWhite`, `muted`/`neutralGray`, `background`/`deepBlack`, `surface`/`secondaryBlack`.

Recommendation: after sign-off, merge chips into one `OmrChip`, cards/rows into
shared components, and retire alias names. Not done here (would touch screen composition).

## 4. State coverage (loading / empty / error)

Shared widgets: `OmrLoading`, `OmrEmptyPanel`, `OmrErrorPanel`, plus new
`OmrSkeleton`, `OmrSkeletonList`, `OmrSuccessPanel` (added in M8, not yet wired
into screens).

- Skeletons: no screen uses them; all loading states are a centered spinner.
- Success: no shared pattern; screens use SnackBars ad hoc.
- Screens with no loading/error handling because the data is mock or passed in:
  `achievements_screen` (no error/empty), `ai_trainer_screen` (mock chat),
  `notifications_screen` (mock, no loading/error), `nutrition_screen` (no empty
  state), `exercise_detail_screen`, `program_detail_screen`,
  `assignment_detail_screen` (data from parent; no loading/error), `settings_screen`
  and `onboarding_screen` (static, fine).
- Screens with loading and error but no empty state: `profile_screen` (acceptable).

## 5. Reduced-motion coverage

Honoring `MediaQuery.disableAnimations`: charts, spartan companion, stat tile,
animated spartan mark, shell icon slot, page transitions (fade only), count-up,
press scale, progress ring, auth gate switcher, splash.

Fixed in M8 (previously ignored it):
- `onboarding_screen.dart` page-dot `AnimatedContainer` and `nextPage` slide.
- `ai_trainer_screen.dart` `_scrollToBottom` animation (now `jumpTo`).
- New `OmrSkeleton` pulse.

Remaining: indeterminate `CircularProgressIndicator`/`LinearProgressIndicator`
(8 sites) keep spinning because they signal activity; Material route/dialog
transitions use the framework defaults. `AppMotion.reduced(context)` is the app
helper; older call sites still read `MediaQuery.of(context).disableAnimations`
directly and behave identically.

Tests: `test/design/reduced_motion_test.dart` covers companion, page
transitions, progress ring, count-up, skeleton.

## 6. RTL

Fixed: `Alignment.centerLeft` -> `AlignmentDirectional.centerStart`
(cardio and progress forms), `EdgeInsets.only(right:)` -> `EdgeInsetsDirectional`
(library, nutrition, progress chip rows), all `EdgeInsets.fromLTRB` ->
`EdgeInsetsDirectional.fromSTEB`, shared `common.dart` left/right padding,
splash decorative `Positioned` -> `PositionedDirectional`, and the profile
`chevron_right` that was forced to LTR (it pointed the wrong way in Arabic).

Remaining, intentional: chart painters and axis labels force LTR
(`charts.dart:186`, time runs left to right even in Arabic; confirm with owner).
Material icons used for navigation (`arrow_back`, `chevron_right`, `send_rounded`)
auto-mirror via `matchTextDirection`. Directional icons in custom painters
(`shell_icons.dart`) are symmetric.

## 7. Contrast (WCAG 2.x, computed)

| Pair | Ratio | AA text (4.5) |
|---|---|---|
| warmWhite on deepBlack / secondaryBlack / darkGraphite | 17.59 / 16.58 / 15.44 | pass |
| muted (neutralGray) on deepBlack / secondaryBlack / darkGraphite | 6.44 / 6.07 / 5.65 | pass |
| gold on deepBlack / darkGraphite | 8.25 / 7.24 | pass |
| goldLight on deepBlack / darkGraphite | 11.40 / 10.01 | pass |
| bronze (old 9B763B) on deepBlack / secondaryBlack / darkGraphite | 4.81 / 4.54 / **4.23** | fail on graphite |
| bronze (new A27C40) on the same | 5.24 / 4.94 / 4.60 | pass |
| onAccent (deepBlack) on gold / bronze(new) / goldLight | 8.25 / 5.24 / 11.40 | pass |
| white on danger (old `onError`) | **3.82** | fail |
| deepBlack on danger (new `onError`) | 5.24 | pass |
| danger on deepBlack / darkGraphite | 5.24 / 4.60 | pass |
| success on deepBlack / darkGraphite | 9.53 / 8.37 | pass |
| warning on deepBlack / darkGraphite | 9.61 / 8.43 | pass |
| white (old) on gold (spinner, FAB) | **2.28** | fail, fixed to onAccent |
| goldDim on deepBlack / darkGraphite | 3.58 / 3.14 | fail (used only as faint glow, never text) |
| border on deepBlack / secondaryBlack | 1.29 / 1.22 | decorative; fails 3:1 for input outlines (see gaps) |
| Light: text on background / surface | 16.38 / 14.88 | pass |
| Light: muted (old 6E675C) on surfaceLight | **4.24** | fail |
| Light: muted (new 675F55) on surfaceLight / surface | 4.77 / 5.33 | pass |
| Light: gold / goldLight / bronze on light background | **2.27 / 1.64 / 3.89** | fail (light theme is opt-in and unused) |

### Token value changes (all minimal, listed in full)

1. `AppColors.metallicBronze` (and `bronze`): `#9B763B` -> `#A27C40` (4.23 -> 4.60 on graphite).
2. `AppColorsLight.muted`: `#6E675C` -> `#675F55` (4.24 -> 4.77).
3. `ColorScheme.onError`: white -> `AppColors.onAccent` (3.82 -> 5.24 on danger).
4. `PrimaryButton` spinner and cardio FAB foreground: white -> `AppColors.onAccent` (2.28 -> 8.25 on gold).

## 8. Touch targets

`AppSpacing.touchTarget` 44 -> 48 (flows to theme button minimums and all
`height: AppSpacing.touchTarget` rows). Also fixed:
- library category/filter chip rows used `touchTarget * 0.72` (about 32): now 48.
- achievements category chip (about 34 high): min 48 hit area, same visual size.
- AI trainer suggestion chips: row padding removed so the 48dp hit area works, chip drawn centered at its previous size.
- session log completion `Checkbox`: dropped `VisualDensity.compact` (40 -> 48).

Not verified on device: dense icon-only buttons inside `rest_timer_widget.dart`
and the custom shell dock icons; recommend a semantics-based sweep.

## 9. Remaining design gaps

1. Brand palette mismatch: spec asks for metallic silver surfaces/type; the code is warm-white plus gold (see `DESIGN_TOKENS.md`).
2. No elevation tokens; shadows ad hoc.
3. Skeleton and success components exist but no screen uses them.
4. Duplicated chip/card/row components (section 3).
5. Icon-size, opacity and fixed-dimension literals (77 / 76 / 81) untokenized.
6. Input and card borders (1.2-1.3:1) fail 3:1 non-text contrast.
7. Light theme: accent colors fail contrast; no themeMode wiring.
8. Chart axis forced LTR in RTL.

## 10. Open decisions for owner sign-off

1. Silver adoption: replace warm white and gray with a cool metallic silver family (proposed in `DESIGN_TOKENS.md`)? Affects every screen's text color.
2. Bronze `#A27C40` instead of the documented `#9B763B` (update `docs/UI_UX_AUDIT.md` if approved).
3. Raising `touchTarget` to 48 makes some rows 4dp taller.
4. 3D-inspired icon set: requires commissioned or licensed assets (SVG/PNG at 1x-3x, plus dark-surface variants). No assets exist; nothing implemented.
5. Launcher icon and native splash: require final brand artwork (1024px master, adaptive foreground/background, monochrome layer). `AndroidManifest.xml` and platform resources untouched.
6. Chart direction in RTL (keep LTR or mirror).
7. Whether the light theme is a product requirement or removed.
8. Whether to merge duplicated components and retire alias color names (touches many screens).
9. Mapping of off-scale font sizes (section 2) to the integer scale.
