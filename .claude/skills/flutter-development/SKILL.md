---
name: flutter-development
description: One More Rep Flutter/Dart conventions — theme tokens, reusable components, RTL/LTR, API client usage, and analysis/tests. Use when implementing or debugging code in mobile/.
---

# Flutter Development

Rules in AGENTS.md apply; this is the working procedure.

## Before editing
- Locate the existing theme/design tokens and shared widgets; reuse them.
- Find a sibling screen/feature and follow its structure (state management, routing, API client).

## Implementation
- No hardcoded colors, font sizes, spacing, or radii — use theme tokens.
- Dark-first premium style; no broad redesigns without an explicit requirement.
- Directional widgets (`EdgeInsetsDirectional`, `AlignmentDirectional`, `start`/`end`) for RTL support; localize all user-facing strings.
- Responsive layouts; test narrow and wide widths mentally or via widget tests.
- The backend is authoritative for prices, permissions, roles, subscriptions, voucher validity. The client only displays server results.
- Never log tokens or personal data; store tokens with secure storage already used by the project.
- No new pubspec dependencies without approval.

## Verification
- `flutter analyze` (scope to changed paths when possible).
- `flutter test <relevant test files>`.
- Report exact commands and results.
