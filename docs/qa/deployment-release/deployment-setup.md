# Staging deployment setup (owner steps)

> **Updated 2026-11-25. For the current migration, follow `reports/FREE_HOSTING_SETUP_GUIDE.md`.** The staging Neon project
> already exists and holds all staging data, and it is reused as is: **don't create a new project, and don't run step 5**
> (the super admin, catalogs and QA accounts are already there; seeding again would add rows to shared data). Steps 3 and 4
> below describe the reviewed `render.yaml`. Steps 6 and 7 (iOS) still apply.

Staging = Render free web service (Docker) + a dedicated Neon PostgreSQL project + a Mailtrap sandbox inbox.
No secret ever goes into Git, chat or a report: you paste each one directly into the provider dashboard.
Files involved: `render.yaml`, `backend/Dockerfile`, `backend/docker/render-start.sh`, `backend/.dockerignore`,
`deploy/render/seed-staging.ps1`, `codemagic.yaml`.

## 1. Neon (database) — about 3 minutes
1. Sign in at https://console.neon.tech and choose **New project**. Name it `one-more-rep-staging`, pick the newest PostgreSQL
   and region **AWS Europe Central 1 (Frankfurt)**, which sits next to the Render region.
2. Under **Connect**, turn **Connection pooling OFF** and copy the **direct** connection string
   (`postgresql://…@ep-….eu-central-1.aws.neon.tech/neondb?sslmode=require`).
3. Keep it in your password manager. It is used twice: in Render (`DB_URL`) and in step 5.
   This database is staging-only. Never reuse it for production, and never put production data in it.

## 2. Mailtrap (staging mail sink) — about 2 minutes
1. Sign in at https://mailtrap.io and open **Email Testing → Inboxes → My Inbox → SMTP settings**.
2. Note the **Host**, **Username** and **Password**. Mail sent by staging lands in this inbox and is never delivered to real addresses.

## 3. APP_KEY — nothing to do
Render generates `APP_KEY` and `ACTIVATION_CODE_PEPPER` (`generateValue` in `render.yaml`). `render-start.sh` adds Laravel's
`base64:` prefix after checking that the value decodes to 32 bytes. Nobody sees the key; don't generate one locally.

## 4. Render (API) — about 5 minutes, plus the first build (~10 min)
1. Sign in at https://dashboard.render.com with GitHub and allow access to the **One-More-Rep** repository only.
2. **New → Blueprint**, select the repository and branch **`staging`**. Render reads `render.yaml` and proposes the
   service `one-more-rep-staging` (free, Frankfurt, Docker).
3. Fill in the prompted secret values:
   | Key | Value |
   |---|---|
   | `DB_URL` | Neon direct string from step 1 |
   | `MAIL_USERNAME`, `MAIL_PASSWORD` | from step 2 (or `pending`; mail then fails and is logged, the app keeps working) |

   `APP_URL` and `TRUSTED_HOSTS` are filled in at boot from Render's own address; `MAIL_HOST` is in `render.yaml`.
4. **Apply**. The first deploy builds the image, caches config, routes and views, runs `app:production-check`, and starts
   Apache, the queue worker and the scheduler. Migrations run **only** when `RUN_MIGRATIONS=true` is set for one approved deploy
   (the default is `false`: the staging database is shared with the laptop staging).
5. When the dashboard shows **Live**, send me the public URL. I'll verify it from outside (TLS, health, headers, auth).

The start script refuses to boot if `APP_ENV` is not production, `APP_DEBUG` is not false, `APP_KEY` is not 32 bytes, `APP_URL` is
not https, `TRUSTED_HOSTS` is not a list of exact host names, `DB_URL` points at a local/dev database, a Paymob key that is
not test-mode is present, or `app:production-check` fails. Paymob stays unset on staging.

## 5. Bootstrap the super admin and catalogs — only for a NEW, empty database (not needed for the current staging project)
```
cd D:\FitnessApp\backend
powershell -ExecutionPolicy Bypass -File ..\deploy\render\seed-staging.ps1
```
- It asks for the Neon direct string (hidden input) and refuses anything that isn't a `*.neon.tech` host.
- It creates the **staging super admin**: you type the name, email and password; the password is never shown.
- It imports the exercise catalog and content from the repository.
- Foods (optional): download **Foundation Foods** (JSON) from https://fdc.nal.usda.gov/download-datasets, unzip it, then rerun
  with `-SkipAdmin -UsdaPath <path to the .json>`.
- Afterwards, store the super admin credentials as `backend/storage/app/private/qa-credentials-staging.json`
  (git-ignored, owner-only) if you want me to run the lifecycle QA with them.

## 6. Codemagic (iOS) — after the staging URL exists
1. Sign in at https://codemagic.io with GitHub and add the **One-More-Rep** repository (personal account, not a team, so the 500 free minutes apply).
2. In the app settings, choose **codemagic.yaml** and add the environment variable `API_BASE_URL` = `https://<render host>/api/v1`.
3. Start workflow **iOS staging (unsigned IPA)** on branch `staging`, then download `OneMoreRep-staging-unsigned.ipa`.

## 7. iPhone install (free Apple ID)
See `ios-cloud-build-and-device-qa.md`. In short: install Apple's iTunes (the non-Store version) and Sideloadly on Windows, connect the iPhone over USB,
sign the IPA with your Apple ID, trust the developer profile on the phone, and enable **Developer Mode**. The install expires after 7 days.

## Rollback (staging)
- App: Render → service → **Events** → *Rollback* to an earlier deploy.
- Schema: every migration is additive. Restore with Neon **Branches → Restore** to a point in time (free plan history window, see free-tier-limitations.md).
  `migrate:rollback` is never used.
