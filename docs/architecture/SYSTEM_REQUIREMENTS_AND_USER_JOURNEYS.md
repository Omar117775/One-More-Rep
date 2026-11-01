# One More Rep — System Requirements and User Journeys

## System Requirements
- Premium fitness platform for international users (Flutter trainee app, Laravel REST API, coach dashboard, super admin dashboard)
- PostgreSQL database, Laravel backend, Flutter mobile
- Roles: super_admin, coach, trainee with strict tenant isolation
- No public registration: only super_admin creates coach and trainee accounts; super admins are created via CLI only
- A trainee has at most one active coach; only super_admin assigns or ends coach-trainee relationships
- Business rules enforced server-side (prices, permissions, subscriptions, activation codes, discounts)
- Manual Vodafone Cash payments require payment reference and explicit admin approval
- AI Coach behind replaceable interface (Ollama locally), context restricted to authorized data
- RTL/LTR support, dark-first premium design

## User Journeys
### Trainee
1. Account is created by a super admin; set the first password through the emailed link (web page `/reset-password/{token}`, which also verifies the email), then log in through the mobile app and complete profile
2. View the assigned coach (assigned by a super admin) and workouts, track sessions/sets/reps/weights, cardio, body measurements
3. View progress/history, use BMR/calorie tools
4. (Planned) Activate a subscription with an admin-generated activation code, or via manual payment if applicable

### Coach
1. Receives an account from a super admin; manage assigned trainees only. To get a trainee assigned, tell the super admin the trainee's account identifier (in-app request workflow is planned, not built)
2. Create/assign workout programs, track progress
3. (Planned) View subscription status within authorized scope
4. Create private exercises (open product decision); cannot publish to the global library

### Super Admin
1. Create coach and trainee accounts; assign, end, and reject (legacy pending) coach-trainee relationships; publish to the global exercise library
2. (Planned) Manage subscription plans/pricing
3. (Planned) Generate activation codes and grant individual special discounts
4. (Planned) Review/approve manual payments
5. View audit logs, platform settings

## Implemented vs Planned

Implemented: admin-only account creation and set-password flow; admin-only relationship assignment/ending (one active coach per trainee); ending a relationship ends that coach's active workout assignments and preserves all history; only super_admin publishes to the global exercise library (coaches cannot set `is_public` or edit public exercises; coach-created private exercises remain allowed, open decision); legacy cleanup command `relationships:resolve-active-duplicates` (dry run by default, must run before the one-active-coach index migration). Admin subscriptions, activation codes, and payments web pages currently show honest "not available yet" states.

Planned (not built):
- **Subscriptions:** coach and trainee subscriptions are independent. When a coach subscription expires, the coach cannot manage programs or trainees, but trainees keep executing existing programs while their own subscription is active. When a trainee subscription expires, the trainee can still log in and view their own data, but protected features are blocked. All enforced in the backend.
- **Activation codes:** admin-generated, unique, single-use, tracked; a trainee uses one to activate a subscription.
- **Special discounts:** granted individually by the super admin only and shown as a separate negative receipt line. There are no public or reusable discount codes, and discounts are separate from activation codes.
- **Schedule statuses:** Scheduled, Completed, Rest Day, Missed, Canceled. A Rest Day is never a Missed workout.
- **Nutrition:** optional; coach-created plans first, with source/ownership distinguished; trainee-created and AI-generated plans come later.
- **AI Coach and AI Nutrition Builder:** final phase.
- **Exercise workflow:** coach exercise request/approval and admin exercise management.
- **Coach assignment request:** in-app request from a coach to the super admin.
