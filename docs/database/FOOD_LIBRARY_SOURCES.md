# Food library: sources, quality gates and health rating

Status: 2026-12-03. Everything here is **dry run by default**. Nothing has been imported into Neon. SR Legacy and the recipe dishes ran only on the in-memory SQLite test database.

## Sources

| Source | License | Status |
|---|---|---|
| USDA FoodData Central: **Foundation Foods** | Public domain (CC0 1.0) | ✅ In use (374 foods). `foods:import-usda <path> [--apply]`. **Downloaded and verified 2026-12-07:** `FoodData_Central_foundation_food_json_2026-10-29.zip` from `https://fdc.nal.usda.gov/fdc-datasets/` (linked from the official download page). Size 696,866 bytes; SHA-256 `dd414cc9f1a132626bad354ef6655972c78b44aff14f16114dc899708663c579`. Unzipped JSON 9,349,340 bytes. Dry run: 424 read, 364 importable, 50 skipped (no energy in source), 10 out of range, 373 portions. |
| USDA FDC **SR Legacy** (7,793 foods) | CC0 | ✅ **Downloaded and verified 2026-12-03.** File: `FoodData_Central_sr_legacy_food_csv_2018-04.zip` from `https://fdc.nal.usda.gov/fdc-datasets/`, linked from the official download page. Size 6,074,592 bytes; SHA-256 `b80817294b8850530aaedf2e515c02593b1824f763a0ff356e5c2081643e6fd0`. The existing `foods:import-usda` reads the CSV directory as is. |
| USDA **FNDDS** (survey foods) | CC0, but **gated by owner decision** | ⛔ Until you approve. The importer refuses `--apply` without `--approved-dataset=<token>`. |
| Owner Arab dishes dataset (`database/data/arab_dishes.csv`, 103 dishes) | Owner-authored estimates | ✅ `foods:import-arab-dishes [--apply]`. Imported as `estimate`, unreviewed, with pending aliases. |
| Egyptian NRC *Food Composition Tables for Egypt* | All rights reserved (published book and tables); no open license found | ⛔ Not usable without written permission from the publisher. |
| FAO/INFOODS regional tables (incl. Arab/Near East compilations) | Mostly **CC BY-NC-SA 3.0 IGO** (non-commercial) | ⛔ The NC clause excludes a paid app. Usable only with a separate FAO licence. |
| **Recipe-calculated dishes** (`database/data/recipe_dishes.json`, 66 dishes) | CC0 ingredients plus project-owned recipes | ✅ Implemented: `foods:import-recipes [--apply]`. See below. |

## Quality gate 1: Atwater energy consistency (implemented)

`App\Services\Nutrition\Food\AtwaterEnergyGate`:

- **Estimates:** expected energy is 4·protein + 4·carbs + 9·fat (general Atwater factors). A second estimate counts fibre at 2 kcal/g (EU 1169/2011 Annex XIV), because USDA carbohydrate "by difference" includes fibre.
- **Pass condition:** stated kcal is within **max(15 kcal, 15 %)** of either estimate.
- **Our own estimates** (`foods:import-arab-dishes`): a failing row is **rejected** and listed in the report. All 103 shipped dishes pass.
- **Measured data** (`foods:import-usda`): a failing food is **flagged** (`energy_inconsistent` in the dry-run table plus a problem line) and imported unchanged. Alcohol (7 kcal/g) and polyols legitimately break 4/4/9.
- **Tests:** `tests/Unit/AtwaterEnergyGateTest.php`, `ArabDishesImportTest::test_invalid_rows_are_reported_and_not_imported`.

## Quality gate 2: health rating (implemented; computed, no column)

`App\Services\Nutrition\Food\FoodHealthRating`, exposed as the additive `health_rating` field on `GET /api/v1/foods` and `/foods/{id}`:

