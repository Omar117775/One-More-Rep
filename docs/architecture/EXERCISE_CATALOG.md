# Exercise Catalog

The canonical shared catalog is the set of `is_public = true` rows in `exercises`, grouped by `exercise_categories`.
Categories and exercise names come from `exercises:import-catalog`; detail content is layered on top.

## Fields (migration `2026_11_07_100001_add_detail_fields_to_exercises_table`)

All nullable unless noted. PostgreSQL CHECK constraints are NULL-safe (`col IS NULL OR ...`).

| Column | Notes |
|---|---|
| `description` | text |
| `primary_muscles`, `secondary_muscles` | JSON array of `ExerciseMuscle` values (chest, upper_back, lats, traps, front_delts, side_delts, rear_delts, biceps, triceps, forearms, abs, obliques, lower_back, glutes, quads, hamstrings, adductors, abductors, calves, hip_flexors, full_body, cardiovascular). `muscle_group` stays the coarse filter. |
| `difficulty` | beginner / intermediate / advanced |
| `common_mistakes`, `safety_notes` | JSON arrays of strings |
| `image_path` | path on the `public` disk (`exercises/<random>.<ext>`) |
| `image_credit` | licence / attribution text |
| `video_url` | https only |
| `content_status` | NOT NULL, `draft` (default) or `reviewed` |
| `content_reviewed_by`, `content_reviewed_at` | set only by the review action; DB check requires both when `reviewed` |

`down()` refuses to run when any of these columns holds data.
The API (`GET /api/v1/exercises`, `/exercises/{id}`) exposes all of them plus `image_url` (null when no image).
List filters: `q` (name, case-insensitive; `search` is a legacy alias), `category` (slug), `difficulty`, `muscle_group`, `equipment`.

## Review workflow

1. Bulk or AI-drafted text is imported with `php artisan exercises:import-content` (dry run by default, `--apply` to write, optional `--file=`).
   Source: `backend/database/data/exercise_content.json`, a list (or `{"exercises": [...]}`) of
   `{name, description, primary_muscles, secondary_muscles, difficulty, equipment?, instructions, common_mistakes, safety_notes, video_url?}`.
   - Matches `lower(name)` on public exercises only; unknown names are reported.
   - Fills only empty fields; never overwrites admin-edited content; skips exercises already `reviewed`.
   - Always leaves `content_status = draft`. Invalid entries (bad enum, non-https video, duplicate name) are reported, skipped, and make the command exit non-zero.
   - Idempotent; each updated exercise gets an audit entry (`exercise_content.imported`, field names only).
2. A super admin edits the exercise in the admin web (all fields, image upload) and presses "Mark content as reviewed".
   This requires description, primary muscles and difficulty, records the reviewer and time, and writes an `exercise.content_reviewed` audit entry.
3. Clients must treat `content_status = draft` as unreviewed and not present it as expert-verified.
   Changing any detail field, instructions or the image of a reviewed exercise resets it to `draft` and clears the reviewer and time (audited as `content_reset_to_draft`); it needs a new review.

Only super admins can edit or review (coaches and trainees get 403).

## Asset policy

- Licensed or commissioned images only. No hotlinked images, no watermarked images, no scraped assets.
- Record the licence or attribution in `image_credit` for every image.
- Upload limits: JPEG, PNG or WebP (SVG and anything else rejected), max 2 MB, at most 4000x4000 px, stored on the `public` disk with a random filename. The extension comes from the file content, never the client name.
- Metadata is stripped server-side before storing (pure PHP, `App\Support\Media\ImageMetadataStripper`): JPEG APP1/APP13/COM, PNG eXIf/tEXt/zTXt/iTXt/tIME, WebP EXIF/XMP chunks. A file that does not parse is rejected.
- Web server hardening for `/storage/*` (owner step): send `X-Content-Type-Options: nosniff` and `Content-Security-Policy: default-src 'none'`.
- Missing assets are tracked by `php artisan exercises:content-report` and the admin list filter "Missing image".
  Clients show a category-icon fallback when `image_url` is null.
- Video links must be https.

## Owner steps

- Run the pending migration through the normal deploy process (not run by agents).
- Run `php artisan storage:link` once per environment so `public/storage` serves uploaded images.
  Set `APP_URL` correctly; image URLs are built from the `public` disk URL.
- Provide `backend/database/data/exercise_content.json`, then dry-run `exercises:import-content`, review the report, then `--apply`.
- Use `exercises:content-report` (read-only, aggregate counts, no personal data) to track completeness.

## Library composition and provenance (2026-12-07 expansion)

`backend/database/data/exercise_catalog.json` now holds 1206 rows / 1196 unique public exercises:
785 from free-exercise-db, 248 in-house, 163 from the owner workbook (the 10 extra rows are the workbook's own repeated names).
`exercise_content.json` (EN) and `exercise_content_ar.json` (AR) carry one entry per unique name; Arabic text is imported as `content_ar_status = draft`, English as `content_status = draft`. No images.

- free-exercise-db: https://github.com/yuhonas/free-exercise-db, pinned commit `f00c92c7dcf1216a928a52c3706c7ce8e2f71ed5`, file `dist/exercises.json` (876 exercises).
  Licence: Unlicense (public domain dedication). Downloaded copy kept outside the repo at `D:\data\free-exercise-db\f00c92c7\exercises.json`: 1,005,327 bytes, SHA-256 `5bb747e3fc658f095a60dcbf6d53c96627acdcc6ffb6fffde86f7e26995d40bf`.
  Used for names, muscles, level, mechanic, equipment and English steps; images are not used. 91 entries were skipped as duplicates of an existing name or alias (case, punctuation, plural, equipment word order, e.g. "Barbell Shrug" vs "Barbell Shrugs").
- In-house (project-owned, AI-assisted drafts): endurance cardio, HIIT, combat conditioning, functional/CrossFit-style, strongman, Olympic and powerlifting variations, calisthenics progressions, mobility/yoga/Pilates, rehab/prehab.
- Mechanics (compound/isolation) have no column; they are written into the description text.
- Optional `aliases` / `aliases_ar` on in-house catalog rows are imported into `exercises.aliases` / `exercises.aliases_ar` (JSON arrays; migration `2026_12_07_100002`). `exercises:import-catalog` fills them only where the column is empty (also on already-existing exercises), never overwrites, and reports `aliases_to_fill` (dry run) / `aliases filled` (apply).
  `exercises.aliases_search` is derived server-side on every save (lowercased English aliases plus Arabic aliases through `FoodTextNormalizer`, `|`-separated; max 20 aliases of 100 chars, trimmed, case-insensitive dedupe), is never mass assignable and never returned by the API. Library search (`ExerciseService::whereNameMatches`) matches name, Arabic name and aliases; PostgreSQL has a trigram GIN index on it. The API returns `aliases` / `aliases_ar` read-only.
- Cardio is tracked via `metric_type = distance_duration` (Endurance Cardio) or `duration` (conditioning, combat, mobility); there is no separate cardio table.

Run order on any environment (each importer is a dry run unless `--apply`):
`exercises:import-catalog`, then `exercises:import-content`, then `exercises:import-arabic` (the latter two need `--operator` with `--apply`).
