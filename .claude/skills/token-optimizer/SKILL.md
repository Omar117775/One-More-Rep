---
name: token-optimizer
description: Detailed token-efficiency procedure for One More Rep sessions. Use when starting a multi-step task, investigating code, delegating to subagents, or when a session is growing long.
---

# Token Optimizer

The short always-active rules live in root CLAUDE.md. This skill adds the detailed procedure.

## Investigation
- Start from the narrowest likely location (route file, controller, screen) rather than scanning the repo.
- Use Grep with a specific pattern and `glob`/`type` filter; prefer `files_with_matches` first, then `content` with `-C` on the hits.
- Use Glob for file discovery; never list `vendor/`, `node_modules/`, `.dart_tool/`, `build/`, `storage/`.
- Read files with `offset`/`limit` when they exceed ~200 lines; read the whole file only when editing most of it.
- Do not re-read a file you already read this session unless it changed.

## Reuse
- Reuse earlier findings (file locations, test results, architecture notes) while the related files are unchanged.
- Re-verify only what a change could have affected.

## Delegation
- Do it yourself: single-file edits, quick lookups, small fixes.
- Delegate: multi-file features, independent backend+mobile work, independent security review.
- Give subagents precise scope: files, goal, constraints, expected output format. Include relevant diff excerpts instead of asking them to rediscover context.
- At most one parallel agent unless tasks are truly independent.
- Accept only the compact report format defined in each agent.

## Commands and tests
- Run the narrowest test (`--filter`, single test file) first; full suite only before a final report or when shared code changed.
- Do not re-run a passing test without a code change. Do not re-run a failing test without a fix attempt.
- Trim noisy output (`| Select-Object -Last 30`, `--compact`, `-q`) when only the summary matters.

## Output
- No long explanations unless requested; no restating the request or project rules.
- Final report format:
  ```
  CHANGED: <paths>
  CHECKS: <command> — PASS/FAIL
  NOT DONE / RISKS: <short>
  ```
