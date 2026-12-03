# Exercise library: bilingual library (EN/AR)

Status: 2026-12-03. Implemented on `staging`. It has run only against the SQLite test database (and the local E2E database, if that run happened). **Nothing has been imported into Neon.** The owner runs the commands at the end of this doc.

## Pipeline

| Step | Command (dry run unless `--apply`) | Writes |
|---|---|---|
| 1. Catalog | `exercises:import-catalog` | Categories, public exercises and category links. Matches names case-insensitively and never modifies an existing exercise. |
| 2. English content | `exercises:import-content --operator=…` | Fills empty English detail fields as `draft`. Never touches reviewed content. |
| 3. Arabic content | `exercises:import-arabic --operator=…` | Fills empty `*_ar` fields as Arabic `draft`, plus category `name_ar`. Never touches Arabic-reviewed exercises or any English field. Audited (`exercise_arabic.imported`). |

The data files are in `backend/database/data/`:

| File | Rows | Source |
|---|---|---|
| `exercise_catalog.json` | 478 rows: 468 unique exercises in 17 categories | See `sources` in the file and the provenance section below. |
| `exercise_content.json` | 468 entries | English. AI-drafted for the workbook rows; free-exercise-db muscles, level and steps for those rows; in-house drafts for the gap rows. |
| `exercise_content_ar.json` | 468 exercises, 17 categories | Arabic names and short instructions, written for the project. |

## Arabic schema (migration `2026_12_04_100001_add_arabic_fields_to_exercises_table`, additive)

- **`exercises` gains these nullable columns:**
  - content: `name_ar`, `name_ar_normalized`, `description_ar`, `instructions_ar`, `common_mistakes_ar` (json), `safety_notes_ar` (json);
  - review state: `content_ar_status` (`null` / `draft` / `reviewed`), `content_ar_reviewed_at`, `content_ar_reviewed_by` (FK to `users`, restrict on delete).
- **`exercise_categories` gains `name_ar`.**
- **Indexes:** btree on `name_ar_normalized` and `content_ar_status`.
- **PostgreSQL only:**
  - `CREATE EXTENSION IF NOT EXISTS pg_trgm`;
  - a GIN trigram index on `name_ar_normalized`;
  - CHECKs on the status values, on reviewed rows having a reviewer and a review time, and on the JSON arrays.
- **No backfill and no unique index on the Arabic name.**
- **`down()` refuses to run while any Arabic data exists.**

## Rules

- **Arabic has its own review state:**
  - An admin edit to Arabic text sets `content_ar_status=draft`, and if it was reviewed, the review is cleared.
  - English edits never touch the Arabic state, and the reverse is also true.
  - Only the admin action **Mark Arabic content as reviewed** (`POST /admin/exercises/{id}/review-arabic`, audited as `exercise.content_ar_reviewed`) sets `reviewed`. It needs an Arabic name plus an Arabic description or Arabic instructions.
- **The client can never write the Arabic state.** `content_ar_*` and `name_ar_normalized` are `prohibited` in the admin requests. `name_ar_normalized` is derived on save with `FoodTextNormalizer`.
- **API (additive):**
  - `ExerciseResource` adds `name_ar`, `description_ar`, `instructions_ar`, `common_mistakes_ar`, `safety_notes_ar`, `content_ar_status`, and `name_ar` on each category.
  - `ExerciseCategoryResource` adds `name_ar`.
  - The fields are returned as stored. The apps fall back to the English field when an Arabic field is null, and label draft Arabic (`content_ar_status != reviewed`) as unreviewed.
- **Search:** `GET /api/v1/exercises?q=` and the admin search match the English name, or the normalized Arabic name. Hamza, ta marbuta, alef maksura and diacritic variants all match.
- **Tests:** `ExerciseArabicContentTest` (12 tests) and `ExerciseShippedDataImportTest::test_expansion_rows_keep_their_explicit_attributes_and_arabic_imports_completely`.

## Provenance

| Source | Version | License | What we use |
|---|---|---|---|
| Owner workbook `mobile/Complete_World_Workout_Exercises.xlsx` | as shipped | Owner-provided | 163 exercises, 8 categories |
| [free-exercise-db](https://github.com/yuhonas/free-exercise-db) `dist/exercises.json` | commit `f00c92c7dcf1216a928a52c3706c7ce8e2f71ed5` (2026-09-27). File SHA-256 `5bb747e3…40bf`; LICENSE.md SHA-256 `6b0382b1…d17e` | **Unlicense** (public-domain dedication), verified in `LICENSE.md` at that commit | 250 curated exercises: names, primary and secondary muscles, level, equipment, English step instructions. **No images.** The download was treated as data: it went to its own empty directory, was read by a separate build script, and nothing in it was executed. |
| In-house (AI-assisted drafts written for the project) | 2026-12-03 | Project-owned | 55 gap exercises: endurance cardio with distance and duration, HIIT, functional and CrossFit-style, mobility, rehab and prehab, plus a few leg movements. All Arabic names and short Arabic instructions. A one-line English description for the expansion rows, built from their structured attributes. |

**How the selection was made:**
- **Dedupe:**
  - 23 free-exercise-db names matched the workbook exactly;
  - near-duplicates were dropped by hand (for example *Barbell Bench Press - Medium Grip* vs *Flat Barbell Bench Press*, and *Pullups*);
  - the build script asserts that no name repeats case-insensitively.
- **Curation:** obscure variants, behind-the-neck movements and duplicate grips were left out. The remaining about 570 free-exercise-db entries can be added in a later batch with the same build.
- **Attributes:** each expansion row carries explicit `muscle_group`, `equipment` and `metric_type`. The keyword mapper stays the fallback for workbook rows.
  - `distance_duration`: endurance cardio and strongman carries or drags;
  - `duration`: HIIT, mobility and holds;
  - `weight_reps`: loaded lifts;
  - `bodyweight_reps`: everything else.
- **Review:** everything imports as `draft` (English) or Arabic `draft`. A qualified coach or admin reviews each exercise in the dashboard. Arabic safety text is medical-adjacent, so draft Arabic must stay labelled as unreviewed in the apps.

## Neon commands

The ordered list with expected row counts is in the release report of 2026-12-03 (Part C). Use the direct host only; see `docs/deployment/VERCEL_NEON_TESTING.md`.

## Storage estimate (Neon free plan: 0.5 GB per project)

| Data | Rows | Approx. size incl. indexes |
|---|---|---|
| Catalog + English content | 468 exercises, 478 links, 17 categories | about 2 MB |
| Arabic columns + trigram index | 468 | about 1 MB |
| Images | none stored (`UPLOADS_ENABLED=false`) | 0 |
