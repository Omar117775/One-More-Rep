# One More Rep — Claude Code Configuration

@AGENTS.md

Backend-specific rules: `backend/AGENTS.md` and `backend/CLAUDE.md`.
`backend/CLAUDE.md` contains Laravel Boost setup steps (installing PHP, Composer, or Boost). Do not run those install steps without explicit user approval.

## Safety (always active)
- Never run `migrate:fresh`, `migrate:reset`, `migrate:refresh`, `migrate:rollback`, `db:wipe`, `TRUNCATE`, `DROP`, or any destructive database command.
- Never reset, reseed, or overwrite development data.
- Never run any database command (`psql`, `artisan migrate`, `artisan db*`, `tinker`, seeders) without explicit user approval for that specific operation.
- Migrations must be additive, proposed first, and approved before they are written or run.
- Never commit, push, or deploy without explicit approval.
- Never read real `.env` files by any means (file tools or shell). `.env.example` files are allowed.
- Never expose secrets or credentials; never modify production configuration without approval.
- Security-sensitive changes (auth, roles, policies, payments, vouchers, subscriptions, tenant isolation) require independent review by `security-reviewer`.
- Backend-only tasks: do not modify `mobile/`. Mobile-only tasks: do not modify `backend/` unless explicitly required.
- Directory boundaries are not enforced by tool restrictions. After any delegated task, check `git status` and report files changed outside the expected scope.

## Routing
| Work | Handler |
|---|---|
| Trivial edits, single-file fixes, quick questions | Main agent directly — do not delegate |
| Multi-file Laravel / API / dashboard work | `laravel-specialist` (Sonnet) |
| Multi-file Flutter work | `flutter-specialist` (Sonnet) |
| Schema / migration proposals | `database-specialist` (Sonnet, read-only) |
| Complex DB architecture or high-risk schema decisions (or `ESCALATE: opus` from database-specialist) | Opus review via `security-reviewer` or an Opus subagent |
| Security audit, final security review | `security-reviewer` (Opus, read-only) — main agent supplies relevant `git diff` |
| Docs review, summaries, low-risk read-only checks | `lightweight-reviewer` (Haiku, read-only) |

## Token rules (always active; details in the `token-optimizer` skill)
1. Use targeted Grep/Glob; avoid repeated repository-wide scans.
2. Read small line ranges of large files; never print whole large files unnecessarily.
3. Do not restate AGENTS.md / CLAUDE.md content.
4. Delegate only multi-file or high-risk work.
5. At most one parallel agent unless tasks are truly independent.
6. Subagents return: changed files, checks run (pass/fail), open risks — nothing else.
7. Do not re-run tests without a code change or a stated reason.
8. Keep answers short unless detail is requested.
