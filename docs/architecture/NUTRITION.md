# Nutrition (M7)

Status: backend implemented 2026-11-02 (SQLite feature suite and PostgreSQL integration suite green). Migrations `2026_11_09_100001`-`100004` are written and **not applied to the dev DB** (owner approval to run). Sources: `docs/PRODUCT_DECISIONS_R1.md` #15, #16 and "Owner decisions 2026-11-02" (D-1..D-6); `docs/architecture/MULTI_COACH_ENTITLEMENTS.md`.

## Model

- `nutrition_plans`: one subject trainee (`trainee_id`), `source` (`coach`, `trainee`, `ai`), title, notes, `is_active`, optional `starts_on`/`ends_on`. A coach plan also carries `coach_id` and `relationship_id` (composite FK to the relationship, so a mismatched coach or trainee is impossible). Trainee and ai plans carry neither. Only the Spartan AI adoption path creates `ai` (owner decision 2026-11-04); the client cannot send `source`, `coach_id`, `trainee_id` or `relationship_id` (422).
- `nutrition_plan_days`: `day_of_week` 1..7 (Monday..Sunday) or NULL = every day. One every-day row OR distinct weekdays, never both (service + FormRequest; per-active-row partial uniques in the DB).
- `nutrition_meals`: name, optional `meal_time` (HH:MM), sort order, notes.
- `nutrition_items`: free-form food or a library food (`food_id`, `food_portion_id`, `grams`; see "Available meals"): name, `quantity`, `unit` (g, kg, ml, l, piece, cup, tbsp, tsp, serving), `kcal`, `protein_g`, `carbs_g`, `fat_g`. Values are for the stated quantity, not per 100 g. All >= 0. Macros default to 0.
- Everything is soft-deleted with `deleted_by`. A header edit is in place. A tree change (`days` in the payload) soft-deletes the old days, meals and items (stamped with the actor in the same UPDATE) and inserts new rows, so history is preserved. Sort orders are re-numbered 0..n in the supplied order.
- Limits: 7 days, 10 meals per day, 30 items per meal, 300 items per plan in total; at most 20 live (not deleted) plans per trainee for trainee-source plans and 20 per coach-trainee pair for coach plans (enforced in the service under the trainee lock, validation key `plan`). Numeric fields accept at most 2 decimals (`decimal:0,2`). Items are inserted with one INSERT per meal.

## Totals

Computed, never stored: `NutritionTotals` runs ONE aggregated query (items joined to meals and days, live rows only, grouped by plan/day/meal) and derives meal, day and plan totals. Plan total = sum of its day rows (an every-day row counts once). Output is rounded to 2 decimals (kcal, protein_g, carbs_g, fat_g, item_count).

## Authorization

