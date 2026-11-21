# Brand assets: specs and status

No raster artwork has been created or committed; launcher assets need final
artwork from the owner/designer. The in-app emblem is drawn in code
(`lib/design/brand/spartan_emblem.dart`) and is not a launcher asset.

## Current state (Android launcher: generated, original)
Generated from the code-drawn emblem geometry (`lib/design/brand/spartan_emblem.dart`):
gold crest plumes (`AppColors.metallicGold`) and a light-gold helmet shell
(`goldLight`) with face cutouts, on obsidian (`AppColors.obsidianBlack`
`#090A0C`). Wordmark is not part of the icon.

- `res/drawable/ic_launcher_foreground.xml`: vector, 108dp, artwork inside the
  66dp safe zone (group scale 0.62).
- `res/drawable/ic_launcher_monochrome.xml`: same silhouette, single color
  (Android 13 themed icons).
- `res/drawable/ic_launcher_background.xml` + `colors.xml` `ic_launcher_background`.
- `res/mipmap-anydpi-v26/ic_launcher.xml` and `ic_launcher_round.xml`
  (adaptive: background, foreground, monochrome).
- `res/mipmap-{m,h,xh,xxh,xxxh}dpi/ic_launcher.png` (rounded square) and
  `ic_launcher_round.png` at 48/72/96/144/192 px (API 24-25 fallback; minSdk 24).
- `docs/design/assets/play_store_icon_512.png`: 512x512 full-bleed Play icon.
- Native launch screen: `launch_background.xml` is solid `brand_background`
  (`#090A0C`) for light and dark; Android 12+ sets
  `windowSplashScreenBackground` in `values-v31` / `values-night-v31` and uses
  the launcher icon as the splash icon.
- App label: `@string/app_name` = "One More Rep" (brand name, not translated; no
  `values-ar`).

Note: the palette below predates the token update; tokens in
`lib/design/tokens.dart` are the source of truth.

### Replacing the artwork
Replace the vector layers (keep names), the five legacy PNG pairs and the 512
Play icon with the designer's exports; no manifest change is needed. The
generator used was a throwaway script (pure Python, no dependencies) that is
intentionally not in the repo; the vector XML is the editable source.

## Palette for artwork
Background `#0A0A0B`, gold `#C9A24B` / `#E2C27A`, silver `#D3D6DB` /
`#A9ADB4`, graphite `#1A1B1E`. Wordmark: Barlow Condensed ExtraBold,
"ONE MORE REP", tracking +1.6.

## Android adaptive icon (required)
All layers 108x108 dp canvas; the visible mask is the central 72x72 dp, keep
critical artwork inside the central 66x66 dp safe zone.

| Asset | Pixel size per density | Notes |
|---|---|---|
| Foreground | 108dp: mdpi 108, hdpi 162, xhdpi 216, xxhdpi 324, xxxhdpi 432 | transparent PNG, emblem in silver + gold |
| Background | same | flat `#0A0A0B` (color resource is enough) or subtle ember gradient |
| Monochrome (Android 13 themed icons) | same | single-color emblem silhouette on transparent, alpha only |
| Play Store icon | 512x512 PNG, 32-bit, full bleed, no rounded corners | |
| Legacy round/square fallback | mdpi 48, hdpi 72, xhdpi 96, xxhdpi 144, xxxhdpi 192 | generated from the same art |

Files to create: `res/mipmap-anydpi-v26/ic_launcher.xml` (and `_round`)
referencing foreground, background and `<monochrome>`.

## Native launch screen (Android 12+)
`windowSplashScreenBackground` `#0A0A0B`; `windowSplashScreenAnimatedIcon`:
emblem on transparent, 288x288 dp canvas (192 dp visible circle), no
animation required. Pre-Android 12: `launch_background.xml` with the same
background and a centered 96 dp emblem bitmap.

## iOS (when targeted)
AppIcon set from a 1024x1024 opaque PNG (no alpha, no rounded corners) plus
the standard sizes; launch screen `#0A0A0B` with the emblem.

## Still missing
1. Optional: designer-final emblem master (SVG/PDF) to replace the generated one.
2. Dedicated Android 12+ splash icon (currently the launcher icon).
3. iOS AppIcon set and launch image.
