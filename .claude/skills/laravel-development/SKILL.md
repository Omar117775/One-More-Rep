---
name: laravel-development
description: One More Rep Laravel 13 backend conventions — controllers, form requests, policies, services, API resources, Blade dashboards, and tests. Use when implementing or debugging code in backend/.
---

# Laravel Development

Rules in AGENTS.md, backend/AGENTS.md, and backend/CLAUDE.md apply; this is the working procedure.

## Before editing
- Find the existing pattern for the same kind of thing (a sibling controller, request, policy, test) and follow it.
- Check `routes/api.php` / `routes/web.php` and middleware for the affected endpoint.

## Implementation
- Validation in Form Requests; use `$request->validated()` only.
- Authorization via Policies/Gates (`authorize`, `can` middleware); scope queries to the authenticated tenant.
- Business logic in services/actions, not controllers or Blade views.
- API output via API Resources; never expose hidden/sensitive attributes.
- Critical multi-step writes (vouchers, payments, subscriptions) in `DB::transaction` with appropriate locking.
- Config via `config()`, never `env()` outside config files.
- No new Composer packages without approval.

## Migrations
- Only after explicit user approval of a specific proposal (see `database-audit`).
- Never run migrations or seeders without approval.

## Tests
- Feature test for each new/changed endpoint, including authorization cases: guest, wrong role, wrong tenant, allowed.
- Tests run on in-memory SQLite (phpunit.xml); avoid PostgreSQL-only SQL in code paths under test unless guarded.
- Run: `php artisan test --filter=<TestName>`; full `php artisan test` before the final report if shared code changed.
- Format changed files: `vendor/bin/pint <paths>` (only files you changed).