- **Rule:** UK Department of Health / FSA front-of-pack "traffic light" thresholds, 2016 guidance (Open Government Licence). Each of fat, saturates, sugars and salt is low, medium or high.

  | Per 100 g (food) | Low ≤ | High > |
  |---|---|---|
  | Fat | 3 g | 17.5 g |
  | Saturates | 1.5 g | 5 g |
  | Sugars | 5 g | 22.5 g |
  | Salt (= sodium × 2.5) | 0.3 g | 1.5 g |

  Drinks (category contains *beverage*, *drink* or *juice*) use the per-100 ml thresholds: fat 1.5/8.75, saturates 0.75/2.5, sugars 2.5/11.25, salt 0.3/0.75.
- **Rating:**
  - `less_healthy`: any known nutrient is high;
  - `healthy`: all four are known and at most one is medium;
  - `moderate`: all four known, otherwise;
  - `unknown`: something is missing and nothing known is high. Missing is never treated as zero.
- **Response shape:** `{"rating": "...", "rule": "uk_fop_traffic_light_2016", "levels": {"fat_g": "low", ...}}`. It describes the nutrient profile only. The apps must present it as general guidance, not as medical advice.
- **No migration.** `database-specialist` confirmed a stored column is only needed if search must **filter or sort** by rating with pagination. That would be a proposal for later: an additive nullable `foods.health_rating` with an index on `(is_active, health_rating)`, filled by a chunked backfill command.
- **Tests:** `tests/Unit/FoodHealthRatingTest.php`, `tests/Feature/FoodHealthRatingApiTest.php`.

## SR Legacy dry run (2026-12-03, SQLite test database)

| Metric | Count |
|---|---|
| Foods read / to create | 7,793 / 7,793 |
| Portions | 14,449 (260 foods have none) |
| Skipped (incomplete, out of range) | 0 |
| **Atwater flags** (`energy_inconsistent`, imported unchanged and flagged for review) | **121**. Mostly alcohol, polyols and very low-energy vegetables, where general 4/4/9 factors don't apply. |
| With fiber / sugars / saturated fat / sodium | 7,231 / 6,007 / 7,450 / 7,709 |

## Recipe-calculated dishes (implemented)

- **Dataset:** `backend/database/data/recipe_dishes.json`, version 1. **66 dishes:**
  - Egyptian street and home food: 16
  - Levantine: 6
  - Gulf: 7
  - Maghreb: 9
  - Egyptian and Arab sweets: 10
  - Western and fast food: 8
  - Healthy staples: 10
- **What each dish has:** English and Arabic names, English and Arabic aliases, a realistic default portion and a recipe note.
- **Overlap:** none with the 103 estimate dishes in `arab_dishes.csv`. The importer skips any dish whose English name another live food already uses.
- **Ingredients:** 107 distinct USDA SR Legacy foods, referenced by `fdc_id`. Each ingredient is listed as it is in the finished dish (cooked grains, legumes and meat; frying oil as the amount absorbed). That way per-100 g values are the weighted mean of the ingredient profiles and no yield factor is needed. This is the same computation `FoodService` uses for admin recipes, and an ingredient change later recomputes the dish.
- **Substitutions, stated in the recipe note:**
  - phyllo for kataifi dough;
  - white pita for regag bread;
  - fresh lemon peel for preserved lemon;
  - bottled pomegranate juice for pomegranate molasses.
- **Importer:** `RecipeDishImporter` / `foods:import-recipes [--file=] [--apply]`.
  - Writes: `kind=recipe`, `data_quality=calculated`, `source=recipe`, active and unreviewed. Aliases are pending, and each dish gets one default portion. Audited as `foods.recipe_dataset_imported`.
  - A dish is skipped and reported when an ingredient is not an active USDA food (so SR Legacy must be imported first), or when its English name is taken.
  - A dish whose computed profile fails the Atwater gate is rejected.
  - Formula-injection text is refused.
  - Idempotent by English name.
