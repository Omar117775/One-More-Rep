# Exercise library: completion plan (EN/AR)

Status: 2026-12-03. **Nothing was imported and no schema was changed.** Two decisions are pending (end of this doc).

## Current pipeline (unchanged)

| Step | Command | Data | Behaviour |
|---|---|---|---|
| Catalog (names, categories) | `php artisan exercises:import-catalog [--apply]` | `database/data/exercise_catalog.json`: 173 rows, **164 unique names** (9 names are listed under two categories, e.g. *Face Pull*), 8 categories. Source: the owner workbook `mobile/Complete_World_Workout_Exercises.xlsx`. | Dry run by default. Deduplicates by case-insensitive name; links an existing exercise to each extra category. |
| Detail content | `php artisan exercises:import-content [--apply --operator="…"]` | `database/data/exercise_content.json`: 163 entries, AI-drafted, `status: draft`. | Fills only empty fields; never touches `reviewed` content; audited. |
| Report | `php artisan exercises:content-report` | Read-only. | |

**Coverage today:** every unique catalog name has English description, instructions, muscles, mistakes and safety notes, all **draft** until a coach reviews them. **Arabic: none.** There is no Arabic column on `exercises`.

## Gap 1: Arabic (needs a schema change, proposed by `database-specialist`, not written)

Proposed additive migration `2026_12_04_100001_add_arabic_fields_to_exercises_table`. Every new column is nullable:

- **Arabic content:** `name_ar`, `name_ar_normalized`, `description_ar`, `instructions_ar`, `common_mistakes_ar` (json), `safety_notes_ar` (json).
- **Arabic review state:** `content_ar_status` (`null` / `draft` / `reviewed`), `content_ar_reviewed_at`, `content_ar_reviewed_by` (FK to `users`, null on delete).
- **Indexes:** btree on `name_ar_normalized` and `content_ar_status`. On PostgreSQL only: a `pg_trgm` GIN index plus CHECK constraints, following the pattern the foods migrations already use.
- **Arabic has its own review status.** An English review must never mark unreviewed Arabic as reviewed, and importing Arabic must never push reviewed English back to draft.
- **No Arabic unique index.** The English unique index already identifies each exercise, and two exercises may legitimately share an Arabic name.
- **No backfill in the migration.** `down()` refuses to run while reviewed Arabic exists.
- **Optional:** `exercise_categories.name_ar`, only if categories are shown in the apps.

**After approval:**
- Write the migration and model casts.
- Add `ExerciseArabicImporter` and the command `exercises:import-arabic {file} [--apply --operator=…]`. Dry run by default. It writes only the `*_ar` columns, only where `content_ar_status` is null or `draft`, normalizes with `FoodTextNormalizer`, and is audited. It reads a curated `database/data/exercise_content_ar.json` keyed by the English name.
- Change the API: add `name_ar` and the Arabic fields, **falling back to English** while the Arabic is not reviewed, with a `content_ar_status` flag so the app can label draft text. This is an additive contract change. Arabic safety text is medical-adjacent, so draft Arabic should be labelled as unreviewed.
- Add tests in the application layer (SQLite in-memory).

## Gap 2: more exercises (needs a source decision)

| Source | License | Verdict |
|---|---|---|
| Exercise **names** and muscle/equipment facts | Facts, not copyrightable | ✅ Always usable |
| Our own drafted text (EN + AR, written in-house or AI-drafted, imported as `draft`, coach-reviewed) | Ours | ✅ **Recommended.** No third-party terms, no download. |
| `free-exercise-db` (GitHub, about 800 exercises, JSON) | States *Unlicense* (public domain) | ⚠️ Usable **if** the LICENSE file confirms it at download time. Use names and fields only, no images (uploads are off and image provenance is unclear). **Downloading needs your approval** (about 1 MB JSON without images). |
| wger exercise database | Exercise text under **CC BY-SA** | ⚠️ Share-alike: adapted text would have to stay CC BY-SA with attribution. Not recommended for a premium closed app. |
| ExRx, Bodybuilding.com, Muscle & Strength, YouTube transcripts, etc. | All rights reserved | ⛔ Never |

**Dedupe rule** (the importer already enforces it): a case-insensitive, trimmed English name matches one public exercise (`2026_11_11_100006_unique_public_exercise_names`). New names that differ only in brackets or abbreviations (*Romanian Deadlift (RDL)* vs *Romanian Deadlift*) are merged in the curated file before import, not by the importer.

## Neon `--apply` commands (for you to run; direct host, see `docs/deployment/VERCEL_NEON_TESTING.md` § "Running admin commands")

Run these in order, after `php artisan db:show` confirms the host has no `-pooler`. Each one is a dry run first. Read the table it prints, then repeat it with `--apply`.

1. Catalog, dry run:

```powershell
php artisan exercises:import-catalog
```

2. Catalog, apply:

```powershell
php artisan exercises:import-catalog --apply
```

3. Content, dry run:

```powershell
php artisan exercises:import-content
```

4. Content, apply:

```powershell
php artisan exercises:import-content --apply --operator="<your name or email>"
```

5. Arabic, only after the migration is approved, written and deployed:

```powershell
php artisan exercises:import-arabic database/data/exercise_content_ar.json --apply --operator="<your name or email>"
```

## Storage estimate (Neon free plan: 1 GB per project, see RENDER_NEON_TESTING.md)

| Data | Rows | Approx. size incl. indexes |
|---|---|---|
| Current catalog + EN content | 164 exercises, 173 category links | about 0.6 MB |
| + Arabic columns and trigram index | 164 | +about 0.6 MB |
| Expansion to about 800 exercises, EN + AR | 800 | about 6 MB |
| Images | none stored (`UPLOADS_ENABLED=false`) | 0 |

**Pending decisions:**
1. Approve the Arabic migration.
2. Choose the expansion source: in-house drafted (recommended), or approve the `free-exercise-db` download.