| Actor | Read | Write |
|---|---|---|
| Coach | Own coach-source plans for a trainee with an ACTIVE relationship AND a live NUTRITION entitlement (`coach.service:nutrition` + `coach-nutrition-access`), and only plans whose `relationship_id` is the CURRENT live relationship with that trainee (see re-link rule). Never other coaches' plans, never the trainee's own plans (404). | Same, plus `subscription.active:coach`. Re-checked under lock in `NutritionPlanService`. |
| Trainee | Own plans and coach plans written for them, including after the coach entitlement lapses (history, D-4). | Own trainee-source plans only: create/update behind `subscription.active:trainee` (D-1, #6). Coach plans are never writable (404). DELETE stays open for an expired trainee (soft delete, audited as `nutrition_plan.deleted`), like other trainee deletes, but it is under the write rate limiter. |
| Super admin | Web audit view only (`/admin/nutrition-plans`), including soft-deleted history. Opening a plan is audited (`admin.nutrition_viewed`, IDs only). No write routes. | none |

- **Re-link rule:** if a coach-trainee relationship ends and the same pair is linked again, plans written under the ended relationship are never visible to or editable by the coach again (404; `NutritionPlan::authoredByCoachFor` only matches the current active relationship). The same scope feeds the workspace section and the web panel. The trainee keeps those plans as read-only history (D-4).
- **Rate limit:** every nutrition write route (API and web, coach and trainee, including trainee DELETE) carries `throttle:nutrition-writes` (30/min and 300/day per user).
- "Unrelated trainee" and "related without nutrition" return the identical 403 (same middleware/gate as the workout service).
- Workspace (`GET /api/v1/trainee/coaches/{coach}/workspace`): `nutrition = {status: available|not_included, plans: [...]}`; plans are only that coach's, and only while that coach's nutrition entitlement is live.
- Lock order: trainee row, then relationship row (create) or plan row (update/delete); the relationship + entitlement are re-validated inside the lock.

## API

Coach (`/api/v1/coach/trainees/{trainee}/nutrition-plans`): `GET`, `POST`, `GET|PATCH|DELETE /{plan}`, `POST /{plan}/activate|deactivate`.
Trainee (`/api/v1/trainee/nutrition-plans`): `GET` (filters `source=coach|trainee`, `coach_id`, `is_active`, `per_page`; active plans first), `POST`, `GET|PATCH|DELETE /{plan}`.
Payload: `title`, `notes`, `is_active`, `starts_on`, `ends_on`, `days[] {day_of_week|null, meals[] {name, meal_time, sort_order, notes, items[] {food_name, quantity, unit, kcal, protein_g, carbs_g, fat_g, sort_order | food_id, food_portion_id, quantity, grams, sort_order}}}` (see "Available meals" below). PATCH accepts any subset; `days` replaces the whole tree.
Responses never include deleted rows; each plan/day/meal carries `totals`. Plans also carry `day_count` (live day rows), `every_day` (true when the single live day row has `day_of_week` NULL) and `per_day_totals` (`kcal`, `protein_g`, `carbs_g`, `fat_g`): the day's totals for an every-day plan, otherwise plan totals / `day_count` rounded to 2 decimals; `null` when `day_count` is 0. Computed by `NutritionTotals` with aggregated queries (no tree loading, no N+1). Present on trainee and workspace plans (and coach plans, which share the resource).

## Web

Coach: panel "Nutrition Plans" on the trainee page (only with the nutrition service) plus create/edit pages with a JS builder (nonce'd script, no inline handlers or styles); activate, deactivate, delete. Routes under `/coach/trainees/{trainee}/nutrition...`, writes behind `subscription.active:coach`. Admin: `/admin/nutrition-plans` list and detail (read-only).

## Audit

`nutrition_plan.created|updated|tree_replaced|activated|deactivated|deleted`, `admin.nutrition_viewed`. Metadata is IDs, field names and counts only (never titles, notes or food names).

## Operations

1. Owner: back up, then `php artisan migrate` (adds four tables only; no data touched). Rollback `down()` refuses while a table holds rows.
2. No data migration is needed.

## Available meals: foods in plan items (2026-12-07)

Migration `2026_12_07_100001_add_food_reference_to_nutrition_items` (owner-approved, additive): `nutrition_items.food_id` (nullable FK to `foods`, nullOnDelete), `food_portion_id` (nullable FK to `food_portions`, nullOnDelete), `grams` (nullable decimal 8,2; pgsql check `> 0`) and an index `(food_id, deleted_at)`. Existing free-text rows keep NULL in all three and stay valid. Not applied to any database by the agent.

**Item payload.** An item is either free text (`food_name`, `quantity`, `unit`, `kcal`, optional macros, as before) or a library food:

- `food_id` + `food_portion_id` + `quantity` (number of portions), or
- `food_id` + `grams` (0 < grams <= 20000).

For a food item the server (`NutritionItemFoodResolver`, called by `NutritionPlanService` for coach, trainee and AI plans, create and update) computes `grams` (portion grams x quantity, or the given grams), `kcal`/`protein_g`/`carbs_g`/`fat_g` from the food's per-100 g values with the `NutritionEngine`, stores `food_name` as a snapshot of the food in the request locale (Arabic when `Accept-Language: ar` and the food has an Arabic name), and sets `unit` to `serving` (portion) or `g`. Any `food_name`, `unit`, `kcal` or macro sent with a `food_id` is ignored. Rejected with 422 (key `days.N.meals.M.items.K.food_id | food_portion_id | quantity | grams`): food unknown, inactive or soft-deleted; portion not of that food; amount missing or out of bounds; food without complete kcal/protein/carbs/fat values. Responses add `food_id`, `food_portion_id`, `grams` to each item (null for free text).

**Picker search.** `GET /api/v1/foods/picker` (roles coach, trainee, super admin; `throttle:food-search`, 60/min per user) and, for the dashboard builder, `GET /coach/foods/search` (coach session, same limiter, same JSON). Query: `q` (2-100 chars, optional), `locale` (`en|ar|ar-EG`, only a tie-break; default: request locale), `kind`, `per_page` (1-50, default 15), `page`. Matching is `FoodSearch` (English and Arabic names, approved and pending aliases, Arabic normalization of alef/hamza, taa marbuta, yaa/alef maksura, tatweel and diacritics). Inside equal relevance the order is: foods the caller already used in their own plans (trainee: plans they own; coach: plans they authored), most recent first; then foods used most across all plans (order only, counts are never returned). Each row is the `FoodResource` (per-100 g macros, `portions`) plus `recently_used` (the caller's own history). Inactive and deleted foods are never returned.

**Dashboard builder.** Each meal has a "Search the food library" control (debounced, recents shown on focus), a portion select (grams or a portion), a quantity field and an estimate line; the saved values are always the server's. Free text stays available through "Add food".

**Spartan AI.** `PlanAdoptionService` passes the stored `food_id` and `grams` of every resolved item; the plan service recomputes grams and macros from the food (the AI quantity/unit, e.g. `3 piece`, is kept for display). If the food is no longer active the item is stored as free text with the values it had in the stored plan. Plan generation itself always resolves items against the food database (`NutritionPlanResolver`, independent of `ai.grounding.enabled` / `AI_LIBRARY_GROUNDING_ENABLED`, which only controls chat grounding); AI context stays limited to the asking user's own plans (`PlanGrounding`).

## Food database and food log

Nutrition PLANS (this document) are what a coach, the trainee or Spartan AI prescribe. What the trainee actually ate, the structured food database, the deterministic Nutrition Engine and the daily summary versus plan targets are in `docs/architecture/FOOD_DATABASE.md` (owner directive 2026-11-09: the AI never invents nutrition values).
