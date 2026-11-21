# Data and content import review (2026-11-12)

Nothing was imported. Both imports write to the database and stay gated on the owner.

## 1. FNDDS (USDA Food and Nutrient Database for Dietary Studies 2021-2023)

| Item | Finding |
|---|---|
| Source | USDA FoodData Central, "Survey (FNDDS)" JSON download (`surveyDownload.json`, release 2024-10-31) |
| Rights | **Clear.** FoodData Central data is public domain under CC0 1.0. Attribution is optional; the importer stores the license `CC0 1.0 (USDA FoodData Central)` and the release on every row |
| Provenance | `source = usda_fdc`, `source_ref = fdcId`, `source_release = "FDC FNDDS 2021-2023 (<file date>)"`. Idempotent by `(source, source_ref)`, so a re-run never duplicates |
| Nutrition values | USDA **calculates** FNDDS values from ingredient profiles of a typical recipe. They are stored as `kind = dish`, `data_quality = calculated` and shown with the "Calculated / محسوب" badge, and log entries from them get `confidence = medium`. They are never presented as measured |
| Mapping | Nutrient ids and units are the same as Foundation's. A unit mismatch aborts the run; a missing optional nutrient stays NULL; a food without energy or a macro is skipped and listed. Portions use `portionDescription`, and bookkeeping rows ("Guideline amount", "Quantity not specified", grams outside (0, 20000]) are skipped |
| Duplicates | FNDDS fdcIds are distinct from Foundation and SR Legacy ids. FNDDS dishes can overlap by name with Foundation ingredients (e.g. "Egg, whole, cooked" vs a dish). They are different `kind`s with different quality badges, and search ranks plain foods first (device case 7) |
| Data quality (last dry run of the official file, recorded in `docs/architecture/FOOD_DATABASE.md`) | 5,432 read; 5,431 would be created; 1 skipped (FDC 2705383, no energy); 16,515 portions; 18 foods without portions; fiber, sugars, saturated fat and sodium present on all 5,431 |
| Dry run today | **Not repeated.** The FNDDS file is not on this machine (`D:\data\usda\fndds\` does not exist) and nothing is downloaded automatically. The command is unchanged |
| Gate | `--apply` requires `--approved-dataset=fndds`, enforced in `UsdaFoodImporter::run`. In this session the permission policy also refused artisan commands that touch the database |

**Blocker (owner):**
1. Decide whether calculated survey dishes belong in the catalog. The rights are clear; this is a product decision.
2. Download the file to `D:\data\usda\fndds\`.
3. Back up the database.
4. Run:
   ```
   php artisan foods:import-usda D:\data\usda\fndds\surveyDownload.json --dataset-type=fndds --release="FDC FNDDS 2021-2023 (2024-10-31)"                      # dry run
   php artisan foods:import-usda D:\data\usda\fndds\surveyDownload.json --dataset-type=fndds --release="FDC FNDDS 2021-2023 (2024-10-31)" --apply --approved-dataset=fndds
   ```

## 2. Exercise content (`backend/database/data/exercise_content.json`)

| Item | Finding |
|---|---|
| Source | Project-authored **AI-drafted** guidance. The file header says: "Requires review by a qualified coach before being marked reviewed" |
| Rights | No third-party text, images or video. The file has no URLs (0 of 163 entries) and no media. The rights question is only internal ownership of the draft text |
| Validation (offline, today) | 163 entries; 0 duplicate names; every entry has description, primary and secondary muscles, difficulty, instructions, common mistakes and safety notes; all 22 muscle values used are valid `ExerciseMuscle` codes; difficulties are only beginner, intermediate or advanced |
| Import behaviour | Fills only **empty** fields of matching catalog exercises, as `content_status = draft`. It never overwrites reviewed content, needs `--operator` with `--apply`, and records the run in the audit log |
| Quality risk | The guidance is unreviewed AI text about exercise technique and safety. The app labels draft content, but a qualified coach should review it before it is marked reviewed |
| Dry run today | **Refused by the session permission policy** (artisan commands that read the dev database were blocked). Nothing was run |

**Blocker (owner):**
1. Approve importing as **draft**.
2. Name the operator.
3. Run:
   ```
   php artisan exercises:import-content                                      # dry run
   php artisan exercises:import-content --apply --operator="<name>"
   ```
4. A coach reviews entries in the admin dashboard.

## 3. Arabic food aliases
Unchanged since cycle 2: the curated list has a provenance note per row; the importer is idempotent and dry-run by default.
