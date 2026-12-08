# Food database and food log (Spartan AI nutrition, owner directive 2026-11-09)

Status: backend implemented 2026-11-09 (uncommitted). Migrations `2026_11_16_100001`-`100005` are written and **not applied to the dev DB** (the main session applies them after a backup). Nothing numeric is seeded: the database starts empty and is filled by the USDA importer and by reviewed admin entries.

## The rule: the AI never invents nutrition values

1. Every nutrient number a user sees comes from exactly two places: a **structured food row** (per 100 g, with provenance) and the **deterministic Nutrition Engine** (`App\Services\Nutrition\Food\NutritionEngine`) that scales it.
2. The engine is pure PHP: no database, no clock, no model call. A missing nutrient (null) stays null and is reported as `unknown`; it is never replaced by 0, an average or a guess.
3. Core food logging (search, add, edit, totals, targets) works with **no AI at all**. A model may later only *parse text into a food id + amount* (log entry `source = ai_parsed`, `confidence` low/medium); the numbers still come from the database through the engine. A client can never send nutrient values, a source or a confidence (422); the server computes them.
4. Targets come only from the trainee own active nutrition plan (coach plan first, see below) or are `null`. They are never defaulted.
5. AI output stays visibly separate from verified data: `data_quality` (`measured`, `calculated`, `estimate`) and `confidence` (`high`, `medium`, `low`) travel with every food and every log entry.

## Sources and licensing

| `source` | Meaning | Requirements |
|---|---|---|
| `usda_fdc` | USDA FoodData Central (Foundation, SR Legacy) CSV import | `source_ref` = FDC id; license `CC0 1.0 (USDA FoodData Central)`; `data_quality = measured` |
| `admin` | Entered by a super admin from a label or a cited document | `source_note` required (label, brand, date, dataset citation) |
| `owner_dataset` | Dataset supplied by the owner (e.g. an Egyptian foods sheet) | `source_note` required |
| `recipe` | Computed by the engine from ingredients | `kind = recipe`, `data_quality = calculated`, never typed |

USDA FoodData Central data is public domain (CC0 1.0); attribution is nice but not required. Branded Foods and other USDA data types are **not** imported (only `foundation_food` and `sr_legacy_food`). Imported foods are `is_active` and **unreviewed** (`reviewed_at` NULL) until an admin uses the review action; any later edit of values, names or sources clears the review.

Portions ("1 cup = 240 g", "1 loaf baladi = X g") exist only when sourced: a `source_ref` (USDA portion id) or a non-blank `source_note`. No portion is invented.

## Data quality

