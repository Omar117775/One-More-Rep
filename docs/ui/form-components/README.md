# Dashboard form components

These are reusable Blade fields for the coach and admin dashboards, in `backend/resources/views/components/form/`. Their styles live in `partials/ui-shared.blade.php`. The CSS uses existing tokens and logical properties only (`margin-inline-*`, `padding-inline`), so it works in RTL Arabic and LTR English without extra rules.

| Component | Purpose | Key props |
|---|---|---|
| `<x-form.input>` | Text, email, number, date, url, file, password | `name`, `label`, `type`, `value`, `help`, `required`, `id`, `old` (default `true`; `false` when the caller already resolved `old()`) |
| `<x-form.textarea>` | Multi-line text | same as input, plus `rows` |
| `<x-form.select>` | Select from `:options` (value ⇒ label), or `<option>` tags in the slot | `selected`, `placeholder` (adds an empty first option); enums compare by value |
| `<x-form.checkbox>` | One checkbox | `checked`, `value` (default `1`), `unchecked` (adds a hidden input, e.g. `"0"`) |
| `<x-form.checkbox-group>` | `name[]` boxes in a fieldset and legend | `legend`, `options`, `selected`, `empty` (sends `name[]=""` so an empty selection still posts) |
| `<x-form.label>`, `<x-form.help>`, `<x-form.error>` | Building blocks the controls use; usable on their own | `error` takes the dot key (`days.0.name`) |

**Behaviour**
- The label is visible and tied to the control with `for`/`id`. The default id is `f-<name>`, with `[]`, `.` and `_` turned into `-`. Pass `id` when the same name appears twice on a page, or when JavaScript needs a fixed id.
- On a validation error, the control gets `aria-invalid="true"` and `.is-invalid`, and the error text appears under the field. `aria-describedby` lists the help text and the error. The `<x-form-errors />` summary at the top of the page stays.
- `required` sets the native attribute plus a decorative `*`. Password values are never echoed back.
- No component contains UI text of its own. Every label comes from the caller through `__()`, so the hardcoded-text and localization tests stay green.

**Layout helpers:** `.form-stack` stacks the fields vertically, `.form-row` puts fields side by side and wraps them on narrow screens, and `.form-actions` holds the buttons.

**Migrated forms (2026-12-03):** admin exercise, food, subscription plan, knowledge source, user invite, voucher create/edit (`_fields`); coach program details, nutrition plan details. The JavaScript row builders (program days, meals) and the filter bars still use plain fields.

**Screenshots:** this folder holds `before-*.png` and `after-*.png`. They were rendered from the test app (SQLite in-memory, fake users) and captured with headless Edge. `*-errors` shows the page after an empty submit.