- **Test-database run:** after SR Legacy `--apply`, all 66 dishes resolved. 0 skipped, 0 energy-inconsistent; 460 ingredient rows, 239 pending aliases, 66 portions.
- **Tests:** `tests/Feature/RecipeDishImportTest.php`.
- **Review:** the recipes are AI-assisted drafts of common home recipes. A nutritionist should review them in the food dashboard before they are marked reviewed.

## Library expansion 2026-12-07 (recipe-calculated, imported unreviewed)

Data files in `backend/database/data/` (the JSON/CSV files are the source of truth; every recipe lists its USDA ingredient ids and grams, so each value can be audited):

| File | Items | Notes |
|---|---|---|
| `recipe_dishes_arab.json` | 49 | Egyptian/Arab dishes and street food |
| `recipe_dishes_sweets.json` | 38 | Egyptian/Arab sweets |
| `recipe_dishes_western.json` | 49 | gaps not covered by SR Legacy |
| `recipe_dishes_diet.json` | 37 | 28 diet meals, 6 generic shakes, 3 generic bars |
| `recipe_dishes_coffee.json` | 120 | 313 ml portions; whole, skimmed, almond and soy milk; sugar and syrup variants |
| `recipe_dishes_drinks.json` | 57 | tea, juices, smoothies, milk and traditional drinks |
| `food_names_ar_sr_legacy.csv` / `food_portion_names_ar_sr_legacy.csv` | 785 / 117 | Arabic SR Legacy names (medium confidence, need native review) |
| `food_aliases_ar_sr_legacy.csv` | 474 | Egyptian aliases, pending admin approval |
| `atwater_flagged_sr_legacy.csv` | 121 | SR foods flagged by gate 1 (67 alcoholic), imported unchanged |

The recipe format gains an optional `portions` list (the first one is the default; at most 8) and `yield_g` (finished batch weight; values scale by grams / yield_g). Sugars and saturated fat are computed only when every ingredient has them, otherwise they stay null. All 350 new recipes pass gate 1. Coffee: one per-100 g profile per drink, and sizes change only the portion grams; iced cups include ice. Oat milk is absent (no SR Legacy source).

Expected totals on an empty database: 8,676 foods, 15,677 portions, 3,305 aliases, 1,863 recipe ingredients; about 20 MB including indexes (E2E measured 19.7 MB).

## Neon `--apply` commands (you run them; direct host only, see `docs/deployment/VERCEL_NEON_TESTING.md`)

Run each one without `--apply` first and read the table.

1. Arab dishes, dry run:

```powershell
php artisan foods:import-arab-dishes
```

2. Arab dishes, apply:

```powershell
php artisan foods:import-arab-dishes --apply
```

3. USDA Foundation, from a local, unzipped official export:

```powershell
php artisan foods:import-usda "<path to the official Foundation Foods JSON>"
```

```powershell
php artisan foods:import-usda "<path to the official Foundation Foods JSON>" --apply
```

4. Arabic names for USDA foods and portions, dry run then apply:

```powershell
php artisan foods:import-arabic-names
```

```powershell
php artisan foods:import-arabic-names --apply
```

FNDDS stays out until you approve it explicitly.

## Storage estimate (planning figure: Neon free plan 0.5 GB per project, the owner's figure. RENDER_NEON_TESTING.md cites Neon stating 1 GB since October 2026; plan against the smaller number)

| Data | Foods | Approx. size incl. portions, aliases, trigram indexes |
|---|---|---|
| Foundation + Arab dishes (current) | 477 | about 1.5 MB |
| + SR Legacy | 7,793 foods, 14,449 portions | about 20 MB |
| + Recipe dishes | 66 foods, 460 ingredient rows, 239 aliases, 66 portions | under 0.5 MB |
| + FNDDS (gated) | about 13,700 | about 35 MB |
| Food logs | grows with use: about 0.4 KB per entry | 10,000 entries ≈ 4 MB |