- `measured`: lab or label values (USDA, a package label).
- `calculated`: produced by the engine from recipe ingredients (weight based, raw weights, no cooking yield assumed). A nutrient unknown for any ingredient is unknown for the recipe, not a partial sum.
  - It is also set by the USDA importer for FNDDS survey dishes (kind dish, USDA calculates the values from a typical recipe). Admins can keep or relabel it when editing such a food (API and web form), but can never newly assign it. A log entry from a non-recipe calculated food gets confidence medium (it is a typical recipe, not the user's); recipes stay high. The mobile badge shows Calculated / محسوب.
- `estimate`: an admin-entered approximation. A log entry of an estimate food gets `confidence = medium`; others `high`.

## ERD

```mermaid
erDiagram
    users ||--o{ food_log_entries : logs
    foods ||--o{ food_aliases : "named by"
    foods ||--o{ food_portions : "measured in"
    foods ||--o{ recipe_ingredients : "recipe has"
    foods ||--o{ recipe_ingredients : "used as ingredient"
    foods ||--o{ food_log_entries : "eaten as"
    food_portions ||--o{ food_log_entries : "by portion"
    users ||--o{ foods : "created_by / reviewed_by"

    foods {
        bigint id PK
        string name_en
        string name_ar "nullable"
        string name_en_normalized
        string name_ar_normalized "nullable"
        string kind "ingredient|dish|packaged|restaurant|recipe"
        string category
        string brand "nullable"
        string barcode "nullable, unique"
        decimal kcal "per 100 g"
        decimal protein_g
        decimal carbs_g
        decimal fat_g
        decimal fiber_g "nullable = unknown"
        decimal sodium_mg "nullable = unknown"
        string data_quality "measured|calculated|estimate"
        string source "usda_fdc|admin|recipe|owner_dataset"
        string source_ref "unique with source"
        string source_license
        string source_note
        bool is_active
        bigint reviewed_by "with reviewed_at"
        timestamp deleted_at
    }
    food_aliases {
        bigint food_id FK
        string alias
        string alias_normalized "pg_trgm GIN"
        string locale "en|ar|ar-EG"
    }
    food_portions {
        bigint food_id FK
        string name_en
        decimal grams ">0"
        bool is_default "one live default per food"
        string source
        string source_ref
        string source_note
    }
    recipe_ingredients {
        bigint recipe_id FK
        bigint ingredient_id FK
        decimal grams ">0"
    }
    food_log_entries {
        bigint user_id FK
        date logged_on "trainee timezone"
        string meal
        bigint food_id FK
        string food_name_snapshot
        decimal quantity
        string unit "g|portion"
        bigint portion_id FK "nullable"
        decimal grams
        int kcal "snapshot"
        decimal protein_g "snapshot"
        decimal fiber_g "nullable"
        json per100_snapshot
        string data_quality
        string confidence
        string source "manual|ai_parsed"
        uuid client_entry_id "unique per user, live rows"
        timestamp deleted_at
    }
```

## Normalization and search

One normalizer, `App\Support\Text\FoodTextNormalizer`, is used when storing (`name_*_normalized`, `alias_normalized`) and when searching: strips Arabic diacritics and tatweel, unifies alef forms (أ إ آ ٱ to ا), alef maksura to ya, ta marbuta to ha, hamza carriers, folds Arabic-Indic digits, lowercases Latin, turns punctuation into spaces and collapses whitespace.

`GET /api/v1/foods?q=` searches English names, Arabic names and **all** aliases; `locale` (`en`, `ar`, `ar-EG`) is a **ranking preference only** (terms in that language win ties). It never filters: the Arabic UI sends `locale=ar` and must still find English names. Without `q` the list is alphabetical.

The query is split into food words (`App\Support\Text\FoodQuery`): any order; stop-words (`and with of the a an in on for`, `و`, `مع`) and cooking-state words are removed; English words get safe singular stems (`eggs` to `egg`, `tomatoes`, `berries`; never tokens of 3 letters or fewer, never words ending in `ss`/`us`/`is`) and the typed word is kept as a variant; Arabic words get a light prefix strip (`و`, `ال`, `وال`, `بال`, `لل`, only when 2 or more letters remain; the typed word stays a variant). No Arabic broken plurals. Best match per food:

- **0 exact**: the term equals the whole normalized query (or, when the query names no cooking state, its food words).
- **1 word match**: every food word starts a word of the term (any order).
- **2 fuzzy**: PostgreSQL `pg_trgm` `word_similarity(word, term) >= food_search.fuzzy_threshold` (0.4) for every food word ("chiken brest" finds chicken breast); other drivers (the SQLite tests) match when any word starts a word. Thresholds and the processed-form list are in `config/food_search.php`.

Order (deterministic): tier, cooking-state compatibility, processed-form penalty, whole word vs word prefix (a name whose first word is the first query word wins: `Egg, whole` before `Eggplant`), preferred locale, trigram similarity, shorter normalized name, id. Processed forms (`dried dehydrated powder powdered puffed flour lunchmeat luncheon babyfood mix concentrate crackers chips`) rank below plain foods unless the query contains the word. Stored values are normalized exactly as before (no data change, no migration).

### Cooking states (`App\Support\Text\FoodState`)

States: raw, cooked (generic), boiled, grilled, roasted, fried, baked, braised, steamed, stewed, broiled, dried, canned, frozen. Detected in the query (English words and participles; Arabic state words such as `نيء مطبوخ مسلوق مشوي مقلي بالفرن مجفف معلب مجمد`) and in USDA-style English food names (whole words). These are state vocabulary, **not food aliases**. Compatibility: same state; requested *cooked* accepts any cooked-family state; a specific method accepts only itself; raw, dried and canned accept only themselves. Foods with no detectable state are "unspecified". In the list, compatible foods rank first, then unspecified, then incompatible ones (still visible, the name shows the state).

### Arabic display names (`foods:import-arabic-names`, 2026-11-22)

Every catalogue food has an Arabic display name (`foods.name_ar`, searchable through `name_ar_normalized`) and every portion an Arabic label (`food_portions.name_ar`). The curated, versioned source is `backend/database/data/food_names_ar.csv` (one row per food: `source,source_ref,name_en,name_ar,confidence,note`; 374 Foundation Foods, 33 rows marked `medium` with the reason) and `backend/database/data/food_portion_names_ar.csv` (76 English portion labels → Arabic, applied to every portion with that exact English label, so future imports reuse them). Style: MSA catalogue order, no definite article on searchable words, transliterated varieties/cuts/grades, regional synonyms in parentheses.

```
php artisan foods:export-names [--only-missing]           # read-only: foods.csv, portions.csv, integrity.json (counts + fingerprints)
php artisan foods:import-arabic-names                      # dry run
php artisan foods:import-arabic-names --apply [--overwrite]
```

- Names only: one transaction compares fingerprints of every non-translation column (nutrition, English names, kinds, categories, provenance, portion grams) and row counts before/after, and rolls back on any difference. Audit action `foods.arabic_names_imported`.
- A row applies only while the stored English name still equals `name_en` (renamed foods are reported, never given a stale translation). Existing Arabic names (e.g. typed by an admin) are kept unless `--overwrite`.
- `foods:import-usda` never writes `name_ar` / `name_ar_normalized` / portion `name_ar`, so re-imports keep translations (`FoodArabicNamesImportTest::test_a_usda_reimport_never_overwrites_arabic_names`). New foods from a later import: `foods:export-names --only-missing`, translate, add rows, re-run the import.
- Categories stay the stored English USDA text (filter key); `App\Support\Catalog\FoodCategoryNames` gives the Arabic label, exposed as `category_ar` in the food API and through `Food::localizedCategory()`. `Food::localizedName()` / `FoodPortion::localizedName()` pick the Arabic name for the current locale.
- Search covers `name_en`, `name_ar` and aliases in every locale (query-side Arabic prefix stripping, ة/ه, hamza and diacritic normalization; pg_trgm handles unfinished words and typos on PostgreSQL: `tests/Integration/FoodArabicSearchPgTest.php`).

### Arabic aliases (historical note)

Before the display names above, the code contained **no Arabic food aliases and no Arabic to English food dictionary** (owner decision: no unreviewed aliases). Arabic food words (`فراخ`, `رز`, `بيض`, `تونة`, `صدور فراخ`...) therefore match nothing until the reviewed-alias phase adds `food_aliases` rows (or Arabic names); Arabic *state* words and the Arabic prefixes above already work. Once an alias exists the state rules apply to it (an alias `صدور فراخ` on raw chicken never auto-selects for `صدور فراخ مشوية`). The catalog has no cooked rice, boiled egg or grilled chicken: such queries list the raw/dried foods lower and the AI parse asks instead of substituting.

## Nutrition Engine rules

- `forGrams(per100, grams)` and `forPortion(per100, portionGrams, count)`; rounding: **kcal and sodium_mg integers, all gram nutrients 1 decimal**, half away from zero.
- `recipePer100g(ingredients)`: weight based, stored on the recipe row (2 decimals) as a snapshot with `data_quality = calculated`. Recomputed when the ingredients change or when an ingredient food changes its nutrients (audited, review cleared). Recipes cannot contain recipes (no cycles).
- `sum(sets)`: totals of already rounded entry snapshots plus `unknown` (nutrients where at least one entry had no value: the total is then a lower bound; null when no entry knows it; zero entries means all totals 0 and nothing unknown).
- `remaining(totals, targets)`: target minus consumed for kcal, protein, carbs, fat; negative = over; null target or null total gives null.

## Food log

Entries store the engine result (rounded) **and** the per-100 g profile used (`per100_snapshot`). Editing the food later never changes an entry. Editing an entry amount recomputes from the snapshot, not from the live food. A food, portion or recipe can be deleted/changed without affecting history (foods are soft deleted; hard deletes are blocked by `RESTRICT` foreign keys).

- Dates: `logged_on` is a date in the trainee timezone; default today there; accepted window today minus 365 days to tomorrow. At most 200 entries per day.
- Idempotency: `client_entry_id` (uuid) unique per user among live rows; a replay returns the existing entry with 200 (a different payload with the same id is ignored, the first entry wins).
- Gating: POST and PATCH need `subscription.active:trainee` + `subscription.feature:nutrition` (a workout-only plan gets 403 `subscription_feature_required`, `feature = nutrition`); GET and DELETE stay open (like nutrition plans). Rate limit `food-log-writes` (60/min, 1000/day per user). Coaches and admins get 403 on the trainee routes; another user entry is 404.

### Daily targets (summary)

`GET /trainee/food-log/summary?date=`: the trainee **active** plans whose `starts_on`/`ends_on` window contains the date, **coach plans first**, then own/AI plans (newest first). A coach plan only counts while its relationship is active and the coach nutrition entitlement is live (a lapsed coach plan is history). Targets are the item totals of the plan day rows that apply to that ISO weekday (an every-day row applies to all days). A plan with no items that day gives no target; if nothing applies, `plan`, `targets` and `remaining` are `null`.

## API contract

Errors use the standard shape `{message, code, errors?}`.

`GET /api/v1/foods?q=rice&locale=en&kind=ingredient&per_page=20` (activated trainee, coach, admin; throttle `food-search` 60/min)

```json
{
  "data": [{
    "id": 12, "name_en": "Rice, white, cooked", "name_ar": "أرز أبيض مطبوخ", "kind": "ingredient",
    "category": "Cereal Grains and Pasta", "category_ar": "الحبوب والمعكرونة", "brand": null, "barcode": null,
    "per_100g": {"kcal": 130, "protein_g": 2.7, "carbs_g": 28, "fat_g": 0.3, "fiber_g": 0.4, "sodium_mg": null},
    "data_quality": "measured",
    "source": {"type": "usda_fdc", "ref": "168878", "license": "CC0 1.0 (USDA FoodData Central)", "note": "USDA FoodData Central sr_legacy_food 168878"},
    "reviewed": false,
    "portions": [{"id": 5, "name_en": "1 cup", "name_ar": null, "grams": 158, "is_default": true, "source": "usda_fdc", "source_ref": "9001", "source_note": "USDA FoodData Central portion 9001"}]
  }],
  "links": {}, "meta": {"current_page": 1, "per_page": 20, "total": 1}
}
```

`GET /api/v1/foods/{id}` returns `{"data": {...same food, plus "ingredients": [{"food_id", "name_en", "grams"}] for a recipe}}`. Admins additionally get `is_active`, `aliases`, `reviewed_at`, `reviewed_by`, timestamps. Inactive or deleted foods are 404 for non-admins.

Plan picker (2026-12-07): `GET /api/v1/foods/picker` (and `GET /coach/foods/search` for the dashboard) uses the same matching as `/foods`, caps `per_page` at 50, orders the caller's own recent foods and then the most used foods first within equal relevance, and adds `recently_used` to each row. Nutrition plan items may reference a food (`food_id`, `food_portion_id`, `grams`); the backend computes the macros: see `docs/architecture/NUTRITION.md`.

`GET /api/v1/trainee/food-log?date=2026-11-04`

```json
{"data": {
  "date": "2026-11-04",
  "entries": [{
    "id": 31, "logged_on": "2026-11-04", "meal": "lunch", "food_id": 12, "food_name": "Rice, white, cooked",
    "quantity": 150, "unit": "g", "portion_id": null, "portion_name": null, "grams": 150,
    "nutrients": {"kcal": 195, "protein_g": 4.1, "carbs_g": 42, "fat_g": 0.5, "fiber_g": 0.6, "sodium_mg": null},
    "data_quality": "measured", "confidence": "high", "source": "manual",
    "client_entry_id": "0b9e6a6e-2f0c-4a77-9d58-7c5f1d0b3a11", "created_at": "...", "updated_at": "..."
  }],
  "totals": {"kcal": 195, "protein_g": 4.1, "carbs_g": 42, "fat_g": 0.5, "fiber_g": 0.6, "sodium_mg": null, "unknown": ["sodium_mg"]}
}}
```

`POST /api/v1/trainee/food-log` (201 created, **200** with the existing entry on a replayed `client_entry_id`)

```json
{"food_id": 12, "meal": "lunch", "grams": 150, "date": "2026-11-04", "client_entry_id": "0b9e6a6e-2f0c-4a77-9d58-7c5f1d0b3a11"}
{"food_id": 12, "meal": "snack", "portion_id": 5, "count": 1.5}
```

Exactly one of `grams` or `portion_id` + `count`. `kcal`, `protein_g`, `carbs_g`, `fat_g`, `fiber_g`, `sodium_mg`, `data_quality`, `source`, `confidence`, `user_id` are rejected (422). Returns `{"data": <entry>}`.

`PATCH /api/v1/trainee/food-log/{id}` accepts any of `meal`, `date`, `grams`, or `portion_id` + `count`, or `count` alone for an entry logged by portion (`food_id` and `client_entry_id` are immutable). `DELETE` returns 204.

`GET /api/v1/trainee/food-log/summary?date=2026-11-04`

```json
{"data": {
  "date": "2026-11-04", "entry_count": 1,
  "totals": {"kcal": 195, "protein_g": 4.1, "carbs_g": 42, "fat_g": 0.5, "fiber_g": 0.6, "sodium_mg": null, "unknown": ["sodium_mg"]},
  "plan": {"id": 7, "source": "coach", "title": "Cutting plan"},
  "targets": {"kcal": 2200, "protein_g": 160, "carbs_g": 220, "fat_g": 60},
  "remaining": {"kcal": 2005, "protein_g": 155.9, "carbs_g": 178, "fat_g": 59.5}
}}
```

Without a usable plan: `"plan": null, "targets": null, "remaining": null`.

### Nutrition day tracker (meal checklist and water)

Trainee only (coach/admin 403, another user's record 404). Reads are open; writes need `subscription.active:trainee` + `subscription.feature:nutrition` and are limited by `nutrition-day-writes` / `water-writes` (60/min, 1000/day per user). Plans are resolved by the same `ActivePlanResolver` as the summary above (coach plan first, liveness rules); meals are the plan day rows of the date's ISO weekday.

- `GET /trainee/nutrition/day?date=` (default today in the trainee timezone): `{date, plan: {id, title}|null, meals: [{id, name, meal_time, sort_order, planned: {kcal, protein_g, carbs_g, fat_g}|null, status: eaten|skipped|null, log_id, is_next}], water: {goal_ml, total_ml, remaining_ml, reached, entries: [{id, logged_on, amount_ml, created_at}]}}`. `planned` is the sum of the stored item macros. `is_next`: the first unlogged meal whose time has not passed (today only), else the first unlogged meal.
- `PUT /trainee/nutrition/meals/{meal}/status` `{date, status: eaten|skipped, client_entry_id?}`: the meal must belong to the active plan day of that date (else 404); `date` within trainee today +/- 1 day (else 422). 201 when written, 200 with the existing row for the same status or a replayed `client_entry_id`. Switching status soft-deletes the previous log and the food log entries it created. `eaten` creates one food log entry per item that references a food (`food_id` + `grams`) through `FoodLogService` (server-side snapshots, `meal` slot from the planned time: before 11:00 breakfast, before 15:00 lunch, before 18:00 snack, else dinner, no time = other; `nutrition_meal_log_id` set). Free-text items (no food reference) and unavailable foods cannot be logged and are skipped; the meal is still recorded as eaten.
- `DELETE /trainee/nutrition/meals/{meal}/status?date=`: undo. Soft-deletes the log and exactly its linked entries; 204, 404 when none.
- `GET /trainee/water?date=`, `POST /trainee/water` `{amount_ml: 50..2000 (integer), date?, client_entry_id?}` (201, or 200 on replay; 422 when the day total would exceed `nutrition.water.max_day_ml` = 20000), `DELETE /trainee/water/{id}` (204; other user's 404), `PATCH /trainee/water/goal` `{goal_ml: 500..8000}`. Default goal `nutrition.water.default_goal_ml` = 2500 while `trainee_profiles.water_goal_ml` is NULL.

Tables: `nutrition_meal_logs` (status + meal name/time snapshots), `water_entries`, `food_log_entries.nutrition_meal_log_id`, `trainee_profiles.water_goal_ml`. Tests: `NutritionDayTrackerTest`.

Admin (`/api/v1/admin/...`, super admin only, writes throttled by `food-admin-writes`, all audited): `GET /foods?q=&locale=&kind=`, `GET /foods/{id}`, `POST /foods`, `PATCH /foods/{id}`, `DELETE /foods/{id}` (soft; 422 while the food is an ingredient of a live recipe), `POST /foods/{id}/review`, `POST /foods/{id}/aliases {alias, locale}`, `DELETE /foods/{id}/aliases/{alias}`, `POST|PATCH|DELETE /foods/{id}/portions[/{portion}]`, `PUT /foods/{id}/ingredients {ingredients: [{food_id, grams}]}`.

```json
{"name_en": "Lentils, cooked", "name_ar": "عدس مسلوق", "kind": "ingredient", "category": "Legumes",
 "kcal": 116, "protein_g": 9, "carbs_g": 20.1, "fat_g": 0.4, "fiber_g": 7.9, "sodium_mg": null,
 "data_quality": "measured", "source": "admin", "source_note": "Package label, brand X, 2026-11"}
{"name_en": "Rice and chicken", "kind": "recipe", "category": "Home cooking", "ingredients": [{"food_id": 1, "grams": 300}, {"food_id": 2, "grams": 100}]}
```

A non-recipe food requires `data_quality` (`measured` or `estimate`), `source` (`admin`, `owner_dataset`, `usda_fdc`; `source_ref` required for USDA) and `source_note`. A recipe prohibits all numbers, `data_quality` and `source`. `kind` never changes. Web: `/admin/foods` (list, search, filters), `/admin/foods/create`, `/admin/foods/{id}` (values, review, portions, aliases, recipe ingredients), `/admin/foods/{id}/edit`.

## Importing the USDA data (owner)

1. Download the official CSV zips from the FoodData Central download page, https://fdc.nal.usda.gov/download-datasets (sections "Foundation Foods" and "SR Legacy", format CSV). Unzip each into its own folder, for example `D:\data\usda\foundation` and `D:\data\usda\sr_legacy`. Each folder must contain `food.csv`, `food_nutrient.csv`, `nutrient.csv` (required) and `food_portion.csv`, `measure_unit.csv`, `food_category.csv` (optional but recommended). Nothing is downloaded by the app.
2. Back up the database, then apply the migrations (main session): `php artisan migrate`.
3. Dry run (default, writes nothing): `php artisan foods:import-usda D:\data\usda --limit=50`. The path may be one dataset folder or a folder that contains the dataset folders.
4. Apply: `php artisan foods:import-usda D:\data\usda --apply` (idempotent: safe to re-run; foods are matched by FDC id; reviewed or admin-deleted foods are never touched).

Mapping: energy `1008` (kcal) with `2047`/`2048` (Atwater) as fallback, protein `1003`, carbs `1005`, fat `1004`, fiber `1079`, sodium `1093`. The importer aborts if `nutrient.csv` reports a different unit for a mapped nutrient. A food without a name, energy, protein, carbs or fat is **skipped and listed**, never filled; a value outside the database bounds is skipped too. Foods are created as `kind = ingredient`, `data_quality = measured`, `source_license = "CC0 1.0 (USDA FoodData Central)"`. Portions come from `food_portion.csv` (rows with a non-positive weight are skipped; the first becomes the default).

### FNDDS (prepared, owner approval required)

Status: **prepared, not imported.** The importer can read the USDA Food and Nutrient Database for Dietary Studies (FNDDS 2021-2023, "Survey (FNDDS)" in FoodData Central, JSON, 5432 foods, public domain CC0), but `--apply` is refused until the owner approves the dataset.

Commands (the official zip holds `surveyDownload.json`; `FoodData_Central_survey_food_json_<date>.json` is also recognised by name, alone or inside a directory):

```
# 1. Review (dry run, writes nothing; always allowed)
php artisan foods:import-usda D:\data\usda\fndds\surveyDownload.json --dataset-type=fndds --release="FDC FNDDS 2021-2023 (2024-10-31)"

# 2. After the owner approval and a database backup (main session)
php artisan foods:import-usda D:\data\usda\fndds\surveyDownload.json --dataset-type=fndds --release="FDC FNDDS 2021-2023 (2024-10-31)" --apply --approved-dataset=fndds
```

- **Gate**: `--apply` on an FNDDS file without `--approved-dataset=fndds` fails with "FNDDS import requires owner approval; see docs/architecture/FOOD_DATABASE.md" and writes nothing (enforced in `UsdaFoodImporter::run`, not only in the command). Foundation / SR Legacy behaviour is unchanged.
- **Recognition**: official file name, else the top-level key `SurveyFoods` at the start of the file (so `surveyDownload.json` is detected without a hint), else `--dataset-type=fndds|foundation`. A file that does not carry the official name has no derivable release date, so `--release` is **required for `--apply`** (dry run reports `release = unknown`).
- **Mapping**: `kind = dish`, `data_quality = calculated` (USDA computes FNDDS values from ingredient profiles; allowed by the `foods` CHECK for non-recipe kinds), `source = usda_fdc`, `source_ref = fdcId` (FNDDS ids are distinct from Foundation ids; idempotent by `(source, source_ref)`), license `CC0 1.0 (USDA FoodData Central)`, `source_release = "FDC FNDDS 2021-2023 (<file date>)"`, `category` = WWEIA category description. Nutrient ids and units are the Foundation ones (unit mismatch aborts); missing optional nutrients stay NULL; a food without energy or a macro is skipped and listed. Single-ingredient items are **not** distinguished: every FNDDS food is a `dish`.
- **Portions**: `portionDescription` is the name ("1 cup", "1 fl oz"). Numeric-only `modifier` codes (e.g. `63480`) are ignored, a textual modifier is appended in parentheses. Rows starting with "Guideline amount" or equal to "Quantity not specified" are bookkeeping, not user portions, and are skipped, as are rows with a gram weight not in (0, 20000].
- **Memory**: the 66 MB file is decoded in memory. The command raises `memory_limit` for this run to `max(512M, 20 x file size)`, capped at 3G (never lowers it; `-1` is left alone). Dry run of the real file: about 600 MB peak, about 5 s.
- **Dry run of the official 2024-10-31 file**: 5432 foods read, 5431 would be created, 1 skipped (FDC 2705383, no energy), 16515 portions, 18 foods without portions, fiber / sugars / saturated fat / sodium present on all 5431.

What it would add: cooked staples (Rice, white, cooked; Egg, whole, boiled or poached; Chicken breast baked, broiled or roasted; Lentils and Chickpeas cooked from dried) and Middle-Eastern items (Falafel, Hummus, Fava beans cooked, Tahini, Bread pita, Tabbouleh, Stuffed grape leaves). What it does **not** have: koshari, molokhia as a dish, kofta, lentil soup. Those still need an owner dataset or a recipe built from sourced ingredients.

## Arab dishes dataset (`foods:import-arab-dishes`, 2026-12-02)

The USDA catalogue has no Egyptian, Levantine or Gulf dishes, so the AI coach could not answer meal questions about koshari, ful, shawarma, kabsa and similar foods, nor about the fast food, fried food and sweets people actually eat. `backend/database/data/arab_dishes.csv` (about 100 dishes, version 1) fills that gap.

- **Source and quality**: every row is an owner-dataset ESTIMATE per 100 g of the dish as usually served (`source = owner_dataset`, `source_ref = slug`, `kind = dish`, `data_quality = estimate`), built from typical recipe composition and cross-checked against published food composition tables (NNI Egypt; FAO/INFOODS Middle East). kcal is derived from the estimated macros with Atwater factors (4/4/9); a unit test enforces 10 percent agreement. These are not laboratory values: AI answers must present them as estimates. `fiber_g` empty means unknown. Each row carries a `source_note` and an optional typical portion (grams, with English and Arabic names).
- **Columns**: `slug, name_en, name_ar, aliases_en, aliases_ar, category, kind, kcal, protein_g, carbs_g, fat_g, fiber_g, portion_name_en, portion_name_ar, portion_grams, data_quality, source_note`. Aliases are pipe separated. Categories reuse existing catalogue categories so their Arabic labels work.
- **Import (owner approval required)**: `php artisan foods:import-arab-dishes` is a dry run and prints what would be created, updated and skipped; `--apply` writes. Idempotent by (`owner_dataset`, slug). Foods are created active but UNREVIEWED; aliases are created `pending` (curated list source: searchable, never used for automatic matching until approved, rejected tombstones are never resurrected); the portion is created default and sourced. Existing foods are never changed; `--update-unreviewed` refreshes existing unreviewed live dishes from the file, and reviewed or soft-deleted foods are always skipped. One audit entry (`foods.arab_dishes_imported`) is written per apply.
- **Review workflow**: after the import a Super Admin reviews each dish in `/admin/foods` (edit values against a trusted table, then mark reviewed) and approves or rejects aliases in `/admin/food-aliases`. Editing a reviewed dish clears its review, as for any food. Wrong values are fixed in the CSV and re-imported with `--update-unreviewed` only while the dish is unreviewed; after review, correct it in the admin screens.
- **Tests**: `ArabDishesDatasetTest` (file completeness, both names, Atwater), `ArabDishesImportTest` (dry run, apply, idempotence, reviewed rows, invalid rows), `FoodSearchArabDishesTest` (search variants).

### Search normalization rules (verified on the dish data)

Names, aliases and queries all pass through `FoodTextNormalizer`: Arabic diacritics and tatweel are removed; أ إ آ become ا; ة becomes ه; ى and ئ become ي; ؤ becomes و; Arabic-Indic and Persian digits become ASCII; Latin text is lowercased; punctuation is a space (`ta'meya` is two words `ta meya`). Arabic words of three or more letters match whole words only (with the endings ة/ه, ات, ان, ين, ون) after a light strip of و, ال, وال, بال, لل; shorter fragments and English words match as prefixes ("kosh" finds koshari). English spelling variants (koshary, kushari, tameya, foul, shawerma, knafeh, basbosa, mahshy) are NOT guessed: they are stored as aliases. A word that ends in ا in one spelling and ة/ه in another (شاورما / شاورمة) also needs an alias. Pending and approved aliases are both searchable.

## Egyptian names (alias tooling, no data shipped)

Aliases (`en`, `ar`, `ar-EG`) can be attached to **existing** foods by an admin (API or web). No Egyptian dish is created with invented numbers; an Egyptian dish needs either an owner dataset import or a recipe built from sourced ingredients.

### Alias review (pending / approved / rejected)

`food_aliases` carries `status` (`pending`|`approved`|`rejected`), `source` (`admin`|`curated_list`), `source_note`, `reviewed_by`, `reviewed_at` (migrations `2026_11_19_100001` review columns, `..._100002` default `pending`, `..._100003` allows `rejected`; additive; CHECKs on PostgreSQL: enums, a curated row needs a non-blank note, an approved curated row needs its review, reviewer and time come as a pair). The column default is **`pending`** (fail-closed: a row written without an explicit status never drives an automatic match); every write path sets the status explicitly anyway. (SQLite, used by the unit/feature tests, keeps the old default; it has no CHECKs.)

- **approved**: aliases typed by an admin (API/web create; the admin is the reviewer, `source = admin`) and curated aliases an admin approved. Counted everywhere: search, exact-name detection, automatic match in the AI parse, verbatim Arabic pairing (`foodsNamedIn`).
- **pending**: aliases imported from the curated list. They are **searchable** (list/search, admin and users, so a person can find and explicitly choose the food) and may appear as AI-parse *candidates*, but they **never** produce an automatic match: `FoodSearch` also returns `approved_match_rank` / `approved_whole_rank` (names and approved aliases only) and `FoodMatcher` uses those plus `status = approved` for its exact-name test. For the matcher the search runs with the internal option `approved_first`, which orders foods that match through names or approved aliases before everything else, over a window of 30 rows, so pending aliases can never push an approved match out of the candidate window and make an ambiguous phrase look unique. The cooking-state rules apply on top of an approved alias as before.
- **rejected**: a curated alias an admin rejected. The row is kept as a **tombstone** (with `reviewed_by`/`reviewed_at`) so the next import cannot bring it back. It is excluded from search, matching and `foodsNamedIn`; admins still see it (with its status) in the food's alias list and in the review queue (`status=rejected`). Rejecting an *admin-created* alias deletes it as before. An admin can approve a rejected alias again (single approve endpoint; the bulk endpoint only approves pending aliases).

Curated list: `backend/database/data/food_aliases_ar.csv` (UTF-8, header `fdc_id,alias,locale,note`, `locale` in `en|ar|ar-EG`, `note` = required provenance text, `#` lines are comments, one alias may appear for several `fdc_id`s). Import (dry run by default, idempotent, audited with counts only):

```
php artisan foods:import-aliases database/data/food_aliases_ar.csv           # dry run
php artisan foods:import-aliases database/data/food_aliases_ar.csv --apply   # insert as pending
```

Each row needs an existing, live, active `usda_fdc` food whose `source_ref` equals `fdc_id`; unknown FDC ids are ignored and reported, malformed or inactive/deleted-food rows are reported with their line number (never the cell content). Alias and note cells that start with `=`, `+`, `-`, `@`, TAB or CR are rejected as invalid (spreadsheet formula injection). Existing (food, normalized alias, locale) rows of **any** status are left unchanged: admin rows are never touched, and a rejected alias stays rejected (never resurrected, never re-imported as pending). Inserted rows: `status = pending`, `source = curated_list`, `source_note = "Curated name list (backend/database/data/food_aliases_ar.csv): <note>"`.

Review: web `/admin/food-aliases?status=pending|approved|rejected` (food, alias, locale, note; approve, reject, bulk approve of the selected pending rows, paginated) and the aliases card of each food page; API `POST /api/v1/admin/foods/{food}/aliases/{alias}/approve` (also re-approves a rejected alias), `POST /api/v1/admin/food-aliases/approve` with `{"ids": [...]}` (max 200, pending only), reject = `DELETE /api/v1/admin/foods/{food}/aliases/{alias}` (curated: marks `rejected`; admin-created: deletes). Super admin only, rate limited with the other food writes, audited with ids/counts only (`food.alias_approved`, `food_aliases.bulk_approved`, `food_aliases.imported`, `food.alias_rejected`, `food.alias_removed`). Admin food responses expose each alias `status`, `source` and `source_note`; non-admin responses never contain aliases.

### Recording review decisions in bulk (`foods:review-aliases`)

`php artisan foods:review-aliases database/data/food_aliases_ar_review.csv --reviewer=<super_admin_user_id> [--apply]` (dry run by default). CSV header `alias,locale,decision,reason`, `decision` = `approve|pending`, `#` lines are comments. Per row, the **curated-list** aliases with that normalized text and locale (on live foods) are handled: `approve` approves the still-pending ones through `FoodService::approveAlias` (the normal audited path: `food.alias_approved` with the reviewer as actor) and appends `" | Review: <reason>"` to `source_note` (truncated to 500); `pending` leaves them pending and appends the same note so admins see why. Rejected aliases and admin-created aliases are never touched. The reviewer must exist, be active and be a super admin (checked also for a dry run). Idempotent: an approved alias is counted as "already approved" and the same note is never appended twice. The report lists rows, approved (`would approve` in a dry run), already approved, left pending, rejected untouched, not found (with the line numbers) and invalid rows.

## Tests

`FoodTextNormalizerTest`, `FoodQueryTest`, `FoodStateTest`, `NutritionEngineTest` (unit); `FoodImporterTest` (fixtures in `tests/fixtures/usda/`), `FoodSearchTest`, `FoodSearchStateTest`, `FoodLogTest`, `FoodAdminTest` (SQLite); `FoodAliasReviewTest` (alias import and review, SQLite), `Integration/FoodConstraintsTest` (every CHECK, unique, NULL case, trigram indexes and ranking), `Integration/FoodSearchPgTest` (typo tolerance, ranking, state safety on PostgreSQL) and `Integration/FoodLogFlowTest` (PostgreSQL).

## AI food description

Trainees can describe a meal in free text; the local model only extracts foods and amounts, and this database plus the Nutrition Engine compute every number. Nothing is saved before an explicit confirm (entries get `source = ai_parsed`). See `AI_FOOD_PARSING.md`.
