---
name: database-audit
description: One More Rep PostgreSQL schema and migration review checklist. Use when designing, proposing, or reviewing migrations, models, indexes, or constraints. Proposal-only — never runs database commands.
---

# Database Audit

Never run database commands from this skill. Propose; the user approves; then implement.

## Migration safety
- Additive only by default: new tables, nullable or defaulted columns, new indexes.
- Flag explicitly: drops, renames, type changes, NOT NULL on existing columns, data backfills.
- `down()` must be defined and must not destroy data unexpectedly.
- Large-table index changes: consider locking impact.

## Data modeling
- Money: `decimal` (never float); currency stored where relevant.
- Body measurements and progress: dated rows, never overwritten history.
- Cardio separate from strength sets, with duration and distance fields and explicit units.
- Workout model: exercises → programs → sessions → sets (reps, weight, date).
- Timestamps on all mutable domain tables; soft deletes only where history matters.

## Integrity
- Foreign keys with explicit `onDelete` behavior.
- Unique constraints for voucher codes and other business-unique values (enforced in DB, not only in code).
- Indexes on foreign keys and common filters (coach_id, trainee_id, dates, status).
- Check constraints / enums for status fields where practical.

## Tenancy
- Every tenant-owned table has an owner column (trainee_id and/or coach_id) usable for scoping.
- Coach–trainee assignment is an explicit relation, not inferred.

## Output
Use the database-specialist proposal format; mark `ESCALATE: opus` for high-risk decisions.
