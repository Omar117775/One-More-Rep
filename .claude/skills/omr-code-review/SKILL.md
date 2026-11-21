---
name: omr-code-review
description: One More Rep diff review procedure — correctness, scope creep, duplication, design-token and architecture compliance. Use when reviewing a change before reporting it done. Escalates security-sensitive diffs to security-reviewer.
---

# One More Rep Code Review

## Procedure
1. Get the scope: `git status` and `git diff --stat`, then `git diff <specific paths>` — not the whole diff at once if large.
2. Check every changed file is within the task's scope (backend-only vs mobile-only). List any out-of-scope file.
3. Review for:
   - Correctness and edge cases (null, empty, pagination, timezones, units).
   - Business rules enforced in backend, not Flutter.
   - Duplicated logic that should reuse an existing service/component.
   - Hardcoded styles instead of design tokens (Flutter/Blade).
   - Missing or weak tests, especially authorization tests.
   - Migrations: additive and approved.
4. If the diff touches auth, roles, policies, payments, vouchers, subscriptions, tenant isolation, or secrets: send relevant diff excerpts to `security-reviewer`.

## Output
```
VERDICT: APPROVE | CHANGES REQUESTED
OUT OF SCOPE FILES: <none | paths>
FINDINGS:
- [HIGH|MEDIUM|LOW] file:line — issue — fix
SECURITY REVIEW NEEDED: yes/no
```
