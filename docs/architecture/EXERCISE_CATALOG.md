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
