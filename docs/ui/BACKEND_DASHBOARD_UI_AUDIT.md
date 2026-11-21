# Backend dashboard UI audit (pre-redesign)

Scope: the Laravel Blade web dashboards (Super Admin and Coach), the guest auth pages, error pages and the public account-deletion page.
State audited: the repository working tree before any style change. Evidence: synthetic data rendered by `backend/tests/Visual/DashboardSnapshotTest.php`
(SQLite in-memory test database, no development data) into `docs/ui/snapshots/before/*.html`, screenshotted with `docs/ui/tools/screenshots.ps1` into
`docs/ui/snapshots/before-png/<width>/<name>.png` at 1920, 1366, 768 and 390 px wide.

Screenshot note: headless Chrome enforces a minimum window width of about 500 px, so the 390 px images are rendered inside a 390 px wide iframe
(the PNG canvas is 500 px wide; the strip right of the 390 px frame is the wrapper background and not part of the page).

## 1. Page inventory

Layout shell for every `admin/*` and `coach/*` page: `layouts/dashboard.blade.php` (757 lines, all CSS inline in two nonce'd `<style>` blocks).
Shared components: `components/{alert,button,card,empty-state,filter-bar,form-errors,page-header,pager,table,table-empty}`, `pagination/dashboard`.

### Super Admin (`role:super_admin`, prefix `/admin`)

| View | GET route name | Snapshot |
|---|---|---|
| `admin/dashboard` | `admin.dashboard` | `admin-dashboard`, `admin-dashboard-rtl` |
| `admin/users/index` | `admin.users` | `admin-users`, `admin-users-rtl` |
| `admin/users/create` | `admin.users.create` | `admin-users.create` |
| `admin/users/show` | `admin.users.show` | `admin-users.show`, `admin-users.show-longname` |
| `admin/users/activation` | `admin.users.activation` | `admin-users.activation` |
| `admin/relationships/index` | `admin.relationships` | `admin-relationships` |
| `admin/exercises/index`, `form` | `admin.exercises`, `.create`, `.edit` | `admin-exercises*` |
| `admin/exercise-requests/index` | `admin.exercise-requests` | `admin-exercise-requests` |
| `admin/nutrition/index`, `show` | `admin.nutrition`, `.show` | `admin-nutrition*` |
| `admin/foods/index`, `form`, `show` | `admin.foods`, `.create`, `.edit`, `.show` | `admin-foods*` |
| `admin/food-aliases/index` | `admin.food-aliases` | `admin-food-aliases` |
| `admin/knowledge/index`, `form`, `show`, `document` | `admin.knowledge`, `.create`, `.show`, `.documents.show` | `admin-knowledge*` |
| `admin/audit/index` | `admin.audit` | `admin-audit` |
| `admin/subscription-plans/index`, `form`, `show` | `admin.subscription-plans`, `.create`, `.edit`, `.show` | `admin-subscription-plans*` |
| `admin/payments/index`, `show` | `admin.payments`, `.show` (`.evidence` streams a file, not a page) | `admin-payments*` |
| `admin/discounts/index` | `admin.discounts` | `admin-discounts` |
| `admin/receipts/index`, `show` | `admin.receipts`, `.show` | `admin-receipts*` |
| `admin/activation-codes/index` | `admin.activation-codes` | `admin-activation-codes` |
| `admin/activation-codes/reveal` | POST result only (one-time code display) | not snapshottable by GET |
| `admin/activation-batches/index`, `show` | `admin.activation-batches`, `.show` | `admin-activation-batches*` |
| `admin/activation-requests/index` | `admin.activation-requests` | `admin-activation-requests` |
| `admin/coach-prices/index` | `admin.coach-prices` | `admin-coach-prices` |

### Coach (`role:coach`, prefix `/coach`)

| View | GET route name | Snapshot |
|---|---|---|
| `coach/dashboard` | `coach.dashboard` | `coach-dashboard`, `coach-dashboard-rtl` |
| `coach/trainees/index` | `coach.trainees` | `coach-trainees` |
| `coach/trainees/show` (+ partials `management`) | `coach.trainees.show` | `coach-trainees.show`, `coach-trainees.show-longname` |
| `coach/nutrition/form` (+ `panel`) | `coach.nutrition.create`, `.edit` | `coach-nutrition.create`, `coach-nutrition.edit` |
| `coach/programs/index`, `form`, `show` | `coach.programs`, `.create`, `.edit`, `.show` | `coach-programs*`, `coach-programs.edit-rtl` |
| `coach/exercises/index` | `coach.exercises` | `coach-exercises` |
| `coach/subscription/index` | `coach.subscription` | `coach-subscription` |

### Guest, error and public pages

| View | Route | Snapshot |
|---|---|---|
| `auth/login` | `login` | `guest-login`, `guest-login-rtl` |
| `auth/forgot-password` | `password.request` | `guest-forgot-password` |
| `auth/reset-password` | `password.reset` | `guest-reset-password` |
| `errors/{403,404,419,429,500}` + `errors/layout` | framework | `trainee-403`, `admin-404` (others share the layout) |
| `account/delete`, `account/deleted`, `account/layout` | `account.delete`, `account.delete.done` | `guest-account-delete` |
| `welcome` | `/` | stock Laravel welcome page, not a dashboard (left unchanged) |

## 2. Observed defects

### All widths

1. Three unrelated style systems. The dashboard layout, the three auth pages (each with its own copy of the CSS) and the error and account layouts each define their own tokens and hex values, so a design change needs five edits and they had already drifted (for example different danger reds and a different gold bronze).
2. Dark-gold theme copied from the mobile app. Owner decision: the web dashboards get their own identity.
3. Browser-default link colour (`#0000EE`) on a near-black surface in several lists (subscription plan names, batch numbers, receipt links). Contrast is about 2:1 and fails WCAG AA. See `before-png/768/admin-subscription-plans.png`.
4. Emoji used as navigation icons render with different glyphs and weights per OS, and have no consistent size or colour.
5. About 147 inputs and selects across 30 views are labelled by placeholder only (no `<label>`, no `aria-label`), so screen readers announce them without a name. Example: `admin/users/create`, `admin/discounts/index`, `admin/activation-codes/index`.
6. `admin/knowledge/document.blade.php` used an inline `style="white-space: pre-wrap"` attribute. The production CSP does not allow inline style attributes, so the style is silently dropped and the chunk text collapses.
7. Native, unstyled checkboxes next to 12 px muted labels (see `before-png/1366/coach-programs.edit.png`).
8. Spacing between card sections is inconsistent (`p-lg` versus `panel-body` versus `m-inset` are used interchangeably).
9. Destructive buttons (`btn-danger`) are outline buttons with the same weight as neutral actions.

### 1920 px

1. Content stretches edge to edge with no max width, so form fields and tables become very wide and line lengths are long. See `before-png/1920/coach-programs.create.png`.

### 1366 px

1. Tables lose columns: `.table-card` has `overflow: hidden` and the inner scroll container shows no scroll affordance, so columns past the viewport (Joined, Access Control on the user list; the receipt column on payments) are invisible and look cut. Evidence: `before-png/1366/admin-users.png`, `before-png/1366/admin-payments.png`.

### 768 px

1. The 260 px sidebar is always visible, leaving about 500 px for content. Tables clip and filter bars wrap into three rows. Evidence: `before-png/768/admin-subscription-plans.png`.
2. No drawer or menu button: no usable navigation pattern for tablets.

### 390 px

1. Sidebar occupies 260 of 390 px; the content column is about 130 px wide and effectively unusable (`before-png/390/admin-users.png`, `before-png/390/admin-dashboard.png`).
2. The sign-out control sits at the bottom of the (very long) sidebar, below 17 links.

### RTL

1. Dashboard pages switch `dir` and the sidebar mirrors, but auth pages never set `dir`, hard-code `text-align: left` on `.form-group`, and ignore the Arabic locale (`before-png/1366/guest-login-rtl.png`).
2. Error pages have no `dir`. The public account page is hard-coded `lang="en" dir="ltr"` and uses `padding-left` on lists.
3. Dashboard pages mirror correctly (sidebar on the right, table columns reversed; see `before-png/1366/admin-dashboard-rtl.png`), but the clipped-table problem applies equally.

## 3. What was good and is kept

Skip link, `main` landmark, `:focus-visible`, `prefers-reduced-motion`, logical CSS properties, hex values only in one token block (enforced by `DashboardDesignTokenTest`), no inline style attributes (except the one above), `data-confirm` and `<details>` confirmations on destructive actions, nonce'd inline `<style>` and `<script>`.
