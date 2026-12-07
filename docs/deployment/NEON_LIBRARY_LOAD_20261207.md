# Loading the full libraries onto Neon (2026-12-07)

You run these yourself in **PowerShell**, one line at a time, top to bottom. Claude never runs them.

**Before you start**

- In every line, replace `PASTE_HERE` with your Neon connection string for the **direct** host. It looks like `postgresql://USER:PASSWORD@ep-xxxx.eu-central-1.aws.neon.tech/neondb?sslmode=require`. It must **not** contain `-pooler`.
- Run each **dry run** first (lines without `--apply`) and compare its output with the "Expect" note. Run the `--apply` line only if the dry run matches.
- If anything looks different, stop and send me the output. Remove the password from it first.
- Replace `YOUR NAME` with your name. It is written to the audit log.
- Order matters: run the migration **before** pushing the new code, because the new nutrition code needs the new columns.

## Step 0: check the connection (read only)

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan db:show
```
Expect: the host shown has **no** `-pooler`, and the database is `neondb`.

## Step 1: migrations (adds `food_id`, `food_portion_id`, `grams` to `nutrition_items`)

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan migrate:status
```
Expect: `2026_12_07_100001_add_food_reference_to_nutrition_items` shows as **Pending**. Every other migration shows as Ran.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan migrate --pretend
```
Expect: only `ALTER TABLE nutrition_items ...` statements (three new nullable columns, two foreign keys, one index, one check). No DROP statements.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan migrate --force
```
Expect: `2026_12_07_100001_add_food_reference_to_nutrition_items ... DONE`.

## Step 2: exercises (1,196)

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan exercises:import-catalog
```
Expect: rows 1206, unique_names 1196, exercises_to_create 1196.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan exercises:import-catalog --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan exercises:import-content
```
Expect: entries 1196, invalid 0, unknown 0, to update 1196.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan exercises:import-content --apply --operator="YOUR NAME"
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan exercises:import-arabic
```
Expect: entries 1196, invalid 0, unknown 0, unknown categories 0, to update 1196.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan exercises:import-arabic --apply --operator="YOUR NAME"
```

## Step 3: USDA foods

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-usda "D:\data\usda\sr_legacy\FoodData_Central_sr_legacy_food_csv_2018-04"
```
Expect: foods read 7793, created 7793, about 14,449 portions, energy inconsistent 121 (flagged, imported unchanged).

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-usda "D:\data\usda\sr_legacy\FoodData_Central_sr_legacy_food_csv_2018-04" --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-usda "D:\data\usda\foundation_2026-10-29\extracted\FoodData_Central_foundation_food_json_2026-10-29.json"
```
Expect: foods read 424, created 364, skipped incomplete 50, skipped out of range 10, portions 373.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-usda "D:\data\usda\foundation_2026-10-29\extracted\FoodData_Central_foundation_food_json_2026-10-29.json" --apply
```

## Step 4: recipe dishes (needs Step 3 first)

Each file has two lines: the dry run, then the same line with `--apply`.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes
```
Expect: dishes to create 66, missing USDA ingredients 0, energy inconsistent 0.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_arab.json
```
Expect: 49 to create (261 ingredient rows, 59 portions).

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_arab.json --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_sweets.json
```
Expect: 38 to create (217 ingredient rows, 50 portions).

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_sweets.json --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_western.json
```
Expect: 49 to create (235 ingredient rows, 51 portions).

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_western.json --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_diet.json
```
Expect: 37 to create (171 ingredient rows, 39 portions).

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_diet.json --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_coffee.json
```
Expect: 120 to create (380 ingredient rows, 313 portions).

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_coffee.json --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_drinks.json
```
Expect: 57 to create (139 ingredient rows, 174 portions).

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-recipes --file=database/data/recipe_dishes_drinks.json --apply
```

## Step 5: owner Arab dishes

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-arab-dishes
```
Expect: foods to create 103, aliases to create 752, portions to create 103, aliases skipped duplicate 6.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-arab-dishes --apply
```

## Step 6: Arabic names and aliases (needs Step 3 first)

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-arabic-names
```
Expect: 364 foods to update, 10 unknown (foods USDA itself left out; harmless).

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-arabic-names --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-arabic-names database/data/food_names_ar_sr_legacy.csv --portions=database/data/food_portion_names_ar_sr_legacy.csv
```
Expect: 785 foods and about 9,438 portions to update, 0 unknown.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-arabic-names database/data/food_names_ar_sr_legacy.csv --portions=database/data/food_portion_names_ar_sr_legacy.csv --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-aliases database/data/food_aliases_ar.csv
```
Expect: 292 to create, 24 unknown ignored.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-aliases database/data/food_aliases_ar.csv --apply
```

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-aliases database/data/food_aliases_ar_sr_legacy.csv
```
Expect: 466 to create, 8 unchanged, 0 unknown.

```powershell
cd D:\FitnessApp\backend; php artisan config:clear; $env:DB_CONNECTION="pgsql"; $env:DB_URL="PASTE_HERE"; php artisan foods:import-aliases database/data/food_aliases_ar_sr_legacy.csv --apply
```

## Step 7: finish

You can re-run any dry run above. It should now show 0 to create or update.

Close the window, or run this, so the Neon address doesn't stay in this PowerShell session:

```powershell
Remove-Item Env:DB_URL, Env:DB_CONNECTION; cd D:\FitnessApp\backend; php artisan config:clear
```

**Totals after everything:**

| What | Count |
|---|---|
| Exercises | 1,196 |
| Foods | 8,676 |
| Portions | 15,677 |
| Aliases | 3,305 (Egyptian aliases stay pending until a super admin approves them) |
| Recipe ingredient rows | 1,863 |

**Storage:** about 20–25 MB for foods and 2–3 MB for exercises, roughly 5 % of the 0.5 GB free plan.
