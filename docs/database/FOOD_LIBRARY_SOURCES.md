# Food library: sources, quality gates and health rating

Status: 2026-12-03. Everything here is **dry run by default**. Nothing was imported into any database.

## Sources

| Source | License | Status |
|---|---|---|
| USDA FoodData Central: **Foundation Foods** | Public domain (CC0 1.0) | ✅ In use (374 foods). `foods:import-usda <path> [--apply]`. |
| USDA FDC **SR Legacy** (about 7,800 foods) | CC0 | ✅ Allowed, same importer; recommended next step for coverage. Needs a local download of the official export (about 25 MB zip). **Download needs your approval.** |
| USDA **FNDDS** (survey foods) | CC0, but **gated by owner decision** | ⛔ Until you approve. The importer refuses `--apply` without `--approved-dataset=<token>`. |
| Owner Arab dishes dataset (`database/data/arab_dishes.csv`, 103 dishes) | Owner-authored estimates | ✅ `foods:import-arab-dishes [--apply]`. Imported as `estimate`, unreviewed, with pending aliases. |
| Egyptian NRC *Food Composition Tables for Egypt* | All rights reserved (published book and tables); no open license found | ⛔ Not usable without written permission from the publisher. |
| FAO/INFOODS regional tables (incl. Arab/Near East compilations) | Mostly **CC BY-NC-SA 3.0 IGO** (non-commercial) | ⛔ The NC clause excludes a paid app. Usable only with a separate FAO licence. |
| **Recipe-calculated dishes** | Derived from CC0 ingredients plus our own recipes | ✅ Recommended for Egyptian dishes: the `recipe` food kind already computes per-100 g values from ingredient foods (`FoodService`). See the plan below. |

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

## Recipe-calculated Egyptian dishes (plan, not implemented)

1. Curated file `database/data/egyptian_recipes.csv`: `slug, name_en, name_ar, category, ingredient_fdc_id, ingredient_grams, cooked_yield_grams, source_note`. One row per ingredient. All ingredients come from USDA, matched by `source_ref` = FDC id.
2. New dry-run command `foods:import-recipes`:
   - resolves each FDC id against the live catalog and refuses missing or inactive ingredients;
   - creates `kind=recipe`, `data_quality=calculated` foods through `FoodService` (values computed, never typed), applying a yield factor for water loss or gain;
   - runs the Atwater gate (reject on failure) and creates pending Arabic aliases.
3. Needs: SR Legacy imported first (Foundation alone lacks oils, spices and cooked grains), plus your approval of the recipe list.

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

## Storage estimate (Neon free plan: 1 GB per project, see RENDER_NEON_TESTING.md)

| Data | Foods | Approx. size incl. portions, aliases, trigram indexes |
|---|---|---|
| Foundation + Arab dishes (current) | 477 | about 1.5 MB |
| + SR Legacy | about 8,300 | about 20 MB |
| + FNDDS (gated) | about 13,700 | about 35 MB |
| Food logs | grows with use: about 0.4 KB per entry | 10,000 entries ≈ 4 MB |
